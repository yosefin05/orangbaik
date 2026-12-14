<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>E-Kwitansi Donasi - orangbaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/kwitansi.css') }}?v={{ filemtime(public_path('css/kwitansi.css')) }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body>

    @include('components.mobile-splash')

    @php
        // ---------- STATUS (logika sama seperti sebelumnya) ----------
        $statusKey = 'menunggu';
        if ($donasi->pembayaran) {
            $trx = $donasi->pembayaran->transaction_status;
            if (in_array($trx, ['settlement', 'capture'])) {
                $statusKey = 'selesai';
            } elseif ($trx == 'pending') {
                $statusKey = 'menunggu';
            } elseif (in_array($trx, ['deny', 'cancel', 'expire', 'failure'])) {
                $statusKey = 'gagal';
            }
        }
        $statusLabel = match ($statusKey) {
            'selesai' => 'Donasi Berhasil',
            'gagal'   => 'Pembayaran Gagal',
            default   => 'Menunggu Pembayaran',
        };
        $statusIcon = match ($statusKey) {
            'selesai' => 'bi-check-lg',
            'gagal'   => 'bi-x-lg',
            default   => 'bi-clock',
        };

        // ---------- DONATUR ----------
        $isAnon = $donasi->is_anonim || $donasi->is_anonymous;
        $namaDonatur = $isAnon ? 'Hamba Allah' : ($donasi->nama_donatur ?: ($donasi->user->name ?? 'Donatur'));
        $namaSapaan = $isAnon ? 'Sahabat Baik' : \Illuminate\Support\Str::words($namaDonatur, 2, '');
        $emailDonatur = $isAnon ? '-' : ($donasi->email ?: ($donasi->user->email ?? '-'));

        // ---------- PEMBAYARAN ----------
        $metode = $donasi->pembayaran?->paymentChannel?->name
            ?? ucfirst(str_replace('_', ' ', $donasi->pembayaran->payment_type ?? '-'));

        $tanggalBayar = null;
        if ($donasi->pembayaran?->paid_at) {
            $tanggalBayar = \Carbon\Carbon::parse($donasi->pembayaran->paid_at);
        } elseif ($donasi->pembayaran && $donasi->pembayaran->transaction_time) {
            $tanggalBayar = \Carbon\Carbon::parse($donasi->pembayaran->transaction_time);
        }

        // Tanggal Donasi memakai tanggal bayar; kalau belum ada, pakai tanggal dibuat
        $tanggalDonasi = $tanggalBayar ?? $donasi->created_at;

        $backUrl = url()->previous() && !str_contains(url()->previous(), 'kwitansi')
            ? url()->previous()
            : route('riwayat.donasi');
    @endphp

    {{-- TOPBAR (tidak ikut print) --}}
    <header class="kw-topbar no-print" id="kw-topbar">
        <div class="kw-topbar-inner">
            <a class="kw-back" href="{{ $backUrl }}" aria-label="Kembali">
                <i class="bi bi-arrow-left"></i>
            </a>
            <h1 class="kw-topbar-title">Bukti Donasi</h1>
        </div>
    </header>

    <main class="kw-page is-{{ $statusKey }}">

        {{-- ============ KWITANSI ============ --}}
        <article class="kw-doc" id="kwitansiDoc">

            <div class="kw-head">
                <div class="kw-brand">
                    <img src="{{ asset('assets/logo-biru.png') }}" alt="orangbaik.id" width="300" height="300">
                </div>
                <span class="kw-doc-label">E-Kwitansi</span>
            </div>

            {{-- RINGKASAN --}}
            <section class="kw-summary">
                <div class="kw-ref">
                    <span class="kw-ref-number">
                        <i class="bi bi-receipt" aria-hidden="true"></i>
                        <span class="kw-sr-only">Nomor Donasi</span>
                        {{ $donasi->pembayaran->order_id ?? '-' }}
                    </span>
                    <span class="kw-status"><i class="bi {{ $statusIcon }}" aria-hidden="true"></i> {{ $statusLabel }}</span>
                </div>
                <div class="kw-amount">Rp{{ number_format($donasi->nominal, 0, ',', '.') }}</div>
                <p class="kw-amount-note">Tanpa biaya layanan</p>

                <dl class="kw-meta">
                    <div>
                        <dt>Tanggal Donasi</dt>
                        <dd>{{ $tanggalDonasi->translatedFormat('d F Y, H:i') }} WIB</dd>
                    </div>
                    <div>
                        <dt>Metode Pembayaran</dt>
                        <dd>{{ $metode }}</dd>
                    </div>
                </dl>
            </section>

            {{-- DONATUR --}}
            <section class="kw-card">
                <h2 class="kw-card-title">Data Donatur</h2>
                <div class="kw-donor">
                    <span class="kw-avatar" aria-hidden="true"><i class="bi bi-person-fill"></i></span>
                    <dl class="kw-donor-info">
                        <div>
                            <dt class="kw-sr-only">Nama</dt>
                            <dd class="kw-donor-name">{{ $isAnon ? 'Hamba Allah (Anonim)' : $namaDonatur }}</dd>
                        </div>
                        <div>
                            <dt class="kw-sr-only">Email</dt>
                            <dd class="kw-donor-email">
                                <i class="bi bi-envelope" aria-hidden="true"></i>
                                <span>{{ $emailDonatur }}</span>
                            </dd>
                        </div>
                    </dl>
                </div>
            </section>

            {{-- CAMPAIGN --}}
            <section class="kw-card">
                <h2 class="kw-card-title">Rincian Donasi</h2>
                <div class="kw-campaign">
                    @if($donasi->campaign && $donasi->campaign->thumbnail)
                        <img src="{{ asset('storage/' . $donasi->campaign->thumbnail) }}"
                            alt="{{ $donasi->campaign->judul }}">
                    @else
                        <span class="kw-campaign-icon"><i class="bi bi-heart-fill"></i></span>
                    @endif
                    <div class="kw-campaign-text">
                        <span class="kw-eyebrow">Donasi untuk</span>
                        <h3>{{ $donasi->campaign->judul ?? 'Campaign tidak ditemukan' }}</h3>
                        @if($donasi->campaign && $donasi->campaign->penggalangDana)
                            <p>Oleh {{ $donasi->campaign->penggalangDana->nama_penggalang }}</p>
                        @endif
                        @if($donasi->package)
                            <p>Package: {{ $donasi->package->judul }} × {{ $donasi->package_quantity ?: 1 }}</p>
                        @endif
                        @if($donasi->pekurban->isNotEmpty())
                            <p>Nama pekurban: {{ $donasi->pekurban->pluck('nama_pekurban')->implode(', ') }}</p>
                        @endif
                    </div>
                </div>
            </section>

            {{-- ============ FOOTER ============ --}}
            <footer class="kw-footer">
                @if($statusKey === 'selesai')
                    <div class="kw-verified"><i class="bi bi-patch-check-fill"></i> Terverifikasi</div>
                    <p>Bukti donasi resmi dari <strong>orangbaik.id</strong></p>
                @else
                    <p>Dokumen status donasi dari <strong>orangbaik.id</strong></p>
                @endif
                <p>Diterbitkan {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
            </footer>
        </article>

        {{-- ============ TERIMA KASIH & DOA ============ --}}
        <section class="kw-card kw-thanks">
            <div class="kw-thanks-icon"><i class="bi bi-heart-fill"></i></div>

            @if($statusKey === 'selesai')
                <h2>Terima kasih, {{ $namaSapaan }}!</h2>
                <p>Kebaikanmu hari ini menjadi harapan baru bagi mereka yang membutuhkan. Kamu tidak sendiri, banyak orang baik yang berjalan bersamamu di orangbaik.id.</p>
                <p class="kw-doa">&ldquo;Semoga Allah membalas kebaikanmu dengan berlipat ganda, melapangkan rezekimu, menjaga kesehatan dan kebahagiaan keluargamu, serta menjadikan setiap langkahmu penuh keberkahan. Aamiin.&rdquo;</p>
            @elseif($statusKey === 'gagal')
                <h2>Niat baikmu tetap berharga, {{ $namaSapaan }}</h2>
                <p>Pembayaran ini belum berhasil, tapi kepedulianmu sangat kami hargai. Kamu bisa berdonasi kembali kapan saja.</p>
                <p class="kw-doa">&ldquo;Semoga niat baikmu dicatat sebagai kebaikan dan dimudahkan jalannya. Aamiin.&rdquo;</p>
            @else
                <h2>Sedikit lagi, {{ $namaSapaan }}</h2>
                <p>Selesaikan pembayaranmu agar kebaikan ini sampai. Terima kasih sudah mau peduli dan berbagi.</p>
                <p class="kw-doa">&ldquo;Semoga Allah memudahkan urusanmu dan membalas niat baikmu dengan kebaikan yang lebih besar. Aamiin.&rdquo;</p>
            @endif
        </section>

        {{-- ============ TOMBOL AKSI (tidak ikut print) ============ --}}
        <div class="kw-actions no-print">
            <button type="button" class="kw-btn kw-btn--soft" onclick="window.print()" aria-label="Simpan bukti donasi">
                <i class="bi bi-download" aria-hidden="true"></i> <span>Simpan</span>
            </button>
            <a href="{{ url('/donasi') }}" class="kw-btn kw-btn--primary">
                <span>Lanjutkan Berbagi Kebaikan</span> <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </main>

    <script>
        // Garis pemisah topbar saat halaman di-scroll
        (function () {
            const bar = document.getElementById('kw-topbar');
            if (!bar) return;
            const onScroll = () => bar.classList.toggle('is-scrolled', window.scrollY > 4);
            onScroll();
            window.addEventListener('scroll', onScroll, { passive: true });
        })();
    </script>

</body>

</html>