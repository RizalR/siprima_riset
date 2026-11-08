<?php
// register_dasawisma.php - Pendaftaran mandiri Petugas Dasawisma (SIP PKK)
require_once 'error_handler.php';
if (session_status() === PHP_SESSION_NONE) session_start();
include '../app/config/koneksi.php';
require_once __DIR__ . '/../app/security/legal_consent.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['csrf_refresh'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['csrf_token' => csrf_token()]);
    exit;
}

$errors = [];
$formData = ['nama' => '', 'nik' => '', 'email' => '', 'no_hp' => '', 'alamat' => '', 'id_kecamatan' => '', 'id_desa' => ''];
$kecamatan_result = $koneksi->query("SELECT id, nama_kecamatan FROM tb_kecamatan ORDER BY nama_kecamatan");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nama', 'email', 'alamat'] as $k) {
        $formData[$k] = trim($_POST[$k] ?? '');
    }
    foreach (['nik', 'no_hp'] as $k) {
        $formData[$k] = preg_replace('/[^0-9]/', '', trim($_POST[$k] ?? ''));
    }
    $formData['id_kecamatan'] = (int)($_POST['id_kecamatan'] ?? 0);
    $formData['id_desa'] = (int)($_POST['id_desa'] ?? 0);
    $password = (string)($_POST['password'] ?? '');
    $password_confirm = (string)($_POST['password_confirm'] ?? '');

    if (strlen($formData['nama']) < 3) $errors[] = 'Nama lengkap minimal 3 karakter';
    if (!preg_match('/^[0-9]{16}$/', $formData['nik'])) $errors[] = 'NIK harus 16 digit angka';
    if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid';
    if (!preg_match('/^[0-9]{10,13}$/', $formData['no_hp'])) $errors[] = 'Nomor HP harus 10-13 digit angka';
    if ($formData['alamat'] === '') $errors[] = 'Alamat harus diisi';
    if ($password !== $password_confirm) $errors[] = 'Konfirmasi password tidak sama';
    elseif (($pwError = siprima_password_error($password)) !== null) $errors[] = $pwError;
    if (!isset($_POST['agree_terms']) || $_POST['agree_terms'] !== 'on') $errors[] = 'Anda harus menyetujui persyaratan pendaftaran';
    if (!siprima_terms_accepted($_POST)) $errors[] = 'Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi';

    // Wilayah tugas: desa harus benar-benar berada di kecamatan yang dipilih
    if ($formData['id_kecamatan'] <= 0 || $formData['id_desa'] <= 0) {
        $errors[] = 'Kecamatan dan desa tugas harus dipilih';
    } else {
        $stmt = $koneksi->prepare("SELECT id FROM tb_desa WHERE id = ? AND kecamatan_id = ?");
        $stmt->bind_param('ii', $formData['id_desa'], $formData['id_kecamatan']);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) $errors[] = 'Desa tidak sesuai dengan kecamatan yang dipilih';
        $stmt->close();
    }

    // SK dari Ketua PKK (PDF, maks 1MB)
    $sk_tmp = '';
    $sk = $_FILES['sk_pkk'] ?? null;
    if (!$sk || $sk['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'SK dari Ketua PKK wajib diupload';
    } elseif ($sk['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Gagal upload SK. Silakan coba lagi.';
    } elseif (strtolower(pathinfo($sk['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        $errors[] = 'Format SK harus PDF (ekstensi .pdf)';
    } elseif ($sk['size'] > 1024 * 1024) {
        $errors[] = 'Ukuran SK maksimal 1MB';
    } elseif (!is_uploaded_file($sk['tmp_name']) || @file_get_contents($sk['tmp_name'], false, null, 0, 5) !== '%PDF-') {
        $errors[] = 'SK harus berupa file PDF yang valid';
    } else {
        $sk_tmp = $sk['tmp_name'];
    }

    if (empty($errors)) {
        $stmt = $koneksi->prepare("SELECT id FROM tb_users WHERE nik = ? OR email = ? LIMIT 1");
        $stmt->bind_param('ss', $formData['nik'], $formData['email']);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) $errors[] = 'Email atau NIK sudah terpakai.';
        $stmt->close();
    }

    if (empty($errors)) {
        $baseDir = __DIR__ . '/uploads/petugas_dasawisma';
        $userDir = $baseDir . '/' . $formData['nik'];
        if (!is_dir($userDir)) mkdir($userDir, 0755, true);
        if (!is_file($baseDir . '/.htaccess')) {
            file_put_contents($baseDir . '/.htaccess', "Options -Indexes\nRequire all denied\n");
        }
        $skName = 'sk_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
        $skPath = 'uploads/petugas_dasawisma/' . $formData['nik'] . '/' . $skName;

        if (!move_uploaded_file($sk_tmp, $userDir . '/' . $skName)) {
            $errors[] = 'SK gagal disimpan. Silakan coba lagi.';
        } else {
            $koneksi->begin_transaction();
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = 'petugas_dasawisma';
                $termsVersion = SIPRIMA_TERMS_VERSION;
                $stmt = $koneksi->prepare("INSERT INTO tb_users (id_kecamatan, id_desa, nama, nik, email, password, role, alamat, no_hp, is_active, terms_accepted_at, terms_version, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), ?, NOW())");
                $stmt->bind_param('iissssssss', $formData['id_kecamatan'], $formData['id_desa'], $formData['nama'], $formData['nik'], $formData['email'], $hash, $role, $formData['alamat'], $formData['no_hp'], $termsVersion);
                $stmt->execute();
                $idUser = $koneksi->insert_id;
                $stmt->close();

                $stmt = $koneksi->prepare("INSERT INTO tb_petugas_dasawisma (id_user, id_kecamatan, id_desa, sk_path) VALUES (?, ?, ?, ?)");
                $stmt->bind_param('iiis', $idUser, $formData['id_kecamatan'], $formData['id_desa'], $skPath);
                $stmt->execute();
                $stmt->close();

                $koneksi->commit();
                header('Location: login_dasawisma.php?registered=1');
                exit;
            } catch (Throwable $e) {
                $koneksi->rollback();
                @unlink($userDir . '/' . $skName);
                error_log('register_dasawisma: ' . $e->getMessage());
                $errors[] = 'Pendaftaran gagal diproses. Silakan coba lagi.';
            }
        }
    }
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Petugas Dasawisma - SIP PKK</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #f0f4f8; margin: 0; padding: 24px 16px; color: #1f2937; }
        .card { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 14px; padding: 28px; box-shadow: 0 6px 24px rgba(0,0,0,.08); }
        .logo { display: block; width: 90px; margin: 0 auto 8px; }
        h1 { font-size: 22px; text-align: center; margin: 0 0 4px; }
        .subtitle { text-align: center; color: #6b7280; font-size: 14px; margin-bottom: 20px; }
        label { display: block; font-weight: 600; font-size: 14px; margin: 14px 0 6px; }
        input[type=text], input[type=email], input[type=password], input[type=file], select, textarea { width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 15px; font-family: inherit; }
        textarea { min-height: 70px; resize: vertical; }
        .hint { font-size: 12px; color: #6b7280; margin-top: 4px; }
        .errors { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; font-size: 14px; }
        .errors ul { margin: 0; padding-left: 18px; }
        .terms { display: flex; gap: 8px; align-items: flex-start; font-size: 14px; margin-top: 16px; }
        button { width: 100%; margin-top: 20px; padding: 12px; border: 0; border-radius: 8px; background: #0f766e; color: #fff; font-size: 16px; font-weight: 600; cursor: pointer; }
        button:hover { background: #115e59; }
        .footer { text-align: center; font-size: 14px; margin-top: 16px; }
    </style>
</head>
<body>
<div class="card">
    <img src="assets/logo sip pkk.png" alt="SIP PKK" class="logo">
    <h1>Daftar Petugas Dasawisma</h1>
    <p class="subtitle">SIP PKK - Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif</p>

    <?php if ($errors): ?>
        <div class="errors" role="alert"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" autocomplete="off">
        <?= csrf_input() ?>
        <label for="nama">Nama Lengkap</label>
        <input type="text" id="nama" name="nama" value="<?= h($formData['nama']) ?>" required>

        <label for="nik">NIK</label>
        <input type="text" id="nik" name="nik" value="<?= h($formData['nik']) ?>" inputmode="numeric" maxlength="16" required>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= h($formData['email']) ?>" required>

        <label for="no_hp">Nomor HP</label>
        <input type="text" id="no_hp" name="no_hp" value="<?= h($formData['no_hp']) ?>" inputmode="numeric" maxlength="13" required>

        <label for="alamat">Alamat</label>
        <textarea id="alamat" name="alamat" required><?= h($formData['alamat']) ?></textarea>

        <label for="id_kecamatan">Kecamatan Wilayah Tugas</label>
        <select id="id_kecamatan" name="id_kecamatan" required>
            <option value="">Pilih Kecamatan</option>
            <?php if ($kecamatan_result): while ($kec = $kecamatan_result->fetch_assoc()): ?>
                <option value="<?= (int)$kec['id'] ?>" <?= (int)$kec['id'] === $formData['id_kecamatan'] ? 'selected' : '' ?>><?= h($kec['nama_kecamatan']) ?></option>
            <?php endwhile; endif; ?>
        </select>

        <label for="id_desa">Desa/Kelurahan Wilayah Tugas</label>
        <select id="id_desa" name="id_desa" required>
            <option value="">Pilih Kecamatan terlebih dahulu</option>
        </select>

        <label for="sk_pkk">SK dari Ketua PKK (Kantor Desa / Kantor Camat)</label>
        <input type="file" id="sk_pkk" name="sk_pkk" accept="application/pdf,.pdf" required>
        <div class="hint">Format PDF, maksimal 1MB.</div>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="new-password" required>
        <div class="hint"><?= h(SIPRIMA_PASSWORD_HELP) ?></div>

        <label for="password_confirm">Konfirmasi Password</label>
        <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required>

        <label class="terms"><input type="checkbox" name="agree_terms" required> Saya menyatakan data dan SK yang dilampirkan benar, serta bersedia bertugas sebagai Petugas Dasawisma di wilayah yang dipilih.</label>
        <label class="terms"><input type="checkbox" name="agree_privacy" required> <span>Saya telah membaca dan menyetujui <a href="syarat_ketentuan.php" target="_blank" rel="noopener">Syarat &amp; Ketentuan</a> serta <a href="kebijakan_privasi.php" target="_blank" rel="noopener">Kebijakan Privasi</a> ST PRIMA.</span></label>

        <button type="submit">Daftar</button>
    </form>
    <p class="footer">Sudah punya akun? <a href="login_dasawisma.php">Login</a></p>
</div>
<script>
(function () {
    const kec = document.getElementById('id_kecamatan');
    const desa = document.getElementById('id_desa');
    const selectedDesa = <?= (int)$formData['id_desa'] ?>;
    function loadDesa() {
        if (!kec.value) { desa.innerHTML = '<option value="">Pilih Kecamatan terlebih dahulu</option>'; return; }
        fetch('user/get_desa.php?kecamatan_id=' + encodeURIComponent(kec.value))
            .then(r => r.text())
            .then(html => {
                desa.innerHTML = '<option value="">Pilih Desa/Kelurahan</option>' + html;
                if (selectedDesa) desa.value = String(selectedDesa);
            });
    }
    kec.addEventListener('change', function () { desa.value = ''; loadDesa(); });
    if (kec.value) loadDesa();
})();
</script>
<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>
</body>
</html>
