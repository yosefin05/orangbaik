<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/profile-user.css') }}?v={{ filemtime(public_path('css/profile-user.css')) }}">
</head>

<body>
    @include('components.header')

    @php
        $user = auth()->user()->load('penggalangDana');
        $penggalang = $user->penggalangDana;
        $penggalangStatus = $penggalang?->status;
        $avatarInitial = strtoupper(substr($user->name ?? 'U', 0, 1));

        // Ringkasan donasi pribadi hanya menghitung transaksi yang sudah settlement.
        $donasiPribadi = \\App\\Models\\Donasi::where('user_id', $user->id)
            ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'));

        $totalDonasiPribadi = (int) (clone $donasiPribadi)->sum('nominal');
        $jumlahCampaignDidukung = (clone $donasiPribadi)->distinct()->count('campaign_id');

        // Ringkasan fundraiser hanya menghitung donasi yang sudah settlement.
        $activeFundraiserIds = \App\Models\Campaign_Fundraiser::where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('id');

        $isActiveFundraiser = $activeFundraiserIds->isNotEmpty();

        $totalDonasiFundraiser = $isActiveFundraiser
            ? (int) \App\Models\Donasi::whereIn('fundraiser_id', $activeFundraiserIds)
                ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'))
                ->sum('nominal')
            : 0;

    @endphp

    <main class="profile-page">
        <section class="profile-content">
            <div class="profile-container profile-layout">

                {{-- ==========================================
                    RINGKASAN PROFIL
                    Desktop: panel di kiri (sticky). Mobile: di atas.
                =========================================== --}}
                <aside class="profile-summary">

                    <div class="profile-user">
                        @if (!empty($user->foto_profil))
                            <img src="{{ asset('storage/' . $user->foto_profil) }}" class="profile-avatar"
                                alt="{{ $user->name }}">
                        @else
                            <div class="profile-avatar profile-avatar-placeholder">
                                {{ $avatarInitial }}
                            </div>
                        @endif

                        <div class="profile-user-text">
                            <h1>{{ $user->name }}</h1>
                            <p>{{ $user->email }}</p>
                        </div>
                    </div>





                    <div class="profile-quick-overview">
                        <div class="profile-quick-heading">
                            <span class="profile-quick-eyebrow">Aktivitas Pribadi</span>
                            <span class="profile-quick-caption">Ringkasan</span>
                        </div>

                        <div class="profile-quick-group">
                            <div class="profile-quick-group-title">
                                <i class="bi bi-heart-fill" aria-hidden="true"></i>
                                <span>Donasi pribadi</span>
                            </div>
                            <div class="profile-quick-stat">
                                <span>Total donasi</span>
                                <strong>Rp{{ number_format($totalDonasiPribadi, 0, ',', '.') }}</strong>
                            </div>
                            <div class="profile-quick-stat">
                                <span>Campaign didukung</span>
                                <strong>{{ number_format($jumlahCampaignDidukung, 0, ',', '.') }}</strong>
                            </div>
                            <a href="{{ route('riwayat.donasi') }}" class="profile-quick-link">
                                Riwayat donasi <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                            </a>
                        </div>

                        @if ($isActiveFundraiser)
                            <div class="profile-quick-group is-fundraiser">
                                <div class="profile-quick-group-title">
                                    <i class="bi bi-megaphone-fill" aria-hidden="true"></i>
                                    <span>Perolehan fundraiser</span>
                                    <span class="profile-quick-status"><span></span> Aktif</span>
                                </div>
                                <div class="profile-quick-stat">
                                    <span>Total donasi melalui referral</span>
                                    <strong>Rp{{ number_format($totalDonasiFundraiser, 0, ',', '.') }}</strong>
                                </div>
                            </div>
                        @endif
                    </div>

                </aside>

                {{-- ==========================================
                    MENU
                =========================================== --}}
                <div class="profile-sections">

                    {{-- INFORMASI PRIBADI --}}
                    <section class="profile-card">
                        <h2>Informasi Pribadi</h2>

                        <div class="profile-menu-list">

                            @if ($user->role === 'admin')
                                <a href="{{ route('admin.dashboard') }}" class="profile-menu-item">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'dashboard-admin'])
                                    </span>
                                    <span class="menu-text">
                                        <strong>Dashboard Admin</strong>
                                        <small>Kelola platform OrangBaik</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </a>
                                @if ($isActiveFundraiser)
                                    <a href="{{ route('fundraiser.dashboard') }}" class="profile-menu-item">
                                        <span class="menu-icon">
                                            @include('components.profile-icon', ['type' => 'fundraiser-dashboard'])
                                        </span>
                                        <span class="menu-text">
                                            <strong>Dashboard Fundraiser</strong>
                                            <small>Pantau perolehan dan aktivitas referral</small>
                                        </span>
                                        <span class="menu-arrow" aria-hidden="true"></span>
                                    </a>
                                @endif
                            @elseif ($isActiveFundraiser)
                                <a href="{{ route('fundraiser.dashboard') }}" class="profile-menu-item">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'fundraiser-dashboard'])
                                    </span>
                                    <span class="menu-text">
                                        <strong>Dashboard Fundraiser</strong>
                                        <small>Pantau perolehan dan aktivitas referral</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </a>
                            @endif

                            <a href="{{ route('profile.edit') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'user'])
                                </span>
                                <span class="menu-text">
                                    <strong>Ubah Profil</strong>
                                    <small>Data dan foto akun</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <a href="{{ route('riwayat.donasi') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'donation'])
                                </span>
                                <span class="menu-text">
                                    <strong>Riwayat Donasi</strong>
                                    <small>Donasi yang pernah dikirim</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            @if (!$penggalang)
                                <a href="#" class="profile-menu-item" id="openPenggalangModal">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'fundraiser'])
                                    </span>
                                    <span class="menu-text">
                                        <strong>Daftar sebagai Penggalang Dana</strong>
                                        <small>Ajukan akun penggalang dana</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </a>
                            @elseif ($penggalangStatus === 'pending')
                                <a href="{{ route('profil.penggalang', $penggalang->slug) }}" class="profile-menu-item">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'fundraiser'])
                                    </span>
                                    <span class="menu-text">
                                        <strong>
                                            Pengajuan
                                            <span class="badge-pending">Pending</span>
                                        </strong>
                                        <small>Menunggu verifikasi admin</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </a>
                            @elseif ($penggalangStatus === 'rejected')
                                <a href="{{ route('penggalang_dana.rejected') }}" class="profile-menu-item">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'fundraiser'])
                                        @if (!$penggalang->status_read)
                                            <span class="notif-dot"></span>
                                        @endif
                                    </span>
                                    <span class="menu-text">
                                        <strong>Pengajuan Ditolak</strong>
                                        <small>Periksa detail pengajuan</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </a>
                            @elseif ($penggalangStatus === 'approved')
                            <a href="{{ route('profil.penggalang', $penggalang->slug) }}" class="profile-menu-item">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'fundraiser'])
                                        @if (!$penggalang->status_read)
                                            <span class="notif-dot"></span>
                                        @endif
                                    </span>
                                    <span class="menu-text">
                                        <strong>Profil Penggalang Dana</strong>
                                        <small>Lihat profil dan aktivitas penggalangan</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </a>
                            @endif

                        </div>
                    </section>

                    {{-- LAINNYA --}}
                    <section class="profile-card">
                        <h2>Lainnya</h2>

                        <div class="profile-menu-list">

                            <a href="{{ route('tentang') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'info'])
                                </span>
                                <span class="menu-text">
                                    <strong>Tentang Kami</strong>
                                    <small>Tentang platform</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <a href="{{ route('syarat.ketentuan') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'terms'])
                                </span>
                                <span class="menu-text">
                                    <strong>Syarat & Ketentuan</strong>
                                    <small>Aturan penggunaan</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <a href="{{ route('pusat.bantuan') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'help'])
                                </span>
                                <span class="menu-text">
                                    <strong>Pusat Bantuan</strong>
                                    <small>Jawaban dan bantuan</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <form action="{{ route('logout') }}" method="POST" class="logout-form">
                                @csrf
                                <button type="submit" class="profile-menu-item logout-button logout-trigger">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'logout'])
                                    </span>
                                    <span class="menu-text">
                                        <strong>Logout</strong>
                                        <small>Keluar dari akun</small>
                                    </span>
                                    <span class="menu-arrow" aria-hidden="true"></span>
                                </button>
                            </form>

                        </div>
                    </section>

                </div>
            </div>
        </section>
    </main>

    {{-- ==========================================
        MODAL: DAFTAR PENGGALANG DANA
        Desktop: dialog di tengah. Mobile: bottom sheet.
    =========================================== --}}
    <div class="modal-overlay" id="penggalangModal">
        <div class="penggalang-modal" role="dialog" aria-modal="true" aria-labelledby="penggalangTitle">
            <span class="modal-icon" aria-hidden="true">
                @include('components.profile-icon', ['type' => 'fundraiser'])
            </span>

            <h2 id="penggalangTitle">Daftar Penggalang Dana</h2>
            <p>Pilih jenis akun penggalang dana.</p>

            <div class="modal-buttons">
                <a href="{{ route('verifikasi.penggalang') }}" class="btn-individu">
                    <i class="bi bi-person me-2"></i> Individu
                </a>
                <a href="{{ route('penggalang_dana.organisasi.create', ['type' => 'organisasi']) }}" class="btn-organisasi">
                    <i class="bi bi-building me-2"></i> Organisasi
                </a>
                <a href="{{ route('penggalang_dana.organisasi.create', ['type' => 'yayasan_lembaga']) }}" class="btn-organisasi">
                    <i class="bi bi-bank me-2"></i> Yayasan / Lembaga
                </a>
                <a href="{{ route('penggalang_dana.organisasi.create', ['type' => 'komunitas']) }}" class="btn-organisasi">
                    <i class="bi bi-people me-2"></i> Komunitas
                </a>
            </div>

            <button type="button" class="btn-close" id="closePenggalangModal">Batal</button>
        </div>
    </div>

    @include('components.footer')

    <script src="{{ asset('js/header.js') }}"></script>
    <script src="{{ asset('js/profile-user.js') }}"></script>
</body>
</html>
