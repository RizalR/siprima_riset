<?php
// Kartu anggota keluarga untuk formulir F-1.01 yang dibuat sistem.
// Dipakai bersama oleh kk.php (pengajuan) dan edit_kk.php (ajukan ulang).
//
// Nama/NIK/hubungan (pilihan tetap) selalu tampak; delapan field lainnya disembunyikan di balik tombol
// "Ubah data lainnya". Kosong berarti TIDAK ADA PERUBAHAN pada data tersebut.
// Mode 'centang' (KK Baru): data lainnya dipilih lewat kotak centang; yang dicentang wajib diisi
// (server: siprima_f101_terapkan_centang).

require_once __DIR__ . '/../functions/formulir_f101.php';

if (!function_exists('siprima_f101_kartu_anggota')) {
    /**
     * Menggambar satu kartu anggota.
     * $nomor null berarti kartu ini dipakai sebagai <template> untuk JS (input dinonaktifkan
     * agar tidak ikut terkirim sebelum digandakan).
     * $pengaturan (dipakai form perubahan data KK): 'nik_wajib' => bool, 'tambahan' => [key => label]
     * field teks ekstra, 'terbuka' => bool panel ubah langsung terbuka, 'centang' => bool mode kotak centang
     * (KK Baru). Kosong = perilaku F-1.01.
     */
    function siprima_f101_kartu_anggota(array $a = [], ?int $nomor = null, array $pengaturan = []): void
    {
        $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $template = $nomor === null;
        $mati = $template ? ' disabled' : '';
        $wajib = $template ? '' : ' required';
        // Input disabled tidak ikut divalidasi browser, jadi required aman dipasang di template.
        $nikWajib = !empty($pengaturan['nik_wajib']);
        $tambahan = $pengaturan['tambahan'] ?? [];

        $selects = [
            'jenis_kelamin' => siprima_f101_jenis_kelamin_options(),
            'agama' => siprima_f101_agama_options(),
            'gol_darah' => siprima_f101_gol_darah_options(),
            'pendidikan' => siprima_f101_pendidikan_options(),
            'status_kawin' => siprima_f101_status_kawin_options(),
        ];
        $labels = siprima_f101_field_opsional();

        // Nilai lama berupa teks bebas: yang sama dengan pilihan (abaikan kapital) dipetakan ke pilihan
        // baku; sisanya tetap ditampilkan sebagai "(data lama)" agar pemohon sadar harus memilih ulang.
        $hubungan = trim((string)($a['hubungan'] ?? ''));
        $hubunganLama = '';
        foreach (siprima_f101_hubungan_options() as $opsi) {
            if (strcasecmp($hubungan, $opsi) === 0) { $hubungan = $opsi; break; }
        }
        if ($hubungan !== '' && !in_array($hubungan, siprima_f101_hubungan_options(), true)) {
            $hubunganLama = $hubungan;
        }
        ?>
        <div class="anggota-kartu" style="border:1px solid #e2e8f0; border-radius:10px; padding:14px; margin-bottom:12px; background:#fff;">
          <div class="anggota-kepala" style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
            <strong style="color:#1f2937;">Anggota <span class="anggota-nomor"><?= $template ? '' : (int)$nomor ?></span></strong>
            <span class="anggota-ringkas"></span>
            <span style="display:flex; gap:6px;">
              <button type="button" class="btn-lipat-anggota">Lipat</button>
              <button type="button" class="btn-hapus-anggota" style="background:#fee2e2; color:#991b1b; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">Hapus</button>
            </span>
          </div>

          <div class="anggota-badan">
          <div class="form-grid-2 anggota-inti">
            <div>
              <label class="field-label">Nama Lengkap <span style="color:red">*</span></label>
              <input type="text" name="anggota_nama[]" class="input" value="<?= $esc($a['nama'] ?? '') ?>"
                     placeholder="Nama lengkap"<?= $wajib . $mati ?>>
            </div>
            <div>
              <label class="field-label">NIK<?= $nikWajib ? ' <span style="color:red">*</span>' : '' ?></label>
              <input type="text" name="anggota_nik[]" class="input" value="<?= $esc($a['nik'] ?? '') ?>"
                     placeholder="<?= $nikWajib ? '16 digit NIK' : '16 digit NIK (boleh dikosongkan)' ?>" maxlength="16" inputmode="numeric"
                     pattern="[0-9]{16}" title="NIK harus 16 digit angka"
                     oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 16)"<?= ($nikWajib ? ' required' : '') . $mati ?>>
            </div>
            <div>
              <label class="field-label">Hubungan Keluarga</label>
              <select name="anggota_hubungan[]" class="input"<?= $mati ?>>
                <option value="">— pilih —</option>
                <?php if ($hubunganLama !== ''): ?>
                  <option value="<?= $esc($hubunganLama) ?>" selected><?= $esc($hubunganLama) ?> (data lama)</option>
                <?php endif; ?>
                <?php foreach (siprima_f101_hubungan_options() as $opsi): ?>
                  <option value="<?= $esc($opsi) ?>" <?= $hubungan === $opsi ? 'selected' : '' ?>><?= $esc($opsi) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <?php
          // Satu isian data lainnya. Mode centang: pilihan kosong "— pilih —" dan pekerjaan memakai saran daftar baku.
          $centang = !empty($pengaturan['centang']);
          $isian = static function (string $key, string $label, string $atribut) use ($a, $selects, $tambahan, $esc, $centang): void {
              $nilai = (string)($a[$key] ?? '');
              ?>
                  <label class="field-label"><?= $esc($label) ?><?= $centang ? ' <span style="color:red">*</span>' : '' ?></label>
                  <?php if (isset($selects[$key])): ?>
                    <select name="anggota_<?= $esc($key) ?>[]" class="input"<?= $atribut ?>>
                      <option value=""><?= $centang ? '— pilih —' : '— tidak diubah —' ?></option>
                      <?php foreach ($selects[$key] as $opsi): ?>
                        <option value="<?= $esc($opsi) ?>" <?= $nilai === $opsi ? 'selected' : '' ?>><?= $esc($opsi) ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php elseif ($key === 'tanggal_lahir'): ?>
                    <input type="date" name="anggota_tanggal_lahir[]" class="input"
                           value="<?= $esc($nilai) ?>" max="<?= date('Y-m-d') ?>" min="1900-01-01"<?= $atribut ?>>
                  <?php else: ?>
                    <input type="text" name="anggota_<?= $esc($key) ?>[]" class="input"
                           value="<?= $esc($nilai) ?>" maxlength="<?= isset($tambahan[$key]) ? 100 : ($key === 'pekerjaan' ? 60 : 50) ?>"
                           <?= $centang && $key === 'pekerjaan' ? 'list="daftarPekerjaan" ' : '' ?>placeholder="<?= $centang ? ($key === 'pekerjaan' ? 'Ketik atau pilih jenis pekerjaan' : '') : 'Kosongkan bila tidak diubah' ?>"<?= $atribut ?>>
                  <?php endif; ?>
              <?php
          };
          ?>

          <?php if ($centang): ?>
          <?php
          // Mode centang (KK Baru): data yang dicentang tampil dan wajib diisi; tanpa centang = data tidak berubah.
          // Status centang dikirim lewat satu hidden per kartu supaya indeks tetap sejajar dengan anggota_nama[].
          static $datalistTercetak = false;
          if (!$template && !$datalistTercetak) {
              $datalistTercetak = true;
              echo '<datalist id="daftarPekerjaan">';
              foreach (siprima_f101_pekerjaan_saran() as $opsi) echo '<option value="' . $esc($opsi) . '">';
              echo '</datalist>';
          }
          $semua = $labels + $tambahan;
          $urutan = array_values(array_unique(array_merge(['pekerjaan', 'gol_darah', 'pendidikan'], array_keys($semua))));
          $terisi = isset($a['_dicentang'])
              ? array_values(array_intersect($urutan, explode(',', (string)$a['_dicentang'])))
              : array_values(array_filter($urutan, static fn($k) => trim((string)($a[$k] ?? '')) !== ''));
          ?>
          <div class="anggota-ubah anggota-centang" style="margin-top:12px;">
            <p class="helper" style="margin-top:0;">
              <strong>Centang data yang ingin diubah atau diisi untuk anggota ini.</strong>
              Data yang dicentang wajib diisi; bila tidak ada yang dicentang, data anggota ini tidak berubah.
            </p>
            <input type="hidden" name="anggota_dicentang[]" class="centang-daftar" value="<?= $esc(implode(',', $terisi)) ?>"<?= $mati ?>>
            <div class="centang-pilihan">
              <?php foreach ($urutan as $key): ?>
                <label style="display:flex; align-items:center; gap:10px; min-height:44px; padding:8px 10px; border:1px solid #cbd5e1; border-radius:10px; background:#fff; font-size:15px; line-height:1.25; cursor:pointer;">
                  <input type="checkbox" style="width:22px; height:22px; margin:0; flex-shrink:0; accent-color:#0b6e72;" class="centang-data" value="<?= $esc($key) ?>"<?= in_array($key, $terisi, true) ? ' checked' : '' ?><?= $mati ?>>
                  <?= $esc($semua[$key]) ?>
                </label>
              <?php endforeach; ?>
            </div>
            <div class="form-grid-2">
              <?php foreach ($urutan as $key): ?>
                <?php $aktif = in_array($key, $terisi, true); ?>
                <div class="centang-isian" data-kunci="<?= $esc($key) ?>"<?= $aktif ? '' : ' style="display:none;"' ?>>
                  <?php $isian($key, $semua[$key], ($aktif && !$template ? ' required' : '') . $mati); ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php else: ?>
          <?php
          // Panel dibuka otomatis bila sudah ada perubahan yang terisi, supaya isian tidak tersembunyi
          // setelah submit gagal.
          $adaIsi = !empty($pengaturan['terbuka']);
          foreach (array_keys($labels + $tambahan) as $k) {
              if (trim((string)($a[$k] ?? '')) !== '') { $adaIsi = true; break; }
          }
          ?>
          <button type="button" class="btn-toggle-ubah btn-secondary" style="margin-top:10px;">
            <?= $adaIsi ? 'Sembunyikan data lainnya' : 'Ubah data lainnya' ?>
          </button>

          <div class="anggota-ubah" style="margin-top:12px;<?= $adaIsi ? '' : 'display:none;' ?>">
            <p class="helper" style="margin-top:0;">
              <strong>Kosongkan yang tidak ingin diubah.</strong> Field yang dibiarkan kosong berarti
              tidak ada perubahan pada data tersebut.
            </p>
            <div class="form-grid-2">
              <?php foreach ($labels + $tambahan as $key => $label): ?>
                <div><?php $isian($key, $label, $mati); ?></div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
          </div>
        </div>
        <?php
    }
}

