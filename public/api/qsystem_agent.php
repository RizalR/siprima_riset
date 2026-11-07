<?php
declare(strict_types=1);

// Endpoint mesin untuk agen antrian di PC server kantor (qsystem_agent/agent.php). SIPRIMA tidak dapat menjangkau server
// antrian, sehingga agen mengambil tugas di sini lalu melaporkan nomornya. Tanpa sesi/cookie; token di header
// X-Agent-Token dibandingkan dengan QSYSTEM_AGENT_TOKEN. Endpoint mati bila token belum diatur.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function qsystem_agent_jawab(int $kode, array $isi): never
{
    http_response_code($kode);
    echo json_encode($isi, JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../../app/config/env_loader.php';
loadEnv(__DIR__ . '/../../app/config/.env');

$token = (string)getenv('QSYSTEM_AGENT_TOKEN');
if (strlen($token) < 32) qsystem_agent_jawab(503, ['error' => 'agen_belum_diaktifkan']);
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
$trusted = array_filter(array_map('trim', explode(',', getenv('LOGIN_TRUSTED_PROXIES') ?: '')));
if (in_array($_SERVER['REMOTE_ADDR'] ?? '', $trusted, true) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $https = true;
if (!$https && getenv('APP_ENV') !== 'local') qsystem_agent_jawab(403, ['error' => 'gunakan_https']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') qsystem_agent_jawab(405, ['error' => 'metode_tidak_didukung']);
if (!hash_equals($token, (string)($_SERVER['HTTP_X_AGENT_TOKEN'] ?? ''))) qsystem_agent_jawab(401, ['error' => 'token_tidak_sah']);

$input = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
if (!is_array($input)) qsystem_agent_jawab(422, ['error' => 'json_tidak_valid']);

require_once __DIR__ . '/../../app/Api/Core.php';
require_once __DIR__ . '/../functions/kiosk_qsystem.php';

try {
    $db = Siprima\Api\database();
    switch ($input['action'] ?? '') {
        case 'tugas':
            qsystem_agent_jawab(200, ['tugas' => kiosk_agen_ambil($db)]);
        case 'lapor':
            $ok = kiosk_agen_lapor($db, (int)($input['id'] ?? 0), (string)($input['status'] ?? ''),
                (string)($input['nomor_tiket'] ?? ''), (string)($input['pesan'] ?? ''));
            qsystem_agent_jawab($ok ? 200 : 409, ['ok' => $ok]);
        default:
            qsystem_agent_jawab(422, ['error' => 'aksi_tidak_dikenal']);
    }
} catch (Throwable $e) {
    error_log('QSYSTEM_AGENT ' . get_class($e) . ': ' . $e->getMessage());
    qsystem_agent_jawab(503, ['error' => 'layanan_tidak_tersedia']);
}
