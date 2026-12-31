<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Donasi;
use App\Models\FonnteMessage;
use App\Models\Campaign;
use App\Models\User;
use App\Models\PaymentChannel;
use App\Services\ManualTransferService;
use App\Services\DonorWhatsAppMessage;
use App\Services\FonnteWhatsAppService;
use App\Support\FilterInput;
use App\Support\SimpleXlsx;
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
        $query = Donasi::with(['campaign', 'user', 'fundraiser.user', 'pembayaran.paymentChannel.gateway', 'pembayaran.paymentGateway', 'pembayaran.fonnteMessages']);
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
            $response = $fonnte->send($target, $message);
            if ($donasi->pembayaran) {
                $newMessageIds = array_map('strval', array_values(array_filter((array) ($response['id'] ?? []), 'is_scalar')));
                $existingMessageIds = array_map('strval', (array) $donasi->pembayaran->whatsapp_message_ids);
                $messageIds = array_values(array_unique([...$existingMessageIds, ...$newMessageIds]));
                $sentAt = now();
                $donasi->pembayaran->forceFill([
                    'whatsapp_message_ids' => $messageIds,
                    'whatsapp_delivery_status' => 'sent',
                    'whatsapp_sent_at' => $sentAt,
                ])->save();

                foreach ($messageIds as $messageId) {
                    FonnteMessage::query()->updateOrCreate(['message_id' => $messageId], [
                        'payment_id' => $donasi->pembayaran->id,
                        'direction' => 'outbound',
                        'target' => $target,
                        'message' => $message,
                        'status' => 'sent',
                        'delivery_status' => 'sent',
                        'requested_at' => $sentAt,
                        'source' => 'send',
                    ]);
                }
            }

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

    public function updateWhatsAppFollowUp(Request $request, $id)
    {
        $validated = $request->validate(['followed_up' => ['required', 'boolean']]);
        $donasi = Donasi::with('pembayaran')->findOrFail($id);
        abort_unless($donasi->pembayaran, 404);
        $donasi->pembayaran->forceFill([
            'whatsapp_followed_up_at' => $validated['followed_up'] ? now() : null,
            'whatsapp_followed_up_by' => $validated['followed_up'] ? auth()->id() : null,
        ])->save();
        return back()->with('success', $validated['followed_up'] ? 'Tindak lanjut WhatsApp ditandai selesai.' : 'Status tindak lanjut WhatsApp dikembalikan.');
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

    /**
     * Confirm that settled funds have actually arrived in the organization's bank account.
     * This is a separate admin confirmation and is never inferred from Flip settlement.
     */
    public function confirmFundsReceived($id)
    {
        $donasi = Donasi::with(['pembayaran.paymentGateway', 'pembayaran.paymentChannel.gateway'])->findOrFail($id);
        $payment = $donasi->pembayaran;

        if (!$payment || $payment->transaction_status !== 'settlement') {
            return back()->with('error', 'Penerimaan dana hanya dapat dikonfirmasi untuk pembayaran yang sudah berhasil.');
        }

        if ($payment->funds_received_at) {
            return back()->with('info', 'Penerimaan dana untuk donasi ini sudah pernah dikonfirmasi.');
        }

        $payment->forceFill([
            'funds_received_at' => now(),
            'funds_received_by' => request()->user()->id,
        ])->save();

        Log::info('Admin confirmed donation funds received.', [
            'donasi_id' => $donasi->id,
            'payment_id' => $payment->id,
            'admin_id' => request()->user()->id,
        ]);

        return back()->with('success', 'Penerimaan dana berhasil dikonfirmasi dan dicatat.');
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

    public function export(Request $request)
    {
        $query = Donasi::with(['campaign', 'user', 'fundraiser.user', 'pembayaran.paymentChannel.gateway', 'pembayaran.paymentGateway']);
        $this->applyDonationFilters($query, $request);

        $donasi = $query->latest()->get();
        $rows = [[
            'ID Donasi',
            'Order ID',
            'Campaign',
            'Fundraiser',
            'Nama Donatur',
            'Email',
            'No. HP',
            'Pesan Doa',
            'Nominal (Rp)',
            'Status Pembayaran',
            'Metode Pembayaran',
            'Payment Channel',
            'Payment Gateway',
            'Waktu Donasi',
            'Waktu Pembayaran',
            'Status WhatsApp',
            'Waktu WhatsApp Terkirim',
            'Waktu WhatsApp Dibaca',
            'Balasan WhatsApp',
            'Tindak Lanjut WhatsApp',
            'Waktu Tindak Lanjut',
            'Status Settlement Flip',
            'Tanggal Settlement Flip',
            'Waktu Settlement Flip',
            'Potongan (Rp)',
            'Nominal Settled (Rp)',
            'Reference ID Flip',
            'ID Transaksi Flip',
            'Status Pencairan',
        ]];

        foreach ($donasi as $d) {
            $pembayaran = $d->pembayaran;
            $channel = $pembayaran?->paymentChannel;
            $gateway = $pembayaran?->resolvedGateway();
            $isFlip = $gateway?->code === 'flip';
            $fundraiserName = $d->fundraiser
                ? ($d->fundraiser->user?->name ?: ($d->fundraiser->alias ?: 'Fundraiser'))
                : 'Orangbaik';
            $fundsReceivedAt = $pembayaran?->funds_received_at;

            $rows[] = [
                (int) $d->id,
                $pembayaran?->order_id ?? '-',
                $d->campaign?->judul ?? '-',
                $fundraiserName,
                $d->is_anonim ? 'Anonim' : ($d->nama_donatur ?: '-'),
                $d->email ?: '-',
                $d->no_hp ?: '-',
                $d->pesan_doa ?: '-',
                (float) $d->nominal,
                ucfirst($pembayaran?->transaction_status ?? 'pending'),
                $pembayaran?->payment_type ?? '-',
                $channel?->name ?? '-',
                $gateway?->name ?? '-',
                $d->created_at ? $d->created_at->format('Y-m-d H:i:s') : '-',
                $pembayaran?->paid_at ? \Carbon\Carbon::parse($pembayaran->paid_at)->format('Y-m-d H:i:s') : '-',
                match ($pembayaran?->whatsapp_delivery_status) {
                    'sent' => 'Terkirim', 'delivered' => 'Diterima', 'read' => 'Dibaca',
                    'replied' => 'Dibalas', 'failed' => 'Gagal', default => 'Belum dikirim',
                },
                $pembayaran?->whatsapp_sent_at?->format('Y-m-d H:i:s') ?? '-',
                $pembayaran?->whatsapp_read_at?->format('Y-m-d H:i:s') ?? '-',
                $pembayaran?->whatsapp_replied_at?->format('Y-m-d H:i:s') ?? '-',
                $pembayaran?->whatsapp_followed_up_at ? 'Selesai' : 'Belum',
                $pembayaran?->whatsapp_followed_up_at?->format('Y-m-d H:i:s') ?? '-',
                $isFlip ? ($pembayaran?->flip_settlement_status ?: 'Belum tersinkronisasi') : 'Tidak berlaku',
                $isFlip && $pembayaran?->flip_settlement_at ? $pembayaran->flip_settlement_at->format('Y-m-d') : '-',
                $isFlip && $pembayaran?->flip_settlement_at ? $pembayaran->flip_settlement_at->format('H:i:s') : '-',
                $isFlip ? ($pembayaran?->flip_transaction_fee ?? '-') : 'Tidak berlaku',
                $isFlip ? ($pembayaran?->flip_net_amount ?? '-') : 'Tidak berlaku',
                $isFlip ? ($pembayaran?->flip_reference_id ?? '-') : 'Tidak berlaku',
                $isFlip ? ($pembayaran?->flip_payment_transaction_id ?? '-') : 'Tidak berlaku',
                $fundsReceivedAt ? 'Dikonfirmasi diterima' : ($pembayaran?->transaction_status === 'settlement' ? 'Belum dikonfirmasi' : 'Belum memenuhi syarat'),
            ];
        }

        $filename = 'donasi_orangbaik_' . date('Y-m-d_His') . '.xlsx';
        $xlsx = SimpleXlsx::build($rows, 'Data Donasi');

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($xlsx),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Export the R&D reconciliation layout. Settlement values are sourced only
     * from the official Flip settlement report sync; never estimated locally.
     */
    public function exportResearch(Request $request)
    {
        $query = Donasi::with(['campaign', 'fundraiser.user', 'pembayaran.paymentChannel.gateway', 'pembayaran.paymentGateway']);
        $this->applyDonationFilters($query, $request);

        $donasi = $query->latest()->get();
        $rows = [[
            'Nama Donatur',
            'Email',
            'No. HP',
            'Campaign',
            'Fundraiser',
            'Nominal (Rp)',
            'Nominal Settled',
            'Status Pembayaran',
            'Payment Channel',
            'Waktu Donasi',
            'Waktu Pembayaran',
            'Status Settlement Flip',
            'Tanggal Settlement Flip',
        ]];

        foreach ($donasi as $d) {
            $payment = $d->pembayaran;
            $gateway = $payment?->resolvedGateway();
            $isFlip = $gateway?->code === 'flip';
            $fundraiserName = $d->fundraiser
                ? ($d->fundraiser->user?->name ?: ($d->fundraiser->alias ?: 'Fundraiser'))
                : 'Orangbaik';

            $rows[] = [
                $d->is_anonim ? 'Anonim' : ($d->nama_donatur ?: '-'),
                $d->email ?: '-',
                $d->no_hp ?: '-',
                $d->campaign?->judul ?? '-',
                $fundraiserName,
                (int) $d->nominal,
                $isFlip ? ($payment?->flip_net_amount ?? '-') : 'Tidak berlaku',
                ucfirst($payment?->transaction_status ?? 'pending'),
                $payment?->paymentChannel?->name ?? $payment?->payment_type ?? '-',
                $d->created_at?->format('Y-m-d H:i:s') ?? '-',
                $payment?->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('Y-m-d H:i:s') : '-',
                $isFlip ? ($payment?->flip_settlement_status ?: 'Belum tersinkronisasi') : 'Tidak berlaku',
                $isFlip && $payment?->flip_settlement_at ? $payment->flip_settlement_at->format('Y-m-d') : '-',
            ];
        }

        $filename = 'donasi_orangbaik_rnd_' . date('Y-m-d_His') . '.xlsx';
        $xlsx = SimpleXlsx::build($rows, 'Data R&D');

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
