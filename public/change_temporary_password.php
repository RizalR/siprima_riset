<?php
declare(strict_types=1);
require_once __DIR__.'/error_handler.php';
require_once __DIR__.'/../app/config/koneksi.php';
require_once __DIR__.'/../app/security/password_reset.php';
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
if (empty($_SESSION['id_user'])) { header('Location: login.php'); exit; }
$id = (int)$_SESSION['id_user']; $error = ''; $success = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $password = (string)($_POST['new_password'] ?? '');
        if (($problem = siprima_password_error($password)) !== null) throw new DomainException($problem);
        if ($password !== (string)($_POST['confirm_password'] ?? '')) throw new DomainException('Konfirmasi password tidak cocok.');
        $koneksi->begin_transaction();
        $stmt = siprima_reset_stmt($koneksi, 'SELECT password,must_change_password,UNIX_TIMESTAMP(temporary_password_expires_at) AS expires_epoch FROM tb_users WHERE id=? FOR UPDATE', 'i', [$id]);
        $user = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$user || empty($user['must_change_password']) || (int)$user['expires_epoch'] <= time()
            || !password_verify((string)($_POST['current_password'] ?? ''), $user['password'])) throw new DomainException('Password sementara tidak valid.');
        if (password_verify($password, $user['password'])) throw new DomainException('Gunakan password baru yang berbeda.');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = siprima_reset_stmt($koneksi, 'UPDATE tb_users SET password=?,must_change_password=0,temporary_password_expires_at=NULL,updated_at=NOW() WHERE id=?', 'si', [$hash,$id]); $stmt->close();
        $stmt = siprima_reset_stmt($koneksi, 'UPDATE tb_password_reset SET consumed_at=NOW() WHERE user_id=? AND consumed_at IS NULL', 'i', [$id]); $stmt->close();
        $koneksi->commit(); siprima_auth_logout(); $success = true;
        error_log('SECURITY temporary_password_changed user_id='.$id);
    } catch (DomainException $e) { $koneksi->rollback(); $error = $e->getMessage(); }
    catch (Throwable $e) { $koneksi->rollback(); $error = 'Password belum dapat diubah. Hubungi administrator.'; }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Ganti Password Sementara — ST PRIMA</title>
    <link rel="stylesheet" href="assets/css/password_reset.css">
    <link rel="stylesheet" href="assets/css/password_rules.css?v=20260922-1">
    <script src="assets/js/security_password.js" defer></script>
    <script src="assets/js/password_rules.js?v=20260922-1" defer></script>
</head>
<body>
<main class="reset-page">
    <a class="brand" href="login.php" aria-label="ST PRIMA — halaman login"><img class="brand-logo" src="assets/prima1.png" alt="" width="56" height="56"><span>ST PRIMA<small>KABUPATEN GORONTALO</small></span></a>
    <section class="reset-card" aria-labelledby="reset-title">
        <header class="card-header"><span class="eyebrow">KEAMANAN AKUN</span><span class="secure-badge">Password sementara</span></header>
        <div class="card-content">
        <?php if ($success): ?>
            <div class="status-icon" aria-hidden="true">✓</div>
            <h1 id="reset-title">Password berhasil diubah</h1>
            <p class="intro" role="status">Akun Anda siap digunakan. Silakan masuk dengan password baru Anda.</p>
            <a class="primary-button" href="login.php">Masuk ke akun</a>
        <?php else: ?>
            <h1 id="reset-title">Ganti password sementara</h1>
            <p class="intro">Anda perlu mengganti password sementara dengan password baru sebelum menggunakan layanan.</p>
            <?php if ($error !== ''): ?>
                <div class="alert" role="alert"><strong>Password belum diubah</strong><p><?=htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></p></div>
            <?php endif; ?>
            <form method="post" autocomplete="off">
                <?=csrf_input()?>
                <span data-password-rules-config="<?=htmlspecialchars(siprima_password_rules_json(), ENT_QUOTES, 'UTF-8')?>" hidden></span>
                <div class="field">
                    <label for="currentPassword">Password sementara</label>
                    <div class="password-input"><input id="currentPassword" type="password" name="current_password" required autocomplete="current-password"><button class="password-toggle" type="button" data-password-target="currentPassword" aria-controls="currentPassword" aria-label="Tampilkan password sementara" aria-pressed="false" hidden>Lihat</button></div>
                </div>
                <div class="field">
                    <label for="newPassword">Password baru</label>
                    <div class="password-input"><input id="newPassword" type="password" name="new_password" data-password-rules required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="passwordHelp"><button class="password-toggle" type="button" data-password-target="newPassword" aria-controls="newPassword" aria-label="Tampilkan password baru" aria-pressed="false" hidden>Lihat</button></div>
                </div>
                <aside class="password-help" id="passwordHelp"><strong>Gunakan kombinasi yang aman</strong><p><?=htmlspecialchars(SIPRIMA_PASSWORD_HELP, ENT_QUOTES, 'UTF-8')?></p></aside>
                <div class="field">
                    <label for="confirmPassword">Konfirmasi password</label>
                    <div class="password-input"><input id="confirmPassword" type="password" name="confirm_password" data-password-match="newPassword" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="confirmHelp"><button class="password-toggle" type="button" data-password-target="confirmPassword" aria-controls="confirmPassword" aria-label="Tampilkan konfirmasi password" aria-pressed="false" hidden>Lihat</button></div>
                    <p class="field-note" id="confirmHelp">Ketik ulang password baru Anda.</p>
                </div>
                <button class="primary-button" type="submit">Simpan password baru <span aria-hidden="true">→</span></button>
            </form>
            <a class="back-link" href="logout.php"><span aria-hidden="true">←</span> Keluar</a>
        <?php endif; ?>
        </div>
    </section>
    <footer>Jaga kerahasiaan password Anda.<br>Jangan bagikan kepada siapa pun.</footer>
</main>
</body>
</html>
