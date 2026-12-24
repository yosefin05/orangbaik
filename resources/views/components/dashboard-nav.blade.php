{{-- Navigasi samping bersama untuk dashboard penggalang & fundraiser. --}}
@php
    $navUser = auth()->user();
    $navPenggalang = $navUser?->penggalangDana;
    $navApproved = $navPenggalang && $navPenggalang->status === 'approved';
    $active = $active ?? 'penggalang';
    $navName = $active === 'penggalang' && $navPenggalang ? $navPenggalang->nama_penggalang : $navUser?->name;
    $navRole = $active === 'penggalang' && $navPenggalang ? $navPenggalang->jenis_penggalang_label : 'Fundraiser';
    $navPhoto = $active === 'penggalang' ? $navPenggalang?->foto_profil : null;
@endphp

<aside class="ds-side">
    <div class="ds-identity">
        <span class="ds-avatar" aria-hidden="true">
            @if ($navPhoto)
                <img src="{{ asset('storage/' . $navPhoto) }}" alt="">
            @else
                {{ mb_strtoupper(mb_substr($navName ?? 'O', 0, 1)) }}
            @endif
        </span>
        <div class="ds-identity-text">
            <strong>{{ $navName }}</strong>
            <span>{{ $navRole }}</span>
        </div>
    </div>

    <nav class="ds-nav" aria-label="Navigasi dashboard">
        @if ($active === 'penggalang')
            <p class="ds-nav-label">Dashboard</p>
            <a href="#ringkasan" class="is-active"><i class="bi bi-grid-1x2" aria-hidden="true"></i> Ringkasan</a>
            <a href="#campaign"><i class="bi bi-megaphone" aria-hidden="true"></i> Campaign Saya</a>
            <a href="#donasi"><i class="bi bi-heart" aria-hidden="true"></i> Donasi Terbaru</a>
            <a href="#kabar"><i class="bi bi-newspaper" aria-hidden="true"></i> Kabar</a>

            <p class="ds-nav-label">Kelola</p>
            <a href="{{ route('campaign.create') }}"><i class="bi bi-plus-circle" aria-hidden="true"></i> Buat campaign baru</a>
            <a href="{{ route('penggalang_dana.edit', $navPenggalang->id) }}"><i class="bi bi-pencil-square" aria-hidden="true"></i> Kelola profil penggalang</a>
            <a href="{{ route('profil.penggalang', $navPenggalang->slug) }}"><i class="bi bi-person-bounding-box" aria-hidden="true"></i> Profil Publik</a>
            <a href="{{ route('fundraiser.dashboard') }}"><i class="bi bi-share" aria-hidden="true"></i> Dashboard Fundraiser</a>
        @else
            <p class="ds-nav-label">Dashboard</p>
            <a href="#ringkasan" class="is-active"><i class="bi bi-grid-1x2" aria-hidden="true"></i> Ringkasan</a>
            <a href="#campaign"><i class="bi bi-link-45deg" aria-hidden="true"></i> Campaign & tautan</a>

            <p class="ds-nav-label">Lainnya</p>
            <a href="{{ route('donasi') }}"><i class="bi bi-search-heart" aria-hidden="true"></i> Cari campaign</a>
            @if ($navApproved)
                <a href="{{ route('penggalang.dashboard') }}"><i class="bi bi-megaphone" aria-hidden="true"></i> Dashboard Penggalang</a>
            @endif
        @endif
        <a href="{{ route('profile.user') }}"><i class="bi bi-person-gear" aria-hidden="true"></i> Pengaturan akun</a>
    </nav>
</aside>

<script>
    (function () {
        var links = Array.prototype.slice.call(document.querySelectorAll('.ds-nav a[href^="#"]'));
        links.forEach(function (link) {
            link.addEventListener('click', function () {
                links.forEach(function (l) { l.classList.remove('is-active'); });
                link.classList.add('is-active');
            });
        });
    })();
</script>
