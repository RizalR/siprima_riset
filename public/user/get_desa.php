<?php
require_once '../error_handler.php';
// get_desa.php
include '../../app/config/koneksi.php';

// Debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Tangkap parameter - coba kedua kemungkinan
$kecamatan_id = 0;
if (isset($_GET['kecamatan_id'])) {
    $kecamatan_id = (int)$_GET['kecamatan_id'];
    file_put_contents('debug.log', date('Y-m-d H:i:s') . " - kecamatan_id: " . $kecamatan_id . "\n", FILE_APPEND);
} elseif (isset($_GET['id_kecamatan'])) {
    $kecamatan_id = (int)$_GET['id_kecamatan'];
    file_put_contents('debug.log', date('Y-m-d H:i:s') . " - id_kecamatan: " . $kecamatan_id . "\n", FILE_APPEND);
}

if ($kecamatan_id <= 0) {
    echo '<option value="">Pilih Kecamatan terlebih dahulu</option>';
    exit;
}

// Debug query
file_put_contents('debug.log', date('Y-m-d H:i:s') . " - Querying for kecamatan_id: " . $kecamatan_id . "\n", FILE_APPEND);

// Query database
$query = $koneksi->prepare("SELECT id, nama_desa FROM tb_desa WHERE kecamatan_id = ? ORDER BY nama_desa");
if (!$query) {
    logWithRotation('get_desa prepare: ' . $koneksi->error, 'DB_ERROR');
    echo '<option value="">Gagal memuat data desa</option>';
    exit;
}

$query->bind_param('i', $kecamatan_id);

if (!$query->execute()) {
    logWithRotation('get_desa execute: ' . $query->error, 'DB_ERROR');
    echo '<option value="">Gagal memuat data desa</option>';
    exit;
}

$result = $query->get_result();
$row_count = $result->num_rows;

file_put_contents('debug.log', date('Y-m-d H:i:s') . " - Found " . $row_count . " desa\n", FILE_APPEND);

if ($row_count === 0) {
    echo '<option value="">Tidak ada desa ditemukan untuk kecamatan ini</option>';
    exit;
}

// Output options
while ($row = $result->fetch_assoc()) {
    $id = $row['id'];
    $nama_desa = htmlspecialchars($row['nama_desa'], ENT_QUOTES);
    echo "<option value=\"$id\">$nama_desa</option>";
}

$query->close();
?>