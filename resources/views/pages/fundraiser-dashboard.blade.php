<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Fundraiser - OrangBaik.id</title>
    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard-shell.css') }}?v={{ filemtime(public_path('css/dashboard-shell.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fundraiser-dashboard.css') }}?v={{ filemtime(public_path('css/fundraiser-dashboard.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/mobile-history-topbar.css') }}?v=1">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="fd-body">
@include('components.header')

@include('components.mobile-history-topbar', ['title' => 'Dashboard Fundraiser', 'fallback' => route('profile.user')])
@php $rupiah = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp

<main class="fd-page">
    <div class="ds-shell">
        @include('components.dashboard-nav', ['active' => 'fundraiser'])

        <div class="ds-main">
        <header class="ds-banner" id="ringkasan">
            <div class="ds-banner-text">
                <p class="ds-banner-kicker">Fundraiser</p>
                <h1>Dashboard Fundraiser</h1>
                <p>Ringkasan kontribusi dan campaign yang kamu bagikan.</p>
            </div>
            <div class="ds-banner-actions">
                <a href="{{ route('donasi') }}" class="ds-banner-btn is-solid">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Jelajahi campaign
                </a>
            </div>
        </header>

        @if (session('success'))
            <div class="fd-alert is-success" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="fd-alert is-error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ session('error') }}</div>
        @endif

        <section class="fd-stats" aria-label="Ringkasan performa fundraiser">
            <article class="fd-stat fd-stat-primary">
                <span class="fd-stat-label">Total donasi terkumpul</span>
                <strong class="fd-stat-value">{{ $rupiah($totalDonasi) }}</strong>
                <span class="fd-stat-footnote">Dari referral yang berhasil</span>
            </article>
            <article class="fd-stat">
                <span class="fd-stat-label">Donasi terkumpul semua</span>
                <strong class="fd-stat-value">{{ $rupiah($totalDonasiSemua) }}</strong>
                <span class="fd-stat-footnote">Seluruh donasi di campaign yang diikuti</span>
            </article>
            <article class="fd-stat">
                <span class="fd-stat-label">Donasi bulan ini</span>
                <strong class="fd-stat-value">{{ $rupiah($donasiBulanIni) }}</strong>
                <span class="fd-stat-footnote">Donasi lunas sejak awal bulan</span>
            </article>
            <article class="fd-stat">
                <span class="fd-stat-label">Transaksi berhasil</span>
                <strong class="fd-stat-value">{{ number_format($totalDonatur, 0, ',', '.') }}</strong>
                <span class="fd-stat-footnote">Donasi berstatus lunas</span>
            </article>
            <article class="fd-stat">
                <span class="fd-stat-label">Campaign diikuti</span>
                <strong class="fd-stat-value">{{ number_format($totalCampaign, 0, ',', '.') }}</strong>
                <span class="fd-stat-footnote">Campaign aktif</span>
            </article>
        </section>

        <section class="fd-campaign-section" id="campaign" aria-labelledby="fdCampaignTitle">
            <div class="fd-section-heading">
                <div>
                    <h2 id="fdCampaignTitle">Campaign kamu</h2>
                    <p>Kelola tautan referral dan pantau hasilnya.</p>
                </div>
                <span class="fd-count">{{ $fundraisers->count() }} campaign</span>
            </div>

            <div class="fd-list">
                @forelse ($fundraisers as $fundraiser)
                    @php
                        $campaign = $fundraiser->campaign;
                        $referralUrl = $fundraiser->referral_url;
                        $shortUrl = $fundraiser->short_referral_url;
                    @endphp
                    <article class="fd-campaign">
                        <div class="fd-campaign-visual">
                            @if ($campaign?->thumbnail)
                                <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="{{ $campaign->judul ?? 'Thumbnail campaign' }}" loading="lazy">
                            @else
                                <span class="fd-image-fallback" aria-hidden="true"><i class="bi bi-heart"></i></span>
                            @endif
                            <span class="fd-active-badge"><span></span> Aktif</span>
                        </div>

                        <div class="fd-campaign-content">
                            <div class="fd-campaign-meta">
                                <span>Bergabung {{ optional($fundraiser->created_at)->format('d M Y') }}</span>
                                <span class="fd-code">Kode {{ $fundraiser->referral_code }}</span>
                            </div>
                            <h3>{{ $campaign?->judul ?? 'Campaign tidak tersedia' }}</h3>

                            <div class="fd-campaign-metrics">
                                <div>
                                    <span>Transaksi berhasil</span>
                                    <strong>{{ number_format($fundraiser->donasis->count(), 0, ',', '.') }}</strong>
                                </div>
                                <div>
                                    <span>Dana terkumpul</span>
                                    <strong>{{ $rupiah($fundraiser->donasis->sum('nominal')) }}</strong>
                                </div>
                            </div>

                            <details class="fd-link-details">
                                <summary>
                                    <span><i class="bi bi-link-45deg" aria-hidden="true"></i> Tautan referral</span>
                                    <i class="bi bi-chevron-down fd-chevron" aria-hidden="true"></i>
                                </summary>
                                <div class="fd-link-panel">
                                    <div class="fd-link-field">
                                        <label>Link referral</label>
                                        <div class="fd-link-row">
                                            <a href="{{ $referralUrl }}" target="_blank" rel="noopener" class="fd-link-value">{{ $referralUrl }}</a>
                                            <button type="button" class="fd-copy-button" data-copy-link="{{ $referralUrl }}" aria-label="Salin link referral"><i class="bi bi-copy"></i></button>
                                        </div>
                                    </div>
                                    @if ($shortUrl)
                                        <div class="fd-link-field">
                                            <label>Link pendek</label>
                                            <div class="fd-link-row">
                                                <a href="{{ $shortUrl }}" target="_blank" rel="noopener" class="fd-link-value">{{ $shortUrl }}</a>
                                                <button type="button" class="fd-copy-button" data-copy-link="{{ $shortUrl }}" aria-label="Salin link pendek"><i class="bi bi-copy"></i></button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </details>

                            <div class="fd-campaign-actions">
                                @if ($campaign)
                                    <a href="{{ $campaign->public_url }}" class="fd-button is-primary"><i class="bi bi-eye" aria-hidden="true"></i> Lihat campaign</a>
                                    <form method="POST" action="{{ route('fundraiser.destroy', $campaign->getRouteSlug()) }}" onsubmit="return confirm('Yakin ingin berhenti menjadi fundraiser untuk campaign ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="fd-button is-secondary">Berhenti ikut</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="fd-empty">
                        <span class="fd-empty-icon"><i class="bi bi-megaphone" aria-hidden="true"></i></span>
                        <h3>Belum ada campaign</h3>
                        <p>Campaign yang kamu ikuti sebagai fundraiser akan muncul di sini.</p>
                        <a href="{{ route('donasi') }}" class="fd-button is-primary">Jelajahi campaign</a>
                    </div>
                @endforelse
            </div>
        </section>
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
    const original = button.innerHTML;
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
        button.innerHTML = '<i class="bi bi-check2"></i>';
        button.setAttribute('aria-label', 'Link tersalin');
        button.classList.add('is-copied');
        window.setTimeout(() => {
            button.innerHTML = original;
            button.classList.remove('is-copied');
            button.setAttribute('aria-label', 'Salin link');
        }, 1800);
    } catch (error) {
        window.prompt('Salin tautan ini:', value);
    }
});
</script>
</body>
</html>
