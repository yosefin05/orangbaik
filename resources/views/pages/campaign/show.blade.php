<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $seoDescription = \Illuminate\Support\Str::limit(
            trim(preg_replace('/\\s+/', ' ', strip_tags($campaign->deskripsi ?? ''))),
            155,
            ''
        );
        $seoDescription = $seoDescription ?: 'Dukung campaign ' . $campaign->judul . ' melalui Orangbaik.id. Salurkan donasi dan ikut hadirkan manfaat bagi sesama.';
        $seoImage = asset('storage/' . $campaign->thumbnail);
        $seoUrl = $campaign->public_url;
    @endphp
    <title>{{ \Illuminate\Support\Str::limit($campaign->judul, 55, '') }} - Orangbaik.id</title>
    <meta name="description" content="{{ $seoDescription }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="{{ $seoUrl }}">

    <meta property="og:type" content="article">
    <meta property="og:site_name" content="Orangbaik.id">
    <meta property="og:title" content="{{ $campaign->judul }} - Orangbaik.id">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $seoUrl }}">
    @if ($campaign->thumbnail)
        <meta property="og:image" content="{{ $seoImage }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:image" content="{{ $seoImage }}">
    @else
        <meta name="twitter:card" content="summary">
    @endif
    <meta name="twitter:title" content="{{ $campaign->judul }} - Orangbaik.id">
    <meta name="twitter:description" content="{{ $seoDescription }}">

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/detail-campaign.css') }}?v={{ filemtime(public_path('css/detail-campaign.css')) }}">
</head>

