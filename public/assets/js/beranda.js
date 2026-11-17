// Halaman utama ST PRIMA: animasi masuk saat scroll dan modal Portal Petugas.
// Dimuat di <head> agar kelas "js" terpasang sebelum render; tanpa JS semua konten tetap tampil.
document.documentElement.classList.add('js');

document.addEventListener('DOMContentLoaded', function () {
    var items = document.querySelectorAll('[data-reveal]');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
            });
        }, { rootMargin: '0px 0px -10% 0px', threshold: 0.1 });
        items.forEach(function (el) { io.observe(el); });
    } else {
        items.forEach(function (el) { el.classList.add('is-in'); });
    }

    // Riak dari titik sentuh pada tombol dan kartu yang bisa diklik.
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    document.addEventListener('pointerdown', function (e) {
        if (reduceMotion && reduceMotion.matches) return;
        var el = e.target.closest && e.target.closest('.btn, .btn-petugas, .info-card, .petugas-list a');
        if (!el) return;
        var r = el.getBoundingClientRect();
        var size = Math.max(r.width, r.height) * 2;
        var ripple = document.createElement('span');
        ripple.className = 'ripple';
        ripple.style.width = ripple.style.height = size + 'px';
        ripple.style.left = (e.clientX - r.left - size / 2) + 'px';
        ripple.style.top = (e.clientY - r.top - size / 2) + 'px';
        ripple.addEventListener('animationend', function () { ripple.remove(); });
        el.appendChild(ripple);
    });

    var dialog = document.getElementById('petugas-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
        document.documentElement.classList.remove('js');
        return;
    }
    document.querySelectorAll('[data-petugas-open]').forEach(function (trigger) {
        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            dialog.showModal();
        });
    });
    dialog.querySelectorAll('[data-petugas-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { dialog.close(); });
    });
    // Klik di backdrop (di luar kotak dialog) menutup; klik pada padding dialog tidak.
    dialog.addEventListener('click', function (e) {
        if (e.target !== dialog) return;
        var r = dialog.getBoundingClientRect();
        if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
    });
});
