// Halaman utama ST PRIMA: dropdown Portal Petugas & menu HP (<details>), tautan footer pembuka Portal,
// dan penanda menu aktif saat menggulir. Tanpa JavaScript, <details> tetap bisa dibuka-tutup.
document.addEventListener('DOMContentLoaded', function () {
    var panel = Array.prototype.slice.call(document.querySelectorAll('details[data-tutup-luar]'));
    var portal = document.querySelector('details.portal');
    var menuHp = document.querySelector('details.menu-hp');

    // Membuka satu panel menutup panel lain.
    panel.forEach(function (d) {
        d.addEventListener('toggle', function () {
            if (!d.open) return;
            panel.forEach(function (lain) { if (lain !== d) lain.open = false; });
        });
    });
    // Klik di luar panel atau tombol Escape menutup panel yang terbuka.
    document.addEventListener('click', function (e) {
        panel.forEach(function (d) { if (d.open && !d.contains(e.target)) d.open = false; });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        panel.forEach(function (d) {
            if (!d.open) return;
            d.open = false;
            var s = d.querySelector('summary');
            if (s) s.focus();
        });
    });
    // Menu HP tertutup setelah memilih tujuan.
    if (menuHp) {
        menuHp.querySelectorAll('.panel-menu a').forEach(function (a) {
            a.addEventListener('click', function () { menuHp.open = false; });
        });
    }

    // Tautan "Portal Petugas" di footer: gulir ke atas lalu buka dropdown.
    document.querySelectorAll('[data-portal-open]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (!portal) return;
            e.preventDefault();
            e.stopPropagation();
            window.scrollTo({ top: 0, behavior: 'smooth' });
            portal.open = true;
            var s = portal.querySelector('summary');
            if (s) s.focus({ preventScroll: true });
        });
    });

    // Penanda menu aktif sesuai seksi yang sedang terlihat.
    var tautan = document.querySelectorAll('.nav-link');
    var seksi = Array.prototype.map.call(tautan, function (a) {
        return document.getElementById(a.getAttribute('href').slice(1));
    }).filter(Boolean);
    if ('IntersectionObserver' in window && seksi.length) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                var id = '#' + entry.target.id;
                tautan.forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('href') === id); });
            });
        }, { rootMargin: '-35% 0px -55% 0px', threshold: 0 });
        seksi.forEach(function (s) { io.observe(s); });
    }
});
