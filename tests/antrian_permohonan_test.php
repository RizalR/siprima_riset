<?php
// Uji kunci urutan antrian dokumen operator (antrianPermohonanPenghalang) pada database lokal sementara.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../public/functions/antrian_permohonan.php';
require_once __DIR__ . '/../app/config/env_loader.php';
loadEnv(__DIR__ . '/../app/config/.env');
if (!in_array((string)env('DB_HOST', 'localhost'), ['localhost', '127.0.0.1', '::1'], true)) throw new RuntimeException('Local database required');
$count = 0;
function verify($condition, string $label): void { global $count; if (!$condition) throw new RuntimeException($label); $count++; }
$db = new mysqli((string)env('DB_HOST', 'localhost'), (string)env('DB_USER', 'root'), (string)env('DB_PASS', ''));
$testDb = 'siprima_antrian_test_' . bin2hex(random_bytes(4));
$created = false;
function row(mysqli $db, string $table, int $id): array { return $db->query("SELECT * FROM `$table` WHERE id = $id")->fetch_assoc(); }
try {
    $db->query("CREATE DATABASE `$testDb` CHARACTER SET utf8mb4"); $created = true; $db->select_db($testDb);
    $db->query("CREATE TABLE tb_users (id INT PRIMARY KEY, role VARCHAR(32), is_active TINYINT)");
    $db->query("CREATE TABLE tb_kecamatan (id INT PRIMARY KEY, nama_kecamatan VARCHAR(100))");
    $db->query("CREATE TABLE tb_operator_kecamatan (operator_id INT, kecamatan_id INT)");
    foreach (['tb_kartukeluarga', 'tb_pindah_alamat', 'tb_pindah_online'] as $t) {
        $db->query("CREATE TABLE `$t` (id INT PRIMARY KEY, status VARCHAR(32), nama_kecamatan VARCHAR(100), created_at DATETIME, resubmitted_at DATETIME NULL)");
    }
    foreach (['tb_akta_kelahiran', 'tb_akta_kematian'] as $t) {
        $db->query("CREATE TABLE `$t` (id INT PRIMARY KEY, status VARCHAR(32), nama_kecamatan VARCHAR(100), created_at DATETIME, resubmitted_at DATETIME NULL, id_rs INT NULL, id_puskes INT NULL)");
    }
    // Operator 10 memegang Alpha + Beta, operator 11 hanya Beta: Beta ikut antrian operator 11 (wilayah paling sedikit).
    $db->query("INSERT INTO tb_users VALUES (10,'operator',1),(11,'operator',1)");
    $db->query("INSERT INTO tb_kecamatan VALUES (1,'Alpha'),(2,'Beta')");
    $db->query("INSERT INTO tb_operator_kecamatan VALUES (10,1),(10,2),(11,2)");
    $db->query("INSERT INTO tb_kartukeluarga (id,status,nama_kecamatan,created_at) VALUES
        (1,'diajukan','Alpha','2026-11-01 08:00:00'),(2,'diajukan','Alpha','2026-11-01 09:00:00'),(3,'diajukan','Beta','2026-11-01 07:00:00')");
    $db->query("INSERT INTO tb_akta_kelahiran (id,status,nama_kecamatan,created_at,id_rs) VALUES (1,'diajukan','Alpha','2026-11-01 06:00:00',5)");
    $db->query("INSERT INTO tb_akta_kematian (id,status,nama_kecamatan,created_at) VALUES (1,'diajukan','Alpha','2026-11-01 08:30:00')");

    verify(antrianPermohonanKecamatanOperator($db, 10) === ['alpha'], 'Kecamatan bersama hanya di antrian pemiliknya');
    verify(antrianPermohonanPenghalang($db, 'tb_kartukeluarga', row($db, 'tb_kartukeluarga', 1)) === '', 'Antrian ke-1 boleh dimulai (Beta tidak ikut antrian operator 10)');
    $pesan = antrianPermohonanPenghalang($db, 'tb_kartukeluarga', row($db, 'tb_kartukeluarga', 2));
    verify(str_contains($pesan, 'ke-3 dari 3'), 'Antrian lintas jenis dokumen: KK ke-3 setelah KK#1 dan Akta Kematian#1');
    verify(antrianPermohonanPenghalang($db, 'tb_akta_kematian', row($db, 'tb_akta_kematian', 1)) !== '', 'Jenis dokumen lain juga dikunci');
    verify(antrianPermohonanPenghalang($db, 'tb_kartukeluarga', row($db, 'tb_kartukeluarga', 3)) === '', 'Kepala antrian operator 11 boleh dimulai');
    verify(antrianPermohonanPenghalang($db, 'tb_akta_kelahiran', row($db, 'tb_akta_kelahiran', 1)) === '', 'Permohonan RS di luar antrian tidak dikunci');
    verify(antrianPermohonanPenghalang($db, 'tb_cetak_ktp', ['id' => 1, 'status' => 'diajukan', 'nama_kecamatan' => 'Alpha']) === '', 'KTP-el tidak dikunci');

    $db->query("UPDATE tb_kartukeluarga SET status='diproses' WHERE id=1");
    verify(antrianPermohonanPenghalang($db, 'tb_kartukeluarga', row($db, 'tb_kartukeluarga', 1)) === '', 'Yang sudah Diproses tidak dicek');
    verify(antrianPermohonanPenghalang($db, 'tb_akta_kematian', row($db, 'tb_akta_kematian', 1)) === '', 'Setelah ke-1 Diproses, berikutnya jadi kepala (Diproses tidak memblokir)');
    verify(str_contains(antrianPermohonanPenghalang($db, 'tb_kartukeluarga', row($db, 'tb_kartukeluarga', 2)), 'ke-2 dari 2'), 'Sisanya tetap urut');
    echo "Antrian checks: $count passed\n";
} finally {
    if ($created && preg_match('/^siprima_antrian_test_[a-f0-9]{8}$/D', $testDb)) $db->query("DROP DATABASE `$testDb`");
}
