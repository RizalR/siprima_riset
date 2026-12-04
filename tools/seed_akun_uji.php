<?php
declare(strict_types=1);
// Membuat (atau menyetel ulang) satu akun pemohon umum sintetis untuk menguji aplikasi Android ST PRIMA
// terhadap server LOKAL. Khusus CLI dan APP_ENV=local, sehingga tidak dapat dijalankan di produksi.
// Password dibuat acak setiap kali dijalankan dan hanya dicetak ke layar, tidak disimpan di berkas mana pun.
//   php tools/seed_akun_uji.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/config/env_loader.php';
if (!loadEnv(__DIR__ . '/../app/config/.env') || env('APP_ENV') !== 'local') {
    fwrite(STDERR, "Ditolak: skrip ini hanya untuk server lokal (APP_ENV=local).\n");
    exit(1);
}

const NIK_UJI = '0000000000000777'; // NIK sintetis, bukan NIK penduduk.

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli((string)env('DB_HOST', 'localhost'), (string)env('DB_USER', 'root'), (string)env('DB_PASS', ''), (string)env('DB_NAME'), (int)env('DB_PORT', 3306));
$db->set_charset('utf8mb4');

$password = 'Uji-' . bin2hex(random_bytes(6)) . '!A9';
$hash = password_hash($password, PASSWORD_DEFAULT);
$nik = NIK_UJI;

$find = $db->prepare('SELECT id FROM tb_users WHERE nik = ?');
$find->bind_param('s', $nik);
$find->execute();
$row = $find->get_result()->fetch_assoc();
$find->close();

if ($row) {
    $id = (int)$row['id'];
    $stmt = $db->prepare("UPDATE tb_users SET password = ?, role = 'user', is_active = 1, must_change_password = 0,
        temporary_password_expires_at = NULL WHERE id = ?");
    $stmt->bind_param('si', $hash, $id);
} else {
    $stmt = $db->prepare("INSERT INTO tb_users (nama, nik, email, password, role, alamat, no_hp, is_active, must_change_password)
        VALUES ('UJI APLIKASI ST PRIMA', ?, 'uji-aplikasi@example.invalid', ?, 'user', 'Alamat sintetis', '080000000000', 1, 0)");
    $stmt->bind_param('ss', $nik, $hash);
}
$stmt->execute();
$stmt->close();

echo "Akun uji siap (pemohon umum).\nNIK: " . NIK_UJI . "\nPassword: $password\n";
