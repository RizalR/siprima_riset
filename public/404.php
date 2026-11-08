<?php
// Halaman error publik: dipakai rewrite .htaccess untuk URL yang tidak ada dan di-include showErrorPage().
$status_code = isset($status_code) ? (int)$status_code : 404;
if (!headers_sent()) {
    http_response_code($status_code);
}
$is_not_found = $status_code === 404;
$error_title = $is_not_found ? 'Halaman Tidak Ditemukan' : 'Layanan Sedang Terganggu';
$error_text = $is_not_found
    ? 'Halaman yang Anda cari tidak ada, sudah dipindahkan, atau alamatnya salah ketik.'
    : 'Terjadi gangguan sementara pada layanan. Silakan coba beberapa saat lagi.';

// URL tetap absolut karena URL asli di browser bisa berada di subfolder mana pun.
$home_url = preg_match('#^(.*/public)(?:/|$)#', $_SERVER['SCRIPT_NAME'] ?? '', $matches) ? $matches[1] . '/index.php' : '/index.php';
$asset_base = rtrim(dirname($home_url), '/\\') . '/assets/';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= $status_code ?> - <?= htmlspecialchars($error_title, ENT_QUOTES, 'UTF-8') ?> | ST PRIMA</title>
    <link rel="icon" href="<?= htmlspecialchars($asset_base . 'favicon-logo-dukcapil.png', ENT_QUOTES, 'UTF-8') ?>">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            color: #1f2937;
        }
        .error-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
            padding: 40px 32px;
            max-width: 480px;
            width: 100%;
            text-align: center;
        }
        .error-logo { height: 56px; margin-bottom: 16px; }
        .error-code { font-size: 72px; font-weight: 800; line-height: 1; color: #4f46e5; }
        .error-title { font-size: 22px; margin: 12px 0 8px; }
        .error-text { color: #6b7280; line-height: 1.6; margin-bottom: 28px; }
        .error-actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        .btn {
            display: inline-block;
            padding: 12px 20px;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 2px solid #4f46e5;
            font-family: inherit;
        }
        .btn-primary { background: #4f46e5; color: #fff; }
        .btn-primary:hover { background: #4338ca; border-color: #4338ca; }
        .btn-secondary { background: #fff; color: #4f46e5; }
        .btn-secondary:hover { background: #eef2ff; }
        @media (max-width: 480px) {
            .error-card { padding: 32px 20px; }
            .error-code { font-size: 56px; }
            .btn { width: 100%; }
        }
    </style>
</head>
<body>
    <main class="error-card">
        <img src="<?= htmlspecialchars($asset_base . 'prima1.png', ENT_QUOTES, 'UTF-8') ?>" alt="ST PRIMA" class="error-logo" onerror="this.style.display='none'">
        <div class="error-code"><?= $status_code ?></div>
        <h1 class="error-title"><?= htmlspecialchars($error_title, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="error-text"><?= htmlspecialchars($error_text, ENT_QUOTES, 'UTF-8') ?></p>
        <div class="error-actions">
            <button type="button" class="btn btn-secondary" id="btnBack">&larr; Halaman Sebelumnya</button>
            <a href="<?= htmlspecialchars($home_url, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary" id="btnHome">Halaman Utama</a>
        </div>
    </main>
    <script>
        document.getElementById('btnBack').addEventListener('click', function () {
            // Tanpa riwayat dari situs ini (mis. link dibuka langsung), arahkan ke halaman utama.
            var fromThisSite = document.referrer.indexOf(location.origin + '/') === 0;
            if (fromThisSite && history.length > 1) {
                history.back();
            } else {
                location.href = document.getElementById('btnHome').href;
            }
        });
    </script>
</body>
</html>
