// Kartu anggota keluarga untuk formulir F-1.01 yang dibuat sistem.
// Dipakai bersama halaman pengajuan dan halaman edit Kartu Keluarga (termasuk mode centang KK Baru).
// Semua pemeriksaan di sini hanya petunjuk untuk pemohon; yang mengikat ada di server.
(function () {
  'use strict';

  const MAKS = 50;
  const PERINGATAN = 30;

  function mulai() {
    const wadah = document.getElementById('anggotaWadah');
    const template = document.getElementById('anggotaTemplate');
    const btnTambah = document.getElementById('btnTambahAnggota');
    if (!wadah || !template || !btnTambah) return;

    const pesan = document.getElementById('pesanAnggota');

    function kartuSemua() {
      return wadah.querySelectorAll('.anggota-kartu');
    }

    function perbarui() {
      const kartu = kartuSemua();
      kartu.forEach(function (k, i) {
        const nomor = k.querySelector('.anggota-nomor');
        if (nomor) nomor.textContent = String(i + 1);
        // Minimal satu anggota: tombol hapus disembunyikan saat hanya tersisa satu.
        const hapus = k.querySelector('.btn-hapus-anggota');
        if (hapus) hapus.style.visibility = kartu.length > 1 ? 'visible' : 'hidden';
      });

      btnTambah.disabled = kartu.length >= MAKS;
      if (pesan) {
        if (kartu.length >= MAKS) {
          pesan.textContent = 'Batas maksimal ' + MAKS + ' anggota dalam satu permohonan sudah tercapai.';
          pesan.style.display = 'block';
        } else if (kartu.length >= PERINGATAN) {
          pesan.textContent = 'Sudah ada ' + kartu.length + ' anggota. Maksimal ' + MAKS + ' anggota per permohonan.';
          pesan.style.display = 'block';
        } else {
          pesan.style.display = 'none';
        }
      }
    }

    // Kartu terlipat hanya menampilkan satu baris ringkasan supaya daftar panjang tetap terbaca.
    function lipat(kartu, ya) {
      kartu.classList.toggle('terlipat', ya);
      const tombol = kartu.querySelector('.btn-lipat-anggota');
      if (tombol) tombol.textContent = ya ? 'Buka' : 'Lipat';
      const ringkas = kartu.querySelector('.anggota-ringkas');
      if (!ringkas || !ya) return;
      const nilai = function (nama) {
        const el = kartu.querySelector('[name="anggota_' + nama + '[]"]');
        return el ? el.value.trim() : '';
      };
      let diubah = 0;
      if (kartu.querySelector('.anggota-centang')) {
        diubah = kartu.querySelectorAll('.centang-data:checked').length;
      } else {
        kartu.querySelectorAll('.anggota-ubah input, .anggota-ubah select').forEach(function (el) {
          if (el.value.trim() !== '') diubah++;
        });
      }
      const bagian = [nilai('nama'), nilai('hubungan')].filter(Boolean);
      if (diubah) bagian.push(diubah + ' data diubah');
      ringkas.textContent = bagian.join(' · ');
    }

    function kartuValid(kartu) {
      const nama = kartu.querySelector('input[name="anggota_nama[]"]');
      if (!nama || nama.value.trim() === '') return false;
      return Array.prototype.every.call(kartu.querySelectorAll('input, select'), function (el) {
        return el.checkValidity();
      });
    }

    // Isian di kartu terlipat tidak bisa difokus browser; buka kartunya saat validasi gagal.
    wadah.addEventListener('invalid', function (e) {
      const kartu = e.target.closest('.anggota-kartu');
      if (kartu) lipat(kartu, false);
    }, true);

    function pasangKartu(kartu) {
      const tombolLipat = kartu.querySelector('.btn-lipat-anggota');
      if (tombolLipat) {
        tombolLipat.addEventListener('click', function () {
          lipat(kartu, !kartu.classList.contains('terlipat'));
        });
      }
      const toggle = kartu.querySelector('.btn-toggle-ubah');
      const panel = kartu.querySelector('.anggota-ubah');
      if (toggle && panel) {
        toggle.addEventListener('click', function () {
          const tertutup = panel.style.display === 'none';
          panel.style.display = tertutup ? 'block' : 'none';
          toggle.textContent = tertutup ? 'Sembunyikan data lainnya' : 'Ubah data lainnya';
        });
      }
      // Mode centang (KK Baru): data yang dicentang tampil dan wajib; centang dilepas = isian dikosongkan (tidak diubah).
      const daftarCentang = kartu.querySelector('.centang-daftar');
      if (daftarCentang) {
        kartu.querySelectorAll('.centang-data').forEach(function (cek) {
          cek.addEventListener('change', function () {
            const wadahIsian = kartu.querySelector('.centang-isian[data-kunci="' + cek.value + '"]');
            if (wadahIsian) {
              wadahIsian.style.display = cek.checked ? '' : 'none';
              wadahIsian.querySelectorAll('input, select').forEach(function (el) {
                el.required = cek.checked;
                if (!cek.checked) el.value = '';
              });
              if (cek.checked) {
                const pertama = wadahIsian.querySelector('input, select');
                if (pertama) pertama.focus();
              }
            }
            daftarCentang.value = Array.prototype.filter.call(kartu.querySelectorAll('.centang-data'), function (c) {
              return c.checked;
            }).map(function (c) { return c.value; }).join(',');
          });
        });
      }
      const hapus = kartu.querySelector('.btn-hapus-anggota');
      if (hapus) {
        hapus.addEventListener('click', function () {
          if (kartuSemua().length <= 1) return;
          kartu.remove();
          perbarui();
        });
      }
    }

    kartuSemua().forEach(pasangKartu);

    btnTambah.addEventListener('click', function () {
      if (kartuSemua().length >= MAKS) return;
      kartuSemua().forEach(function (k) {
        if (kartuValid(k)) lipat(k, true);
      });
      const salinan = template.content.cloneNode(true);
      const kartu = salinan.querySelector('.anggota-kartu');
      // Template dinonaktifkan agar tidak ikut terkirim; aktifkan setelah digandakan.
      kartu.querySelectorAll('[disabled]').forEach(function (el) { el.disabled = false; });
      const nama = kartu.querySelector('input[name="anggota_nama[]"]');
      if (nama) nama.required = true;
      wadah.appendChild(kartu);
      pasangKartu(kartu);
      perbarui();
      if (nama) nama.focus();
    });

    perbarui();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mulai);
  } else {
    mulai();
  }
})();
