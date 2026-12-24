@props(['title', 'fallback' => null])

<header class="ob-mobile-detail-topbar" data-ob-mobile-detail-topbar>
    <a href="{{ $fallback ?: route('home') }}" class="ob-mobile-detail-back" data-ob-mobile-detail-back aria-label="Kembali">
        <i class="bi bi-chevron-left" aria-hidden="true"></i>
    </a>
    <p class="ob-mobile-detail-title">{{ $title }}</p>
</header>

<script>
    (function () {
        var topbar = document.querySelector('[data-ob-mobile-detail-topbar]');
        if (!topbar || topbar.dataset.initialized === 'true') return;
        topbar.dataset.initialized = 'true';

        var back = topbar.querySelector('[data-ob-mobile-detail-back]');
        if (back) {
            back.addEventListener('click', function (event) {
                if (window.history.length > 1) {
                    event.preventDefault();
                    window.history.back();
                }
            });
        }

        var sync = function () {
            topbar.classList.toggle('is-solid', window.scrollY > 32);
        };

        window.addEventListener('scroll', sync, { passive: true });
        window.addEventListener('resize', sync);
        sync();
    })();
</script>
