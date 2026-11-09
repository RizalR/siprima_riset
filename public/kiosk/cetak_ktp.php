<?php
// Kiosk: formulir Cetak KTP-el tanpa unggahan. Aturan jenis, 1 KK, dan alasan sama dengan public/user/cetak_ktp.php;
// berkas asli diperiksa operator di loket (siprima_cetak_ktp_berkas_fisik). Permohonan dan tugas nomor antrian EKTP
// disimpan dalam satu transaksi. Permohonan baru sah bila nomor terbit: nomor gagal = permohonan dihapus
// (kiosk_batalkan_ktp_gagal), nomor terbit = kehadiran dikonfirmasi otomatis (kiosk_hadir_otomatis).
require_once '../error_handler.php';
require_once '../../app/middleware/kiosk_only.php';
require_once __DIR__ . '/../functions/cetak_ktp.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';
require_once __DIR__ . '/../../app/config/layanan_aktif.php';

$user_id = (int)$_SESSION['id_user'];

$jenis_raw = $_POST['jenis'] ?? $_GET['jenis'] ?? null;
if (!is_string($jenis_raw) || !isset(siprima_cetak_ktp_jenis_options()[$jenis_raw])) {
    header('Location: ktp_jenis.php');
    exit;
}
$jenis = siprima_cetak_ktp_jenis_normalize($jenis_raw);
if (!layanan_aktif_is('umum', 'cetak_ktp', $jenis)) {
    $_SESSION['kiosk_pesan'] = 'Layanan ' . CETAK_KTP_LABEL_LAYANAN . ' (' . siprima_cetak_ktp_jenis_label($jenis) . ') sementara tidak tersedia.';
    header('Location: index.php');
    exit;
}
$milik_sendiri = $jenis === 'milik_sendiri';
$satu_kk = ($_POST['satu_kk'] ?? '0') === '1';
// Milik sendiri tanpa anggota: pemilik hanya pemohon, kartu lain di POST diabaikan.
$hanya_akun = $milik_sendiri && !$satu_kk;

