<?php
// Blok pernyataan + tanda tangan formulir yang dibuat sistem, dipakai bersama halaman ajuan dan
// edit petugas desa serta pintu instansi KUA, AHLAK, dan ST SEHATI (akta kelahiran, akta kematian, KK). Elemen ber-id di sini dibaca
// oleh assets/js/formulir_ttd.js; pemeriksaan yang mengikat tetap ada di server tiap halaman.
// Wajib diset sebelum include: $formulirTtdNama (mis. 'F-2.01 Kematian') dan $formulirTtdEdit (bool).
// Opsional: $formulirTtdPeran (bawaan 'petugas desa'), mis. 'petugas KUA' atau 'petugas rumah sakit'.
if (!isset($formulirTtdNama)) {
    http_response_code(404);
    exit;
}
$formulirTtdNamaAman = htmlspecialchars((string)$formulirTtdNama, ENT_QUOTES, 'UTF-8');
$formulirTtdPeranAman = htmlspecialchars((string)($formulirTtdPeran ?? 'petugas desa'), ENT_QUOTES, 'UTF-8');
?>
<div id="blokFormulir" style="margin-top: 30px; padding: 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
  <h3 style="margin-top: 0; margin-bottom: 6px; color: #1f2937;">Pernyataan dan Tanda Tangan</h3>
  <p class="helper" style="margin-top: 0;">
    <?php if (!empty($formulirTtdEdit)): ?>
    Karena data berubah, Formulir <?= $formulirTtdNamaAman ?> akan dibuat ulang oleh sistem dan perlu
    ditandatangani kembali.
    <?php else: ?>
    Formulir <?= $formulirTtdNamaAman ?> dibuat otomatis oleh sistem dari isian di atas. Petugas tidak perlu
    lagi mencetak, menulis tangan, atau memotret formulir.
    <?php endif; ?>
  </p>

  <label style="display: flex; gap: 10px; align-items: flex-start; margin: 16px 0; cursor: pointer;">
    <input type="checkbox" id="pernyataanBenar" name="pernyataan_benar" value="1" required
           style="margin-top: 4px; width: 18px; height: 18px; flex-shrink: 0;"
           <?= !empty($_POST['pernyataan_benar']) ? 'checked' : '' ?>>
    <span>
      Saya selaku <?= $formulirTtdPeranAman ?> menyatakan bahwa seluruh data yang saya isi di atas adalah benar dan sesuai
      dengan dokumen asli warga, dan saya bertanggung jawab sepenuhnya atas kebenaran data tersebut.
      <span style="color:red">*</span>
    </span>
  </label>

  <div id="areaTtd" style="opacity: .5; pointer-events: none;">
    <label class="field-label">Tanda Tangan <?= ucwords($formulirTtdPeranAman) ?> (Pemohon) <span style="color:red">*</span></label>
    <p class="helper" style="margin-top: 0;">Tanda tangani di dalam kotak menggunakan jari atau tetikus.</p>
    <canvas id="kanvasTtd" width="600" height="200"
            style="width: 100%; max-width: 600px; height: auto; aspect-ratio: 3 / 1; background: #fff; border: 2px dashed #94a3b8; border-radius: 8px; touch-action: none; display: block;"></canvas>
    <input type="hidden" id="ttdPemohon" name="ttd_pemohon" value="<?= htmlspecialchars((string)($_POST['ttd_pemohon'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <div style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap;">
      <button type="button" id="btnHapusTtd" class="btn-secondary">Hapus Tanda Tangan</button>
      <button type="button" id="btnPratinjauFormulir" class="btn-secondary">Lihat Pratinjau Formulir</button>
    </div>
  </div>

  <div id="kotakPratinjau" style="display: none; margin-top: 16px;">
    <p class="helper" style="margin-top: 0;">Pratinjau formulir yang akan dikirim:</p>
    <img id="gambarPratinjau" alt="Pratinjau Formulir <?= $formulirTtdNamaAman ?>"
         style="width: 100%; border: 1px solid #cbd5e1; border-radius: 8px;">
  </div>
  <div id="pesanPratinjau" style="display: none; margin-top: 12px; padding: 12px; background: #fef2f2; border-left: 4px solid #ef4444; border-radius: 6px; color: #991b1b;"></div>
</div>
