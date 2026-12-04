// Kartu anak pada form KIA (pemohon umum dan petugas desa, pengajuan dan edit). Setiap kartu memuat nama, NIK,
// tanggal lahir, dan berkas milik satu anak. Pemeriksaan di sini hanya petunjuk; yang mengikat ada di server.
(function () {
  'use strict';

  function usia(tgl) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(tgl || '');
    if (!m) return null;
    const kini = new Date();
    let u = kini.getFullYear() - Number(m[1]);
    if (kini.getMonth() + 1 < Number(m[2]) || (kini.getMonth() + 1 === Number(m[2]) && kini.getDate() < Number(m[3]))) u--;
    return u;
  }

  function mulai() {
    const wadah = document.getElementById('anakWadah');
    const template = document.getElementById('anakTemplate');
    const btnTambah = document.getElementById('btnTambahAnak');
    const pesan = document.getElementById('pesanAnak');
    if (!wadah || !template) return;
    const maks = parseInt(wadah.dataset.maks || '10', 10);
    const usiaPasfoto = parseInt(wadah.dataset.usiaPasfoto || '5', 10);
    let urut = 0;

    const kartu = function () { return Array.from(wadah.querySelectorAll('.anak-kartu')); };

    // Slot pasfoto hanya untuk anak berusia >= 5 tahun; slot yang tidak berlaku dinonaktifkan agar
    // doc_type[], doc_owner[], dokumen[] tidak ikut terkirim (tetap satu kesatuan).
    function terapkanUsia(k) {
      const tgl = k.querySelector('.anak-tgl');
      const u = usia(tgl ? tgl.value : '');
      const perlu = u === null || u >= usiaPasfoto;
      k.querySelectorAll('.file-input-group[data-doc-type="pasfoto"]').forEach(function (g) {
        g.hidden = !perlu;
        g.querySelectorAll('input').forEach(function (x) { x.disabled = !perlu; });
      });
    }

    function perbarui() {
      const semua = kartu();
      semua.forEach(function (k, i) {
        const nomor = k.querySelector('.pemilik-nomor');
        if (nomor) nomor.textContent = String(i + 1);
        k.querySelectorAll('.doc-owner').forEach(function (h) { h.value = String(i); });
        const hapus = k.querySelector('.btn-hapus-pemilik');
        if (hapus) hapus.style.visibility = semua.length > 1 ? 'visible' : 'hidden';
        terapkanUsia(k);
      });
      if (btnTambah) btnTambah.disabled = semua.length >= maks;
      if (pesan) {
        pesan.textContent = semua.length >= maks ? 'Batas maksimal ' + maks + ' anak dalam satu permohonan sudah tercapai.' : '';
        pesan.style.display = semua.length >= maks ? 'block' : 'none';
      }
    }

    if (btnTambah) btnTambah.addEventListener('click', function () {
      if (kartu().length >= maks) return;
      const klon = template.content.firstElementChild.cloneNode(true);
      const peta = {};
      klon.querySelectorAll('[id]').forEach(function (el) {
        const baru = el.id + '_n' + (++urut);
        peta[el.id] = baru;
        el.id = baru;
      });
      klon.querySelectorAll('label[for]').forEach(function (l) { if (peta[l.htmlFor]) l.htmlFor = peta[l.htmlFor]; });
      wadah.appendChild(klon);
      perbarui();
      const nama = klon.querySelector('input[name="anak_nama[]"]');
      if (nama) nama.focus();
    });

    wadah.addEventListener('click', function (e) {
      const tombol = e.target.closest('.btn-hapus-pemilik');
      if (!tombol || kartu().length <= 1) return;
      tombol.closest('.anak-kartu').remove();
      perbarui();
    });
    wadah.addEventListener('change', function (e) {
      if (e.target.classList.contains('anak-tgl')) terapkanUsia(e.target.closest('.anak-kartu'));
    });
    perbarui();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai);
  else mulai();
})();
