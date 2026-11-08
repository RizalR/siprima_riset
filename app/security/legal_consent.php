<?php
// Persetujuan Syarat & Ketentuan dan Kebijakan Privasi saat pendaftaran.
// Naikkan versi setiap kali isi public/syarat_ketentuan.php atau public/kebijakan_privasi.php berubah.

if (!defined('SIPRIMA_TERMS_VERSION')) {
    define('SIPRIMA_TERMS_VERSION', '2026-11-08');
}

if (!function_exists('siprima_terms_accepted')) {
    function siprima_terms_accepted(array $input): bool
    {
        return in_array($input['agree_privacy'] ?? null, ['on', 'true', true], true);
    }
}
