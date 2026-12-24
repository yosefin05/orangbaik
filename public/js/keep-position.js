/* Setelah aksi (simpan, setujui, hapus, dll), kembalikan halaman ke posisi scroll terakhir. */
(function () {
    'use strict';
    var FLAG = 'ob_after_action';
    var key = 'ob_scroll:' + location.pathname + location.search;

    function read(name) { try { return window.sessionStorage.getItem(name); } catch (e) { return null; } }
    function write(name, value) { try { window.sessionStorage.setItem(name, value); } catch (e) {} }

    var actedAt = Number(read(FLAG));
    if (actedAt) {
        write(FLAG, '0');
        var y = Number(read(key));
        if (y > 0 && Date.now() - actedAt < 120000 && !location.hash) {
            window.addEventListener('load', function () { window.scrollTo({ top: y, behavior: 'instant' }); });
        }
    }

    window.addEventListener('pagehide', function () { write(key, String(window.scrollY)); });

    // Fase bubble di window: form yang dibatalkan (validasi/konfirmasi/AJAX) tidak dihitung.
    window.addEventListener('submit', function (e) {
        if (e.defaultPrevented || (e.target.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        write(FLAG, String(Date.now()));
    });
})();
