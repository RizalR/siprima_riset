<?php
// Empat isian tambahan F-2.01 kelahiran (jenis kelahiran, penolong, berat, panjang bayi) untuk
// formulir yang dibuat sistem. Dipakai halaman ajuan dan edit pintu instansi (AHLAK, ST SEHATI).
// Validasi yang mengikat tetap siprima_f201_validate_fields() di server tiap halaman.
// Wajib diset sebelum include: $f201Awal (array nilai tersimpan; kosong untuk ajuan baru).
// Opsional: $f201LabelBukti (bawaan 'surat keterangan lahir').
if (!isset($f201Awal) || !function_exists('siprima_f201_jenis_kelahiran_options')) {
    http_response_code(404);
    exit;
}
$f201Esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$f201Jenis = (string)($_POST['jenis_kelahiran'] ?? $f201Awal['jenis_kelahiran'] ?? '');
$f201Penolong = (string)($_POST['penolong_kelahiran'] ?? $f201Awal['penolong_kelahiran'] ?? '');
$f201Berat = $_POST['berat_bayi'] ?? (!empty($f201Awal['berat_bayi_gram'])
    ? number_format((int)$f201Awal['berat_bayi_gram'] / 1000, 2, ',', '') : '');
$f201Panjang = $_POST['panjang_bayi'] ?? (!empty($f201Awal['panjang_bayi_mm'])
    ? number_format((int)$f201Awal['panjang_bayi_mm'] / 10, 1, ',', '') : '');
$f201Bukti = $f201Esc($f201LabelBukti ?? 'surat keterangan lahir');
?>
<div class="form-grid-2">
  <div>
    <label class="field-label">Jenis Kelahiran <span style="color:red">*</span></label>
    <select name="jenis_kelahiran" class="select" required>
      <option value="">-- Pilih --</option>
      <?php foreach (siprima_f201_jenis_kelahiran_options() as $nilai => $teks): ?>
      <option value="<?= (int)$nilai ?>" <?= $f201Jenis === (string)$nilai ? 'selected' : '' ?>><?= $f201Esc($teks) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="field-label">Penolong Kelahiran <span style="color:red">*</span></label>
    <select name="penolong_kelahiran" class="select" required>
      <option value="">-- Pilih --</option>
      <?php foreach (siprima_f201_penolong_options() as $nilai => $teks): ?>
      <option value="<?= (int)$nilai ?>" <?= $f201Penolong === (string)$nilai ? 'selected' : '' ?>><?= $f201Esc($teks) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
</div>

<div class="form-grid-2">
  <div>
    <label class="field-label">Berat Bayi (kg) <span style="color:red">*</span></label>
    <input type="text" inputmode="decimal" name="berat_bayi" value="<?= $f201Esc($f201Berat) ?>" required class="input" placeholder="Contoh: 3,2">
    <p class="helper">Sesuai <?= $f201Bukti ?>. Gunakan koma atau titik.</p>
  </div>
  <div>
    <label class="field-label">Panjang Bayi (cm) <span style="color:red">*</span></label>
    <input type="text" inputmode="decimal" name="panjang_bayi" value="<?= $f201Esc($f201Panjang) ?>" required class="input" placeholder="Contoh: 48,5">
    <p class="helper">Sesuai <?= $f201Bukti ?>. Gunakan koma atau titik.</p>
  </div>
</div>
