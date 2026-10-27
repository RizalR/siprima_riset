<?php
require_once '../error_handler.php';
include '../../app/middleware/petugas_dasawisma_only.php';
include '../../app/config/koneksi.php';
require_once __DIR__ . '/../functions/document_token.php';

$user_id = (int)$_SESSION['id_user'];

$stmt = $koneksi->prepare("SELECT u.nama, u.nik, u.email, u.no_hp, u.alamat, k.nama_kecamatan, d.nama_desa, p.sk_path
    FROM tb_users u
    LEFT JOIN tb_kecamatan k ON k.id = u.id_kecamatan
    LEFT JOIN tb_desa d ON d.id = u.id_desa
    LEFT JOIN tb_petugas_dasawisma p ON p.id_user = u.id
    WHERE u.id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_contact') {
        $email = trim($_POST['email'] ?? '');
        $no_hp = preg_replace('/[^0-9]/', '', trim($_POST['no_hp'] ?? ''));
        $alamat = trim($_POST['alamat'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
        if (!preg_match('/^[0-9]{10,13}$/', $no_hp)) $errors[] = 'Nomor HP harus 10-13 digit angka.';
        if ($alamat === '') $errors[] = 'Alamat harus diisi.';

        if (empty($errors)) {
            $q = $koneksi->prepare("SELECT id FROM tb_users WHERE email = ? AND id != ? LIMIT 1");
            $q->bind_param('si', $email, $user_id);
            $q->execute();
            if ($q->get_result()->num_rows > 0) $errors[] = 'Email sudah digunakan oleh pengguna lain.';
            $q->close();
        }

        if (empty($errors)) {
            $u = $koneksi->prepare("UPDATE tb_users SET email = ?, no_hp = ?, alamat = ? WHERE id = ?");
            $u->bind_param('sssi', $email, $no_hp, $alamat, $user_id);
            if ($u->execute()) {
                $_SESSION['success_message'] = 'Profil berhasil diperbarui.';
                header('Location: dasawisma_profil.php');
                exit;
            }
            error_log('Gagal memperbarui profil dasawisma ID ' . $user_id . ': ' . $u->error);
            $errors[] = 'Profil gagal diperbarui. Silakan coba lagi.';
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($current === '' || $new === '' || $confirm === '') $errors[] = 'Semua field password wajib diisi.';
        if ($new !== $confirm) $errors[] = 'Password baru dan konfirmasi tidak cocok.';
        if (($passwordError = siprima_password_error($new)) !== null) $errors[] = $passwordError;
        if ($current !== '' && hash_equals($current, $new)) $errors[] = 'Password baru harus berbeda dari password saat ini.';

        $q = $koneksi->prepare("SELECT password FROM tb_users WHERE id = ?");
        $q->bind_param('i', $user_id);
        $q->execute();
        $hash = $q->get_result()->fetch_assoc()['password'] ?? '';
        $q->close();
        if (!password_verify($current, $hash)) $errors[] = 'Password saat ini salah.';

        if (empty($errors)) {
            $newhash = password_hash($new, PASSWORD_DEFAULT);
            $u = $koneksi->prepare("UPDATE tb_users SET password = ? WHERE id = ?");
            $u->bind_param('si', $newhash, $user_id);
            if ($u->execute()) {
                $_SESSION['success_message'] = 'Password berhasil diubah.';
                header('Location: dasawisma_profil.php');
                exit;
            }
            error_log('Gagal mengubah password dasawisma ID ' . $user_id . ': ' . $u->error);
            $errors[] = 'Password gagal diubah. Silakan coba lagi.';
        }
    }
}

$flash_success = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);

$sk_url = !empty($user['sk_path']) ? siprima_document_token_url(__DIR__ . '/..', (string)$user['sk_path']) : null;
function esc($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Petugas Dasawisma - SIP PKK</title>
    <link rel="stylesheet" href="../user/css/dashboard_user.css?v=20261004-1">
    <link rel="stylesheet" href="../user/css/mobile_bottom_nav.css?v=20260903-1">
    <link rel="stylesheet" href="../user/css/user_sidebar.css?v=20260824-1">
    <link rel="stylesheet" href="css/dasawisma.css?v=20261026-1">
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/dasawisma_sidebar.php'; ?>
    <div class="menu-toggle">☰</div>

    <main class="main">
        <header class="header user-general-header">
            <?php
            require_once __DIR__ . '/dasawisma_header_brand.php';
            render_dasawisma_header_brand('Profil Petugas Dasawisma');
            ?>
            <div class="user-info">
                <span>Hai, <?= esc($_SESSION['nama']) ?></span>
                <button class="logout" id="logoutBtn2">Logout</button>
            </div>
        </header>

        <section class="content">
            <?php if ($flash_success): ?><div class="dw-alert dw-alert--ok"><?= esc($flash_success) ?></div><?php endif; ?>
            <?php foreach ($errors as $err): ?><div class="dw-alert dw-alert--err"><?= esc($err) ?></div><?php endforeach; ?>

            <div class="dw-panel">
                <h2>Data Petugas</h2>
                <div class="dw-grid">
                    <div class="dw-field"><label>Nama</label><input type="text" value="<?= esc($user['nama']) ?>" readonly></div>
                    <div class="dw-field"><label>NIK</label><input type="text" value="<?= esc($user['nik']) ?>" readonly></div>
                    <div class="dw-field"><label>Kecamatan Tugas</label><input type="text" value="<?= esc($user['nama_kecamatan']) ?>" readonly></div>
                    <div class="dw-field"><label>Desa Tugas</label><input type="text" value="<?= esc($user['nama_desa']) ?>" readonly></div>
                </div>
                <p style="margin-top:14px">
                    SK Ketua PKK:
                    <?php if ($sk_url): ?><a href="<?= esc($sk_url) ?>" target="_blank" rel="noopener">Lihat SK</a>
                    <?php else: ?>tidak tersedia<?php endif; ?>
                </p>
            </div>

            <div class="dw-panel">
                <h2>Kontak</h2>
                <form method="POST">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="update_contact">
                    <div class="dw-grid">
                        <div class="dw-field"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= esc($user['email']) ?>" required></div>
                        <div class="dw-field"><label for="no_hp">Nomor HP</label><input type="text" id="no_hp" name="no_hp" value="<?= esc($user['no_hp']) ?>" inputmode="numeric" maxlength="13" required></div>
                        <div class="dw-field"><label for="alamat">Alamat</label><textarea id="alamat" name="alamat" rows="2" required><?= esc($user['alamat']) ?></textarea></div>
                    </div>
                    <button type="submit" class="btn-primary" style="margin-top:14px">Simpan</button>
                </form>
            </div>

            <div class="dw-panel">
                <h2>Ganti Password</h2>
                <form method="POST" autocomplete="off">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="dw-grid">
                        <div class="dw-field"><label for="current_password">Password Saat Ini</label><input type="password" id="current_password" name="current_password" autocomplete="current-password" required></div>
                        <div class="dw-field"><label for="new_password">Password Baru</label><input type="password" id="new_password" name="new_password" autocomplete="new-password" required></div>
                        <div class="dw-field"><label for="confirm_password">Konfirmasi Password Baru</label><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required></div>
                    </div>
                    <p style="margin-top:8px;font-size:13px;color:#6b7280"><?= esc(SIPRIMA_PASSWORD_HELP) ?></p>
                    <button type="submit" class="btn-primary" style="margin-top:14px">Ganti Password</button>
                </form>
            </div>
        </section>
    </main>
</div>
<?php include __DIR__ . '/dasawisma_page_end.php'; ?>
</body>
</html>
