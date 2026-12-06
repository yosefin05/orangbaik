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
@php $rupiah = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp

<main class="fd-page">
    <div class="container fd-container">
        <header class="fd-page-header">
            <div>
                <span class="fd-eyebrow"><i class="bi bi-megaphone-fill" aria-hidden="true"></i> RUANG FUNDRAISER</span>
                <h1>Dashboard fundraiser</h1>
                <p>Pantau hasil ajakan dan kelola tautan campaign-mu.</p>
            </div>
            <a href="{{ route('donasi') }}" class="fd-discover-link"><i class="bi bi-plus-lg" aria-hidden="true"></i> Cari campaign</a>
        </header>

        @if (session('success'))
            <div class="fd-alert is-success" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="fd-alert is-error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ session('error') }}</div>
        @endif

        <section class="fd-overview" aria-label="Ringkasan performa fundraiser">
            <div class="fd-overview-heading">
                <div>
                    <span class="fd-section-kicker">PERFORMA KAMU</span>
                    <h2>Ringkasan dampak</h2>
                </div>
                <span class="fd-period-note"><i class="bi bi-shield-check" aria-hidden="true"></i> Donasi berhasil</span>
            </div>
            <div class="fd-stats">
                <article class="fd-stat">
                    <span class="fd-stat-icon"><i class="bi bi-arrow-left-right" aria-hidden="true"></i></span>
                    <span class="fd-stat-label">Transaksi berhasil</span>
                    <strong class="fd-stat-value">{{ number_format($totalDonatur, 0, ',', '.') }}</strong>
                </article>
                <article class="fd-stat">
                    <span class="fd-stat-icon"><i class="bi bi-heart-fill" aria-hidden="true"></i></span>
                    <span class="fd-stat-label">Total donasi referral</span>
                    <strong class="fd-stat-value">{{ $rupiah($totalDonasi) }}</strong>
                </article>
                <article class="fd-stat">
                    <span class="fd-stat-icon"><i class="bi bi-megaphone-fill" aria-hidden="true"></i></span>
                    <span class="fd-stat-label">Campaign aktif</span>
                    <strong class="fd-stat-value">{{ number_format($totalCampaign, 0, ',', '.') }}</strong>
                </article>
            </div>
        </section>

        <section class="fd-campaign-section" aria-labelledby="fdCampaignTitle">
            <div class="fd-section-heading">
                <div>
                    <span class="fd-section-kicker">RUANG KERJA</span>
                    <h2 id="fdCampaignTitle">Campaign yang kamu ikuti</h2>
                    <p>Atur tautan referral dan lihat hasil dari setiap campaign.</p>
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
                                <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="" loading="lazy">
                            @else
                                <span class="fd-image-fallback" aria-hidden="true"><i class="bi bi-heart"></i></span>
                            @endif
                            <span class="fd-active-badge"><span></span> Aktif</span>
                        </div>

                        <div class="fd-campaign-content">
                            <div class="fd-campaign-meta">
                                <span><i class="bi bi-calendar3" aria-hidden="true"></i> Bergabung {{ optional($fundraiser->created_at)->format('d M Y') }}</span>
                                <span class="fd-code">Kode {{ $fundraiser->referral_code }}</span>
                            </div>
                            <h3>{{ $campaign?->judul ?? 'Campaign tidak tersedia' }}</h3>

                            <div class="fd-campaign-metrics">
                                <div><span>Transaksi berhasil</span><strong>{{ number_format($fundraiser->donasis->count(), 0, ',', '.') }}</strong></div>
                                <div><span>Donasi terkumpul</span><strong>{{ $rupiah($fundraiser->donasis->sum('nominal')) }}</strong></div>
                            </div>

                            <details class="fd-link-details">
                                <summary><span><i class="bi bi-link-45deg" aria-hidden="true"></i> Kelola tautan referral</span><i class="bi bi-chevron-down fd-chevron" aria-hidden="true"></i></summary>
                                <div class="fd-link-panel">
                                    <div class="fd-link-field">
                                        <label>Link referral utama</label>
                                        <div class="fd-link-row">
                                            <a href="{{ $referralUrl }}" target="_blank" rel="noopener" class="fd-link-value">{{ $referralUrl }}</a>
                                            <button type="button" class="fd-copy-button" data-copy-link="{{ $referralUrl }}" aria-label="Salin link referral utama"><i class="bi bi-copy"></i></button>
                                        </div>
                                    </div>
                                    <div class="fd-link-field">
                                        <label>Link pendek</label>
                                        @if ($shortUrl)
                                            <div class="fd-link-row">
                                                <a href="{{ $shortUrl }}" target="_blank" rel="noopener" class="fd-link-value">{{ $shortUrl }}</a>
                                                <button type="button" class="fd-copy-button" data-copy-link="{{ $shortUrl }}" aria-label="Salin link pendek"><i class="bi bi-copy"></i></button>
                                            </div>
                                        @else
                                            <p class="fd-no-short-link">Belum ada link pendek untuk campaign ini.</p>
                                        @endif
                                    </div>
                                </div>
                            </details>

                            <div class="fd-campaign-actions">
                                @if ($campaign)
                                    <a href="{{ $campaign->public_url }}" class="fd-button is-primary"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Lihat campaign</a>
                                    <form method="POST" action="{{ route('fundraiser.destroy', $campaign->getRouteSlug()) }}" onsubmit="return confirm('Yakin ingin berhenti menjadi fundraiser untuk campaign ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="fd-button is-subtle-danger">Berhenti jadi fundraiser</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="fd-empty">
                        <span class="fd-empty-icon"><i class="bi bi-megaphone" aria-hidden="true"></i></span>
                        <h3>Belum ada fundraiser aktif</h3>
                        <p>Saat kamu bergabung sebagai fundraiser, campaign dan hasil donasi referral akan muncul di sini.</p>
                        <a href="{{ route('donasi') }}" class="fd-button is-primary">Jelajahi campaign</a>
                    </div>
                @endforelse
            </div>
        </section>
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
