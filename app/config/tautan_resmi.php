<?php
declare(strict_types=1);

// Tautan resmi untuk halaman awal (video tutorial, Instagram, Facebook, TikTok), diisi di app/config/.env
// (contoh: tautan_resmi.env.example). Hanya URL https dengan host yang sesuai jenisnya yang ditampilkan;
// kunci kosong atau tidak valid disembunyikan.
function siprima_tautan_resmi_valid(string $jenis, string $url): bool
{
    $host = [
        'video_tutorial' => ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'],
        'instagram' => ['instagram.com', 'www.instagram.com'],
        'facebook' => ['facebook.com', 'www.facebook.com', 'm.facebook.com'],
        'tiktok' => ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vt.tiktok.com', 'vm.tiktok.com'],
    ][$jenis] ?? [];
    $bagian = parse_url($url);
    return filter_var($url, FILTER_VALIDATE_URL) !== false && is_array($bagian)
        && strtolower((string)($bagian['scheme'] ?? '')) === 'https' && !isset($bagian['user'], $bagian['pass'])
        && in_array(strtolower((string)($bagian['host'] ?? '')), $host, true);
}

/** @return array<string,string> jenis => URL yang lolos validasi */
function siprima_tautan_resmi(): array
{
    static $tautan;
    if ($tautan !== null) return $tautan;
    require_once __DIR__ . '/env_loader.php';
    loadEnv(__DIR__ . '/.env');
    $tautan = [];
    foreach (['video_tutorial' => 'TAUTAN_VIDEO_TUTORIAL', 'instagram' => 'TAUTAN_INSTAGRAM', 'facebook' => 'TAUTAN_FACEBOOK', 'tiktok' => 'TAUTAN_TIKTOK'] as $jenis => $kunci) {
        $url = trim((string)env($kunci, ''));
        if ($url !== '' && siprima_tautan_resmi_valid($jenis, $url)) $tautan[$jenis] = $url;
    }
    return $tautan;
}
