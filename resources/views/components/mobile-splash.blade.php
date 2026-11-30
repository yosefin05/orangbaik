<div class="mobile-splash" id="mobileSplash" aria-hidden="true">
    <img src="{{ asset('assets/logo-biru.png') }}" alt="OrangBaik.id">
</div>

<script>
    (function () {
        const splash = document.getElementById('mobileSplash');
        if (!splash) return;

        window.setTimeout(function () {
            splash.classList.add('is-hidden');
        }, 850);

        window.setTimeout(function () {
            splash.remove();
        }, 1150);
    })();
</script>
