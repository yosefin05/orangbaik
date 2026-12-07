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
        <aside class="sidebar">

            <a href="{{ route('home') }}" class="sidebar-brand">
                <h1>OrangBaik<span>.id</span></h1>
                <p>Admin Panel</p>
            </a>

            <nav class="sidebar-nav">

                {{-- Dashboard --}}
                <a href="{{ route('admin.dashboard') }}"
                    class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>

                {{-- User --}}
                <a href="{{ route('admin.users.index') }}"
                    class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                    <i class="bi bi-person"></i>
                    <span>User</span>
                </a>

                {{-- Penggalang Dana --}}
                <a href="{{ route('admin.penggalang_dana.index') }}"
                    class="{{ request()->routeIs('admin.penggalang_dana.*') ? 'active' : '' }}">
                    <i class="bi bi-people"></i>
                    <span>Penggalang Dana</span>
                    @if(isset($adminNavBadges['penggalang']) && $adminNavBadges['penggalang'] > 0)
                        <span class="badge badge-red ms-auto">{{ $adminNavBadges['penggalang'] }}</span>
                    @endif
                </a>

                {{-- Campaign --}}
                <a href="{{ route('admin.campaign.index') }}"
                    class="{{ request()->routeIs('admin.campaign.*') ? 'active' : '' }}">
                    <i class="bi bi-megaphone"></i>
                    <span>Campaign</span>
                    @if(isset($adminNavBadges['campaign']) && $adminNavBadges['campaign'] > 0)
                        <span class="badge badge-yellow ms-auto">{{ $adminNavBadges['campaign'] }}</span>
                    @endif
                </a>

                {{-- Fundraiser --}}
                <a href="{{ route('admin.fundraiser.index') }}"
                    class="{{ request()->routeIs('admin.fundraiser.*') ? 'active' : '' }}">
                    <i class="bi bi-person-hearts"></i>
                    <span>Fundraiser</span>
                </a>

                {{-- Berita --}}
                <a href="{{ route('admin.berita.index') }}"
                    class="{{ request()->routeIs('admin.berita.*') ? 'active' : '' }}">
                    <i class="bi bi-newspaper"></i>
                    <span>Berita</span>
                </a>

                {{-- Komentar --}}
                <a href="{{ route('admin.komentar.index') }}"
                    class="{{ request()->routeIs('admin.komentar.*') ? 'active' : '' }}">
                    <i class="bi bi-chat-dots"></i>
                    <span>Komentar</span>
                    @if(isset($adminNavBadges['komentar']) && $adminNavBadges['komentar'] > 0)
                        <span class="badge badge-blue ms-auto">{{ $adminNavBadges['komentar'] }}</span>
                    @endif
                </a>

                {{-- DONASI --}}
                <a href="{{ route('admin.donasi.index') }}"
                    class="{{ request()->routeIs('admin.donasi.*') ? 'active' : '' }}">
                    <i class="bi bi-wallet2"></i>
                    <span>Donasi</span>
                    @if(isset($adminNavBadges['manual_transfer']) && $adminNavBadges['manual_transfer'] > 0)
                        <span class="badge badge-orange ms-auto">{{ $adminNavBadges['manual_transfer'] }}</span>
                    @endif
                </a>

                {{-- PAYMENT --}}
                <a href="{{ route('admin.payment.gateway.index') }}"
                    class="{{ request()->routeIs('admin.payment.*') ? 'active' : '' }}">
                    <i class="bi bi-credit-card"></i>
                    <span>Payment</span>
                </a>

                {{-- Filter --}}
                <a href="{{ route('admin.filter.index') }}"
                    class="{{ request()->routeIs('admin.filter.*') ? 'active' : '' }}">
                    <i class="bi bi-funnel"></i>
                    <span>Filter</span>
                </a>

                {{-- Testimoni --}}
                <a href="{{ route('admin.testimoni.index') }}"
                    class="{{ request()->routeIs('admin.testimoni.*') ? 'active' : '' }}">
                    <i class="bi bi-chat-heart"></i>
                    <span>Testimoni</span>
                </a>

                {{-- Legalitas --}}
                <a href="{{ route('admin.legalitas.index') }}"
                    class="{{ request()->routeIs('admin.legalitas.*') ? 'active' : '' }}">
                    <i class="bi bi-patch-check"></i>
                    <span>Legalitas</span>
                </a>

                {{-- Laporan Keuangan --}}
                <a href="{{ route('admin.laporan-keuangan.index') }}"
                    class="{{ request()->routeIs('admin.laporan-keuangan.*') ? 'active' : '' }}">
                    <i class="bi bi-file-earmark-bar-graph"></i>
                    <span>Laporan Keuangan</span>
                </a>

                {{-- Syarat & Ketentuan --}}
                <a href="{{ route('admin.syarat-ketentuan.index') }}"
                    class="{{ request()->routeIs('admin.syarat-ketentuan.*') ? 'active' : '' }}">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Syarat & Ketentuan</span>
                </a>

                {{-- FAQ --}}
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
        <div class="main-content">

            {{-- ======================================================== --}}
            {{-- TOPBAR --}}
            {{-- ======================================================== --}}
            <header class="topbar">
                <h1>@yield('page-title', 'Dashboard Control Panel')</h1>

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
            <main class="content-area">

                {{-- ====================================================== --}}
                {{-- FLASH MESSAGES (Success/Error) --}}
                {{-- ====================================================== --}}
                @if (session('success'))
                    <div class="alert alert-success">
                        <i class="bi bi-check-circle-fill"></i>
                        {{ session('success') }}
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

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
    @stack('scripts')

</body>

</html>
