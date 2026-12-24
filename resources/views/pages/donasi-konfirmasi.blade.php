<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Bukti Transfer Terkirim - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/donasi-instruksi.css') }}?v={{ filemtime(public_path('css/donasi-instruksi.css')) }}">
</head>

<body class="pay-body">
    <main class="confirm-page">
        <div class="confirm-card">
            <div class="confirm-icon" aria-hidden="true"><i class="bi bi-check-lg"></i></div>
            <h1 class="confirm-title">Bukti Transfer Berhasil Dikirim!</h1>
            <p class="confirm-desc">Terima kasih telah berdonasi melalui OrangBaik. Bukti pembayaranmu telah kami terima dan sedang menunggu verifikasi dari admin.</p>

            <dl class="summary-rows confirm-rows">
                <div><dt>ID transaksi</dt><dd>{{ $pembayaran->order_id }}</dd></div>
                <div><dt>Campaign</dt><dd>{{ $donasi->campaign->judul ?? 'Campaign' }}</dd></div>
                <div><dt>Nominal donasi</dt><dd class="summary-total">Rp {{ number_format($donasi->nominal, 0, ',', '.') }}</dd></div>
                <div><dt>Bukti dikirim</dt><dd>{{ $uploadedAt->locale('id')->translatedFormat('d F Y, H:i') }} WIB</dd></div>
                <div><dt>Status donasi</dt><dd><span class="confirm-status">MENUNGGU VERIFIKASI</span></dd></div>
            </dl>

            <p class="confirm-note">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <span>Pembayaranmu belum dinyatakan berhasil. Kami akan memperbarui status donasi setelah proses verifikasi selesai.</span>
            </p>

            <div class="confirm-actions">
                <a href="{{ route('home') }}" class="cta-main">Kembali ke Beranda</a>
                <a href="{{ route('donasi.bayar.instruksi', array_filter(['pembayaran' => $pembayaran->id, 'token' => $token])) }}" class="btn-outline">Lihat Detail Donasi</a>
            </div>
        </div>
    </main>
</body>

</html>
