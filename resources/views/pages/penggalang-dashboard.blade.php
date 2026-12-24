<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Penggalang Dana - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard-shell.css') }}?v={{ filemtime(public_path('css/dashboard-shell.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/penggalang-dashboard.css') }}?v={{ filemtime(public_path('css/penggalang-dashboard.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/mobile-history-topbar.css') }}?v=1">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="pd-body">

    <x-flash />

@include('components.header')

@include('components.mobile-history-topbar', ['title' => 'Dashboard Penggalang Dana', 'fallback' => route('profile.user')])

@php
    $rupiah = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $progressKeseluruhan = $totalTarget > 0 ? min(100, ($totalDanaTerkumpul / $totalTarget) * 100) : 0;
    $statusTone = fn (string $status) => match ($status) {
        'Aktif' => 'is-success',
        'Menunggu Persetujuan', 'Akan Datang' => 'is-warning',
        'Tidak Aktif' => 'is-danger',
        default => 'is-muted',
    };
@endphp

<main class="pd-page">
    <div class="ds-shell">

        @include('components.dashboard-nav', ['active' => 'penggalang'])

        <div class="ds-main">

        {{-- ============ SAMBUTAN ============ --}}
        <header class="ds-banner" id="ringkasan">
            <div class="ds-banner-text">
                <p class="ds-banner-kicker">Dashboard Penggalang Dana</p>
                <h1>Dashboard {{ $penggalang->nama_penggalang }}</h1>
                <p>Pantau donasi, kelola campaign, dan bagikan kabar terbaru untuk para donatur.</p>
            </div>

            <div class="ds-banner-actions">
                <a href="{{ route('campaign.create') }}" class="ds-banner-btn is-solid">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Buat Campaign
                </a>
                <a href="{{ route('profil.penggalang', $penggalang->slug) }}" class="ds-banner-btn">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Lihat profil publik
                </a>
            </div>
        </header>

        {{-- ============ STATISTIK ============ --}}
        <section class="pd-stats" aria-label="Ringkasan penggalangan dana">
            <article class="pd-stat pd-stat-main">
                <span class="pd-stat-icon"><i class="bi bi-cash-stack" aria-hidden="true"></i></span>
                <div class="pd-stat-body">
                    <p class="pd-stat-label">Total Dana Terkumpul</p>
                    <p class="pd-stat-value">{{ $rupiah($totalDanaTerkumpul) }}</p>
                    @if ($totalTarget > 0)
                        <div class="pd-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($progressKeseluruhan) }}" aria-label="Progres dana terhadap total target">
                            <span style="width: {{ $progressKeseluruhan }}%"></span>
                        </div>
                        <p class="pd-stat-note">{{ number_format($progressKeseluruhan, 1, ',', '.') }}% dari total target {{ $rupiah($totalTarget) }}</p>
                    @else
                        <p class="pd-stat-note">Belum ada target yang ditetapkan.</p>
                    @endif
                </div>
            </article>

            <article class="pd-stat">
                <span class="pd-stat-icon"><i class="bi bi-calendar-check" aria-hidden="true"></i></span>
                <div class="pd-stat-body">
                    <p class="pd-stat-label">Dana Bulan Ini</p>
                    <p class="pd-stat-value">{{ $rupiah($danaBulanIni) }}</p>
                    <p class="pd-stat-note">
                        @if ($donasiMenunggu > 0)
                            {{ $donasiMenunggu }} donasi menunggu pembayaran
                        @else
                            Hanya donasi yang sudah lunas
                        @endif
                    </p>
                </div>
            </article>

            <article class="pd-stat">
                <span class="pd-stat-icon"><i class="bi bi-megaphone" aria-hidden="true"></i></span>
                <div class="pd-stat-body">
                    <p class="pd-stat-label">Campaign</p>
                    <p class="pd-stat-value">{{ $totalCampaign }}</p>
                    <p class="pd-stat-note">{{ $campaignAktif }} sedang aktif</p>
                </div>
            </article>

            <article class="pd-stat">
                <span class="pd-stat-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                <div class="pd-stat-body">
                    <p class="pd-stat-label">Donatur</p>
                    <p class="pd-stat-value">{{ number_format($totalDonatur, 0, ',', '.') }}</p>
                    <p class="pd-stat-note">{{ $totalFundraiser }} relawan fundraiser aktif</p>
                </div>
            </article>
        </section>

        <div class="pd-layout">

            {{-- ============ CAMPAIGN SAYA ============ --}}
            <section class="pd-panel pd-campaigns" id="campaign" aria-labelledby="pd-campaign-title">
                <div class="pd-panel-head">
                    <div>
                        <h2 id="pd-campaign-title">Campaign Saya</h2>
                        <p class="pd-panel-sub">{{ $totalCampaign }} campaign · {{ $campaignAktif }} aktif</p>
                    </div>
                    @if ($campaigns->isNotEmpty())
                        <a href="{{ route('campaign.create') }}" class="pd-link"><i class="bi bi-plus-lg" aria-hidden="true"></i> Buat baru</a>
                    @endif
                </div>

                @forelse ($campaigns as $cmp)
                    @php
                        $stat = $campaignStats[$cmp->id];
                    @endphp
                    <article class="pd-campaign">
                        <a href="{{ $cmp->publication_status === 'draft' ? route('campaign.edit', $cmp) : $cmp->public_url }}" class="pd-campaign-thumb" tabindex="-1" aria-hidden="true">
                            <img src="{{ $cmp->thumbnail ? asset('storage/' . $cmp->thumbnail) : asset('assets/slide1.png') }}" alt="" loading="lazy">
                        </a>

                        <div class="pd-campaign-main">
                            <div class="pd-campaign-top">
                                <span class="pd-badge {{ $cmp->publication_status === 'draft' ? 'is-muted' : $statusTone($stat['status']) }}">{{ $cmp->publication_status === 'draft' ? 'Draft' : $stat['status'] }}</span>
                                <span class="pd-campaign-type">{{ ucfirst($cmp->campaign_type) }}</span>
                            </div>

                            <h3><a href="{{ $cmp->publication_status === 'draft' ? route('campaign.edit', $cmp) : $cmp->public_url }}">{{ $cmp->judul }}</a></h3>

                            <div class="pd-campaign-funds">
                                <strong>{{ $rupiah($stat['terkumpul']) }}</strong>
                                <span>
                                    @if ($cmp->target_donasi > 0)
                                        dari {{ $rupiah($cmp->target_donasi) }} · {{ number_format($stat['progress'], 0, ',', '.') }}%
                                    @else
                                        terkumpul
                                    @endif
                                </span>
                            </div>
                            <div class="pd-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($stat['progress']) }}" aria-label="Progres {{ $cmp->judul }}">
                                <span style="width: {{ $stat['progress'] }}%"></span>
                            </div>

                            <p class="pd-campaign-meta">
                                <span><i class="bi bi-people" aria-hidden="true"></i> {{ $stat['donatur'] }} donatur</span>
                                <span><i class="bi bi-calendar-event" aria-hidden="true"></i> {{ $cmp->tanggal_berakhir ? $cmp->tanggal_berakhir->translatedFormat('d M Y') : 'Tanpa batas waktu' }}</span>
                            </p>

                            <div class="pd-campaign-actions">
                                @if ($cmp->publication_status === 'published')
                                    <a href="{{ $cmp->public_url }}" class="pd-btn pd-btn-sm pd-btn-outline"><i class="bi bi-eye" aria-hidden="true"></i> Lihat</a>
                                @else
                                    <a href="{{ route('campaign.edit', $cmp) }}" class="pd-btn pd-btn-sm pd-btn-outline"><i class="bi bi-pencil" aria-hidden="true"></i> Lanjutkan Draft</a>
                                @endif
                                <a href="{{ route('campaign.update.create', $cmp->getRouteSlug()) }}" class="pd-btn pd-btn-sm pd-btn-outline"><i class="bi bi-newspaper" aria-hidden="true"></i> Kabar</a>
                                <a href="{{ route('campaign.edit', ['campaign' => $cmp->id, 'return_to' => '/penggalang/dashboard']) }}" class="pd-btn pd-btn-sm pd-btn-tonal"><i class="bi bi-pencil" aria-hidden="true"></i> Edit</a>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="pd-empty">
                        <span class="pd-empty-icon"><i class="bi bi-megaphone" aria-hidden="true"></i></span>
                        <h3>Mulai kebaikan pertama Anda</h3>
                        <p>Anda belum memiliki campaign. Buat campaign untuk mulai menggalang dana dan menyebarkan kebaikan.</p>
                        <a href="{{ route('campaign.create') }}" class="pd-btn pd-btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Buat Campaign Pertama</a>
                    </div>
                @endforelse
            </section>

            {{-- ============ AKTIVITAS ============ --}}
            <div class="pd-side">

                <section class="pd-panel" id="donasi" aria-labelledby="pd-donasi-title">
                    <div class="pd-panel-head"><h2 id="pd-donasi-title">Donasi Terbaru</h2><span class="pd-hint">Lunas</span></div>

                    @forelse ($recentDonations as $d)
                        <article class="pd-donation">
                            <span class="pd-donation-avatar" aria-hidden="true"><i class="bi bi-heart-fill"></i></span>
                            <div class="pd-donation-body">
                                <p class="pd-donation-name">{{ $d->is_anonim ? 'Hamba Allah' : $d->nama_donatur }}</p>
                                <p class="pd-donation-campaign">{{ \Illuminate\Support\Str::limit($d->campaign?->judul ?? '-', 38) }}</p>
                                <p class="pd-donation-time">{{ $d->created_at->diffForHumans() }}</p>
                            </div>
                            <strong class="pd-donation-amount">{{ $rupiah($d->nominal) }}</strong>
                        </article>
                    @empty
                        <p class="pd-empty-note">Belum ada donasi lunas yang masuk.</p>
                    @endforelse
                </section>

                <section class="pd-panel" id="kabar" aria-labelledby="pd-kabar-title">
                    <div class="pd-panel-head"><h2 id="pd-kabar-title">Kabar Terbaru</h2></div>

                    @forelse ($recentUpdates as $update)
                        <article class="pd-update">
                            <p class="pd-update-title">{{ $update->judul_update }}</p>
                            <p class="pd-update-meta">
                                {{ \Illuminate\Support\Str::limit($update->campaign?->judul ?? '-', 34) }} · {{ $update->created_at->diffForHumans() }}
                                @if ($update->status === 'draft')
                                    · <strong>Draft</strong>
                                    <a href="{{ route('campaign.update.edit', [$update->campaign?->slug, $update->id]) }}">Lanjutkan edit</a>
                                @endif
                            </p>
                        </article>
                    @empty
                        <p class="pd-empty-note">Belum ada kabar. Bagikan perkembangan campaign agar donatur tetap terhubung.</p>
                    @endforelse
                </section>

                @if ($draftUpdates->isNotEmpty())
                    <section class="pd-panel" aria-labelledby="pd-draft-updates-title">
                        <div class="pd-panel-head"><h2 id="pd-draft-updates-title">Draft Kabar Campaign</h2><span class="pd-hint">{{ $draftUpdates->count() }} draft</span></div>
                        @foreach ($draftUpdates as $draftUpdate)
                            <article class="pd-update">
                                <p class="pd-update-title">{{ $draftUpdate->judul_update }}</p>
                                <p class="pd-update-meta">{{ $draftUpdate->campaign?->judul ?? 'Campaign' }}</p>
                                <a href="{{ route('campaign.update.edit', [$draftUpdate->campaign?->slug, $draftUpdate->id]) }}">Lanjutkan edit</a>
                            </article>
                        @endforeach
                    </section>
                @endif

            </div>
        </div>
        </div>
    </div>
</main>

@include('components.footer')

<script src="{{ asset('js/header.js') }}"></script>
</body>
</html>
