<?php
// Panduan bergambar cara mengajukan Cetak KTP-el (dilipat agar form tidak terdorong ke bawah).
// Dipakai di ktp_pilih_jenis.php dan petugas_desa_cetak_ktp.php (yang terakhir mengisi $panduan_varian = 'petugas').
?>
<style>
  .panduan-ktp { margin: 0 0 20px; border: 1px solid #bfdbfe; border-radius: 12px; background: #eff6ff; }
  .panduan-ktp > summary { cursor: pointer; padding: 14px 18px; min-height: 48px; font-size: 16px; font-weight: 700; color: #1d4ed8; }
  .panduan-ktp__isi { padding: 0 18px 18px; text-align: center; }
  .panduan-ktp__isi p { margin: 0 0 12px; font-size: 14px; color: #334155; }
  .panduan-ktp__isi img { display: block; width: 100%; max-width: 560px; height: auto; margin: 0 auto; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; }
  @media (min-width: 900px) { .panduan-ktp__isi img { max-width: 1100px; } }
</style>
<?php $panduanBerkas = ($panduan_varian ?? '') === 'petugas' ? 'panduan_cetak_ktp_petugas' : 'panduan_cetak_ktp'; ?>
<details class="panduan-ktp">
  <summary>&#128214; Panduan: cara mengajukan Cetak KTP-el (lihat gambar)</summary>
  <div class="panduan-ktp__isi">
    <p>Ketuk gambar untuk memperbesar.</p>
    <a href="../assets/<?= $panduanBerkas ?>_pc.png?v=20261102-3" target="_blank" rel="noopener">
      <picture>
        <source media="(min-width: 900px)" srcset="../assets/<?= $panduanBerkas ?>_pc.png?v=20261102-3">
        <img src="../assets/<?= $panduanBerkas ?>.png?v=20261102-3" alt="Panduan lima langkah mengajukan Cetak KTP-el di ST PRIMA" loading="lazy">
      </picture>
    </a>
  </div>
</details>
