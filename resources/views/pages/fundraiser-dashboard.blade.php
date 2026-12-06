<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Fundraiser - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/fundraiser-dashboard.css') }}?v={{ filemtime(public_path('css/fundraiser-dashboard.css')) }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="fd-body">

@include('components.header')

@php
    $rupiah = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
@endphp

<main class="fd-page">
    <div class="container">

        <section class="fd-hero">
            <div>
                <p class="fd-eyebrow">Ruang Fundraiser</p>
                <h1>Dashboard Fundraiser</h1>
                <p class="fd-hero-sub">Pantau campaign yang kamu dukung dan performa donasi dari tautan referral-mu.</p>
            </div>
        </section>

        <section class="fd-stats" aria-label="Ringkasan fundraiser">
            <div class="fd-stat">
                <p class="fd-stat-label">Transaksi donasi berhasil</p>
                <p class="fd-stat-value">{{ number_format($totalDonatur, 0, ',', '.') }}</p>
                <p class="fd-stat-note">Transaksi berstatus settlement</p>
            </div>
            <div class="fd-stat">
                <p class="fd-stat-label">Total donasi terkumpul</p>
                <p class="fd-stat-value">{{ $rupiah($totalDonasi) }}</p>
                <p class="fd-stat-note">Dihitung dari donasi berhasil</p>
            </div>
            <div class="fd-stat">
                <p class="fd-stat-label">Campaign yang diikuti</p>
                <p class="fd-stat-value">{{ number_format($totalCampaign, 0, ',', '.') }}</p>
                <p class="fd-stat-note">Fundraiser dengan status aktif</p>
            </div>
        </section>

        <div class="fd-section-head">
            <div>
                <h2>Fundraiser Aktif</h2>
                <p>Kelola tautan referral dan lihat hasil donasi per campaign.</p>
            </div>
            <span class="fd-badge">{{ $fundraisers->count() }} campaign</span>
        </div>

        @if (session('success'))
            <div class="fd-alert is-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="fd-alert is-error" role="alert">{{ session('error') }}</div>
        @endif

        <div class="fd-list">
            @forelse ($fundraisers as $fundraiser)
                @php
                    $campaign = $fundraiser->campaign;
                    $referralUrl = $fundraiser->referral_url;
                    $shortUrl = $fundraiser->short_referral_url;
                @endphp
                <article class="fd-card">
                    @if ($campaign?->thumbnail)
                        <div class="fd-card-thumb">
                            <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="" loading="lazy">
                        </div>
                    @else
                        <div class="fd-card-thumb" aria-hidden="true"><i class="bi bi-image"></i></div>
                    @endif

                    <div class="fd-card-body">
                        <div class="fd-card-top">
                            <span class="fd-badge is-success"><i class="bi bi-check-circle-fill"></i> Aktif</span>
                            <span class="fd-joined">Bergabung {{ optional($fundraiser->created_at)->format('d M Y') }}</span>
                        </div>

                        <h3>{{ $campaign?->judul ?? 'Campaign tidak tersedia' }}</h3>

                        <dl class="fd-metrics">
                            <div class="fd-metric">
                                <dt>Donasi berhasil</dt>
                                <dd>{{ number_format($fundraiser->donasis->count(), 0, ',', '.') }} transaksi</dd>
                            </div>
                            <div class="fd-metric">
                                <dt>Total donasi</dt>
                                <dd>{{ $rupiah($fundraiser->donasis->sum('nominal')) }}</dd>
                            </div>
                            <div class="fd-metric">
                                <dt>Kode referral</dt>
                                <dd>{{ $fundraiser->referral_code }}</dd>
                            </div>
                        </dl>

                        <div class="fd-links">
                            <div>
                                <span class="fd-link-label">Link referral utama</span>
                                <div class="fd-link-row">
                                    <a class="fd-link" href="{{ $referralUrl }}" target="_blank" rel="noopener">{{ $referralUrl }}</a>
                                    <button type="button" class="fd-btn fd-btn-sm" data-copy-link="{{ $referralUrl }}">
                                        <i class="bi bi-clipboard"></i> Salin link utama
                                    </button>
                                </div>
                            </div>

                            <div>
                                <span class="fd-link-label">Link pendek</span>
                                @if ($shortUrl)
                                    <div class="fd-link-row">
                                        <a class="fd-link" href="{{ $shortUrl }}" target="_blank" rel="noopener">{{ $shortUrl }}</a>
                                        <button type="button" class="fd-btn fd-btn-sm" data-copy-link="{{ $shortUrl }}">
                                            <i class="bi bi-clipboard"></i> Salin link pendek
                                        </button>
                                    </div>
                                @else
                                    <p class="fd-link-empty">Belum ada alias pendek untuk campaign ini.</p>
                                @endif
                            </div>
                        </div>

                        @if ($campaign)
                            <div class="fd-actions">
                                <a href="{{ $campaign->public_url }}" class="fd-btn fd-btn-sm">Lihat campaign</a>
                                <form method="POST" action="{{ route('fundraiser.destroy', $campaign->getRouteSlug()) }}" onsubmit="return confirm('Yakin ingin berhenti menjadi fundraiser untuk campaign ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="fd-btn fd-btn-sm fd-btn-danger">Berhenti jadi fundraiser</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <div class="fd-empty">
                    <span class="fd-empty-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
                    <h3>Belum ada fundraiser aktif</h3>
                    <p>Saat kamu bergabung sebagai fundraiser di sebuah campaign, ringkasan dan tautan referral akan tampil di halaman ini.</p>
                    <a href="{{ route('donasi') }}" class="fd-btn fd-btn-primary">Cari campaign</a>
                </div>
            @endforelse
        </div>

    </div>
</main>

@include('components.footer')

<script src="{{ asset('js/header.js') }}"></script>
<script>
document.addEventListener('click', async function (event) {
    const button = event.target.closest('[data-copy-link]');
    if (!button) return;

    const value = button.getAttribute('data-copy-link');
    button.dataset.label = button.dataset.label || button.innerHTML;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
        } else {
            const input = document.createElement('textarea');
            input.value = value;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            const copied = document.execCommand('copy');
            input.remove();
            if (!copied) throw new Error('copy failed');
        }

        button.innerHTML = '<i class="bi bi-check2"></i> Link tersalin';
        setTimeout(() => { button.innerHTML = button.dataset.label; }, 1800);
    } catch (error) {
        window.prompt('Salin tautan ini:', value);
    }
});
</script>
</body>
</html>
