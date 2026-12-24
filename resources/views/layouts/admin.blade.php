<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('page-title', 'OrangBaik Admin')</title>

    {{-- ============================================================ --}}
    {{-- GLOBAL CSS (User + Admin) --}}
    {{-- ============================================================ --}}
    <link rel="stylesheet" href="{{ asset('css/global.css') }}">

    {{-- ============================================================ --}}
    {{-- ADMIN CORE CSS --}}
    {{-- ============================================================ --}}
    <link rel="stylesheet" href="{{ asset('css/admin/main.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sidebar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin/topbar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin/components.css') }}">

    {{-- ============================================================ --}}
    {{-- ADMIN PAGE-SPECIFIC CSS (dari @push('styles')) --}}
    {{-- ============================================================ --}}
    @stack('styles')

    {{-- ============================================================ --}}
    {{-- ADMIN PAGE-SPECIFIC CSS (dari @yield('page-styles')) --}}
    {{-- ============================================================ --}}
    @yield('page-styles')

    {{-- ============================================================ --}}
    {{-- FINAL ADMIN UI REFINEMENT (loaded after all page styles) --}}
    {{-- Cache-busting berdasarkan waktu modifikasi file agar browser mengambil CSS terbaru. --}}
    {{-- ============================================================ --}}
    <link rel="stylesheet" href="{{ asset('css/admin/refinement.css') }}?v={{ filemtime(public_path('css/admin/refinement.css')) }}">

    {{-- DESIGN SYSTEM v2 (evolusi, bukan rebrand) - dimuat terakhir agar konsisten di seluruh halaman admin --}}
    <link rel="stylesheet" href="{{ asset('css/admin/design-system.css') }}?v={{ filemtime(public_path('css/admin/design-system.css')) }}">

    {{-- ============================================================ --}}
    {{-- BOOTSTRAP ICONS --}}
    {{-- ============================================================ --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="admin-body">

    {{-- ============================================================ --}}
    {{-- LOGOUT MODAL --}}
    {{-- ============================================================ --}}
    <x-logout-modal />

    {{-- ============================================================ --}}
    {{-- ADMIN WRAPPER --}}
    {{-- ============================================================ --}}
    <div class="admin-wrapper">

        {{-- ========================================================== --}}
        {{-- SIDEBAR --}}
        {{-- ========================================================== --}}
        <aside class="sidebar" id="adminSidebar">

            <a href="{{ route('home') }}" class="sidebar-brand">
                <h1>OrangBaik<span>.id</span></h1>
                <p>Admin Panel</p>
            </a>

            <nav class="sidebar-nav" aria-label="Navigasi admin">

                {{-- Ringkasan --}}
                <a href="{{ route('admin.dashboard') }}"
                    class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
                    @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>

                <a href="{{ route('admin.users.index') }}"
                    class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                    <i class="bi bi-person"></i>
                    <span>User</span>
                </a>

                {{-- Penggalangan --}}
                <p class="sidebar-group-label">Penggalangan</p>

                <a href="{{ route('admin.penggalang_dana.index') }}"
                    class="{{ request()->routeIs('admin.penggalang_dana.*') ? 'active' : '' }}">
                    <i class="bi bi-people"></i>
                    <span>Penggalang Dana</span>
                    @if(isset($adminNavBadges['penggalang']) && $adminNavBadges['penggalang'] > 0)
                        <span class="admin-nav-badge">{{ $adminNavBadges['penggalang'] }}</span>
                    @endif
                </a>

                <a href="{{ route('admin.campaign.index') }}"
                    class="{{ request()->routeIs('admin.campaign.*') ? 'active' : '' }}">
                    <i class="bi bi-megaphone"></i>
                    <span>Campaign</span>
                    @if(isset($adminNavBadges['campaign']) && $adminNavBadges['campaign'] > 0)
                        <span class="admin-nav-badge">{{ $adminNavBadges['campaign'] }}</span>
                    @endif
                </a>

                <a href="{{ route('admin.fundraiser.index') }}"
                    class="{{ request()->routeIs('admin.fundraiser.*') ? 'active' : '' }}">
                    <i class="bi bi-person-hearts"></i>
                    <span>Fundraiser</span>
                </a>

                {{-- Keuangan --}}
                <p class="sidebar-group-label">Keuangan</p>

                <a href="{{ route('admin.donasi.index') }}"
                    class="{{ request()->routeIs('admin.donasi.*') ? 'active' : '' }}">
                    <i class="bi bi-wallet2"></i>
                    <span>Donasi</span>
                    @if(isset($adminNavBadges['manual_transfer']) && $adminNavBadges['manual_transfer'] > 0)
                        <span class="admin-nav-badge">{{ $adminNavBadges['donasi'] ?? $adminNavBadges['manual_transfer'] }}</span>
                    @endif
                </a>

                <a href="{{ route('admin.payment.gateway.index') }}"
                    class="{{ request()->routeIs('admin.payment.*') ? 'active' : '' }}">
                    <i class="bi bi-credit-card"></i>
                    <span>Payment</span>
                </a>

                <a href="{{ route('admin.laporan-keuangan.index') }}"
                    class="{{ request()->routeIs('admin.laporan-keuangan.*') ? 'active' : '' }}">
                    <i class="bi bi-file-earmark-bar-graph"></i>
                    <span>Laporan Keuangan</span>
                </a>

                {{-- Konten --}}
                <p class="sidebar-group-label">Konten</p>

                <a href="{{ route('admin.berita.index') }}"
                    class="{{ request()->routeIs('admin.berita.*') ? 'active' : '' }}">
                    <i class="bi bi-newspaper"></i>
                    <span>Berita</span>
                </a>

                <a href="{{ route('admin.komentar.index') }}"
                    class="{{ request()->routeIs('admin.komentar.*') ? 'active' : '' }}">
                    <i class="bi bi-chat-dots"></i>
                    <span>Komentar</span>
                    @if(isset($adminNavBadges['komentar']) && $adminNavBadges['komentar'] > 0)
                        <span class="admin-nav-badge">{{ $adminNavBadges['komentar'] }}</span>
                    @endif
                </a>

                <a href="{{ route('admin.testimoni.index') }}"
                    class="{{ request()->routeIs('admin.testimoni.*') ? 'active' : '' }}">
                    <i class="bi bi-chat-heart"></i>
                    <span>Testimoni</span>
                </a>

                <a href="{{ route('admin.filter.index') }}"
                    class="{{ request()->routeIs('admin.filter.*') ? 'active' : '' }}">
                    <i class="bi bi-funnel"></i>
                    <span>Filter</span>
                </a>

                <a href="{{ route('admin.legalitas.index') }}"
                    class="{{ request()->routeIs('admin.legalitas.*') ? 'active' : '' }}">
                    <i class="bi bi-patch-check"></i>
                    <span>Legalitas</span>
                </a>

                <a href="{{ route('admin.syarat-ketentuan.index') }}"
                    class="{{ request()->routeIs('admin.syarat-ketentuan.*') ? 'active' : '' }}">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Syarat & Ketentuan</span>
                </a>

                <a href="{{ route('admin.faq.index') }}"
                    class="{{ request()->routeIs('admin.faq.*') ? 'active' : '' }}">
                    <i class="bi bi-question-circle"></i>
                    <span>FAQ</span>
                </a>

            </nav>

            <div class="sidebar-footer">
                &copy; {{ date('Y') }} OrangBaik.id
            </div>

        </aside>

        {{-- ========================================================== --}}
        {{-- MAIN CONTENT --}}
        {{-- ========================================================== --}}
        <div class="sidebar-backdrop" id="adminSidebarBackdrop" hidden></div>

        <div class="main-content">

            {{-- ======================================================== --}}
            {{-- TOPBAR --}}
            {{-- ======================================================== --}}
            <header class="topbar">
                <div class="topbar-context">
                    <button type="button" class="topbar-menu-btn" id="adminMenuToggle"
                        aria-label="Buka menu navigasi" aria-controls="adminSidebar" aria-expanded="false">
                        <i class="bi bi-list"></i>
                    </button>
                    <div class="topbar-title">
                        <nav class="breadcrumb" aria-label="Breadcrumb">
                            <a href="{{ route('admin.dashboard') }}">Admin</a>
                            <i class="bi bi-chevron-right"></i>
                            <span>@yield('breadcrumb', trim($__env->yieldContent('page-title')) ?: 'Dashboard')</span>
                        </nav>
                        <h1>@yield('page-title', 'Dashboard Control Panel')</h1>
                    </div>
                </div>

                <div class="topbar-user">
                    <button class="topbar-user-button" type="button">

                        <div class="user-info">
                            <p class="user-name">{{ auth()->user()->name }}</p>
                            <p class="user-role">Administrator</p>
                        </div>

                        <div class="user-avatar">
                            @if (auth()->user()->foto_profil)
                                <img src="{{ asset('storage/' . auth()->user()->foto_profil) }}"
                                    alt="{{ auth()->user()->name }}" />
                            @else
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                            @endif
                        </div>

                        <i class="bi bi-chevron-down user-dropdown-icon"></i>

                    </button>

                    <div class="topbar-user-dropdown">
                        <a href="{{ route('profile.user') }}">
                            <i class="bi bi-person-circle"></i>
                            <span>Profil Saya</span>
                        </a>

                        @php
                            $penggalang = auth()->user()->penggalangDana;
                        @endphp
                        @if($penggalang && $penggalang->status === 'approved')
                            <a href="{{ route('profil.penggalang', $penggalang->slug) }}">
                                <i class="bi bi-people-fill"></i>
                                <span>Profil Penggalang</span>
                            </a>
                            <a href="{{ route('campaign.create') }}">
                                <i class="bi bi-megaphone-fill"></i>
                                <span>Tambah Campaign</span>
                            </a>
                        @endif

                        @if(auth()->user()->role === 'admin')
                            <a href="{{ route('admin.dashboard') }}">
                                <i class="bi bi-speedometer2"></i>
                                <span>Dashboard Admin</span>
                            </a>
                        @endif

                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" class="logout-trigger">
                                <i class="bi bi-box-arrow-right"></i>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            {{-- ======================================================== --}}
            {{-- CONTENT AREA --}}
            {{-- ======================================================== --}}
            <main class="content-area" data-live>

                {{-- ====================================================== --}}
                {{-- FLASH MESSAGES (Success/Error) --}}
                {{-- ====================================================== --}}
                {{-- Semua notifikasi tampil di kanan atas. Error bertahan sampai ditutup. --}}
                <div class="ds-toasts" id="dsToasts" role="region" aria-label="Notifikasi" aria-live="polite">
                    @foreach (['success' => 'bi-check-circle-fill', 'warning' => 'bi-exclamation-circle-fill', 'info' => 'bi-info-circle-fill', 'error' => 'bi-x-circle-fill'] as $type => $icon)
                        @if (session($type))
                            <div class="ds-toast is-{{ $type }}" data-toast @if($type === 'error') data-persist @endif role="{{ in_array($type, ['error', 'warning']) ? 'alert' : 'status' }}">
                                <i class="bi {{ $icon }}"></i>
                                <p>{{ session($type) }}</p>
                                <button type="button" class="ds-toast-close" data-toast-close aria-label="Tutup notifikasi">&times;</button>
                            </div>
                        @endif
                    @endforeach

                    @if ($errors->any())
                        <div class="ds-toast is-error" data-toast data-persist role="alert">
                            <i class="bi bi-x-circle-fill"></i>
                            <div class="ds-toast-body">
                                <strong>Periksa kembali isian berikut:</strong>
                                <ul>
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <button type="button" class="ds-toast-close" data-toast-close aria-label="Tutup notifikasi">&times;</button>
                        </div>
                    @endif
                </div>

                {{-- ====================================================== --}}
                {{-- PAGE CONTENT --}}
                {{-- ====================================================== --}}
                @yield('content')

            </main>

        </div>

    </div>

    {{-- ============================================================ --}}
    {{-- IMAGE PREVIEW - Universal untuk semua form admin --}}
    {{-- ============================================================ --}}
    @push('scripts')
        <script src="{{ asset('js/admin/image-preview.js') }}"></script>
    @endpush

    {{-- ============================================================ --}}
    {{-- SCRIPTS --}}
    {{-- ============================================================ --}}
    <dialog class="ds-confirm" id="dsConfirm" aria-labelledby="dsConfirmTitle">
        <form method="dialog" class="ds-confirm-box">
            <h2 id="dsConfirmTitle">Konfirmasi tindakan</h2>
            <p id="dsConfirmMsg"></p>
            <div class="ds-confirm-actions">
                <button type="submit" value="cancel" class="btn btn-secondary" autofocus>Batal</button>
                <button type="submit" value="ok" class="btn btn-danger" id="dsConfirmOk">Lanjutkan</button>
            </div>
        </form>
    </dialog>

    @stack('scripts')

    <script src="{{ asset('js/live.js') }}?v={{ filemtime(public_path('js/live.js')) }}" defer></script>

    <script src="{{ asset('js/keep-position.js') }}?v={{ filemtime(public_path('js/keep-position.js')) }}" defer></script>

    <script src="{{ asset('js/admin/admin-shell.js') }}?v={{ filemtime(public_path('js/admin/admin-shell.js')) }}" defer></script>

</body>

</html>