if (!function_exists('siprima_kk_kartu_biodata')) {
    /**
     * Kartu satu pemilik biodata (cetak_biodata): hanya nama + NIK wajib. Memakai kelas yang sama
     * dengan kartu anggota agar anggota_kk.js (tambah/hapus/lipat) berlaku tanpa perubahan.
     * $nomor null berarti kartu <template> untuk JS (input dinonaktifkan).
     */
    function siprima_kk_kartu_biodata(array $a = [], ?int $nomor = null): void
    {
        $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $template = $nomor === null;
        $mati = $template ? ' disabled' : '';
        ?>
        <div class="anggota-kartu" style="border:1px solid #e2e8f0; border-radius:10px; padding:14px; margin-bottom:12px; background:#fff;">
          <div class="anggota-kepala" style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
            <strong style="color:#1f2937;">Orang <span class="anggota-nomor"><?= $template ? '' : (int)$nomor ?></span></strong>
            <span class="anggota-ringkas"></span>
            <span style="display:flex; gap:6px;">
              <button type="button" class="btn-lipat-anggota">Lipat</button>
              <button type="button" class="btn-hapus-anggota" style="background:#fee2e2; color:#991b1b; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">Hapus</button>
            </span>
          </div>

          <div class="anggota-badan">
          <div class="form-grid-2 anggota-inti anggota-inti--biodata">
            <div>
              <label class="field-label">Nama Lengkap <span style="color:red">*</span></label>
              <input type="text" name="anggota_nama[]" class="input" value="<?= $esc($a['nama'] ?? '') ?>"
                     placeholder="Nama lengkap sesuai KK/KTP" maxlength="100" required<?= $mati ?>>
            </div>
            <div>
              <label class="field-label">NIK <span style="color:red">*</span></label>
              <input type="text" name="anggota_nik[]" class="input" value="<?= $esc($a['nik'] ?? '') ?>"
                     placeholder="16 digit NIK" maxlength="16" inputmode="numeric"
                     pattern="[0-9]{16}" title="NIK harus 16 digit angka"
                     oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 16)" required<?= $mati ?>>
            </div>
          </div>
          </div>
        </div>
        <?php
    }
}

if (!function_exists('siprima_f101_anggota_dari_post')) {
    /**
     * Menyusun ulang daftar anggota dari $_POST mentah untuk mengisi kembali form setelah submit
     * gagal. Sengaja TIDAK memvalidasi: tujuannya mengembalikan apa yang tadi diketik pemohon.
     */
    function siprima_f101_anggota_dari_post(array $post, array $kolomTambahan = []): array
    {
        $nama = $post['anggota_nama'] ?? null;
        if (!is_array($nama) || !$nama) return [];
        $kolom = array_merge(['nama', 'nik', 'hubungan'], array_keys(siprima_f101_field_opsional()), $kolomTambahan);
        $out = [];
        foreach (array_keys($nama) as $i) {
            $item = [];
            foreach ($kolom as $k) {
                $item[$k] = (string)($post['anggota_' . $k][$i] ?? '');
            }
            // Mode centang: centang yang tadi dipilih tetap tercentang, termasuk yang isiannya masih kosong.
            if (isset($post['anggota_dicentang'][$i]) && is_string($post['anggota_dicentang'][$i])) {
                $item['_dicentang'] = $post['anggota_dicentang'][$i];
            }
            $out[] = $item;
        }
        return $out;
    }
}
