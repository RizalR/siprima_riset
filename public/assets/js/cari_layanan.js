// Kolom cari layanan di halaman Ajukan Permohonan (pemohon & petugas desa), diadaptasi dari rancangan Jihan.
// Kolom tersembunyi sampai skrip ini jalan; tanpa JS semua kartu tetap tampil seperti biasa.
(function () {
    'use strict';
    var kotak = document.querySelector('[data-cari-layanan]');
    if (!kotak) return;
    var grid = document.getElementById(kotak.getAttribute('data-cari-layanan'));
    var input = kotak.querySelector('input[type="search"]');
    var hapus = kotak.querySelector('.cari-layanan__hapus');
    var info = kotak.querySelector('.cari-layanan__info');
    var kosong = document.getElementById('cariLayananKosong');
    if (!grid || !input) return;

    // Kata lain yang sering diketik pemohon, ditambahkan menurut judul kartu.
    var sinonim = [
        [/kartu keluarga/i, 'kk'],
        [/ktp/i, 'ktp e-ktp ektp kartu tanda penduduk'],
        [/kia/i, 'anak kartu anak'],
        [/pindah/i, 'mutasi datang alamat domisili'],
        [/kelahiran/i, 'lahir bayi'],
        [/kematian/i, 'meninggal wafat'],
        [/konsultasi/i, 'cek data pemutakhiran perbaikan']
    ];
    var kartu = Array.prototype.slice.call(grid.querySelectorAll('.service-card')).map(function (el) {
        var teks = el.textContent.replace(/\s+/g, ' ');
        sinonim.forEach(function (s) { if (s[0].test(teks)) teks += ' ' + s[1]; });
        return { el: el, teks: teks.toLocaleLowerCase('id') };
    });

    function perbarui() {
        var kata = input.value.trim().toLocaleLowerCase('id');
        var tampil = 0;
        kartu.forEach(function (k) {
            k.el.hidden = kata !== '' && k.teks.indexOf(kata) === -1;
            if (!k.el.hidden) tampil++;
        });
        if (hapus) hapus.hidden = kata === '';
        if (kosong) kosong.hidden = tampil > 0;
        if (info) info.textContent = kata === '' ? '' : tampil + ' layanan cocok';
    }
    function reset() {
        input.value = '';
        perbarui();
        input.focus();
    }

    kotak.hidden = false;
    input.addEventListener('input', perbarui);
    if (hapus) hapus.addEventListener('click', reset);
    if (kosong) {
        var tombolReset = kosong.querySelector('button');
        if (tombolReset) tombolReset.addEventListener('click', reset);
    }
})();
