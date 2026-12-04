<?php
// Fixture CLI terisolasi untuk endpoint survei (public/user/permohonan_feedback.php). Tidak tersedia lewat HTTP.
// Hanya menerima database uji acak siprima_survei_test_xxxxxxxx yang dibuat tests/survei_test.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (!preg_match('/^siprima_survei_test_[a-f0-9]{8}$/D', $input['database'] ?? '')) exit(2);
$_ENV['DB_NAME'] = $_SERVER['DB_NAME'] = $input['database'];
$_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = 'false';
putenv('DB_NAME='.$input['database']);
putenv('APP_DEBUG=false');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['SCRIPT_NAME'] = '/user/permohonan_feedback.php';
$_POST = $input['post'] ?? [];
session_id('surveitest'.bin2hex(random_bytes(12)));
session_start();
$_SESSION = ['id_user'=>(int)($input['user'] ?? 0), 'role'=>$input['role'] ?? 'user', 'csrf_token'=>'fixture-csrf'];
ob_start();
register_shutdown_function(function () {
    $body = ob_get_contents();
    while (ob_get_level()) ob_end_clean();
    echo json_encode(['code'=>http_response_code() ?: 200, 'body'=>$body]);
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
});
if (($input['target'] ?? '') === 'admin') {
    // Halaman admin Survei & Tanggapan (GET).
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_ACCEPT'] = 'text/html';
    $_SERVER['SCRIPT_NAME'] = '/admin/tanggapan_pemohon.php';
    $_GET = $input['get'] ?? [];
    $_POST = [];
    chdir(dirname(__DIR__).'/public/admin');
    require dirname(__DIR__).'/public/admin/tanggapan_pemohon.php';
} else {
    chdir(dirname(__DIR__).'/public/user');
    require dirname(__DIR__).'/public/user/permohonan_feedback.php';
}
