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


    // ---------------------------------------------------------------- per konten (diulang setelah live.js mengganti isi halaman)
    function initContent() {
        // ---------------------------------------------------------------- toast
        document.querySelectorAll('[data-toast]').forEach(function (t) {
            var close = function () { t.classList.add('is-leaving'); window.setTimeout(function () { t.remove(); }, 200); };
            var btn = t.querySelector('[data-toast-close]');
            if (btn) btn.addEventListener('click', close);
            if (t.hasAttribute('data-persist')) return;
            // Peringatan bertahan lebih lama; pause saat hover/fokus agar bisa dibaca.
            var ms = t.classList.contains('is-warning') ? 10000 : 6000, timer = window.setTimeout(close, ms);
            t.addEventListener('mouseenter', function () { window.clearTimeout(timer); });
            t.addEventListener('focusin', function () { window.clearTimeout(timer); });
        });

        // Handler inline `return confirm('...')` dikonversi ke data-confirm; bila gagal diparse, dibiarkan apa adanya.
        if (document.getElementById('dsConfirm') && typeof HTMLDialogElement === 'function') {
            document.querySelectorAll('[onsubmit*="confirm("], [onclick*="confirm("]').forEach(function (el) {
                ['onsubmit', 'onclick'].forEach(function (attr) {
                    var v = el.getAttribute(attr); var m = v && RE.exec(v);
                    if (m) { el.dataset.confirm = unescapeJs(m[2]); el.removeAttribute(attr); }
                });
            });
        }

        // Tandai tabel dengan kolom "Aksi" agar tombolnya tetap terlihat saat tabel digeser.
        document.querySelectorAll('.data-table').forEach(function (table) {
            var last = table.querySelector('thead th:last-child');
            if (last && /^(Aksi|Kelola Status)$/.test(last.textContent.trim())) table.classList.add('has-actions');
        });

        // Tombol "Kembali" dipindah ke kiri atas konten agar mudah ditemukan. Elemen dan href-nya tetap sama.
        var content = document.querySelector('.content-area');
        if (content) {
            var backs = Array.prototype.filter.call(content.querySelectorAll('a'), function (a) { return /^Kembali\b/.test(a.textContent.trim()); });
            if (backs.length) {
                var bar = document.createElement('div');
                bar.className = 'ds-backbar';
                backs.forEach(function (a) {
                    if (!a.querySelector('i')) a.insertAdjacentHTML('afterbegin', '<i class="bi bi-arrow-left" aria-hidden="true"></i>');
                    a.className = 'ds-back';
                    a.removeAttribute('style');
                    bar.appendChild(a);
                });
                content.insertBefore(bar, content.firstChild);
            }
        }
    }

    var RE = /^\s*return\s+confirm\((['"])((?:\\.|(?!\1).)*)\1\)\s*;?\s*$/;
    function unescapeJs(s) { return s.replace(/\\(['"\\])/g, '$1').replace(/\\n/g, ' '); }
    initContent();
    document.addEventListener('ob:swap', initContent);

    // ---------------------------------------------------------------- konfirmasi (menggantikan confirm() bawaan browser)
    // Handler inline `return confirm('...')` yang sudah ada dikonversi ke data-confirm; bila gagal diparse, dibiarkan apa adanya.
    var dialog = document.getElementById('dsConfirm');
    if (dialog && typeof dialog.showModal === 'function') {
        var pending = null;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('button[data-confirm], a[data-confirm], input[data-confirm]');
            if (btn && !btn.form) return;
            if (btn && btn.form) { e.preventDefault(); ask(btn.dataset.confirm, btn.form, btn); }
        });
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (f.dataset && f.dataset.confirm && !f.dataset.confirmed) { e.preventDefault(); e.stopImmediatePropagation(); ask(f.dataset.confirm, f, e.submitter); }
        }, true);
        function ask(msg, form, submitter) {
            pending = { form: form, submitter: submitter };
            document.getElementById('dsConfirmMsg').textContent = msg;
            dialog.returnValue = '';
            dialog.showModal();
        }
        dialog.addEventListener('close', function () {
            if (dialog.returnValue === 'ok' && pending) {
                var p = pending; pending = null;
                p.form.dataset.confirmed = '1';
                if (p.form.requestSubmit) { p.submitter && p.submitter.form === p.form ? p.form.requestSubmit(p.submitter) : p.form.requestSubmit(); }
                else { p.form.submit(); }
            } else { pending = null; }
        });
    }

    // Modal ber-atribut data-bs-* (Bootstrap JS tidak dimuat di admin).
    function setModal(modal, open) {
        modal.classList.toggle('is-open', open);
        modal.setAttribute('aria-hidden', String(!open));
        if (open) { var field = modal.querySelector('textarea, input:not([type="hidden"])'); if (field) field.focus(); }
    }
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-bs-toggle="modal"]');
        if (opener) { var target = document.querySelector(opener.getAttribute('data-bs-target')); if (target) setModal(target, true); return; }
        var closer = e.target.closest('[data-bs-dismiss="modal"]');
        var modal = closer ? closer.closest('.modal') : (e.target.classList.contains('modal') ? e.target : null);
        if (modal) setModal(modal, false);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('.modal.is-open').forEach(function (m) { setModal(m, false); });
    });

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
        // Form dialog (Batal/Lanjutkan) dipakai berulang tanpa reload, jangan dikunci.
        if (!(form instanceof HTMLFormElement) || form.dataset.noLoading !== undefined || form.method === 'dialog') return;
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