$errors = [];
$selected_kecamatan = (int)($_POST['id_kecamatan'] ?? 0);
$selected_desa = (int)($_POST['id_desa'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));
    $errors = kiosk_validasi_pemohon($_POST, $pemohon);
    // Milik sendiri: pemilik ke-1 selalu pemohon (seperti akun pada form web).
    $akun = $pemohon !== null ? ['nama' => $pemohon['nama'], 'nik' => $pemohon['nik']] : ['nama' => '', 'nik' => ''];
    $errPemilik = siprima_cetak_ktp_pemilik_validasi($_POST, $akun, $milik_sendiri, $hanya_akun, $daftar_pemilik, true);
    // Pesan "data akun" tidak relevan di kiosk; kesalahan nama/NIK pemohon sudah disebut di atas.
    $errors = array_merge($errors, array_filter($errPemilik, static fn($e) => !str_starts_with($e, 'Nama/NIK pada akun')));
    if (!$milik_sendiri && $pemohon !== null && in_array($pemohon['nik'], array_column($daftar_pemilik ?? [], 'nik'), true)) {
        $errors[] = 'NIK pemohon sama dengan pemilik KTP-el. Jika KTP-el milik Anda sendiri, pilih Milik Sendiri.';
    }
    $keterangan = $keterangan === '' ? 'Diajukan via Kiosk kantor' : 'Diajukan via Kiosk kantor: ' . $keterangan;
    $errors = array_merge($errors, siprima_cetak_ktp_validasi_keterangan($keterangan));

    $nama_kecamatan = '';
    $nama_desa = '';
    if ($selected_kecamatan <= 0) $errors[] = 'Kecamatan wajib dipilih.';
    if ($selected_desa <= 0) $errors[] = 'Desa wajib dipilih.';
    if ($selected_kecamatan > 0 && $selected_desa > 0) {
        $qw = $koneksi->prepare("SELECT k.nama_kecamatan, d.nama_desa
            FROM tb_desa d JOIN tb_kecamatan k ON d.kecamatan_id = k.id
            WHERE d.id = ? AND k.id = ?");
        $qw->bind_param("ii", $selected_desa, $selected_kecamatan);
        $qw->execute();
        $rw = $qw->get_result()->fetch_assoc();
        $qw->close();
        if ($rw) {
            $nama_kecamatan = $rw['nama_kecamatan'];
            $nama_desa = $rw['nama_desa'];
        } else {
            $errors[] = 'Desa tidak sesuai dengan kecamatan yang dipilih.';
        }
    }

    if (empty($errors)) {
        $daftarJson = json_encode($daftar_pemilik, JSON_UNESCAPED_UNICODE);
        $satuKkInt = $satu_kk ? 1 : 0;
        $nama_pemilik = (string)$daftar_pemilik[0]['nama'];
        $nik_pemilik = (string)$daftar_pemilik[0]['nik'];
        try {
            $koneksi->begin_transaction();
            $stmt = $koneksi->prepare("INSERT INTO tb_cetak_ktp
                (id_user, id_kecamatan, id_desa, nama_pemohon, nik_pemohon, no_hp, email,
                 nama_kecamatan, nama_desa, jenis_permohonan, satu_kk, nama_pemilik, nik_pemilik, daftar_pemilik,
                 dokumen, status, alasan, keterangan, nama_folder, metode_pengambilan, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?, ?, ?, ?, '[]', 'diajukan', '', ?, '', 'ambil_kantor', NOW(), NOW())");
            if (!$stmt) throw new RuntimeException('prepare: ' . $koneksi->error);
            $stmt->bind_param(
                "iiissssssissss",
                $user_id, $selected_kecamatan, $selected_desa,
                $pemohon['nama'], $pemohon['nik'], $pemohon['no_hp'],
                $nama_kecamatan, $nama_desa, $jenis, $satuKkInt, $nama_pemilik, $nik_pemilik, $daftarJson, $keterangan
            );
            if (!$stmt->execute()) throw new RuntimeException('execute: ' . $stmt->error);
            $id_permohonan = (int)$stmt->insert_id;
            $stmt->close();
            $_SESSION['kiosk_tugas'] = kiosk_buat_tugas($koneksi, 'ktp', $user_id, $id_permohonan);
            $koneksi->commit();
            $_SESSION['kiosk_terakhir_at'] = time();
            header('Location: nomor.php');
            exit;
        } catch (Throwable $e) {
            $koneksi->rollback();
            error_log('KIOSK cetak KTP gagal: ' . $e->getMessage());
            $errors[] = 'Permohonan belum dapat disimpan. Silakan coba lagi atau lapor ke petugas Customer Service.';
        }
    }
}

// Kartu pemilik dari isian terakhir (setelah gagal) atau satu kartu awal; kartu ke-1 milik sendiri = pemohon.
$daftar_awal = [];
if (is_array($_POST['pemilik_nama'] ?? null) && is_array($_POST['pemilik_nik'] ?? null)) {
    $niks = array_values($_POST['pemilik_nik']);
    foreach (array_values($_POST['pemilik_nama']) as $i => $n) {
        $daftar_awal[] = ['nama' => is_string($n) ? $n : '', 'nik' => is_string($niks[$i] ?? null) ? $niks[$i] : ''] + siprima_cetak_ktp_isian_tambahan($_POST, $i);
    }
}
if (!$daftar_awal) $daftar_awal = [['nama' => '', 'nik' => '']];
$daftar_awal = array_slice($daftar_awal, 0, CETAK_KTP_MAKS_PEMILIK);
if ($milik_sendiri) {
    $daftar_awal[0] = ['nama' => (string)($_POST['pemohon_nama'] ?? ''), 'nik' => (string)($_POST['pemohon_nik'] ?? '')] + siprima_cetak_ktp_isian_tambahan($_POST, 0);
}
$opsi_kartu = ['tanpa_dokumen' => true];

// Daftar berkas fisik untuk setiap kombinasi; JS menampilkan yang sesuai pilihan (server tetap menyimpan pilihan sebenarnya).
$berkas_teks = [];
foreach ([false, true] as $kk) {
    $b = siprima_cetak_ktp_berkas_fisik($jenis, $kk, [['alasan' => 'hilang'], ['alasan' => 'baru']]);
    $berkas_teks[$kk ? '1' : '0'] = ['bersama' => $b['bersama'], 'per_pemilik' => $b['per_pemilik'][0], 'baru' => $b['per_pemilik'][1]];
}

function esc($string) {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

$judul_halaman = CETAK_KTP_LABEL_LAYANAN;
$segarkan_detik = 0;
require __DIR__ . '/kepala.php';
?>
  <main class="kiosk-isi">
    <h1 class="kiosk-judul">Formulir <?= esc(CETAK_KTP_LABEL_LAYANAN) ?></h1>
    <p class="kiosk-sub">Jenis: <strong><?= esc(siprima_cetak_ktp_jenis_label($jenis)) ?></strong>. Tidak perlu memotret berkas; bawa berkas asli ke loket saat nomor Anda dipanggil.</p>

    <?php if (!empty($errors)): ?>
    <div class="kiosk-pesan kiosk-pesan--galat"><?php foreach ($errors as $err) echo '<div>' . esc($err) . '</div>'; ?></div>
    <?php endif; ?>

    <div class="form-card">
      <form method="POST" id="cetakKtpForm" autocomplete="off">
        <?= csrf_input() ?>
        <input type="hidden" name="jenis" value="<?= esc($jenis) ?>">

        <h3 class="f-section-title">Data Pemohon (yang mengisi kiosk ini)</h3>
        <div class="form-grid-2">
          <div>
            <label class="field-label" for="pemohonNama">Nama Lengkap <span style="color:red">*</span></label>
            <input type="text" id="pemohonNama" name="pemohon_nama" class="input" maxlength="100" required value="<?= esc($_POST['pemohon_nama'] ?? '') ?>" placeholder="Nama sesuai KTP-el / KK">
          </div>
          <div>
            <label class="field-label" for="pemohonNik">NIK <span style="color:red">*</span></label>
            <input type="text" id="pemohonNik" name="pemohon_nik" class="input" maxlength="16" inputmode="numeric" pattern="[0-9]{16}" required
                   value="<?= esc($_POST['pemohon_nik'] ?? '') ?>" placeholder="16 digit NIK" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 16)">
          </div>
          <div>
            <label class="field-label" for="pemohonHp">No HP (opsional)</label>
            <input type="tel" id="pemohonHp" name="pemohon_hp" class="input" maxlength="20" inputmode="tel" value="<?= esc($_POST['pemohon_hp'] ?? '') ?>" placeholder="081234567890">
          </div>
        </div>

        <h3 class="f-section-title">Kecamatan &amp; Desa Sesuai KK</h3>
        <div class="form-grid-2">
          <div>
            <label class="field-label" for="kecamatanSelect">Kecamatan <span style="color:red">*</span></label>
            <select name="id_kecamatan" id="kecamatanSelect" required class="select">
              <option value="">-- Pilih Kecamatan --</option>
              <?php
              $kec = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");
              while ($kec && ($row = $kec->fetch_assoc())) {
                  echo '<option value="' . (int)$row['id'] . '"' . ($selected_kecamatan === (int)$row['id'] ? ' selected' : '') . '>' . esc($row['nama_kecamatan']) . '</option>';
              }
              ?>
            </select>
          </div>
          <div>
            <label class="field-label" for="desaSelect">Desa <span style="color:red">*</span></label>
            <select name="id_desa" id="desaSelect" required class="select">
              <option value="">-- Pilih Desa --</option>
              <?php
              if ($selected_kecamatan > 0) {
                  $des = $koneksi->prepare("SELECT id, nama_desa FROM tb_desa WHERE kecamatan_id = ? ORDER BY nama_desa");
                  $des->bind_param("i", $selected_kecamatan);
                  $des->execute();
                  $resDes = $des->get_result();
                  while ($drow = $resDes->fetch_assoc()) {
                      echo '<option value="' . (int)$drow['id'] . '"' . ($selected_desa === (int)$drow['id'] ? ' selected' : '') . '>' . esc($drow['nama_desa']) . '</option>';
                  }
                  $des->close();
              }
              ?>
            </select>
          </div>
        </div>

        <h3 class="f-section-title">Pemilik KTP-el</h3>
        <?php if ($milik_sendiri): ?>
        <p class="helper">Pemilik pertama adalah Anda. Anggota yang masih dalam satu KK boleh ditambahkan tanpa surat kuasa.</p>
        <div class="pilihan-radio" role="radiogroup" aria-label="KTP-el untuk siapa">
          <label><input type="radio" name="satu_kk" value="0"<?= $satu_kk ? '' : ' checked' ?>> Hanya milik saya</label>
          <label><input type="radio" name="satu_kk" value="1"<?= $satu_kk ? ' checked' : '' ?>> Saya dan anggota yang masih 1 KK</label>
        </div>
        <?php else: ?>
        <p class="helper">Apakah pemilik KTP-el masih satu KK dengan Anda?</p>
        <div class="pilihan-radio" role="radiogroup" aria-label="Hubungan dengan pemilik KTP-el">
          <label><input type="radio" name="satu_kk" value="0"<?= $satu_kk ? '' : ' checked' ?>> Tidak satu KK (pakai Surat Kuasa F-1.07)</label>
          <label><input type="radio" name="satu_kk" value="1"<?= $satu_kk ? ' checked' : '' ?>> Masih 1 KK dengan saya (tanpa surat kuasa)</label>
        </div>
        <p class="helper">Isi nama dan NIK setiap pemilik KTP-el. Jika lebih dari satu orang, tekan <strong>Tambah Anggota</strong>.</p>
        <?php endif; ?>

        <div id="pemilikWadah" data-maks="<?= (int)CETAK_KTP_MAKS_PEMILIK ?>" data-kunci-pertama="<?= $milik_sendiri ? '1' : '0' ?>"
             data-selalu-banyak="<?= $milik_sendiri ? '0' : '1' ?>">
          <?php foreach ($daftar_awal as $i => $p): ?>
            <?php siprima_cetak_ktp_kartu_pemilik($p, $i + 1, ['kunci' => $milik_sendiri && $i === 0] + $opsi_kartu); ?>
          <?php endforeach; ?>
        </div>
        <template id="pemilikTemplate"><?php siprima_cetak_ktp_kartu_pemilik(['nama' => '', 'nik' => ''], null, $opsi_kartu); ?></template>
        <div id="bagianTambahPemilik"<?= $hanya_akun ? ' hidden' : '' ?>>
          <button type="button" id="btnTambahPemilik" class="btn-secondary btn-tambah-pemilik"><i class="fas fa-plus"></i> Tambah Anggota</button>
          <p id="pesanPemilik" class="helper" style="display:none; color:#b45309;"></p>
        </div>

        <div class="kiosk-berkas" id="kioskBerkas">
          <h4><i class="fas fa-folder-open"></i> Berkas asli yang dibawa ke loket</h4>
          <div id="berkasBersama"></div>
          <div>Untuk <strong>setiap</strong> pemilik KTP-el:</div>
          <ul id="berkasPerPemilik"></ul>
          <div class="helper">Pemilik dengan alasan cetak <strong>Baru</strong>: <span id="berkasBaru"></span>.</div>
        </div>

        <div style="margin-top:18px">
          <label class="field-label" for="keteranganKtp">Keterangan (Opsional)</label>
          <textarea id="keteranganKtp" name="keterangan" class="input" rows="2" maxlength="200" placeholder="Contoh: KTP-el rusak"><?= esc(is_string($_POST['keterangan'] ?? null) ? $_POST['keterangan'] : '') ?></textarea>
        </div>

        <div class="kiosk-aksi">
          <a href="ktp_jenis.php" class="btn-secondary">Kembali</a>
          <button type="submit" class="btn-primary">Kirim &amp; Ambil Nomor Antrian</button>
        </div>
      </form>
    </div>
  </main>

  <script>
  (function () {
    const form = document.getElementById('cetakKtpForm');
    const berkas = <?= json_encode($berkas_teks, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const milikSendiri = <?= $milik_sendiri ? 'true' : 'false' ?>;
    const nama = document.getElementById('pemohonNama');
    const nik = document.getElementById('pemohonNik');

    // Milik sendiri: kartu pemilik ke-1 mengikuti data pemohon (server memakai data pemohon).
    function salinPemohon() {
      if (!milikSendiri) return;
      const kartu = document.querySelector('#pemilikWadah .pemilik-kartu');
      if (!kartu) return;
      kartu.querySelector('input[name="pemilik_nama[]"]').value = nama.value;
      kartu.querySelector('input[name="pemilik_nik[]"]').value = nik.value;
    }

    function tampilBerkas() {
      const dipilih = form.querySelector('input[name="satu_kk"]:checked');
      const b = berkas[dipilih && dipilih.value === '1' ? '1' : '0'];
      document.getElementById('berkasBersama').textContent = b.bersama.length ? 'Sekali untuk semua: ' + b.bersama.join(', ') + '.' : '';
      const ul = document.getElementById('berkasPerPemilik');
      ul.innerHTML = '';
      b.per_pemilik.forEach(function (t) { const li = document.createElement('li'); li.textContent = t; ul.appendChild(li); });
      document.getElementById('berkasBaru').textContent = b.baru.join(', ');
    }

    nama.addEventListener('input', salinPemohon);
    nik.addEventListener('input', salinPemohon);
    form.querySelectorAll('input[name="satu_kk"]').forEach(function (r) { r.addEventListener('change', tampilBerkas); });
    salinPemohon();
    tampilBerkas();

    document.getElementById('kecamatanSelect').addEventListener('change', function () {
      const desa = document.getElementById('desaSelect');
      desa.innerHTML = '<option value="">-- Pilih Desa --</option>';
      if (this.value === '') return;
      fetch('../user/get_desa.php?id_kecamatan=' + encodeURIComponent(this.value), { credentials: 'same-origin' })
        .then(function (r) { return r.text(); })
        .then(function (html) { desa.innerHTML += html; });
    });

    // Formulir yang ditinggalkan 3 menit tanpa sentuhan dikosongkan, agar data warga tidak terlihat orang berikutnya.
    let diam = null;
    function aturUlangDiam() {
      clearTimeout(diam);
      diam = setTimeout(function () { window.location.replace('index.php'); }, 180000);
    }
    ['input', 'change', 'pointerdown', 'keydown'].forEach(function (ev) { document.addEventListener(ev, aturUlangDiam, true); });
    aturUlangDiam();

    form.addEventListener('submit', function (e) {
      if (form.dataset.terkirim === '1') { e.preventDefault(); return; }
      form.dataset.terkirim = '1';
      form.querySelector('button[type="submit"]').disabled = true;
    });
  })();
  </script>
  <script src="../assets/js/cetak_ktp_pemilik.js?v=20261025-1"></script>
</body>
</html>
