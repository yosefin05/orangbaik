<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Campaign_Fundraiser;
use App\Models\Donasi;
use App\Models\Pembayaran;
use App\Models\PaymentChannel;
use App\Services\PaymentGatewayManager;
use App\Services\ManualTransferService;
use App\Http\Requests\DonasiRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class DonasiController extends Controller
{
    public function __construct(
        protected PaymentGatewayManager $gatewayManager,
        protected ManualTransferService $manualTransferService,
    ) {
    }

    /**
     * Menampilkan halaman form donasi beserta pilihan payment channel.
     */
    public function create($slug)
    {
        $campaign = Campaign::where('slug', $slug)
            ->orWhere('custom_slug', $slug)
            ->with([
                'packages',
                'penggalangDana',
                'donasi.pembayaran',
            ])
            ->firstOrFail();

        // Kampanye harus memenuhi seluruh syarat kelayakan (aktif, disetujui, dan dalam kurun waktu aktif)
        if (!$campaign->isDonatable()) {
            if ($campaign->tanggal_berakhir && now()->greaterThan($campaign->tanggal_berakhir)) {
                abort(404, 'Campaign ini telah berakhir dan tidak lagi menerima donasi.');
            }
            if ($campaign->tanggal_mulai && now()->lessThan($campaign->tanggal_mulai)) {
                abort(404, 'Campaign ini belum dimulai.');
            }
            abort(404, 'Campaign ini tidak menerima donasi saat ini.');
        }

        $totalTerkumpul = $campaign->donasi
            ->filter(fn($d) => $d->pembayaran && $d->pembayaran->transaction_status === 'settlement')
            ->sum('nominal');

        $jumlahDonatur = Campaign::countSettlementDonationActions($campaign->donasi
            ->filter(fn($d) => $d->pembayaran && $d->pembayaran->transaction_status === 'settlement'));

        // Ikat referral aktif ke form donasi agar atribusi tidak hanya bergantung
        // pada session browser saat checkout dikirim.
        $referralCode = session('campaign_referral.' . $campaign->id);
        $referralFundraiser = $referralCode
            ? Campaign_Fundraiser::query()
                ->where('campaign_id', $campaign->id)
                ->where('referral_code', $referralCode)
                ->where('status', 'active')
                ->first()
            : null;
        $referralCode = $referralFundraiser?->referral_code;

        // Ambil payment channel aktif, urutkan berdasarkan sort_order, load gateway
        $paymentChannels = PaymentChannel::with('gateway')
            ->active()
            ->get()
            ->filter(fn ($channel) => $channel->gateway
                && $channel->gateway->is_active
                && ($channel->gateway->code === 'manual' || $channel->gateway->isConfigured())
                && $channel->gateway->supportsPaymentType($channel->payment_type))
            ->values();

        return view('pages.donasi-bayar', compact(
            'campaign',
            'totalTerkumpul',
            'jumlahDonatur',
            'paymentChannels',
            'referralCode'
        ));
    }

    /**
     * Menyimpan data donasi & membuat transaksi pembayaran di gateway yang sesuai.
     * Nominal sudah di-merge oleh DonasiRequest::prepareForValidation().
     * is_anonim sudah di-merge dari anonymous_donor/anonymous_message.
     */
    public function store(DonasiRequest $request, $slug)
    {
        $campaign = Campaign::where('slug', $slug)
            ->orWhere('custom_slug', $slug)
            ->firstOrFail();

        // ============================================================
        // 1. CEK KELAYAKAN STATUS CAMPAIGN (BACKEND HARDENING)
        // ============================================================
        if (!$campaign->isDonatable()) {
            $msg = 'Campaign ini sudah tidak aktif dan tidak menerima donasi.';
            if ($campaign->tanggal_berakhir && now()->greaterThan($campaign->tanggal_berakhir)) {
                $msg = 'Campaign ini telah berakhir dan tidak menerima donasi baru.';
            } elseif ($campaign->tanggal_mulai && now()->lessThan($campaign->tanggal_mulai)) {
                $msg = 'Campaign ini belum dimulai dan belum dapat menerima donasi.';
            } elseif (!$campaign->isApproved()) {
                $msg = 'Campaign ini belum disetujui untuk menerima donasi publik.';
            }

            return response()->json([
                'success' => false,
                'message' => $msg,
            ], 422);
        }

        // ============================================================
        // 2. VALIDASI NOMINAL TERHADAP CAMPAIGN MINIMAL
        // ============================================================
        $nominal = (int) $request->nominal;
        $minimalDonasi = max(
            (int) config('payment.minimum_amount', 1000),
            (int) ($campaign->minimal_donasi ?? 1000)
        );

        if ($nominal < $minimalDonasi) {
            return response()->json([
                'success' => false,
                'errors'  => [
                    'nominal' => ["Minimal donasi untuk campaign ini adalah Rp " . number_format($minimalDonasi, 0, ',', '.')],
                ],
            ], 422);
        }

        // ============================================================
        // 3. AMBIL PAYMENT CHANNEL
        // ============================================================
        $channelId = $request->payment_channel_id;
        $channel = PaymentChannel::with('gateway')->findOrFail($channelId);

        if (!$channel->is_active || !$channel->gateway?->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Metode pembayaran yang dipilih sedang tidak tersedia.',
            ], 422);
        }

        if ($channel->gateway->code !== 'manual' && !$channel->gateway->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'Metode pembayaran ini belum dikonfigurasi sepenuhnya oleh admin.',
            ], 422);
        }

        if (!$channel->gateway->supportsPaymentType($channel->payment_type)) {
            return response()->json(['success' => false, 'message' => 'Metode pembayaran tidak didukung oleh provider yang dipilih.'], 422);
        }

        // Flip Direct API v3 has method-specific minimums:
        // E-Wallet and QRIS: Rp1.000; Virtual Account: Rp10.000.
        if ($channel->gateway->code === 'flip') {
            $flipMinimum = in_array(strtolower($channel->channel_code), ['ovo', 'dana', 'qris'], true)
                ? 1000
                : 10000;

            if ($nominal < $flipMinimum) {
                return response()->json([
                    'success' => false,
                    'errors' => [
                        'nominal' => [
                            'Minimal nominal untuk metode pembayaran ini adalah Rp' .
                            number_format($flipMinimum, 0, ',', '.') . '.',
                        ],
                    ],
                ], 422);
            }
        }

        // ============================================================
        // 4. TENTUKAN IDENTITAS DONATUR
        // ============================================================
        $isAnonim = (bool) $request->is_anonim; // sudah di-merge oleh DonasiRequest

        if ($isAnonim) {
            $namaDonatur = 'Hamba Allah';
        } else {
            $namaDonatur = $request->nama_donatur
                ?: (auth()->user()?->name ?? 'Hamba Allah');
        }

        // Referral fundraiser
        $referralCode = trim((string) (
            $request->input('ref') ?: session('campaign_referral.' . $campaign->id, '')
        ));
        $fundraiserId = null;

        if ($referralCode !== '') {
            $fundraiserId = Campaign_Fundraiser::query()
                ->where('campaign_id', $campaign->id)
                ->where('referral_code', $referralCode)
                ->where('status', 'active')
                ->value('id');
        }

        // ============================================================
        // 5. BUAT DATA DONASI & PEMBAYARAN
        // ============================================================
        DB::beginTransaction();

        try {
            $donasi = Donasi::create([
                'campaign_id'  => $campaign->id,
                'campaign_package_id' => $request->package()?->id,
                'package_quantity' => $request->packageQuantity(),
                'fundraiser_id'=> $fundraiserId,
                'user_id'      => auth()->id(),
                'nama_donatur' => $namaDonatur,
                'sapaan'       => $request->sapaan,
                'email'        => auth()->user()?->email ?? null,
                'no_hp'        => $request->no_hp,
                'nominal'      => $nominal,
                'pesan_doa'    => $request->pesan,
                'is_anonim'    => $isAnonim,
                'is_anonim_doa' => (bool) $request->is_anonim_doa,
            ]);

            foreach (array_values($request->validated('nama_pekurban', [])) as $index => $namaPekurban) {
                $namaPekurban = trim((string) $namaPekurban);

                if ($namaPekurban !== '') {
                    $donasi->pekurban()->create([
                        'urutan' => $index + 1,
                        'nama_pekurban' => $namaPekurban,
                    ]);
                }
            }

            $orderId = $this->generateOrderId($donasi);

            $pembayaran = Pembayaran::create([
                'donasi_id'          => $donasi->id,
                'payment_channel_id' => $channel->id,
                'payment_gateway_id' => $channel->payment_gateway_id,
                'payment_token'      => (string) \Illuminate\Support\Str::uuid(),
                'order_id'           => $orderId,
                'payment_type'       => $channel->payment_type ?? 'instant',
                'transaction_status' => 'pending',
            ]);

            // ============================================================
            // 6. ROUTING DINAMIS VIA DRIVER PATTERN
            // ============================================================
            $driver = $this->gatewayManager->driver($channel->gateway);
            $result = $driver->createTransaction($donasi, $pembayaran, $channel);

            DB::commit();

return response()->json(array_merge([
    'success' => true,
    'payment_token' => $pembayaran->payment_token,
    'pembayaran_id' => $pembayaran->id,
], $result));

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Donasi store error', [
                'exception_class' => get_class($e),
                'channel_id' => $channelId,
                'campaign'   => $campaign->id,
            ]);
            if (get_class($e) === \RuntimeException::class) {
                Log::error('Donasi store runtime exception', [
                    'message' => $e->getMessage(),
                ]);
            }
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses pembayaran. Silakan coba lagi atau hubungi admin.',
            ], 500);
        }
    }

    /**
     * Halaman instruksi pembayaran (VA / Transfer Manual).
     * Authorization:
     * - User terautentikasi: diverifikasi berdasarkan ownership donasi (user_id).
     * - Guest: wajib menyertakan payment_token yang valid (mencegah enumerasi IDOR).
     */
    public function instruksi(Request $request, Pembayaran $pembayaran)
    {
        $pembayaran->load(['donasi.campaign', 'paymentChannel.gateway']);

        $donasi = $pembayaran->donasi;

        if (!$donasi) {
            abort(404, 'Data donasi tidak ditemukan.');
        }

        // Authorization check
        if (auth()->check()) {
            if ($donasi->user_id !== null && auth()->id() !== $donasi->user_id && !auth()->user()?->isAdmin()) {
                abort(403, 'Anda tidak memiliki akses ke halaman pembayaran ini.');
            }
            if ($donasi->user_id === null && !auth()->user()?->isAdmin()) {
                $token = $request->query('token');
                if (!$pembayaran->isValidGuestToken($token)) {
                    abort(403, 'Akses tidak diizinkan. Token pembayaran guest tidak valid atau tidak disertakan.');
                }
            }
        } else {
            if ($donasi->user_id !== null) {
                abort(403, 'Silakan login terlebih dahulu untuk mengakses halaman pembayaran ini.');
            }
            $token = $request->query('token');
            if (!$pembayaran->isValidGuestToken($token)) {
                abort(403, 'Akses tidak diizinkan. Token pembayaran guest tidak valid atau tidak disertakan.');
            }
        }

        if (
            $pembayaran->transaction_status === 'settlement'
            && !auth()->user()?->isAdmin()
            && filled($pembayaran->payment_token)
        ) {
            return redirect()->route('donasi.status', [
                'status' => 'sukses',
                'pembayaran' => $pembayaran->id,
                'token' => $pembayaran->payment_token,
            ]);
        }

        return view('pages.donasi-instruksi', compact('pembayaran', 'donasi'));
    }

    /**
     * Status pembayaran untuk polling halaman instruksi.
     * Akses dibatasi oleh kepemilikan akun atau payment_token guest.
     */
    public function paymentStatus(Request $request, Pembayaran $pembayaran)
    {
        $pembayaran->load('donasi');
        $donasi = $pembayaran->donasi;
        abort_unless($donasi, 404);

        if ($donasi->user_id !== null) {
            abort_unless(auth()->check() && (
                (int) auth()->id() === (int) $donasi->user_id
                || auth()->user()?->isAdmin()
            ), 403);
        } else {
            abort_unless($pembayaran->isValidGuestToken((string) $request->query('token')), 403);
        }

        // Database menjadi sumber kebenaran untuk Midtrans, Flip, dan transfer manual.
        $status = $pembayaran->fresh()->transaction_status;
        $result = ['status' => $status];

        if ($status === 'settlement') {
            $result['redirect_url'] = route('donasi.status', [
                'status' => 'sukses',
                'pembayaran' => $pembayaran->id,
                'token' => $pembayaran->payment_token,
            ]);
        } elseif (in_array($status, ['failed', 'expired', 'expire'], true)) {
            $result['redirect_url'] = route('donasi.status', [
                'status' => 'gagal',
                'pembayaran' => $pembayaran->id,
                'token' => $pembayaran->payment_token,
            ]);
        }

        return response()->json($result)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Upload bukti transfer donasi manual oleh donatur.
     * Authorization:
     * - User terautentikasi: diverifikasi berdasarkan ownership donasi (user_id).
     * - Guest: wajib menyertakan payment_token yang valid.
     */
    public function uploadBukti(Request $request, Pembayaran $pembayaran)
    {
        $pembayaran->load('donasi');
        $donasi = $pembayaran->donasi;

        if (!$donasi) {
            abort(404, 'Data donasi tidak ditemukan.');
        }

        // Authorization check
        if (auth()->check()) {
            if ($donasi->user_id !== null && auth()->id() !== $donasi->user_id && !auth()->user()?->isAdmin()) {
                abort(403, 'Anda tidak memiliki akses untuk mengunggah bukti pada pembayaran ini.');
            }
            if ($donasi->user_id === null && !auth()->user()?->isAdmin()) {
                $token = $request->input('token', $request->query('token'));
                if (!$pembayaran->isValidGuestToken($token)) {
                    abort(403, 'Akses tidak diizinkan. Token pembayaran guest tidak valid atau tidak disertakan.');
                }
            }
        } else {
            if ($donasi->user_id !== null) {
                abort(403, 'Silakan login terlebih dahulu untuk mengunggah bukti transfer ini.');
            }
            $token = $request->input('token', $request->query('token'));
            if (!$pembayaran->isValidGuestToken($token)) {
                abort(403, 'Akses tidak diizinkan. Token pembayaran guest tidak valid atau tidak disertakan.');
            }
        }

        if (!$pembayaran->isPending()) {
            return back()->with('error', 'Bukti transfer hanya dapat diunggah untuk pembayaran yang masih pending.');
        }

        $request->validate([
            'bukti_transfer' => [
                'bail',
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $file, \Closure $fail): void {
                    if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid()) {
                        return;
                    }

                    $extension = strtolower($file->getClientOriginalExtension());
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'pdf'];
                    if (!in_array($extension, $allowedExtensions, true)) {
                        $fail('Format file belum didukung. Gunakan JPG, PNG, WEBP, HEIC, HEIF, AVIF, atau PDF.');
                        return;
                    }

                    $realPath = $file->getRealPath();
                    if ($realPath === false || !is_file($realPath) || filesize($realPath) <= 0) {
                        $fail('File bukti transfer kosong atau tidak dapat dibaca. Silakan pilih ulang file.');
                        return;
                    }

                    // Periksa tipe konten sebenarnya, bukan hanya nama ekstensi.
                    // Hindari pemeriksaan trailer byte yang terlalu kaku: beberapa aplikasi
                    // bank/galeri menambahkan metadata setelah data JPEG/PDF yang tetap valid.
                    $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($realPath) ?: '';
                    $valid = false;

                    if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $imageInfo = @getimagesize($realPath);
                        $expected = [
                            'jpg' => ['image/jpeg', IMAGETYPE_JPEG],
                            'jpeg' => ['image/jpeg', IMAGETYPE_JPEG],
                            'png' => ['image/png', IMAGETYPE_PNG],
                            'webp' => ['image/webp', IMAGETYPE_WEBP],
                        ][$extension];

                        // getimagesize() hanya membaca header dan dapat menerima gambar
                        // yang terpotong. Decode penuh agar file rusak/truncated ditolak.
                        $imageBytes = file_get_contents($realPath);
                        $decodedImage = is_string($imageBytes)
                            ? @imagecreatefromstring($imageBytes)
                            : false;
                        $isFullyDecodable = $decodedImage !== false;
                        if ($isFullyDecodable) {
                            imagedestroy($decodedImage);
                        }

                        $valid = $isFullyDecodable
                            && is_array($imageInfo)
                            && ($imageInfo['mime'] ?? null) === $expected[0]
                            && ($imageInfo[2] ?? null) === $expected[1]
                            && in_array($mime, [$expected[0], 'application/octet-stream'], true);
                    } elseif (in_array($extension, ['heic', 'heif', 'avif'], true)) {
                        $data = file_get_contents($realPath);
                        $valid = is_string($data)
                            && self::hasSupportedIsoBmffSignature($data, $extension)
                            && in_array($mime, [
                                'image/heic', 'image/heif', 'image/avif',
                                'application/octet-stream', 'application/mp4',
                            ], true);
                    } elseif ($extension === 'pdf') {
                        $handle = fopen($realPath, 'rb');
                        $header = $handle !== false ? fread($handle, 5) : false;
                        if (is_resource($handle)) {
                            fclose($handle);
                        }
                        $valid = $header === '%PDF-' && in_array($mime, ['application/pdf', 'application/octet-stream'], true);
                    }

                    if (!$valid) {
                        $fail('Format file tidak sesuai atau file tidak dapat dibaca. Gunakan JPG, PNG, WEBP, HEIC, HEIF, AVIF, atau PDF yang valid.');
                    }
                },
            ],
        ], [
            'bukti_transfer.required' => 'Pilih file bukti transfer terlebih dahulu.',
            'bukti_transfer.file'     => 'File bukti transfer tidak berhasil diterima server. Periksa koneksi dan coba unggah kembali.',
            'bukti_transfer.uploaded' => 'Unggahan terputus atau melebihi batas upload server. Silakan coba file yang lebih kecil atau hubungi admin.',
            'bukti_transfer.max'      => 'Ukuran file maksimal 10MB.',
        ]);

        $upload = $request->file('bukti_transfer');
        try {
            $this->manualTransferService->saveBuktiTransfer($pembayaran, $upload);
            // Token hanya diteruskan untuk donasi tamu; donasi akun diverifikasi lewat login.
            $guestToken = $donasi->user_id === null ? $request->input('token', $request->query('token')) : null;

            return redirect()
                ->route('donasi.bayar.konfirmasi', array_filter([
                    'pembayaran' => $pembayaran->id,
                    'token' => $pembayaran->isValidGuestToken($guestToken) ? $guestToken : null,
                ]))
                ->with('success', 'Bukti transfer berhasil diunggah. Tim OrangBaik akan memverifikasi dalam 1x24 jam.');
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Upload bukti transfer gagal', [
                'pembayaran_id' => $pembayaran->id,
                'exception_class' => get_class($e),
            ]);
            return back()->with('error', 'Gagal menyimpan bukti transfer. Silakan coba lagi. Jika masalah berlanjut, hubungi tim OrangBaik.');
        }
    }

    /**
     * Halaman konfirmasi setelah bukti transfer terkirim (hanya baca).
     * Aturan akses sama dengan halaman instruksi.
     */
    public function konfirmasiBukti(Request $request, Pembayaran $pembayaran)
    {
        $pembayaran->load(['donasi.campaign', 'paymentChannel.gateway']);
        $donasi = $pembayaran->donasi;
        abort_unless($donasi, 404);

        $token = $request->query('token');
        $isAdmin = (bool) auth()->user()?->isAdmin();
        $allowed = $isAdmin || ($donasi->user_id !== null
            ? auth()->check() && (int) auth()->id() === (int) $donasi->user_id
            : $pembayaran->isValidGuestToken(is_string($token) ? $token : null));
        abort_unless($allowed, 403);

        $disk = \Illuminate\Support\Facades\Storage::disk('private');
        $proofPath = $pembayaran->bukti_transfer;

        // Hanya berlaku selama transfer manual masih menunggu verifikasi. Selain itu,
        // halaman instruksi yang menampilkan status sebenarnya.
        if (!$pembayaran->isPending() || !$pembayaran->isManualTransfer() || !$proofPath || !$disk->exists($proofPath)) {
            return redirect()->route('donasi.bayar.instruksi', array_filter([
                'pembayaran' => $pembayaran->id,
                'token' => $token,
            ]));
        }

        // Waktu file disimpan = waktu pengiriman bukti (tanpa kolom database baru).
        $uploadedAt = \Illuminate\Support\Carbon::createFromTimestamp($disk->lastModified($proofPath))
            ->timezone('Asia/Jakarta');

        return response()
            ->view('pages.donasi-konfirmasi', compact('pembayaran', 'donasi', 'uploadedAt', 'token'))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Validasi signature kontainer HEIC/HEIF/AVIF tanpa bergantung pada Imagick.
     * File asli tetap disimpan privat agar tidak perlu konversi yang bisa gagal di server.
     */
    private static function hasSupportedIsoBmffSignature(string $data, string $extension): bool
    {
        if (strlen($data) < 16 || substr($data, 4, 4) !== 'ftyp') {
            return false;
        }

        $brands = match ($extension) {
            'heic' => ['heic', 'heix', 'hevc', 'hevx', 'mif1', 'msf1'],
            'heif' => ['mif1', 'msf1', 'heic', 'heix', 'hevc', 'hevx'],
            'avif' => ['avif', 'avis'],
            default => [],
        };

        $majorBrand = substr($data, 8, 4);
        if (in_array($majorBrand, $brands, true)) {
            return true;
        }

        $compatibleBrands = substr($data, 16, min(64, strlen($data) - 16));
        foreach ($brands as $brand) {
            if (str_contains($compatibleBrands, $brand)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Endpoint aman untuk melihat file bukti transfer.
     * Hanya Admin, Pemilik donasi (user_id), atau Guest dengan payment_token valid yang dapat mengakses.
     */
    public function viewBuktiTransfer(Request $request, Pembayaran $pembayaran)
    {
        $pembayaran->load('donasi');
        $donasi = $pembayaran->donasi;

        if (!$donasi || empty($pembayaran->bukti_transfer)) {
            abort(404, 'Bukti transfer tidak ditemukan.');
        }

        // Authorization check
        if (auth()->check()) {
            if ($donasi->user_id !== null && (int) auth()->id() !== (int) $donasi->user_id && !auth()->user()?->isAdmin()) {
                abort(403, 'Anda tidak memiliki akses untuk melihat bukti transfer ini.');
            }
            if ($donasi->user_id === null && !auth()->user()?->isAdmin()) {
                $token = $request->query('token');
                if (!$pembayaran->isValidGuestToken($token)) {
                    abort(403, 'Akses tidak diizinkan. Token pembayaran guest tidak valid.');
                }
            }
        } else {
            if ($donasi->user_id !== null) {
                abort(403, 'Silakan login terlebih dahulu untuk mengakses bukti transfer ini.');
            }
            $token = $request->query('token');
            if (!$pembayaran->isValidGuestToken($token)) {
                abort(403, 'Akses tidak diizinkan. Token pembayaran guest tidak valid.');
            }
        }

        $filePath = $pembayaran->bukti_transfer;
        $disk = 'private';
        if (!\Illuminate\Support\Facades\Storage::disk('private')->exists($filePath)) {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($filePath)) {
                $disk = 'public';
            } else {
                abort(404, 'File bukti transfer fisik tidak ditemukan di disk penyimpanan.');
            }
        }

        $fullPath = \Illuminate\Support\Facades\Storage::disk($disk)->path($filePath);
        $mimeType = \Illuminate\Support\Facades\Storage::disk($disk)->mimeType($filePath) ?: 'image/jpeg';

        $response = response()->file($fullPath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="bukti-transfer-' . $pembayaran->order_id . '.' . pathinfo($fullPath, PATHINFO_EXTENSION) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Pragma' => 'no-cache',
        ]);

        // BinaryFileResponse may default to public caching; explicitly force
        // private cache semantics for financial evidence.
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0, must-revalidate');

        return $response;
    }

    /**
     * Resume / Lanjutkan pembayaran pending yang sudah ada (Authenticated User).
     * TIDAK membuat donasi baru dan TIDAK membuat pembayaran baru.
     */
    public function resume(Request $request, Pembayaran $pembayaran)
    {
        $pembayaran->load(['donasi.campaign', 'paymentChannel.gateway']);
        $donasi = $pembayaran->donasi;

        if (!$donasi) {
            abort(404, 'Data donasi tidak ditemukan.');
        }

        // Verifikasi kepemilikan donasi
        if ($donasi->user_id !== auth()->id() && !auth()->user()?->isAdmin()) {
            abort(403, 'Anda tidak memiliki akses ke transaksi donasi ini.');
        }

        // Jika sudah settlement, infokan bahwa transaksi telah selesai
        if ($pembayaran->isSettled()) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'status'  => 'settlement',
                    'message' => 'Pembayaran donasi ini sudah berhasil diverifikasi.',
                ], 422);
            }
            return redirect()->route('riwayat.donasi')
                ->with('info', 'Pembayaran donasi #' . $pembayaran->order_id . ' sudah berhasil.');
        }

        // Jika tidak resumable (failed / expired)
        if (!$pembayaran->isResumable()) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'status'  => $pembayaran->transaction_status,
                    'message' => 'Status pembayaran ini adalah ' . $pembayaran->status_label . ' dan tidak dapat dilanjutkan.',
                ], 422);
            }
            return redirect()->route('riwayat.donasi')
                ->with('warning', 'Pembayaran donasi #' . $pembayaran->order_id . ' sudah ' . $pembayaran->status_label . '.');
        }

        $gatewayCode = $pembayaran->resolvedGateway()?->code;

        // Untuk Midtrans: kembalikan snap_token yang sudah ada
        if ($gatewayCode === 'midtrans' && !empty($pembayaran->snap_token)) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success'    => true,
                    'type'       => 'midtrans',
                    'snap_token' => $pembayaran->snap_token,
                    'order_id'   => $pembayaran->order_id,
                    'donasi_id'  => $donasi->id,
                ]);
            }

            return redirect()->route('donasi.bayar.instruksi', $pembayaran->id);
        }

        // Untuk Flip / Manual Transfer / Custom Gateway: arahkan ke halaman instruksi pembayaran yang ada
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'      => true,
                'type'         => 'redirect',
                'redirect_url' => route('donasi.bayar.instruksi', $pembayaran->id),
                'order_id'     => $pembayaran->order_id,
                'donasi_id'    => $donasi->id,
            ]);
        }

        return redirect()->route('donasi.bayar.instruksi', $pembayaran->id);
    }

    /**
     * Halaman status pembayaran (sukses, pending, gagal).
     */
    public function status(Request $request, $status)
    {
        $statusLabels = [
            'sukses' => ['title' => 'Pembayaran Berhasil', 'icon' => 'bi-check-circle-fill', 'color' => 'text-green'],
            'pending' => ['title' => 'Pembayaran Menunggu', 'icon' => 'bi-hourglass-split', 'color' => 'text-orange'],
            'gagal' => ['title' => 'Pembayaran Gagal', 'icon' => 'bi-x-circle-fill', 'color' => 'text-red'],
        ];

        $pembayaran = null;
        $kwitansiUrl = null;

        if ($request->filled('pembayaran') && $request->filled('token')) {
            $pembayaran = Pembayaran::with('donasi')
                ->whereKey($request->integer('pembayaran'))
                ->where('payment_token', $request->query('token'))
                ->first();

            if (
                !$pembayaran ||
                !$pembayaran->donasi ||
                ($pembayaran->donasi->user_id !== null &&
                    (int) $pembayaran->donasi->user_id !== (int) auth()->id())
            ) {
                abort(404);
            }

            // URL tidak menentukan hasil transaksi; gunakan status database.
            $status = match ($pembayaran->transaction_status) {
                'settlement' => 'sukses',
                'failed', 'expired', 'expire' => 'gagal',
                default => 'pending',
            };

            if ($status === 'sukses') {
                $kwitansiUrl = URL::temporarySignedRoute(
                    'kwitansi.signed',
                    now()->addDays(30),
                    ['donasi' => $pembayaran->donasi_id]
                );
            }
        } elseif ($status === 'sukses') {
            // Callback browser tanpa transaksi tervalidasi tidak boleh menampilkan sukses.
            $status = 'pending';
        }

        $info = $statusLabels[$status] ?? $statusLabels['pending'];

        return response()
            ->view('pages.donasi-status', compact('status', 'info', 'pembayaran', 'kwitansiUrl'))
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Generate Order ID unik untuk donasi.
     * Format: OB-YYYYMMDD-DONASI_ID-RANDOM
     */
    protected function generateOrderId(Donasi $donasi): string
    {
        $prefix = config('payment.order_id_prefix', 'OB');
        $date   = now()->format('Ymd');
        $rand   = strtoupper(substr(md5(uniqid()), 0, 4));

        return sprintf('%s-%s-%d-%s', $prefix, $date, $donasi->id, $rand);
    }
}
