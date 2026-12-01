<div class="mobile-splash" id="mobileSplash" aria-hidden="true">
    <img src="{{ asset('assets/logo-biru.png') }}" alt="OrangBaik.id">
</div>

<script>
    (function () {
        const splash = document.getElementById('mobileSplash');
        if (!splash) return;

        const isMobile = window.matchMedia && window.matchMedia('(max-width: 767px)').matches;
        const isStandalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
            || window.navigator.standalone === true;

        if (!isMobile || !isStandalone) {
            splash.remove();
            return;
        }

        let shownThisSession = false;
        try {
            shownThisSession = window.sessionStorage.getItem('orangbaik-splash-shown') === '1';
            if (!shownThisSession) window.sessionStorage.setItem('orangbaik-splash-shown', '1');
        } catch (error) {
            // If storage is unavailable, do not risk showing the splash repeatedly.
            splash.remove();
            return;
        }

        if (shownThisSession) {
            splash.remove();
            return;
        }

        splash.classList.add('is-visible');
        splash.setAttribute('aria-hidden', 'false');

        window.setTimeout(function () {
            splash.classList.add('is-hidden');
        }, 850);

        window.setTimeout(function () {
            splash.remove();
        }, 1150);
    })();
</script>
