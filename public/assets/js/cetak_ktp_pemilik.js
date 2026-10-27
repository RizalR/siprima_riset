// Kartu pemilik KTP-el (halaman Cetak KTP-el pemohon umum dan petugas desa, pengajuan dan edit).
// Setiap kartu memuat nama, NIK, dan berkas milik satu orang. Pemeriksaan di sini hanya petunjuk
// untuk pemohon; yang mengikat ada di server.
(function () {
  'use strict';

  function mulai() {
    const wadah = document.getElementById('pemilikWadah');
    const template = document.getElementById('pemilikTemplate');
    const btnTambah = document.getElementById('btnTambahPemilik');
    if (!wadah || !template) return;

    const maks = parseInt(wadah.dataset.maks || '10', 10);
    const kunciPertama = wadah.dataset.kunciPertama === '1';
    const bagianTambah = document.getElementById('bagianTambahPemilik');
    const bagianKk = document.getElementById('bagianFotoKk');
    const radio = document.querySelectorAll('input[name="satu_kk"]');
    const pesan = document.getElementById('pesanPemilik');
    const infoKuasa = document.getElementById('infoSuratKuasa');
    // Milik orang lain selalu boleh banyak kartu; radio hanya memilih mode 1 KK (tanpa surat kuasa).
    const selaluBanyak = wadah.dataset.selaluBanyak === '1';
    // Tipe slot per orang yang tidak diminta di mode 1 KK (diganti berkas di Dokumen Bersama).
    const sembunyi1Kk = (wadah.dataset.sembunyiSatuKk || 'foto_selfie').split(' ').filter(Boolean);
    let urut = 0;

    function kartu() {
      return Array.from(wadah.querySelectorAll('.pemilik-kartu'));
    }

    function modeSatuKk() {
      const dipilih = document.querySelector('input[name="satu_kk"]:checked');
      return radio.length > 0 && !!dipilih && dipilih.value === '1';
    }

    // Mode "hanya milik saya": hanya kartu pertama; sisanya disembunyikan dan dinonaktifkan agar
    // tidak ikut terkirim (nama, NIK, doc_type[], doc_owner[], dokumen[] selalu satu kesatuan per kartu).
    function modeBanyak() {
      return selaluBanyak || !radio.length || modeSatuKk();
    }

    function nonaktifkan(el, ya) {
      el.hidden = ya;
      el.querySelectorAll('input, select, textarea, button').forEach(function (x) {
        if (x.classList.contains('pemilik-pertahankan')) return;
        x.disabled = ya;
      });
    }

    // Alasan "Baru" memakai berkas KK/suket hilang KK: varian yang tidak berlaku disembunyikan dan dinonaktifkan
    // (doc_type[], doc_owner[], dokumen[] tetap satu kesatuan). Catatan ganti foto tampil bila dipilih "Ya".
    function terapkanAlasan(k) {
      const alasan = k.querySelector('.pemilik-alasan');
      const baru = !!alasan && alasan.value === 'baru';
      k.querySelectorAll('.varian-doc').forEach(function (v) {
        if ((v.dataset.varian === 'baru') === baru) v.hidden = false;
        else nonaktifkan(v, true);
      });
      const ganti = k.querySelector('.pemilik-ganti-foto');
      const catatan = k.querySelector('.catatan-ganti-foto');
      if (catatan) catatan.hidden = !(ganti && ganti.value === '1');
    }

    function perbarui() {
      const banyak = modeBanyak();
      const satuKk = modeSatuKk();
      const semua = kartu();
      semua.forEach(function (k, i) {
        const nomor = k.querySelector('.pemilik-nomor');
        if (nomor) nomor.textContent = String(i + 1);
        k.querySelectorAll('.doc-owner').forEach(function (h) { h.value = String(i); });
        const hapus = k.querySelector('.btn-hapus-pemilik');
        if (hapus) hapus.style.visibility = i === 0 ? 'hidden' : 'visible';
        nonaktifkan(k, i > 0 && !banyak);
        // Mode 1 KK: selfie per anggota / surat kuasa tidak diminta; cukup berkas di Dokumen Bersama.
        k.querySelectorAll('.file-input-group[data-doc-type]').forEach(function (g) {
          if (sembunyi1Kk.indexOf(g.dataset.docType) !== -1) nonaktifkan(g, satuKk);
        });
        terapkanAlasan(k);
      });
      if (bagianTambah) nonaktifkan(bagianTambah, !banyak);
      if (bagianKk) nonaktifkan(bagianKk, !satuKk);
      if (infoKuasa) infoKuasa.hidden = satuKk;
      const aktif = banyak ? semua.length : 1;
      if (btnTambah) btnTambah.disabled = !banyak || aktif >= maks;
      if (pesan) {
        pesan.textContent = aktif >= maks ? 'Batas maksimal ' + maks + ' pemilik KTP-el dalam satu permohonan sudah tercapai.' : '';
        pesan.style.display = aktif >= maks ? 'block' : 'none';
      }
      if (kunciPertama && semua[0]) {
        semua[0].querySelectorAll('input[name="pemilik_nama[]"], input[name="pemilik_nik[]"]').forEach(function (x) {
          x.readOnly = true;
          x.classList.add('bg-gray-100');
        });
      }
    }

    function beriIdUnik(klon) {
      const peta = {};
      klon.querySelectorAll('[id]').forEach(function (el) {
        const baru = el.id + '_n' + (++urut);
        peta[el.id] = baru;
        el.id = baru;
      });
      klon.querySelectorAll('label[for]').forEach(function (l) {
        if (peta[l.htmlFor]) l.htmlFor = peta[l.htmlFor];
      });
    }

    if (btnTambah) btnTambah.addEventListener('click', function () {
      if (kartu().length >= maks) return;
      const klon = template.content.firstElementChild.cloneNode(true);
      beriIdUnik(klon);
      wadah.appendChild(klon);
      perbarui();
      const nama = klon.querySelector('input[name="pemilik_nama[]"]');
      if (nama) nama.focus();
    });

    wadah.addEventListener('click', function (e) {
      const tombol = e.target.closest('.btn-hapus-pemilik');
      if (!tombol) return;
      const k = tombol.closest('.pemilik-kartu');
      if (!k || kartu().indexOf(k) === 0) return;
      k.remove();
      perbarui();
    });

    radio.forEach(function (r) { r.addEventListener('change', perbarui); });
    wadah.addEventListener('change', function (e) {
      if (e.target.closest('.pemilik-alasan, .pemilik-ganti-foto')) perbarui();
    });
    perbarui();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai);
  else mulai();
})();
