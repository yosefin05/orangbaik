<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Donasi;
use App\Models\Campaign;
use App\Models\User;
use App\Models\PaymentChannel;
use App\Services\ManualTransferService;
use App\Services\DonorWhatsAppMessage;
use App\Services\FonnteWhatsAppService;
use App\Support\FilterInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DonasiController extends Controller
{
    public function __construct(protected ManualTransferService $manualTransferService)
    {
    }

    
    public function index(Request $request)
    {
        $query = Donasi::with(['campaign', 'user', 'fundraiser.user', 'pembayaran.paymentChannel.gateway']);
        $this->applyDonationFilters($query, $request);

        // Hitung statistik akurat berdasarkan query yang difilter
        $totalDonasiCount = (clone $query)->count();
        $totalTerkumpul   = (clone $query)->whereHas('pembayaran', function ($q) {
            $q->where('transaction_status', 'settlement');
        })->sum('nominal');
        $settlementCount  = (clone $query)->whereHas('pembayaran', function ($q) {
            $q->where('transaction_status', 'settlement');
        })->count();

        // Conversion success: successful donations divided by all donation leads,
        // including pending, failed, and expired records in the current filter.
        $paymentSuccessRate = $totalDonasiCount > 0
            ? round(($settlementCount / $totalDonasiCount) * 100, 1)
            : 0;
        $pendingCount     = (clone $query)->whereHas('pembayaran', function ($q) {
            $q->where('transaction_status', 'pending');
        })->count();
        $expireCount     = (clone $query)->whereHas('pembayaran', function ($q) {
            $q->whereIn('transaction_status', ['expired', 'expire']);
        })->count();

        $donasi    = $query->latest()->paginate(20)->withQueryString();
        $campaigns = Campaign::orderBy('judul')->get();
        $paymentChannels = PaymentChannel::with('gateway')->orderBy('name')->get();
        $statuses  = ['pending', 'settlement', 'failed', 'expired'];

        return view('admin.donasi.index', compact(
            'donasi',
            'campaigns',
            'paymentChannels',
            'statuses',
            'totalDonasiCount',
            'totalTerkumpul',
            'settlementCount',
            'paymentSuccessRate',
            'pendingCount',
            'expireCount'
        ));
    }

    
    public function create()
    {
        $campaigns = Campaign::where('is_active', true)->get();
        $users = User::where('role', 'user')->get();
        return view('admin.donasi.create', compact('campaigns', 'users'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'campaign_id' => 'required|exists:campaign,id',
            'user_id' => 'nullable|exists:users,id',
            'nama_donatur' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'no_hp' => 'nullable|string|max:20',
            'nominal' => 'required|numeric|min:1',
            'pesan_doa' => 'nullable|string',
            'is_anonim' => 'boolean',
            'transaction_status' => 'required|in:pending,settlement,failed,expired,expire',
            'payment_type' => 'nullable|string',
            'paid_at' => 'nullable|date',
        ]);


        DB::beginTransaction();

        try {
            $donasi = Donasi::create([
                'campaign_id' => $request->campaign_id,
                'user_id' => $request->user_id,
                'nama_donatur' => $request->nama_donatur,
                'email' => $request->email,
                'no_hp' => $request->no_hp,
                'nominal' => $request->nominal,
                'pesan_doa' => $request->pesan_doa,
                'is_anonim' => $request->boolean('is_anonim'),
            ]);

            $donasi->pembayaran()->create([
                'order_id' => 'ADMIN-' . time() . '-' . $donasi->id,
                'transaction_status' => $request->transaction_status,
                'payment_type' => $request->payment_type ?? 'manual',
                'paid_at' => $request->paid_at ?? ($request->transaction_status === 'settlement' ? now() : null),
                'transaction_id' => 'MANUAL-' . time(),
            ]);

            DB::commit();

            return redirect($this->returnTo(request(), route('admin.donasi.index')))
                ->with('success', 'Donasi berhasil ditambahkan!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Admin donation creation failed.', [
                'exception_class' => get_class($e),
                'admin_id' => auth()->id(),
            ]);

            return back()->with('error', 'Gagal menambahkan donasi. Silakan coba lagi.');
        }
    }

    public function show($id)
    {
        $donasi = Donasi::with(['campaign', 'package', 'pekurban', 'user', 'pembayaran.paymentChannel.gateway'])->findOrFail($id);

        // Deteksi bukti pada disk privat (utama) atau public (file legacy).
        // Gunakan MIME fisik file, bukan ekstensi nama, agar format gambar dengan
        // ekstensi nonstandar tetap dapat ditampilkan sebagai preview di dashboard.
        $proofPath = $donasi->pembayaran?->bukti_transfer;
        $proofDisk = null;
        $proofMimeType = null;

        if (filled($proofPath)) {
            foreach (['private', 'public'] as $disk) {
                if (Storage::disk($disk)->exists($proofPath)) {
                    $proofDisk = $disk;
                    $proofMimeType = Storage::disk($disk)->mimeType($proofPath);
                    break;
                }
            }
        }

        $proofFileExists = $proofDisk !== null;

        return view('admin.donasi.show', compact('donasi', 'proofFileExists', 'proofMimeType'));
    }

    /**
     * Kirim template follow-up atau e-kwitansi melalui Fonnte.
     * Template dipilih berdasarkan status pembayaran oleh DonorWhatsAppMessage.
     */
    public function sendWhatsApp(
        $id,
        FonnteWhatsAppService $fonnte,
        DonorWhatsAppMessage $messageBuilder
    ) {
        $donasi = Donasi::with(['campaign', 'user', 'pembayaran'])->findOrFail($id);

        if (!$fonnte->isConfigured()) {
            return back()->with('error', 'Fonnte belum dikonfigurasi. Tambahkan FONNTE_TOKEN pada environment server.');
        }

        $target = $donasi->normalized_whatsapp_number;
        $message = $messageBuilder->forDonation($donasi);

        if (!$target || !$message) {
            return back()->with('error', 'Pesan WhatsApp tidak dapat dikirim. Periksa nomor dan status pembayaran donasi.');
        }

        try {
            $fonnte->send($target, $message);

            $status = $donasi->pembayaran?->transaction_status;
            $label = $status === 'pending' ? 'Follow-up pembayaran' : 'E-kwitansi donasi';

            Log::info('Fonnte WhatsApp message accepted', [
                'donasi_id' => $donasi->id,
                'message_type' => $status === 'pending' ? 'follow_up' : 'receipt',
            ]);

            return back()->with('success', $label . ' berhasil dikirim ke WhatsApp donatur.');
        } catch (\Throwable $exception) {
            Log::warning('Fonnte WhatsApp delivery failed', [
                'donasi_id' => $donasi->id,
                'exception_class' => get_class($exception),
            ]);

            return back()->with('error', 'Pesan WhatsApp gagal dikirim. Periksa konfigurasi Fonnte dan status perangkat WhatsApp.');
        }
    }

    /**
     * Verifikasi (approve) pembayaran transfer manual
     */
    public function approveManual($id)
    {
        $donasi = Donasi::with('pembayaran')->findOrFail($id);

        if (!$donasi->pembayaran) {
            return back()->with('error', 'Data pembayaran tidak ditemukan.');
        }

        try {
            $this->manualTransferService->approve($donasi->pembayaran);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembayaran manual donasi #' . $donasi->id . ' berhasil diverifikasi (Settlement).');
    }

    /**
     * Tolak (reject) pembayaran transfer manual
     */
    public function rejectManual(Request $request, $id)
    {
        $request->validate([
            'rejection_reason' => 'nullable|string|max:255',
        ]);

        $donasi = Donasi::with('pembayaran')->findOrFail($id);

        if (!$donasi->pembayaran) {
            return back()->with('error', 'Data pembayaran tidak ditemukan.');
        }

        try {
            $this->manualTransferService->reject(
                $donasi->pembayaran,
                $request->rejection_reason ?? 'Bukti transfer tidak valid atau dana belum masuk.'
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('warning', 'Pembayaran manual donasi #' . $donasi->id . ' telah ditolak.');
    }

    /**
     * Tandai transfer manual pending sebagai kedaluwarsa setelah tindak lanjut.
     */
    public function expireManual(Request $request, $id)
    {
        $validated = $request->validate([
            'expiration_reason' => 'nullable|string|max:500',
        ]);

        $donasi = Donasi::with('pembayaran')->findOrFail($id);

        if (!$donasi->pembayaran) {
            return back()->with('error', 'Data pembayaran tidak ditemukan.');
        }

        try {
            $this->manualTransferService->expire(
                $donasi->pembayaran,
                $request->user()->id,
                trim($validated['expiration_reason'] ?? '')
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Donasi #' . $donasi->id . ' berhasil ditandai kedaluwarsa. Status transaksi tidak lagi dapat dilanjutkan.');
    }

    public function edit($id)
    {
        $donasi = Donasi::with('pembayaran')->findOrFail($id);
        $campaigns = Campaign::where('is_active', true)->get();
        $users = User::where('role', 'user')->get();
        $statuses = ['pending', 'settlement', 'expire'];

        return view('admin.donasi.edit', compact('donasi', 'campaigns', 'users', 'statuses'));
    }

    public function update(Request $request, $id)
    {
        $donasi = Donasi::with('pembayaran')->findOrFail($id);

        $request->validate([
            'campaign_id' => 'required|exists:campaign,id',
            'user_id' => 'nullable|exists:users,id',
            'nama_donatur' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'no_hp' => 'nullable|string|max:20',
            'nominal' => 'required|numeric|min:1',
            'pesan_doa' => 'nullable|string',
            'is_anonim' => 'boolean',
            'transaction_status' => 'required|in:pending,settlement,expire',
            'payment_type' => 'nullable|string',
            'paid_at' => 'nullable|date',
        ]);

        DB::beginTransaction();

        try {
            $donasi->update([
                'campaign_id' => $request->campaign_id,
                'user_id' => $request->user_id,
                'nama_donatur' => $request->nama_donatur,
                'email' => $request->email,
                'no_hp' => $request->no_hp,
                'nominal' => $request->nominal,
                'pesan_doa' => $request->pesan_doa,
                'is_anonim' => $request->boolean('is_anonim'),
            ]);

            $donasi->pembayaran->update([
                'transaction_status' => $request->transaction_status,
                'payment_type' => $request->payment_type ?? $donasi->pembayaran->payment_type,
                'paid_at' => $request->paid_at ?? ($request->transaction_status === 'settlement' ? now() : null),
            ]);

            DB::commit();

            return redirect($this->returnTo(request(), route('admin.donasi.index')))
                ->with('success', 'Donasi berhasil diupdate!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Admin donation update failed.', [
                'exception_class' => get_class($e),
                'admin_id' => auth()->id(),
                'donasi_id' => $donasi->id,
            ]);

            return back()->with('error', 'Gagal memperbarui donasi. Silakan coba lagi.');
        }
    }

    /**
     * Hapus hanya catatan donasi gagal/kedaluwarsa.
     * Transaksi pending dan berhasil dipertahankan agar webhook, bukti,
     * kuitansi, dan rekam jejak keuangan tidak terputus.
     */
    public function destroy($id)
    {
        $donasi = Donasi::with('pembayaran')->findOrFail($id);
        $pembayaran = $donasi->pembayaran;
        $status = strtolower((string) ($pembayaran?->transaction_status ?? ''));

        if (!in_array($status, ['failed', 'expired', 'expire'], true)) {
            return redirect($this->returnTo(request(), route('admin.donasi.index')))
                ->with('error', 'Donasi hanya dapat dihapus jika statusnya Gagal atau Kedaluwarsa. Donasi pending dan berhasil harus tetap tersimpan.');
        }

        $proofPath = $pembayaran?->bukti_transfer;

        DB::transaction(function () use ($donasi): void {
            // FK pembayaran menggunakan cascadeOnDelete; data terkait dihapus
            // dalam transaksi yang sama agar tidak meninggalkan relasi yatim.
            $donasi->delete();
        });

        if ($proofPath) {
            $stillReferenced = \App\Models\Pembayaran::where('bukti_transfer', $proofPath)->exists();
            if (!$stillReferenced) {
                foreach (['private', 'public'] as $disk) {
                    if (Storage::disk($disk)->exists($proofPath)) {
                        Storage::disk($disk)->delete($proofPath);
                    }
                }
            }
        }

        return redirect($this->returnTo(request(), route('admin.donasi.index')))
            ->with('success', 'Donasi gagal/kedaluwarsa berhasil dihapus.');
    }


    /**
     * Apply the same dashboard filters to the listing, statistics and export.
     */
    private function applyDonationFilters($query, Request $request): void
    {
        // search dan tanggal hanya satu nilai; bentuk array diabaikan agar tidak memicu HTTP 500.
        foreach (['date_from', 'date_to', 'search'] as $key) {
            if (is_array($request->query($key))) {
                $request->query->remove($key);
            }
        }

        if ($campaignIds = FilterInput::values($request, 'campaign_id')) {
            $query->whereIn('campaign_id', $campaignIds);
        }

        // Nilai status yang tidak dikenal diabaikan.
        if ($statuses = array_intersect(FilterInput::values($request, 'status'), ['pending', 'settlement', 'failed', 'expired', 'expire'])) {
            if (array_intersect($statuses, ['expired', 'expire'])) {
                array_push($statuses, 'expired', 'expire');
            }
            $query->whereHas('pembayaran', fn ($q) => $q->whereIn('transaction_status', array_unique($statuses)));
        }

        if ($channelIds = FilterInput::values($request, 'payment_channel_id')) {
            $query->whereHas('pembayaran', fn ($q) => $q->whereIn('payment_channel_id', $channelIds));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_donatur', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%")
                    ->orWhere('no_hp', 'LIKE', "%{$search}%")
                    ->orWhereHas('fundraiser', function ($fundraiserQuery) use ($search) {
                        $fundraiserQuery->where('alias', 'LIKE', "%{$search}%")
                            ->orWhereHas('user', function ($userQuery) use ($search) {
                                $userQuery->where('name', 'LIKE', "%{$search}%");
                            });
                    });
            });
        }
    }

    /**
     * Escape values for safe inclusion in XML text nodes.
     */
    private static function xlsxXmlText($value): string
    {
        $text = $value === null ? '-' : (string) $value;
        $text = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '';

        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function xlsxColumnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }

        return $name;
    }

    /**
     * Build a standards-compliant XLSX package using uncompressed ZIP entries.
     * This avoids adding a runtime Composer dependency or requiring ext-zip.
     */
    private static function buildXlsx(array $rows): string
    {
        $sheetRows = '';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $cells = '';

            foreach ($row as $columnIndex => $value) {
                $cellReference = self::xlsxColumnName($columnIndex + 1) . $excelRow;
                $style = $rowIndex === 0 ? ' s="1"' : '';

                if (is_int($value) || is_float($value)) {
                    $cells .= '<c r="' . $cellReference . '" t="n"' . $style . '><v>' . $value . '</v></c>';
                } else {
                    $cells .= '<c r="' . $cellReference . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
                        . self::xlsxXmlText($value)
                        . '</t></is></c>';
                }
            }

            $sheetRows .= '<row r="' . $excelRow . '">' . $cells . '</row>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . '<sheetData>' . $sheetRows . '</sheetData>'
            . '</worksheet>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Data Donasi" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        $zip = '';
        $centralDirectory = '';
        $offset = 0;
        $dosTime = ((int) date('G') << 11) | ((int) date('i') << 5) | (int) floor((int) date('s') / 2);
        $dosDate = (int) (((int) date('Y') - 1980) << 9 | (int) date('n') << 5 | (int) date('j'));

        foreach ($files as $fileName => $contents) {
            $crc = crc32($contents);
            if ($crc < 0) {
                $crc += 4294967296;
            }
            $nameLength = strlen($fileName);
            $contentLength = strlen($contents);

            $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $contentLength, $contentLength, $nameLength, 0);
            $zip .= $localHeader . $fileName . $contents;

            $centralDirectory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate,
                $crc, $contentLength, $contentLength, $nameLength, 0, 0, 0, 0, 0, $offset
            ) . $fileName;

            $offset += strlen($localHeader) + $nameLength + $contentLength;
        }

        $zip .= $centralDirectory;
        $zip .= pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($centralDirectory), $offset, 0);

        return $zip;
    }

    public function export(Request $request)
    {
        $query = Donasi::with(['campaign', 'user', 'pembayaran.paymentChannel.gateway']);
        $this->applyDonationFilters($query, $request);

        $donasi = $query->latest()->get();
        $rows = [[
            'ID Donasi',
            'Order ID',
            'Campaign',
            'Nama Donatur',
            'Email',
            'No. HP',
            'Nominal (Rp)',
            'Status Pembayaran',
            'Metode Pembayaran',
            'Payment Channel',
            'Payment Gateway',
            'Pesan Doa',
            'Anonim',
            'Waktu Donasi',
            'Waktu Pembayaran',
        ]];

        foreach ($donasi as $d) {
            $pembayaran = $d->pembayaran;
            $channel = $pembayaran?->paymentChannel;
            $gateway = $channel?->gateway;

            $rows[] = [
                (int) $d->id,
                $pembayaran?->order_id ?? '-',
                $d->campaign?->judul ?? '-',
                $d->is_anonim ? 'Anonim' : ($d->nama_donatur ?: '-'),
                $d->email ?: '-',
                $d->no_hp ?: '-',
                (float) $d->nominal,
                ucfirst($pembayaran?->transaction_status ?? 'pending'),
                $pembayaran?->payment_type ?? '-',
                $channel?->name ?? '-',
                $gateway?->name ?? '-',
                $d->pesan_doa ?? '-',
                $d->is_anonim ? 'Ya' : 'Tidak',
                $d->created_at ? $d->created_at->format('Y-m-d H:i:s') : '-',
                $pembayaran?->paid_at ? \Carbon\Carbon::parse($pembayaran->paid_at)->format('Y-m-d H:i:s') : '-',
            ];
        }

        $filename = 'donasi_orangbaik_' . date('Y-m-d_His') . '.xlsx';
        $xlsx = self::buildXlsx($rows);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($xlsx),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
