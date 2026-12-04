// Grafik tab Hasil Survei (admin): membaca atribut data-grafik pada <canvas> lalu menggambar dengan Chart.js dari CDN
// jsDelivr (dimuat survei_rekap.php, versi dikunci + SRI). Isi data-grafik: label, nilai, labelPenuh (judul tooltip),
// maks, mendatar, responsif (batang tegak, mendatar di layar sempit), satuan, warna (satu warna atau per batang/irisan),
// tipe ('donat'), porsi (tooltip menambah persen dari total). Angka lengkap tetap ada di tabel di bawah tiap grafik,
// jadi bila CDN gagal dimuat grafik (dan tombol Simpan PNG) tidak muncul dan tabel tetap terbaca.
(function () {
    'use strict';
    if (typeof window.Chart === 'undefined') return;
    var Chart = window.Chart;
    var angka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    var redam = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var animasi = redam ? false : { duration: 700, easing: 'easeOutQuart' };

    Chart.defaults.font.family = window.getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = '#475569';

    // Latar putih di belakang grafik agar gambar PNG tidak transparan.
    var latarPutih = {
        id: 'svLatarPutih',
        beforeDraw: function (c) {
            var x = c.ctx;
            x.save();
            x.globalCompositeOperation = 'destination-over';
            x.fillStyle = '#fff';
            x.fillRect(0, 0, c.width, c.height);
            x.restore();
        }
    };

    // Warna sedikit lebih gelap untuk efek sorot (hover) batang.
    var gelap = function (hex) {
        var m = /^#([0-9a-f]{6})$/i.exec(hex || '');
        if (!m) return hex;
        var n = parseInt(m[1], 16);
        var k = function (v) { return Math.max(0, Math.round(v * 0.8)); };
        return '#' + [k(n >> 16), k((n >> 8) & 255), k(n & 255)].map(function (v) { return ('0' + v.toString(16)).slice(-2); }).join('');
    };
    var gelapSemua = function (w) { return Array.isArray(w) ? w.map(gelap) : gelap(w); };

    var tooltipDasar = {
        backgroundColor: '#0f172a',
        titleColor: '#fff',
        bodyColor: '#e2e8f0',
        titleFont: { weight: '700' },
        padding: 10,
        cornerRadius: 8,
        boxPadding: 4
    };

    // Nama file PNG: survei-<judul grafik>-<dari>_<sampai>.png, hanya huruf kecil, angka, dan tanda hubung.
    var namaFile = function (judul) {
        var ambil = function (n) { var el = document.querySelector('.filters input[name="' + n + '"]'); return el ? el.value : ''; };
        var dasar = ('survei-' + judul).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
        var periode = (ambil('dari') + '_' + ambil('sampai')).replace(/[^0-9_-]/g, '');
        return dasar + (periode.length > 1 ? '-' + periode : '') + '.png';
    };

    // Tombol "Simpan PNG" disisipkan di atas grafik setelah grafik berhasil digambar.
    var pasangTombolPng = function (grafik, kanvas, wadah) {
        var judul = kanvas.getAttribute('aria-label') || 'grafik';
        var alat = document.createElement('div');
        alat.className = 'sv-grafik-alat';
        var tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'sv-png';
        tombol.title = 'Simpan grafik sebagai gambar PNG';
        tombol.setAttribute('aria-label', 'Simpan sebagai PNG: ' + judul);
        var ikon = document.createElement('i');
        ikon.className = 'fa-solid fa-download';
        ikon.setAttribute('aria-hidden', 'true');
        tombol.appendChild(ikon);
        tombol.appendChild(document.createTextNode(' Simpan PNG'));
        tombol.addEventListener('click', function () {
            var a = document.createElement('a');
            a.href = grafik.toBase64Image('image/png', 1);
            a.download = namaFile(judul);
            document.body.appendChild(a);
            a.click();
            a.remove();
        });
        alat.appendChild(tombol);
        wadah.parentNode.insertBefore(alat, wadah);
    };

    document.querySelectorAll('canvas[data-grafik]').forEach(function (kanvas) {
        var d;
        try { d = JSON.parse(kanvas.getAttribute('data-grafik')); } catch (e) { return; }
        if (!d || !Array.isArray(d.label) || !Array.isArray(d.nilai)) return;
        var wadah = kanvas.parentElement;
        wadah.hidden = false;

        var total = d.nilai.reduce(function (s, v) { return s + (v || 0); }, 0);
        var teksNilai = function (v) {
            var t = angka.format(v) + (d.satuan || '');
            return d.porsi && total > 0 ? t + ' (' + angka.format(Math.round(v / total * 1000) / 10) + '%)' : t;
        };
        var tooltip = Object.assign({}, tooltipDasar, {
            callbacks: {
                title: function (c) { return c.length && d.labelPenuh ? d.labelPenuh[c[0].dataIndex] : (c.length ? c[0].label : ''); },
                label: function (c) { return ' ' + teksNilai(c.raw); }
            }
        });
        var grafik;

        if (d.tipe === 'donat') {
            grafik = new Chart(kanvas, {
                type: 'doughnut',
                data: { labels: d.label, datasets: [{ data: d.nilai, backgroundColor: d.warna, borderColor: '#fff', borderWidth: 2, hoverOffset: 8 }] },
                options: {
                    maintainAspectRatio: false,
                    cutout: '62%',
                    layout: { padding: 8 },
                    animation: animasi,
                    plugins: {
                        // Klik legenda menyembunyikan/menampilkan irisan (bawaan Chart.js).
                        legend: { position: 'bottom', labels: { color: '#475569', boxWidth: 12, boxHeight: 12, padding: 14, usePointStyle: true, pointStyle: 'circle', font: { size: 12, weight: '600' } } },
                        tooltip: tooltip
                    }
                },
                plugins: [latarPutih]
            });
            pasangTombolPng(grafik, kanvas, wadah);
            return;
        }

        // Batang tegak berubah mendatar bila wadah sempit agar label kategori tetap terbaca.
        var mendatar = !!d.mendatar;
        if (d.responsif && wadah.clientWidth < 560) {
            mendatar = true;
            wadah.style.height = (40 + 30 * d.label.length) + 'px';
        }
        var sumbuNilai = {
            beginAtZero: true,
            grid: { color: '#f1f5f9' },
            border: { display: false },
            ticks: { color: '#94a3b8', font: { size: 11 }, precision: d.maks ? undefined : 0, callback: function (v) { return angka.format(v); } }
        };
        if (d.maks) sumbuNilai.max = d.maks;
        var sumbuLabel = {
            grid: { display: false },
            border: { color: '#e2e8f0' },
            ticks: {
                color: '#334155',
                font: { size: 11.5, weight: '600' },
                autoSkip: false,
                // Label panjang dipendekkan di layar sempit; judul tooltip tetap memuat label lengkap.
                callback: function (v) {
                    var teks = String(this.getLabelForValue(v));
                    var batas = kanvas.clientWidth < 420 ? 16 : 34;
                    return teks.length > batas ? teks.slice(0, batas - 1) + '…' : teks;
                }
            }
        };
        var warna = d.warna || '#0b6e75';

        grafik = new Chart(kanvas, {
            type: 'bar',
            data: {
                labels: d.label,
                datasets: [{
                    data: d.nilai,
                    backgroundColor: warna,
                    hoverBackgroundColor: gelapSemua(warna),
                    borderRadius: 6,
                    borderSkipped: 'start',
                    maxBarThickness: mendatar ? 24 : 56
                }]
            },
            options: {
                indexAxis: mendatar ? 'y' : 'x',
                maintainAspectRatio: false,
                animation: animasi,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: tooltip },
                scales: mendatar ? { x: sumbuNilai, y: sumbuLabel } : { x: sumbuLabel, y: sumbuNilai }
            },
            plugins: [latarPutih]
        });
        pasangTombolPng(grafik, kanvas, wadah);
    });
})();
