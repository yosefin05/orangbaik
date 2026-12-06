<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/profile-user.css') }}">
</head>

<body>
    @include('components.header')

    @php
        $user = auth()->user()->load('penggalangDana');
        $penggalang = $user->penggalangDana;
        $penggalangStatus = $penggalang?->status;
        $avatarInitial = strtoupper(substr($user->name ?? 'U', 0, 1));

        // Statistik donasi pribadi: hanya pembayaran yang sudah settlement.
        $donasiPribadi = \App\Models\Donasi::where('user_id', $user->id)
            ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'));

        $totalDonasiPribadi = (int) (clone $donasiPribadi)->sum('nominal');
        $jumlahCampaignDidukung = (clone $donasiPribadi)
            ->distinct()
            ->count('campaign_id');

        // Statistik fundraiser hanya berasal dari keikutsertaan yang masih aktif.
        $activeFundraiserIds = \App\Models\Campaign_Fundraiser::where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('id');

        $isActiveFundraiser = $activeFundraiserIds->isNotEmpty();

        $totalDonasiFundraiser = $isActiveFundraiser
            ? (int) \App\Models\Donasi::whereIn('fundraiser_id', $activeFundraiserIds)
                ->whereHas('pembayaran', fn ($q) => $q->where('transaction_status', 'settlement'))
                ->sum('nominal')
            : 0;

        $jumlahCampaignFundraiser = $isActiveFundraiser
            ? \App\Models\Campaign_Fundraiser::whereIn('id', $activeFundraiserIds)
                ->distinct()
                ->count('campaign_id')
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




                </aside>

                {{-- ==========================================
                    MENU
                =========================================== --}}
                <div class="profile-sections">

                    {{-- AKTIVITAS PRIBADI --}}
                    <section class="profile-card profile-activity-card" aria-labelledby="personalActivityTitle">
                        <div class="profile-section-heading">
                            <div>
                                <span class="profile-section-eyebrow">RINGKASAN AKUN</span>
                                <h2 id="personalActivityTitle">Aktivitas Pribadi</h2>
                                <p>Jejak kebaikan yang kamu lakukan.</p>
                            </div>
                            <span class="profile-section-icon" aria-hidden="true">
                                @include('components.profile-icon', ['type' => 'donation'])
                            </span>
                        </div>
                        <div class="profile-metric-grid profile-personal-metrics">
                            <div class="profile-metric">
                                <span>Total donasi</span>
                                <strong>Rp{{ number_format($totalDonasiPribadi, 0, ',', '.') }}</strong>
                                <small>Donasi berhasil</small>
                            </div>
                            <div class="profile-metric">
                                <span>Campaign didukung</span>
                                <strong>{{ number_format($jumlahCampaignDidukung, 0, ',', '.') }}</strong>
                                <small>Campaign berbeda</small>
                            </div>
                        </div>
                        <a href="{{ route('riwayat.donasi') }}" class="profile-section-link">
                            Lihat riwayat donasi <span aria-hidden="true">→</span>
                        </a>
                    </section>

                    @if ($isActiveFundraiser)
                        {{-- RUANG FUNDRAISER --}}
                        <section class="profile-fundraiser-dashboard" aria-labelledby="fundraiserDashboardTitle">
                            <div class="profile-fundraiser-top">
                                <div>
                                    <span class="profile-section-eyebrow">KONTRIBUSI KEBAIKAN</span>
                                    <h2 id="fundraiserDashboardTitle">Ruang Fundraiser</h2>
                                    <p>Terima kasih sudah mengajak lebih banyak orang berbagi.</p>
                                </div>
                                <span class="profile-active-label"><span></span> Aktif</span>
                            </div>
                            <div class="profile-fundraiser-metrics">
                                <div class="profile-fundraiser-metric profile-fundraiser-total">
                                    <span>Donasi terkumpul</span>
                                    <strong>Rp{{ number_format($totalDonasiFundraiser, 0, ',', '.') }}</strong>
                                    <small>Melalui ajakanmu</small>
                                </div>
                                <div class="profile-fundraiser-metric">
                                    <span>Campaign diikuti</span>
                                    <strong>{{ number_format($jumlahCampaignFundraiser, 0, ',', '.') }}</strong>
                                    <small>Campaign aktif</small>
                                </div>
                            </div>
                            <a href="{{ route('profil.penggalang', $penggalang->slug) }}" class="profile-fundraiser-action">
                                Kelola profil penggalang dana <span aria-hidden="true">→</span>
                            </a>
                        </section>
                    @endif

                    {{-- INFORMASI PRIBADI --}}
                    <section class="profile-card">
                        <h2>Informasi Pribadi</h2>

                        <div class="profile-menu-list">

                            @if ($user->role === 'admin')
                                <a href="{{ route('admin.dashboard') }}" class="profile-menu-item">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'dashboard'])
                                    </span>
                                    <span class="menu-text">
                                        <strong>Dashboard Admin</strong>
                                        <small>Masuk ke halaman administrator</small>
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
                                    <small>Perbarui data dan foto akun</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <a href="{{ route('riwayat.donasi') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'donation'])
                                </span>
                                <span class="menu-text">
                                    <strong>Riwayat Donasi</strong>
                                    <small>Pantau donasi yang pernah kamu kirim</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            @if (!$penggalang)
                                <a href="#" class="profile-menu-item" id="openPenggalangModal">
                                    <span class="menu-icon">
                                        @include('components.profile-icon', ['type' => 'handshake'])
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
                                        @include('components.profile-icon', ['type' => 'handshake'])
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
                                        @include('components.profile-icon', ['type' => 'handshake'])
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
                                        @include('components.profile-icon', ['type' => 'handshake'])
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
                                    <small>Kenali OrangBaik.id</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <a href="{{ route('syarat.ketentuan') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'terms'])
                                </span>
                                <span class="menu-text">
                                    <strong>Syarat & Ketentuan</strong>
                                    <small>Baca aturan platform</small>
                                </span>
                                <span class="menu-arrow" aria-hidden="true"></span>
                            </a>

                            <a href="{{ route('pusat.bantuan') }}" class="profile-menu-item">
                                <span class="menu-icon">
                                    @include('components.profile-icon', ['type' => 'help'])
                                </span>
                                <span class="menu-text">
                                    <strong>Pusat Bantuan</strong>
                                    <small>Temukan jawaban dan bantuan</small>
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
                                        <small>Akhiri sesi akun</small>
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
                @include('components.profile-icon', ['type' => 'handshake'])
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
