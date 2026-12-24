/* Filter, pagination, dan aksi pada halaman yang sama diperbarui tanpa reload.
   Hanya berlaku di dalam [data-live]. Upload file dan halaman tambah/edit tetap memakai submit biasa. */
(function () {
    'use strict';
    if (!window.fetch || !window.DOMParser || !document.querySelector('[data-live]')) return;

    var busy = false;

    function sameOrigin(url) { return url.origin === location.origin; }
    function samePage(url) { return sameOrigin(url) && url.pathname === location.pathname; }
    function setBusy(state) {
        busy = state;
        document.documentElement.classList.toggle('is-live-loading', state);
    }

    function swap(html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var next = doc.querySelector('[data-live]');
        var current = document.querySelector('[data-live]');
        if (!next || !current) return false;

        document.body.classList.remove('filter-open', 'modal-open');
        current.innerHTML = next.innerHTML;

        // Badge jumlah antrean di sidebar admin ikut diperbarui.
        var badges = doc.querySelectorAll('.sidebar-nav a');
        document.querySelectorAll('.sidebar-nav a').forEach(function (link, i) {
            var old = link.querySelector('.admin-nav-badge');
            var fresh = badges[i] && badges[i].querySelector('.admin-nav-badge');
            if (old) old.remove();
            if (fresh) link.appendChild(document.importNode(fresh, true));
        });

        doc.querySelectorAll('script[data-live-script]').forEach(function (source) {
            var script = document.createElement('script');
            script.textContent = source.textContent;
            document.body.appendChild(script);
            script.remove();
        });

        document.dispatchEvent(new CustomEvent('ob:swap'));
        return true;
    }

    function load(url, options) {
        options = options || {};
        setBusy(true);
        return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
            .then(function (response) {
                var finalUrl = new URL(response.url);
                if (!response.ok || !(response.headers.get('content-type') || '').includes('text/html') || !sameOrigin(finalUrl)) {
                    throw new Error('fallback');
                }
                return response.text().then(function (html) {
                    var y = window.scrollY;
                    if (!swap(html)) throw new Error('fallback');
                    if (options.history === 'push') history.pushState({ live: true }, '', finalUrl.href);
                    if (options.history === 'replace') history.replaceState({ live: true }, '', finalUrl.href);
                    window.scrollTo({ top: y, behavior: 'instant' });
                    if (options.toList) {
                        var list = document.querySelector('[data-live] .table-wrapper, [data-live] [data-live-list]');
                        if (list && list.getBoundingClientRect().top < 0) list.scrollIntoView({ block: 'start' });
                    }
                });
            })
            .catch(function () { window.location.assign(url); })
            .then(function () { setBusy(false); });
    }

    function send(form, submitter) {
        var data = new FormData(form);
        if (submitter && submitter.name) data.append(submitter.name, submitter.value);
        setBusy(true);

        fetch(form.action, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Live': '1', 'Accept': 'text/html, application/json' }
        })
            .then(function (response) {
                if (!response.ok || !(response.headers.get('content-type') || '').includes('json')) throw new Error('fallback');
                return response.json();
            })
            .then(function (payload) {
                var target = new URL(payload.redirect, location.href);
                setBusy(false);
                if (samePage(target)) return load(target.href, { history: 'replace' });
                window.location.assign(target.href);
            })
            // Jangan kirim ulang (bisa menggandakan aksi); muat ulang agar keadaan sebenarnya terlihat.
            .catch(function () { window.location.reload(); });
    }

    // Dipasang di window (fase bubble) agar validasi dan dialog konfirmasi berjalan lebih dulu.
    window.addEventListener('submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || !form.closest('[data-live]') || form.closest('[data-no-live]') || form.method === 'dialog') return;
        if (form.target && form.target !== '_self') return;

        var submitter = event.submitter;
        var method = (form.getAttribute('method') || 'get').toLowerCase();
        var url = new URL(form.getAttribute('action') || location.href, location.href);

        if (method === 'get') {
            if (!samePage(url)) return;
            event.preventDefault();
            if (busy) return;
            url.search = new URLSearchParams(new FormData(form)).toString();
            load(url.href, { history: 'push' });
            return;
        }

        if (!sameOrigin(url) || form.querySelector('input[type="file"]') || /\/(create|edit)\/?$/.test(location.pathname)) return;
        event.preventDefault();
        if (!busy) send(form, submitter);
    });

    window.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        var link = event.target.closest('[data-live] a[href]');
        if (!link || link.closest('[data-no-live]') || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        if (link.getAttribute('href').charAt(0) === '#') return;

        var url = new URL(link.href, location.href);
        if (!samePage(url) || (url.hash && url.search === location.search)) return;
        event.preventDefault();
        if (!busy) load(url.href, { history: 'push', toList: /[?&]page=/.test(url.search) });
    });

    history.replaceState({ live: true }, '', location.href);
    window.addEventListener('popstate', function (event) {
        if (event.state && event.state.live) load(location.href);
    });
})();

/* Dropdown checklist pada filter admin (delegasi, sehingga tetap bekerja setelah konten diganti). */
(function () {
    'use strict';
    document.addEventListener('click', function (event) {
        document.querySelectorAll('.ob-check[open]').forEach(function (box) {
            if (!box.contains(event.target)) box.open = false;
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') document.querySelectorAll('.ob-check[open]').forEach(function (box) { box.open = false; });
    });
    document.addEventListener('change', function (event) {
        var box = event.target.closest('.ob-check');
        if (!box || event.target.type !== 'checkbox') return;
        var checked = box.querySelectorAll('input[type="checkbox"]:checked');
        var value = box.querySelector('.ob-check-value');
        value.textContent = !checked.length ? box.dataset.all
            : checked.length === 1 ? checked[0].parentNode.textContent.trim()
            : checked.length + ' dipilih';
        value.classList.toggle('is-set', checked.length > 0);
    });
    document.addEventListener('input', function (event) {
        if (!event.target.classList.contains('ob-check-search')) return;
        var term = event.target.value.trim().toLowerCase();
        event.target.closest('.ob-check').querySelectorAll('.ob-check-option').forEach(function (option) {
            option.hidden = option.textContent.toLowerCase().indexOf(term) === -1;
        });
    });
})();
