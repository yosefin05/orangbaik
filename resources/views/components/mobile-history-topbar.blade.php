@props(['title', 'fallback' => null])

<header class="ob-history-topbar">
    <div class="ob-history-topbar-inner">
        <a class="ob-history-topbar-back" href="{{ $fallback ?: route('home') }}" aria-label="Kembali">
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </a>
        <div class="ob-history-topbar-text">
            <h1 class="ob-history-topbar-title">{{ $title }}</h1>
        </div>
    </div>
</header>
