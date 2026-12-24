/* First-party analytics: hanya mengirim donate_button_click. Tanpa fingerprinting, tanpa data pribadi. */
(function () {
    var s = document.currentScript;
    if (!s || !window.fetch) return;
    var campaign = s.getAttribute('data-campaign');
    var token = s.getAttribute('data-token');
    var url = s.getAttribute('data-endpoint');
    if (!campaign || !token || !url) return;

    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href*="/bayar"]');
        if (!a) return;
        var body = new FormData();
        body.append('event', 'donate_button_click');
        body.append('campaign', campaign);
        body.append('_token', token);
        // keepalive agar request tetap terkirim saat halaman berpindah ke form donasi.
        fetch(url, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin' }).catch(function () {});
    }, true);
})();
