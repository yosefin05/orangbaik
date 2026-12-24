<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Instruksi Pembayaran - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/donasi-instruksi.css') }}?v={{ filemtime(public_path('css/donasi-instruksi.css')) }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="pay-body">

    @include('components.mobile-splash')

    @php
        $flipPaymentUrl =
            $pembayaran->gateway_response['payment_url']
            ?? $pembayaran->gateway_response['link_url']
            ?? null;
        $hasSnapPay = !empty($pembayaran->snap_token) && $pembayaran->transaction_status === 'pending';
        $isSettlement = $pembayaran->transaction_status === 'settlement';
        $isFailed = in_array($pembayaran->transaction_status, ['failed', 'expired', 'expire'], true);
        $paymentExpiresAt = $pembayaran->payment_expires_at;
        $qrCodeData = data_get($pembayaran->gateway_response ?? [], 'qr_code_data');
        $qrCodeData = is_string($qrCodeData) ? $qrCodeData : null;
        $qrCodeSrc = $qrCodeData
            ? (str_starts_with($qrCodeData, 'data:') || filter_var($qrCodeData, FILTER_VALIDATE_URL)
                ? $qrCodeData
                : 'data:image/png;base64,' . $qrCodeData)
            : null;

        // presentasi saja: kelompokkan status ke 3 varian tampilan
        $statusKey = match ($pembayaran->transaction_status) {
            'settlement' => 'settlement',
            'pending'    => 'pending',
            default      => 'failed',
        };
        $statusLabel = match ($statusKey) {
            'settlement' => 'Berhasil',
            'pending'    => 'Menunggu Pembayaran',
            default      => 'Gagal / Kedaluwarsa',
        };
        $statusNote = match ($statusKey) {
            'settlement' => 'Terima kasih, donasimu sudah kami terima.',
            'pending'    => 'Selesaikan pembayaran agar donasimu terverifikasi.',
            default      => 'Pembayaran tidak dapat dilanjutkan. Silakan buat donasi baru.',
        };
        $statusIcon = match ($statusKey) {
            'settlement' => 'bi-check-circle-fill',
            'pending'    => 'bi-clock-fill',
            default      => 'bi-x-circle-fill',
        };
        $methodIcon = match ($pembayaran->payment_type) {
            'va'       => 'bi-bank2',
            'transfer' => 'bi-bank',
            default    => 'bi-wallet2',
        };

        $nominalFormatted = number_format($donasi->nominal, 0, ',', '.');
        $nominalRaw = number_format($donasi->nominal, 0, '', '');
        $nomorRekening = $pembayaran->paymentChannel->account_number ?? $pembayaran->gateway_response['account_number'] ?? null;
        $namaMetode = $pembayaran->paymentChannel->name ?? $pembayaran->payment_type;
    @endphp

    {{-- TOPBAR (sama dengan halaman donasi-bayar) --}}
    <header class="payment-topbar" id="payment-topbar">
        <div class="payment-topbar-inner">
            <button class="payment-topbar-back" type="button" onclick="history.back()" aria-label="Kembali">
                <i class="bi bi-chevron-left"></i>
            </button>
            <div class="payment-topbar-text">
                <h1 class="payment-topbar-title">Instruksi Pembayaran</h1>
            </div>
        </div>
    </header>

    <main class="pay-page">
        <div class="pay-container">

            @error('bukti_transfer')
                <div class="alert alert--danger">
                    <span>{{ $message }}</span>
                </div>
            @enderror
            @if (session('success') || session('error'))
                <div class="pay-alerts">
                    @if (session('success'))
                        <div class="alert alert--success">
                            <i class="bi bi-check-circle-fill"></i>
                            <span>{{ session('success') }}</span>
                        </div>
                    @endif
                    @if (session('error'))
                        <div class="alert alert--danger">
                            <i class="bi bi-x-circle-fill"></i>
                            <span>{{ session('error') }}</span>
                        </div>
                    @endif
                </div>
            @endif

            <div class="pay-layout">

                {{-- ============ RINGKASAN STATUS + NOMINAL ============ --}}
                <section class="pay-hero pay-hero--{{ $statusKey }}">

                    <div class="hero-top">
                        <span class="hero-pill"><i class="bi {{ $statusIcon }}"></i> {{ $statusLabel }}</span>
                        <span class="hero-order">{{ $pembayaran->order_id }}</span>
                    </div>

                    <ol class="pay-progress" aria-label="Tahapan donasi">
                        <li class="is-done"><span><i class="bi bi-check-lg" aria-hidden="true"></i></span>Donasi dibuat</li>
                        <li class="{{ $statusKey === 'settlement' ? 'is-done' : ($statusKey === 'pending' ? 'is-now' : 'is-bad') }}"><span>2</span>Pembayaran</li>
                        <li class="{{ $statusKey === 'settlement' ? 'is-done' : '' }}"><span>3</span>Terverifikasi</li>
                    </ol>

                    <p class="hero-hint" id="payment-live-note" aria-live="polite">{{ $statusNote }}</p>
                    @if ($paymentExpiresAt && $statusKey === 'pending')
                        <p class="payment-deadline"><i class="bi bi-hourglass-split"></i> Bayar sebelum {{ $paymentExpiresAt->translatedFormat('d M Y, H:i') }}</p>
                    @endif

                    <span class="hero-label">Total yang perlu dibayar</span>
                    <div class="hero-amount-row">
                        <span class="hero-amount" id="nominal-transfer">Rp {{ $nominalFormatted }}</span>
                        <button class="copy-chip" type="button" id="copy-nominal-btn" data-copy="{{ $nominalRaw }}" aria-label="Salin nominal">
                            <i class="bi bi-clipboard"></i> <span>Salin</span>
                        </button>
                    </div>

                    {{-- CTA desktop (mobile/tablet pakai bar bawah) --}}
                    @if ($hasSnapPay)
                        <button type="button" id="pay-snap-btn" class="cta-main">
                            <i class="bi bi-lightning-charge-fill"></i>
                            <span>Donasi Sekarang</span>
                        </button>
                    @elseif ($flipPaymentUrl && !$isFailed && !$isSettlement)
                        <a href="{{ $flipPaymentUrl }}" target="_blank" rel="noopener noreferrer" class="cta-main">
                            <i class="bi bi-box-arrow-up-right"></i>
                            <span>Lanjutkan ke Halaman Pembayaran</span>
                        </a>
                    @elseif ($isSettlement)
                        <a href="{{ route('donasi.status', ['status' => 'sukses', 'pembayaran' => $pembayaran->id, 'token' => request()->query('token')]) }}" class="cta-main">
                            <i class="bi bi-receipt"></i>
                            <span>Lihat Kwitansi</span>
                        </a>
                    @elseif ($isFailed && !empty($donasi->campaign?->slug))
                        <a href="{{ route('campaign.show', $donasi->campaign->slug) }}" class="cta-main">
                            <i class="bi bi-arrow-repeat"></i>
                            <span>Donasi Lagi</span>
                        </a>
                    @endif
                </section>

                {{-- ============ KONTEN ============ --}}
                <div class="pay-content">

                    {{-- METODE + REKENING --}}
                    <section class="pay-block pay-destination">
                        <h2 class="block-title"><i class="bi bi-send"></i> Tujuan Pembayaran</h2>
                        <div class="method-line">
                            <span class="method-icon"><i class="bi {{ $methodIcon }}"></i></span>
                            <div class="method-text">
                                <span class="method-label">Metode pembayaran</span>
                                <strong class="method-name">{{ $namaMetode }}</strong>
                            </div>
                        </div>

                        @if ($nomorRekening)
                            <div class="account">
                                <span class="account-label">
                                    {{ $pembayaran->payment_type === 'va' ? 'Nomor Virtual Account' : 'Nomor Rekening' }}
                                </span>
                                <div class="account-row">
                                    <span id="rekening-val" class="account-number">{{ $nomorRekening }}</span>
                                    <button class="copy-chip" type="button" id="copy-rekening-btn" onclick="copyRekening()">
                                        <i class="bi bi-clipboard"></i> <span>Salin</span>
                                    </button>
                                </div>
                                <span class="account-name">a.n. {{ $pembayaran->paymentChannel->account_name ?? 'OrangBaik' }}</span>
                            </div>
                        @else
                            {{-- elemen ini tetap ada agar JS copyRekening tidak error --}}
                            <span id="rekening-val" hidden>-</span>
                        @endif

                        @if ($qrCodeSrc)
                            <div class="qr-payment">
                                <span class="account-label">QR pembayaran</span>
                                <img src="{{ $qrCodeSrc }}" alt="QR pembayaran" class="qr-image">
                                <span class="upload-hint">Pindai QR dengan aplikasi pembayaranmu.</span>
                            </div>
                        @endif
                    </section>

                    {{-- CARA BAYAR --}}
                    <details class="pay-block steps-block" open>
                        <summary>
                            <h2 class="block-title"><i class="bi bi-list-check"></i> Cara Pembayaran</h2>
                            <i class="bi bi-chevron-down toggle-chevron"></i>
                        </summary>
                        <ol class="steps">
                            @if ($pembayaran->payment_type === 'va')
                                <li>Buka aplikasi m-banking, internet banking, atau ATM.</li>
                                <li>Pilih <strong>Transfer</strong> &gt; <strong>Virtual Account</strong>.</li>
                                <li>Masukkan nomor Virtual Account di atas, lalu periksa nominalnya.</li>
                                <li>Konfirmasi pembayaran. Status donasi terverifikasi otomatis.</li>
                            @elseif (!empty($pembayaran->snap_token))
                                <li>Klik tombol <strong>Donasi Sekarang</strong>.</li>
                                <li>Pilih metode pembayaran (GoPay, ShopeePay, QRIS, Virtual Account, dll).</li>
                                <li>Selesaikan pembayaran sesuai instruksi di layar. Status donasi terverifikasi otomatis.</li>
                            @elseif ($nomorRekening)
                                <li>Transfer sejumlah <strong>Rp {{ $nominalFormatted }}</strong> ke rekening di atas.</li>
                                <li>Simpan bukti transfer (struk atau screenshot).</li>
                                <li>Unggah bukti transfer pada formulir di bawah.</li>
                                <li>Tim OrangBaik memverifikasi dalam 1x24 jam.</li>
                            @elseif ($qrCodeSrc)
                                <li>Buka aplikasi pembayaran yang mendukung QRIS.</li>
                                <li>Pindai QR di atas dan periksa nominal donasi.</li>
                                <li>Selesaikan pembayaran, lalu tunggu konfirmasi otomatis.</li>
                            @else
                                @if ($flipPaymentUrl)
                                    <li>Buka halaman pembayaran melalui tombol di atas.</li>
                                    <li>Pilih metode pembayaran yang tersedia.</li>
                                    <li>Selesaikan pembayaran sesuai instruksi pada halaman tersebut.</li>
                                @else
                                    <li>Lanjutkan pembayaran dengan metode <strong>{{ $namaMetode }}</strong> sesuai instruksi penyedia.</li>
                                    <li>Pastikan nominal yang dibayar sama persis dengan total di atas.</li>
                                    <li>Status di halaman ini diperbarui setelah pembayaran terkonfirmasi.</li>
                                @endif
                            @endif
                        </ol>
                    </details>

                    {{-- UPLOAD BUKTI TRANSFER (KHUSUS TRANSFER MANUAL) --}}
                    @if ($pembayaran->payment_type === 'transfer' || $pembayaran->isManualTransfer())
                        <section class="pay-block">
                            <h2 class="block-title"><i class="bi bi-cloud-arrow-up-fill"></i> Upload Bukti Transfer</h2>

                            @if ($pembayaran->bukti_transfer)
                                <div class="upload-existing">
                                    <span class="upload-existing-label">
                                        <i class="bi bi-check-circle-fill"></i> Bukti transfer sudah diunggah
                                    </span>
                                    @php
                                        $proofUrl = route('donasi.bayar.bukti_transfer', ['pembayaran' => $pembayaran->id, 'token' => request()->query('token')]);
                                        $proofExtension = strtolower(pathinfo($pembayaran->bukti_transfer, PATHINFO_EXTENSION));
                                    @endphp
                                    @if (in_array($proofExtension, ['jpg', 'jpeg', 'png', 'webp'], true))
                                        <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ $proofUrl }}" alt="Bukti Transfer" class="upload-preview">
                                        </a>
                                    @else
                                        <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer">
                                            <i class="bi bi-file-earmark-pdf"></i> Lihat atau unduh bukti transfer
                                        </a>
                                    @endif
                                    @if ($pembayaran->transaction_status === 'pending')
                                        <p class="upload-hint">Ingin mengganti? Pilih file baru di bawah.</p>
                                    @endif
                                </div>
                            @endif

                            @if ($pembayaran->transaction_status === 'pending')
                                <form action="{{ route('donasi.bayar.upload_bukti', ['pembayaran' => $pembayaran->id, 'token' => request()->query('token')]) }}" method="POST"
                                    enctype="multipart/form-data">
                                    @csrf
                                    <input type="hidden" name="token" value="{{ request()->query('token') }}">
                                    <label class="file-drop" for="bukti-input">
                                        <i class="bi bi-image"></i>
                                        <span class="file-drop-text">Pilih file bukti transfer</span>
                                        <small class="upload-hint">JPG, PNG, WEBP, HEIC, HEIF, AVIF, PDF &middot; maks. 10MB</small>
                                        <input id="bukti-input" type="file" name="bukti_transfer" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,image/avif,application/pdf,.jpg,.jpeg,.png,.webp,.heic,.heif,.avif,.pdf" required>
                                    </label>
                                    <p class="alert alert--danger alert--flush" id="bukti-error" role="alert" hidden></p>
                                    <button type="submit" class="btn-upload">
                                        <i class="bi bi-send-fill"></i>
                                        {{ $pembayaran->bukti_transfer ? 'Upload Ulang Bukti Transfer' : 'Kirim Bukti Transfer' }}
                                    </button>
                                    <p class="upload-hint">Tidak bisa upload?
                                        <a href="https://wa.me/628998031318?text={{ rawurlencode('Halo tim OrangBaik, saya tidak bisa upload bukti transfer. Nomor donasi: ' . $pembayaran->order_id . '. Bukti transfernya saya lampirkan di chat ini.') }}" target="_blank" rel="noopener noreferrer">Kirim lewat WhatsApp admin</a>
                                    </p>
                                </form>
                            @elseif ($pembayaran->transaction_status === 'settlement')
                                <div class="alert alert--success alert--flush">
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Pembayaran sudah diverifikasi. Terima kasih atas donasimu!</span>
                                </div>
                            @endif
                        </section>
                    @endif

                </div>

                <section class="pay-summary">
                    <span class="summary-eyebrow"><i class="bi bi-heart"></i> Ringkasan donasi</span>
                    @if ($donasi->campaign?->thumbnail)
                        <img class="summary-image" src="{{ asset('storage/' . $donasi->campaign->thumbnail) }}" alt="">
                    @endif
                    <strong>{{ $donasi->campaign->judul ?? 'Campaign' }}</strong>
                    <dl class="summary-rows">
                        <div><dt>Nomor donasi</dt><dd>{{ $pembayaran->order_id }}</dd></div>
                        <div><dt>Metode</dt><dd>{{ $namaMetode }}</dd></div>
                        <div><dt>Total</dt><dd class="summary-total">Rp {{ $nominalFormatted }}</dd></div>
                    </dl>
                    <p>Terima kasih sudah ikut menyisihkan kebaikan untuk campaign ini.</p>
                </section>

                <nav class="payment-next-actions" aria-label="Navigasi setelah pembayaran">
                    <a href="{{ route('home') }}" class="btn-outline">
                        <i class="bi bi-house-door" aria-hidden="true"></i> Kembali ke Beranda
                    </a>
                    <a href="{{ route('donasi') }}" class="btn-outline">
                        <i class="bi bi-heart" aria-hidden="true"></i> Lihat Donasi Lainnya
                    </a>
                </nav>
            </div>

            {{-- spacer biar konten terakhir ga ketutup sticky bar mobile --}}
            @if ($hasSnapPay || ($flipPaymentUrl && !$isSettlement && !$isFailed) || $isSettlement || ($isFailed && !empty($donasi->campaign?->slug)))
                <div class="sticky-cta-spacer"></div>
            @endif

        </div>
    </main>

    {{-- STICKY CTA (khusus mobile & tablet) --}}
    @if ($hasSnapPay)
        <div class="sticky-cta">
            <div class="sticky-cta-inner">
                <div class="sticky-cta-amount">
                    <small>Total</small>
                    <strong>Rp {{ $nominalFormatted }}</strong>
                </div>
                <button type="button" id="pay-snap-btn-mobile" class="cta-main cta-main--sticky">
                    <i class="bi bi-lightning-charge-fill"></i> Donasi Sekarang
                </button>
            </div>
        </div>
    @elseif ($flipPaymentUrl && !$isSettlement && !$isFailed)
        <div class="sticky-cta">
            <div class="sticky-cta-inner">
                <div class="sticky-cta-amount">
                    <small>Total</small>
                    <strong>Rp {{ $nominalFormatted }}</strong>
                </div>
                <a href="{{ $flipPaymentUrl }}" target="_blank" rel="noopener noreferrer" class="cta-main cta-main--sticky">
                    <i class="bi bi-box-arrow-up-right"></i> Lanjutkan Bayar
                </a>
            </div>
        </div>
    @elseif ($isSettlement)
        <div class="sticky-cta">
            <div class="sticky-cta-inner">
                <div class="sticky-cta-amount">
                    <small>Total</small>
                    <strong>Rp {{ $nominalFormatted }}</strong>
                </div>
                <a href="{{ route('donasi.status', ['status' => 'sukses', 'pembayaran' => $pembayaran->id, 'token' => request()->query('token')]) }}" class="cta-main cta-main--sticky">
                    <i class="bi bi-receipt"></i> Lihat Kwitansi
                </a>
            </div>
        </div>
    @elseif ($isFailed && !empty($donasi->campaign?->slug))
        <div class="sticky-cta">
            <div class="sticky-cta-inner">
                <div class="sticky-cta-amount">
                    <small>Campaign</small>
                    <strong>Donasi kembali</strong>
                </div>
                <a href="{{ route('campaign.show', $donasi->campaign->slug) }}" class="cta-main cta-main--sticky">
                    <i class="bi bi-arrow-repeat"></i> Donasi Lagi
                </a>
            </div>
        </div>
    @endif

    @if ($hasSnapPay)
        @php
            $midtransGateway = $pembayaran->resolvedGateway();
            $isMidtransProd = (bool) ($midtransGateway?->getConfigValue('is_production', false))
                && app()->environment('production');
            $midtransClientKey = $midtransGateway?->getCredentialForMode('client_key', $midtransGateway->activeCredentialMode()) ?? '';
        @endphp
        @if (!empty($midtransClientKey))
            <script src="{{ $isMidtransProd ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js' }}"
                data-client-key="{{ $midtransClientKey }}"></script>
            <script>
                function payWithSnap() {
                    if (typeof snap === 'undefined') {
                        const note = document.getElementById('payment-live-note');
                        if (note) note.textContent = 'Layanan pembayaran belum termuat. Muat ulang halaman atau coba beberapa saat lagi.';
                        return;
                    }
                    snap.pay('{{ $pembayaran->snap_token }}', {
                        onSuccess: function() {
                            const note = document.getElementById('payment-live-note');
                            if (note) note.textContent = 'Pembayaran diterima penyedia. Kami sedang menunggu konfirmasi resmi agar status dan e-kwitansi akurat.';
                        },
                        onPending: function() {
                            const note = document.getElementById('payment-live-note');
                            if (note) note.textContent = 'Pembayaran masih diproses. Status akan diperbarui setelah ada konfirmasi.';
                        },
                        onError: function() {
                            const note = document.getElementById('payment-live-note');
                            if (note) note.textContent = 'Pembayaran belum terkonfirmasi. Silakan periksa instruksi atau coba kembali.';
                        },
                        onClose: function() {}
                    });
                }
                document.getElementById('pay-snap-btn')?.addEventListener('click', payWithSnap);
                document.getElementById('pay-snap-btn-mobile')?.addEventListener('click', payWithSnap);
            </script>
        @endif
    @endif

    @if ($pembayaran->transaction_status === 'pending')
    <script>
        (function () {
            @php
                $paymentStatusUrl = route('donasi.payment.status', [
                    'pembayaran' => $pembayaran->id,
                    'token' => $pembayaran->payment_token,
                ]);
            @endphp
            const statusUrl = @json($paymentStatusUrl);
            const note = document.getElementById('payment-live-note');
            const maxChecks = 240;
            let checks = 0;
            let checking = false;
            let timer = null;

            const checkPayment = async () => {
                if (checking) return;
                if (checks >= maxChecks) {
                    window.clearInterval(timer);
                    if (note) note.textContent = 'Konfirmasi belum diterima. Muat ulang halaman ini untuk memeriksa kembali status pembayaran.';
                    return;
                }

                checking = true;
                checks += 1;
                try {
                    const response = await fetch(statusUrl, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                        cache: 'no-store'
                    });
                    if (!response.ok) {
                        const error = await response.json().catch(() => null);
                        if (note) {
                            note.textContent = error?.message
                                || 'Koneksi sedang mengalami gangguan. Kami akan mencoba kembali.';
                        }
                        return;
                    }

                    const data = await response.json();
                    if (data.redirect_url) {
                        window.clearInterval(timer);
                        window.location.replace(data.redirect_url);
                        return;
                    }
                } catch (error) {
                    if (note) {
                        note.textContent = 'Koneksi sedang mengalami gangguan. Kami akan mencoba kembali.';
                    }
                } finally {
                    checking = false;
                }
            };

            checkPayment();
            timer = window.setInterval(checkPayment, 3000);
        })();
    </script>
    @endif


    <script>
        function copyToClipboard(text, btn) {
            const label = btn?.querySelector('span');
            const finish = () => {
                if (!btn || !label) return;
                const original = label.textContent;
                btn.classList.add('is-copied');
                label.textContent = 'Disalin!';
                setTimeout(() => {
                    btn.classList.remove('is-copied');
                    label.textContent = original;
                }, 1800);
            };

            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(finish);
            } else {
                const temp = document.createElement('textarea');
                temp.value = text;
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                document.body.removeChild(temp);
                finish();
            }
        }

        function copyRekening() {
            const rek = document.getElementById('rekening-val').textContent.trim();
            copyToClipboard(rek, document.getElementById('copy-rekening-btn'));
        }

        document.getElementById('copy-nominal-btn')?.addEventListener('click', function() {
            copyToClipboard(this.dataset.copy, this);
        });

        // Bayangan topbar saat halaman di-scroll
        (function () {
            const bar = document.getElementById('payment-topbar');
            if (!bar) return;
            const onScroll = () => bar.classList.toggle('is-scrolled', window.scrollY > 4);
            onScroll();
            window.addEventListener('scroll', onScroll, { passive: true });
        })();

        // Baca file ke memori saat dipilih, supaya file yang tidak bisa dibaca (mis. dari
        // penyimpanan cloud di Android) ketahuan di sini, bukan saat form sedang dikirim.
        (function () {
            const input = document.getElementById('bukti-input');
            if (!input) return;
            const textEl = input.closest('.file-drop').querySelector('.file-drop-text');
            const errorEl = document.getElementById('bukti-error');
            const button = input.form.querySelector('.btn-upload');
            const emptyText = textEl.textContent;
            let selection = 0;

            const reject = (message) => {
                input.value = '';
                textEl.textContent = emptyText;
                errorEl.textContent = message;
                errorEl.hidden = false;
            };

            // Sebagian HP "berhasil" membaca file tetapi isinya 0 byte, jadi panjang data
            // ikut diperiksa dan dicoba sekali lagi lewat FileReader.
            const readWithReader = (file) => new Promise((resolve, rejectRead) => {
                const reader = new FileReader();
                reader.onload = () => resolve(reader.result);
                reader.onerror = () => rejectRead(reader.error);
                reader.readAsArrayBuffer(file);
            });

            const readFile = async (file) => {
                if (file.arrayBuffer) {
                    try {
                        const data = await file.arrayBuffer();
                        if (data.byteLength > 0) return data;
                    } catch (error) {
                        // Lanjut ke FileReader.
                    }
                }
                const data = await readWithReader(file);
                if (!data.byteLength) throw new Error('empty-file');
                return data;
            };

            input.addEventListener('change', async () => {
                const current = ++selection;
                const file = input.files?.[0];
                errorEl.hidden = true;
                button.disabled = false;
                textEl.textContent = file ? file.name : emptyText;
                if (!file) return;
                if (file.size > 10 * 1024 * 1024) return reject('Ukuran file maksimal 10MB.');

                button.disabled = true;
                try {
                    const data = await readFile(file);
                    if (current !== selection) return;
                    try {
                        const transfer = new DataTransfer();
                        transfer.items.add(new File([data], file.name, { type: file.type, lastModified: file.lastModified }));
                        input.files = transfer.files;
                    } catch (unsupported) {
                        // Browser lama: kirim file asli.
                    }
                } catch (error) {
                    if (current !== selection) return;
                    reject('File kosong atau tidak dapat dibaca. Screenshot ulang bukti transfernya, lalu pilih dari Galeri. Kalau masih gagal, kirim lewat WhatsApp admin di bawah.');
                }
                button.disabled = false;
            });
        })();
    </script>

</body>

</html>
