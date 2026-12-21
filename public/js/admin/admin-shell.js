/* Admin shell: sidebar collapse (desktop), drawer (mobile), dropdown aksesibel, state loading form.
   Tidak mengubah perilaku form/upload/modal yang sudah ada. */
(function () {
    'use strict';
    var body = document.body;
    var toggle = document.getElementById('adminMenuToggle');
    var sidebar = document.getElementById('adminSidebar');
    var backdrop = document.getElementById('adminSidebarBackdrop');
    var KEY = 'ob_admin_sidebar_collapsed';
    var mobile = window.matchMedia('(max-width: 860px)');

    function store(get, v) { try { return get ? window.localStorage.getItem(KEY) : window.localStorage.setItem(KEY, v); } catch (e) { return null; } }

    // Tooltip native untuk mode collapsed
    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-nav a').forEach(function (a) {
            var label = a.querySelector('span');
            if (label && !a.hasAttribute('title')) a.setAttribute('title', label.textContent.trim());
        });
    }

    function setDrawer(open) {
        body.classList.toggle('drawer-open', open);
        if (backdrop) backdrop.hidden = !open;
        if (toggle) {
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
        }
    }
    function setCollapsed(collapsed) {
        body.classList.toggle('sidebar-collapsed', collapsed);
        if (toggle) {
            toggle.setAttribute('aria-expanded', String(!collapsed));
            toggle.setAttribute('aria-label', collapsed ? 'Perluas menu samping' : 'Ciutkan menu samping');
        }
    }

    function init() {
        setDrawer(false);
        if (mobile.matches) { body.classList.remove('sidebar-collapsed'); }
        else { setCollapsed(store(true) === '1'); }
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            if (mobile.matches) { setDrawer(!body.classList.contains('drawer-open')); }
            else { var next = !body.classList.contains('sidebar-collapsed'); setCollapsed(next); store(false, next ? '1' : '0'); }
        });
    }
    if (backdrop) backdrop.addEventListener('click', function () { setDrawer(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setDrawer(false); closeUser(); } });
    if (sidebar) sidebar.addEventListener('click', function (e) { if (mobile.matches && e.target.closest('a')) setDrawer(false); });
    (mobile.addEventListener ? mobile.addEventListener.bind(mobile, 'change') : mobile.addListener.bind(mobile))(init);
    init();

    // Dropdown profil: tetap hover (CSS), tambah klik/keyboard untuk sentuh & aksesibilitas.
    var user = document.querySelector('.topbar-user');
    var userBtn = document.querySelector('.topbar-user-button');
    function closeUser() { if (user) { user.classList.remove('is-open'); if (userBtn) userBtn.setAttribute('aria-expanded', 'false'); } }
    if (user && userBtn) {
        userBtn.setAttribute('aria-haspopup', 'true');
        userBtn.setAttribute('aria-expanded', 'false');
        userBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = user.classList.toggle('is-open');
            userBtn.setAttribute('aria-expanded', String(open));
        });
        document.addEventListener('click', function (e) { if (!user.contains(e.target)) closeUser(); });
    }

    // Loading state & cegah double-submit. Dipasang di fase bubble: bila handler lain (mis. modal konfirmasi)
    // sudah preventDefault, form tidak ditandai loading. Tombol TIDAK di-disable agar name/value tetap terkirim.
    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        var form = e.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.noLoading !== undefined) return;
        if (form.dataset.submitting === '1') { e.preventDefault(); return; }
        form.dataset.submitting = '1';
        var btn = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        if (btn && btn.tagName === 'BUTTON') btn.classList.add('is-loading');
        // Aman bila navigasi dibatalkan (mis. download atau validasi browser): izinkan submit ulang.
        window.setTimeout(function () { form.dataset.submitting = '0'; if (btn) btn.classList.remove('is-loading'); }, 15000);
    });
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) document.querySelectorAll('form[data-submitting="1"]').forEach(function (f) { f.dataset.submitting = '0'; f.querySelectorAll('.is-loading').forEach(function (b) { b.classList.remove('is-loading'); }); });
    });
})();