<body>

    <x-flash :only="['warning', 'info']" />

    @include('components.header')

    {{-- Header mobile: transparan di atas hero; setelah scroll jadi solid
         berisi tombol kembali + judul campaign. Hanya tampil di ≤ 768px. --}}
    <div class="campaign-topbar" id="campaignTopbar">
        <a href="{{ route('home') }}" class="campaign-topbar-back" data-mobile-back aria-label="Kembali">
            <i class="bi bi-chevron-left"></i>
        </a>
        <p class="campaign-topbar-title">{{ $campaign->judul }}</p>
    </div>

    <main class="campaign-detail-page">

        <div class="ds-toasts" id="dsToasts" role="region" aria-label="Notifikasi" aria-live="polite">
            @if (session('success'))
                <div class="ds-toast is-success" data-toast role="status">
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                    <p>{{ session('success') }}</p>
                    <button type="button" class="ds-toast-close" data-toast-close aria-label="Tutup notifikasi">&times;</button>
                </div>
            @endif
            @if (session('error'))
                <div class="ds-toast is-error" data-toast data-persist role="alert">
                    <i class="bi bi-x-circle-fill" aria-hidden="true"></i>
                    <p>{{ session('error') }}</p>
                    <button type="button" class="ds-toast-close" data-toast-close aria-label="Tutup notifikasi">&times;</button>
                </div>
            @endif
            @if ($errors->has('short_alias'))
                <div class="ds-toast is-error" data-toast data-persist role="alert">
                    <i class="bi bi-x-circle-fill" aria-hidden="true"></i>
                    <div class="ds-toast-body">
                        <strong>Periksa kembali isian berikut:</strong>
                        <ul>
                            <li>{{ $errors->first('short_alias') }}</li>
                        </ul>
                    </div>
                    <button type="button" class="ds-toast-close" data-toast-close aria-label="Tutup notifikasi">&times;</button>
                </div>
            @endif
        </div>

        <div class="container detail-container">
            <div class="detail-layout">

                {{-- ========================================================== --}}
                {{-- LEFT CONTENT --}}
                {{-- ========================================================== --}}
                <div class="detail-main">
                    @php
                        $statusWaktu = $campaign->getTimeStatus();
                        $statusHari = $statusWaktu['label'];
                        $statusHariClass = $statusWaktu['class'];
                    @endphp

                    <div class="hero-wrapper">
                        <img src="{{ asset('storage/' . $campaign->thumbnail) }}" alt="{{ $campaign->judul }}"
                            class="campaign-hero-image">
                        <span class="hero-status-badge {{ $statusHariClass }}">
                            <i class="bi bi-clock-fill"></i> {{ $statusHari }}
                        </span>
                    </div>
                    <section class="description-section">
                        <div class="content-title-share-row">
                            <h1>{{ $campaign->judul }}</h1>
                            <button type="button" class="btn-icon-action" onclick="shareCampaign()"
                                title="Bagikan campaign" aria-label="Bagikan campaign">
                                <i class="bi bi-share-fill" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="rich-text-output">{!! \App\Support\RichText::clean($campaign->deskripsi) !!}</div>
                    </section>

                    {{-- ========================================================== --}}
                    {{-- KABAR TERBARU - UPDATE CAMPAIGN --}}
                    {{-- ========================================================== --}}
                    <section class="latest-news-section">

                        <div class="section-header">
                            <h2>
                                <i class="bi bi-newspaper" style="color: var(--primary); margin-right: 7px;"></i> Kabar
                                Terbaru
                            </h2>

                            <div class="section-actions">
                                @auth
                                    @if ($campaign->isOwner(Auth::id()))
                                        <div class="owner-menu">
                                            <button class="btn-icon-action" onclick="toggleOwnerMenu(event)"
                                                title="Kelola campaign">
                                                <i class="bi bi-three-dots"></i>
                                            </button>
                                            <div class="owner-menu-dropdown" id="ownerMenuDropdown">
                                                <a href="{{ route('campaign.update.create', $campaign->slug) }}">
                                                    <i class="bi bi-megaphone-fill"></i> Buat Update
                                                </a>
                                                <a href="{{ route('campaign.edit', $campaign->id) }}">
                                                    <i class="bi bi-pen"></i> Edit Campaign
                                                </a>
                                            </div>
                                        </div>
                                    @endif
                                @endauth
                            </div>
                        </div>

                        @if ($campaign->campaignUpdates->count() > 0)
                            <div class="updates-list">
                                @foreach ($campaign->campaignUpdates as $update)
                                    <div class="update-card" id="update-{{ $update->id }}">
                                        <div class="update-icon-badge">
                                            <i class="bi bi-megaphone-fill"></i>
                                        </div>

                                        <div class="update-content-wrapper">
                                            <h3 class="update-title">
                                                {{ $update->judul_update }}
                                            </h3>

                                            <div class="update-meta">
                                                <span class="update-date">
                                                    <i class="bi bi-calendar3"></i>
                                                    {{ $update->created_at->translatedFormat('d F Y') }}
                                                </span>
                                            </div>

                                            <details class="update-readmore">
                                                <summary>
                                                    <span class="update-preview-text">
                                                        {{ Str::limit(strip_tags($update->isi_update), 120) }}
                                                    </span>

                                                    <span class="readmore-text">
                                                        <span class="readmore-label"></span>
                                                        <i class="update-chevron"></i>
                                                    </span>
                                                </summary>

                                                <div class="update-detail-wrapper">
                                                    <div class="update-detail-content">
                                                        <div class="update-full-body">
                                                            {!! $update->isi_update !!}
                                                        </div>
                                                    </div>
                                                </div>
                                            </details>

                                            @auth
                                                @if ($campaign->isOwner(Auth::id()))
                                                    <div class="update-footer">
                                                        <a href="{{ route('campaign.update.edit', [$campaign->slug, $update->id]) }}"
                                                            class="btn-edit-update">
                                                            <i class="bi bi-pencil"></i> Edit
                                                        </a>

                                                        <form
                                                            action="{{ route('campaign.update.destroy', [$campaign->slug, $update->id]) }}"
                                                            method="POST" style="display: inline;">
                                                            @csrf
                                                            @method('DELETE')

                                                            <button type="submit" class="btn-delete-update"
                                                                onclick="return confirm('Yakin ingin menghapus update ini?')">
                                                                <i class="bi bi-trash"></i> Hapus
                                                            </button>
                                                        </form>
                                                    </div>
                                                @endif
                                            @endauth
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="empty-updates">
                                <img src="{{ asset('assets/kabar-terbaru.png') }}" alt="Kabar Terbaru" class="icon-section">
                                <p>Belum ada update dari campaign ini.</p>
                                @auth
                                    @if ($campaign->isOwner(Auth::id()))
                                        <a href="{{ route('campaign.update.create', $campaign->slug) }}" class="btn-outline">
                                            Buat Update Pertama
                                        </a>
                                    @endif
                                @endauth
                            </div>
                        @endif
                    </section>
                    {{-- ========================================================== --}}
                    {{-- 💬 PESAN DOA DARI DONATUR --}}
                    {{-- ========================================================== --}}
                    <section class="pesan-doa-section">
                        <div class="section-header">
                            <h2>
                                Pesan & Doa Donatur
                            </h2>
                            <span class="badge-doa-count">
                                {{ $pesanDoa->count() }} pesan
                            </span>
                        </div>

                        @if ($pesanDoa->count() > 0)
                            <div class="pesan-doa-grid">
                                @foreach ($pesanDoa as $doa)
                                    <div class="pesan-doa-card">
                                        <div class="pesan-doa-header">
                                            <div class="pesan-doa-avatar">
                                                @if (!($doa->is_anonim_doa || $doa->is_anonim || $doa->is_anonymous) && $doa->user && $doa->user->foto_profil)
                                                    <img src="{{ asset('storage/' . $doa->user->foto_profil) }}"
                                                        alt="{{ ($doa->is_anonim_doa || $doa->is_anonim || $doa->is_anonymous) ? 'Hamba Allah' : ($doa->nama_donatur ?: ($doa->user?->name ?? 'Donatur')) }}">
                                                @else
                                                    <span class="avatar-placeholder">
                                                        {{ ($doa->is_anonim_doa || $doa->is_anonim || $doa->is_anonymous) ? '🙏' : strtoupper(substr($doa->nama_donatur ?: ($doa->user?->name ?? 'D'), 0, 1)) }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="pesan-doa-info">
                                                <strong>{{ ($doa->is_anonim_doa || $doa->is_anonim || $doa->is_anonymous) ? 'Hamba Allah' : ($doa->nama_donatur ?: ($doa->user?->name ?? 'Donatur')) }}</strong>
                                                <span class="pesan-doa-time">
                                                    <i class="bi bi-clock"></i>
                                                    {{ $doa->created_at->diffForHumans() }}
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                class="pesan-doa-like {{ $doa->liked_by_visitor ? 'is-liked' : '' }}"
                                                data-doa-like
                                                data-like-url="{{ route('campaign.doa.like', $doa->id) }}"
                                                data-csrf="{{ csrf_token() }}"
                                                aria-label="Sukai doa"
                                                aria-pressed="{{ $doa->liked_by_visitor ? 'true' : 'false' }}">
                                                <i class="bi {{ $doa->liked_by_visitor ? 'bi-heart-fill' : 'bi-heart' }}" aria-hidden="true"></i>
                                                <span data-like-count>{{ number_format($doa->likes_count, 0, ',', '.') }}</span>
                                            </button>
                                        </div>
                                        <div class="pesan-doa-body">
                                            <p>"{{ $doa->pesan_doa }}"</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if ($pesanDoa->count() >= 4)
                                <div class="pesan-doa-footer">
                                    <button type="button" class="btn-lihat-semua-donatur btn-lihat-semua-doa" id="openAllPrayers">
                                        <i class="bi bi-chat-heart"></i> Lihat Semua Doa
                                    </button>
                                </div>
                            @endif
                        @else
                            <div class="empty-pesan-doa">
                                <img src="{{ asset('assets/doa.png') }}" alt="Doa" class="icon-section">
                                <p>Belum ada pesan doa dari donatur.</p>
                            </div>
                        @endif
                    </section>

                    <div class="donors-modal-overlay prayers-modal-overlay" id="allPrayersModal" aria-hidden="true">
                        <section class="donors-modal prayers-modal" role="dialog" aria-modal="true" aria-labelledby="allPrayersTitle">
                            <header class="donors-modal-header">
                                <div>
                                    <h2 id="allPrayersTitle">Semua Pesan & Doa</h2>
                                    <p>Setiap doa adalah bentuk dukungan dan harapan.</p>
                                </div>
                                <button type="button" class="donors-modal-close" id="closeAllPrayers" aria-label="Tutup daftar doa">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </header>
                            <div class="donors-modal-list prayers-modal-list" id="allPrayersList" aria-live="polite">
                                <div class="donors-modal-loading">Memuat pesan doa...</div>
                            </div>
                            <div class="donors-modal-end" id="allPrayersEnd" hidden>Seluruh pesan doa telah ditampilkan.</div>
                        </section>
                    </div>

                </div>

                {{-- ========================================================== --}}
                {{-- RIGHT SIDEBAR --}}
                {{-- ========================================================== --}}
                <aside class="detail-sidebar">

                    <div class="donation-summary-card">
                        <h2>{{ $campaign->judul }}</h2>

                        <div class="summary-amount">
                            <strong>Rp {{ number_format($campaign->terkumpul ?? 0, 0, ',', '.') }}</strong>
                            <span>
                                Terkumpul dari
                                <b>Rp {{ number_format($campaign->target_donasi, 0, ',', '.') }}</b>
                            </span>
                        </div>

                        @php
                            $persen = $campaign->target_donasi > 0
                                ? min(100, (($campaign->terkumpul ?? 0) / $campaign->target_donasi) * 100)
                                : 0;
                        @endphp

                        <div class="summary-progress">
                            <div style="width: {{ $persen }}%"></div>
                        </div>

                        <div class="summary-meta">
                            <span><i class="bi bi-person-fill"></i> {{ $campaign->donasi_count ?? 0 }} donatur</span>
                            <span>{{ $statusHari }}</span>
                        </div>
                        <div class="donate-button-wrapper">
                            @if($campaign->isDonatable())
                                <a href="{{ route('donasi.create', $campaign->getRouteSlug()) }}"
                                    class="donate-button">Donasi
                                    Sekarang</a>
                            @else
                                <button type="button" class="donate-button is-disabled" disabled
                                    style="background:#94a3b8; cursor:not-allowed; border:none; opacity:0.85; width:100%; text-align:center;">
                                    {{ $campaign->getStatusText() === 'Berakhir' ? 'Campaign Telah Berakhir' : ($campaign->getStatusText() === 'Akan Datang' ? 'Campaign Belum Dimulai' : 'Donasi Ditutup') }}
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="fundraiser-info-card">
                        <h3>Informasi Penggalang Dana</h3>

                        <a href="{{ route('profil.penggalang', $campaign->penggalangDana->slug) }}"
                            class="fundraiser-profile">
                            <img src="{{ asset('storage/' . ($campaign->penggalangDana->foto_profil ?? 'assets/logo-icon.png')) }}"
                                alt="{{ $campaign->penggalangDana->nama_penggalang }}">
                            <div>
                                <h4>
                                    {{ $campaign->penggalangDana->nama_penggalang ?? 'orangbaik.id' }}
                                    @if ($campaign->penggalangDana && $campaign->penggalangDana->verified && $campaign->penggalangDana->isEntity())
                                        <i class="bi bi-patch-check-fill" style="color: #2563eb;" title="Penggalang dana terverifikasi" aria-label="Penggalang dana terverifikasi"></i>
                                    @endif
                                </h4>
                            </div>
                        </a>
                    </div>

                    {{-- ========================================================== --}}
                    {{-- DONASI TERBARU - HANYA SETTLEMENT --}}
                    {{-- ========================================================== --}}
                    <div class="side-list-card">
                        <h3>Donasi Terbaru</h3>

                        @php
                            // Ambil hanya donasi dengan status settlement
                            $donasiSettlement = $campaign->donasi()
                                ->whereHas('pembayaran', function ($q) {
                                    $q->where('transaction_status', 'settlement');
                                })
                                ->latest()
                                ->take(3)
                                ->get();
                        @endphp

                        @if ($donasiSettlement->count() > 0)
                            @foreach ($donasiSettlement as $donasi)
                                <div class="side-list-item">
                                    <div class="avatar-circle">
                                        @if (!($donasi->is_anonim || $donasi->is_anonymous) && $donasi->user && $donasi->user->foto_profil)
                                            <img src="{{ asset('storage/' . $donasi->user->foto_profil) }}"
                                                alt="{{ $donasi->display_name }}">
                                        @else
                                            <i class="bi bi-person-fill"></i>
                                        @endif
                                    </div>
                                    <div>
                                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                            <h4 style="margin:0;">
                                                {{ $donasi->display_name }}
                                            </h4>
                                        </div>
                                        <p>Berdonasi sebesar <b>Rp {{ number_format($donasi->nominal, 0, ',', '.') }}</b></p>
                                        <span>{{ $donasi->created_at->diffForHumans() }}</span>
                                    </div>
                                </div>
                            @endforeach
                            <button type="button" class="btn-lihat-semua-donatur" id="openAllDonors">
                                <i class="bi bi-people"></i> Lihat Semua Donatur
                            </button>
                        @else
                            <img src="{{ asset('assets/donasi.png') }}" alt="Donasi Terbaru" class="icon-section">
                            <p class="text-muted">Belum ada donasi yang berhasil.</p>
                        @endif
                    </div>

                    <div class="donors-modal-overlay" id="allDonorsModal" aria-hidden="true">
                        <section class="donors-modal" role="dialog" aria-modal="true" aria-labelledby="allDonorsTitle">
                            <header class="donors-modal-header">
                                <div>
                                    <h2 id="allDonorsTitle">Semua Donatur</h2>
                                    <p>Terima kasih atas setiap dukungan kebaikan.</p>
                                </div>
                                <button type="button" class="donors-modal-close" id="closeAllDonors" aria-label="Tutup daftar donatur">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </header>
                            <div class="donors-modal-list" id="allDonorsList" aria-live="polite">
                                <div class="donors-modal-loading">Memuat daftar donatur...</div>
                            </div>
                            <div class="donors-modal-end" id="allDonorsEnd" hidden>Seluruh donatur telah ditampilkan.</div>
                        </section>
                    </div>

                    {{-- Dampak fundraiser campaign: ringkasan donasi settlement per fundraiser aktif. --}}
                    <section class="campaign-fundraiser-impact" aria-labelledby="campaignFundraiserImpactTitle">
                        <div class="campaign-fundraiser-impact-heading">
                            <div>
                                <span class="campaign-fundraiser-impact-kicker">GERAKAN KEBAIKAN</span>
                                <h2 id="campaignFundraiserImpactTitle">Fundraiser Aktif</h2>
                                <p>Kenali orang-orang yang membantu campaign ini menjangkau lebih banyak donatur.</p>
                            </div>
                            @if ($fundraiserStats->isNotEmpty())
                                <span class="campaign-fundraiser-impact-count">{{ $fundraiserStats->count() }} relawan</span>
                            @endif
                        </div>
                        @if ($fundraiserStats->isNotEmpty())
                            <div class="campaign-fundraiser-impact-list">
                                @foreach ($fundraiserStats as $stat)
                                    <article class="campaign-fundraiser-impact-item">
                                        <span class="campaign-fundraiser-impact-avatar" aria-hidden="true">{{ strtoupper(substr($stat['name'], 0, 1)) }}</span>
                                        <div class="campaign-fundraiser-impact-person">
                                            <strong class="campaign-fundraiser-impact-name">{{ $stat['name'] }}</strong>
                                            <span>{{ number_format($stat['donor_count'], 0, ',', '.') }} aksi donasi berhasil</span>
                                        </div>
                                        <div class="campaign-fundraiser-impact-total">
                                            <strong>Rp{{ number_format($stat['total_amount'], 0, ',', '.') }}</strong>
                                            <span>Donasi referral</span>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <div class="campaign-fundraiser-impact-empty">
                                <span class="campaign-fundraiser-impact-empty-icon" aria-hidden="true"><i class="bi bi-megaphone"></i></span>
                                <p>Belum ada fundraiser aktif untuk campaign ini. Jadilah yang pertama mengajak lebih banyak orang berdonasi!</p>
                            </div>
                        @endif
                    </section>

                    {{-- FUNDRAISER SECTION --}}
                    {{-- ========================================================== --}}
                    @auth
                        @php
                            $isFundraiser = $campaign->isFundraiser(Auth::id());
                            $routeSlug = $campaign->custom_slug ?? $campaign->slug;
                        @endphp

                        @if (!$isFundraiser)
                            <section class="fundraiser-join-card fundraiser-invite-card">
                                <div class="fundraiser-card-topline">
                                    <span class="fundraiser-card-icon" aria-hidden="true"><i class="bi bi-megaphone-fill"></i></span>
                                    <span class="fundraiser-card-kicker">Sebarkan lebih banyak kebaikan</span>
                                </div>
                                <h3>Yuk, bantu campaign ini menjangkau lebih banyak orang!</h3>
                                <p>Jadilah fundraiser dan bagikan tautan pribadi kamu. Setiap donasi yang masuk melalui tautan tersebut akan tercatat sebagai hasil fundraising kamu.</p>
                                <ul class="fundraiser-benefits">
                                    <li><i class="bi bi-check-circle-fill"></i><span>Punya tautan referral pribadi</span></li>
                                    <li><i class="bi bi-check-circle-fill"></i><span>Hasil donasi tercatat otomatis</span></li>
                                    <li><i class="bi bi-check-circle-fill"></i><span>Bisa dibagikan ke keluarga dan teman</span></li>
                                </ul>
                                <form action="{{ route('fundraiser.store', $routeSlug) }}" method="POST" id="fundraiserForm">
                                    @csrf
                                    <button type="submit" class="btn-fundraiser-join" id="btnJoinFundraiser"><i class="bi bi-megaphone-fill"></i> Gabung Jadi Fundraiser</button>
                                </form>
                                <small class="fundraiser-card-footnote">Tautan referral akan dibuat otomatis setelah kamu bergabung.</small>
                            </section>
                        @endif

                        @if ($isFundraiser)
                            @php
                                $fundraiser = $campaign->getFundraiserByUser(Auth::id());
                                $settledFundraiserDonations = $fundraiser->donasis()
                                    ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'));
                                $fundraiserTransactionCount = (clone $settledFundraiserDonations)->count();
                                $fundraiserRaisedTotal = (clone $settledFundraiserDonations)->sum('nominal');
                            @endphp

                            <section class="fundraiser-referral-card" id="fundraiserReferralCard">
                                <div class="fundraiser-referral-heading">
                                    <div>
                                        <span class="fundraiser-card-kicker">Fundraising aktif</span>
                                        <h3>Link fundraising kamu</h3>
                                        <p>Bagikan tautan ini agar lebih banyak orang ikut berdonasi.</p>
                                    </div>
                                    <span class="fundraiser-active-badge"><i class="bi bi-check-circle-fill"></i> Aktif</span>
                                </div>
                                <div class="fundraiser-result-stats">
                                    <div class="fundraiser-result-stat"><span>Transaksi berhasil</span><strong>{{ number_format($fundraiserTransactionCount, 0, ',', '.') }}</strong></div>
                                    <div class="fundraiser-result-stat"><span>Dana terkumpul</span><strong>Rp{{ number_format($fundraiserRaisedTotal, 0, ',', '.') }}</strong></div>
                                </div>
                                <label class="fundraiser-field-label" for="referralLink">Link referral pribadi</label>
                                <div class="referral-link-box">
                                    <input type="text" id="referralLink" value="{{ $fundraiser->referral_url }}" readonly>
                                    <button type="button" onclick="copyReferralLink()" class="btn-copy-link" aria-label="Salin link referral"><i class="bi bi-copy"></i></button>
                                </div>
                                <form action="{{ route('fundraiser.alias.update', $fundraiser) }}" method="POST" class="fundraiser-alias-form">
                                    @csrf
                                    @method('PATCH')
                                    <div class="fundraiser-alias-heading">
                                        <div>
                                            <label class="fundraiser-field-label" for="fundraiser-short-alias">Link pendek custom</label>
                                            <p>Buat alamat yang lebih ringkas dan mudah dibagikan.</p>
                                        </div>
                                        <span class="fundraiser-optional-badge">Opsional</span>
                                    </div>
                                    <div class="fundraiser-alias-input-group">
                                        <span class="fundraiser-alias-domain">{{ request()->getSchemeAndHttpHost() }}/</span>
                                        <input id="fundraiser-short-alias" name="short_alias" value="{{ $fundraiser->short_alias }}" minlength="3" maxlength="120" pattern="[A-Za-z0-9_-]+" placeholder="contoh: makan" autocomplete="off" aria-describedby="fundraiser-alias-help">
                                    </div>
                                    <button type="submit" class="btn-fundraiser-alias-save"><i class="bi bi-check2"></i> Simpan link pendek</button>
                                    @if ($fundraiser->short_referral_url)
                                        <div class="fundraiser-short-link-result">
                                            <span class="fundraiser-short-link-label"><i class="bi bi-link-45deg"></i> Link pendek kamu</span>
                                            <div class="referral-link-box">
                                                <input type="text" id="shortReferralLink" value="{{ $fundraiser->short_referral_url }}" readonly aria-label="Link pendek custom">
                                                <button type="button" onclick="copyShortReferralLink()" class="btn-copy-link" aria-label="Salin link pendek"><i class="bi bi-copy"></i></button>
                                            </div>
                                        </div>
                                    @endif
                                    <small id="fundraiser-alias-help">Boleh dikosongkan jika tidak perlu. Link referral otomatis tetap aktif. Link pendek harus unik dan akan mengarahkan donatur melalui referral kamu.</small>
                                </form>
                                <span id="sidebarReferralCode" hidden>{{ $fundraiser->referral_code }}</span>
                                <div class="referral-qr-section">
                                    @php
                                        $qrSvg = SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(180)->margin(1)->generate($fundraiser->referral_url);
                                    @endphp
                                    <div class="qr-canvas-wrapper" onclick="openFundraiserModalFromSidebar()" role="button" tabindex="0" aria-label="Perbesar QR Code referral">{!! $qrSvg !!}</div>
                                    <span class="text-hint-light">Pindai QR code untuk membuka link fundraising</span>
                                    <a class="btn-download-qr" id="btnDownloadQr" href="#" download="qr-referral-{{ $fundraiser->referral_code }}.svg"><i class="bi bi-download"></i> Download QR Code</a>
                                </div>
                            </section>
                            <section class="fundraiser-join-card joined fundraiser-joined-status">
                                <div class="fundraiser-joined-copy">
                                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                                    <div><h3>Kamu sudah menjadi fundraiser</h3><p>Terima kasih sudah ikut menyebarkan kebaikan.</p></div>
                                </div>
                                <form action="{{ route('fundraiser.destroy', $routeSlug) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-fundraiser-leave" onclick="return confirm('Yakin ingin berhenti menjadi fundraiser?')"><i class="bi bi-box-arrow-right"></i> Berhenti</button>
                                </form>
                            </section>
                        @endif
                    @endauth

                    @guest
                        <section class="fundraiser-join-card fundraiser-invite-card">
                            <div class="fundraiser-card-topline">
                                <span class="fundraiser-card-icon" aria-hidden="true"><i class="bi bi-megaphone-fill"></i></span>
                                <span class="fundraiser-card-kicker">Sebarkan lebih banyak kebaikan</span>
                            </div>
                            <h3>Jadilah bagian dari gerakan kebaikan</h3>
                            <p>Login terlebih dahulu untuk bergabung sebagai fundraiser dan mendapatkan tautan referral pribadi.</p>
                            <a href="{{ route('login') }}" class="btn-fundraiser-login"><i class="bi bi-box-arrow-in-right"></i> Login untuk bergabung</a>
                        </section>
                    @endguest

                </aside>

            </div>
        </div>

        {{-- Mobile Sticky Donation CTA Bar --}}
        <div class="mobile-sticky-cta">
            <div class="mobile-cta-info">
                <span class="mobile-cta-label">Terkumpul</span>
                <strong class="mobile-cta-val">Rp {{ number_format($totalTerkumpul ?? $campaign->terkumpul ?? 0, 0, ',', '.') }}</strong>
            </div>
            @if($campaign->isDonatable())
                <a href="{{ route('donasi.create', $campaign->getRouteSlug()) }}" class="btn-mobile-donate">
                    <span>Donasi Sekarang</span>
                </a>
            @else
                <button type="button" class="btn-mobile-donate is-disabled" disabled
                    style="background:#94a3b8; cursor:not-allowed; border:none; opacity:0.85;">
                    <span>{{ $campaign->getStatusText() === 'Berakhir' ? 'Campaign Berakhir' : 'Donasi Ditutup' }}</span>
                </button>
            @endif

        </div>

    </main>

    {{-- Lightbox --}}
    <div class="lightbox-overlay" id="lightboxOverlay">
        <button class="lightbox-close" onclick="closeLightbox()"><i class="bi bi-x-lg"></i></button>
        <button class="lightbox-prev" onclick="changeImage(-1)"><i class="bi bi-chevron-left"></i></button>
        <div class="lightbox-image-wrapper">
            <img id="lightboxImage" src="" alt="Gambar">
        </div>
        <button class="lightbox-next" onclick="changeImage(1)"><i class="bi bi-chevron-right"></i></button>
        <div class="lightbox-footer">
            <span id="lightboxCounter">1 / 1</span>
            <div class="lightbox-dots" id="lightboxDots"></div>
        </div>
    </div>

    @include('components.footer')

    {{-- ========================================================== --}}
    {{-- MODAL POP-UP FUNDRAISER --}}
    {{-- ========================================================== --}}
    <div class="modal-overlay" id="fundraiserModal">
        <div class="modal-content">
            <div class="modal-header">
                <button class="modal-close" onclick="closeFundraiserModal()">
                    <i class="bi bi-x-lg"></i>
                </button>
                <div class="modal-logo">
                    <img src="{{ asset('favicon.ico') }}" alt="orangbaik.id">
                    <span>orangbaik.id</span>
                </div>
                <h2>🎉 Selamat!</h2>
                <p class="subtitle">Anda berhasil menjadi Fundraiser</p>
            </div>
            <div class="modal-body">
                <div class="success-badge">
                    <i class="bi bi-check-circle-fill"></i>
                    Fundraiser Activated
                </div>

                <div class="fundraiser-info-modal">
                    @auth
                        <img src="{{ asset('storage/' . (Auth::user()->foto_profil ?? 'assets/logo-icon.png')) }}"
                            alt="Profile" class="fundraiser-avatar-modal">
                        <div class="fundraiser-name-modal">
                            {{ Auth::user()->name }}
                            <small>Fundraiser untuk campaign ini</small>
                        </div>
                    @endauth
                </div>

                <hr class="modal-divider">

                <div class="referral-section-title">
                    <i class="bi bi-link-45deg"></i> Link Referral Anda
                </div>
                <div class="referral-link-box-modal">
                    <input type="text" id="modalReferralLink" value="" readonly>
                    <button onclick="copyModalReferralLink()" class="btn-copy-link-modal">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>
                <small style="display:block; margin-bottom: 16px; color: #64748b; font-size: 12px;">
                    <i class="bi bi-info-circle"></i> Bagikan link ini untuk mengajak donasi
                </small>

                <div class="referral-section-title">
                    <i class="bi bi-tag"></i> Kode Referral Anda
                </div>
                <div class="referral-code-box">
                    <span class="code-label">Kode</span>
                    <span class="code-value" id="modalReferralCode">-</span>
                    <button class="btn-copy-code" onclick="copyModalReferral()">
                        <i class="bi bi-clipboard"></i> Salin
                    </button>
                </div>

                <div class="referral-section-title">
                    <i class="bi bi-qr-code"></i> QR Code Referral
                </div>
                <div class="modal-qr-wrapper" onclick="openQRFullscreen()" style="cursor: pointer;">
                    <div id="modalQrContainer">
                        <!-- QR Code akan diisi oleh JavaScript -->
                    </div>
                    <span class="text-hint-light">👆 Klik QR Code untuk lihat detail</span>
                </div>

                <div class="modal-actions">
                    <button class="btn-modal-secondary" onclick="closeFundraiserModal()">
                        <i class="bi bi-x-circle"></i> Tutup
                    </button>
                    <button class="btn-modal-primary" onclick="shareReferralLink()">
                        <i class="bi bi-share-fill"></i> Bagikan
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ========================================================== --}}
    {{-- MODAL QR CODE FULLSCREEN --}}
    {{-- ========================================================== --}}
    <div class="modal-qr-overlay" id="qrFullscreenOverlay">
        <div class="modal-qr-fullscreen">
            <button class="modal-qr-close" onclick="closeQRFullscreen()">
                <i class="bi bi-x-lg"></i>
            </button>
            <div class="modal-qr-fullscreen-content">
                <div id="qrFullscreenContainer"></div>
                <h3>QR Code Referral Anda</h3>
                <p>Minta orang lain scan QR ini untuk berdonasi lewat link referral Anda.</p>
                <div class="modal-qr-actions">
                    <button class="btn-download-qr-modal" id="btnDownloadQrFullscreen">
                        <i class="bi bi-download"></i> Download
                    </button>
                    <button class="btn-share-qr-modal" onclick="shareReferralLink()">
                        <i class="bi bi-share-fill"></i> Bagikan
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Toast Notification --}}
    <div class="toast-notification" id="toastNotification">
        <i class="bi bi-check-circle-fill"></i>
        <span id="toastMessage">Berhasil disalin!</span>
    </div>

    <script>
        window.orangbaikConfig = {
            campaignTitle: @js($campaign->judul),
            donorsUrl: @js(route('campaign.donors', $campaign->getRouteSlug())),
            prayersUrl: @js(route('campaign.prayers', $campaign->getRouteSlug())),

            fundraiser: {
                showModal: @js(
                    session('show_fundraiser_modal') &&
                    session('referral_code')
                ),
                referralCode: @js(session('referral_code')),
                referralUrl: @js(session('referral_url')),

                qrSvg: @js(
                    session('show_fundraiser_modal') &&
                    session('referral_code')
                    ? \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')
                        ->size(300)
                        ->margin(1)
                        ->generate(session('referral_url'))
                    : null
                )
            }
        };
    </script>

    <script src="{{ asset('js/analytics-beacon.js') }}" defer
        data-campaign="{{ $campaign->getRouteSlug() }}"
        data-token="{{ csrf_token() }}"
        data-endpoint="{{ route('analytics.event') }}"></script>

    <script src="{{ asset('js/campaign-show.js') }}?v={{ filemtime(public_path('js/campaign-show.js')) }}" defer></script>  

</body>

</html>
