<?php
require_once __DIR__ . '/../error_handler.php';
if (session_status() === PHP_SESSION_NONE) session_start();
include __DIR__ . '/../../app/middleware/admin_only.php';
include __DIR__ . '/../../app/config/koneksi.php';

$serviceColumn = $koneksi->query("SHOW COLUMNS FROM tb_permohonan_feedback LIKE 'service_rating'");
$hasServiceRating = $serviceColumn && $serviceColumn->num_rows > 0;
$serviceRatingExpression = $hasServiceRating ? 'service_rating' : 'NULL';

function e_feedback($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$type = in_array($_GET['type'] ?? '', ['tanggapan','aduan'], true) ? $_GET['type'] : '';
$role = in_array($_GET['role'] ?? '', ['pemohon','petugas_registrasi'], true) ? $_GET['role'] : '';
$ratingField = ($_GET['rating_field'] ?? '') === 'service_rating' ? 'service_rating' : 'rating';
$rating = min(5, max(0, (int)($_GET['rating'] ?? 0)));
$search = trim((string)($_GET['search'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$where = " WHERE status='submitted'";
$params = [];
if ($type !== '') { $where .= ' AND jenis_feedback=?'; $params[] = $type; }
if ($role !== '') { $where .= ' AND respondent_role=?'; $params[] = $role; }
if ($rating > 0) { if ($ratingField === 'service_rating' && !$hasServiceRating) { $where .= ' AND 1=0'; } else { $where .= " AND {$ratingField}=?"; $params[] = $rating; } }
if ($search !== '') {
    $where .= ' AND (nama_pemohon LIKE ? OR nama_subjek LIKE ? OR jenis_layanan LIKE ? OR pesan LIKE ?)';
    $like = '%' . $search . '%'; array_push($params, $like, $like, $like, $like);
}
$count = $koneksi->prepare('SELECT COUNT(*) total FROM tb_permohonan_feedback' . $where);
$count->execute($params);
$total = (int)($count->get_result()->fetch_assoc()['total'] ?? 0);
$count->close();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages); $offset = ($page - 1) * $perPage;
$stmt = $koneksi->prepare('SELECT * FROM tb_permohonan_feedback' . $where . " ORDER BY submitted_at DESC,id DESC LIMIT {$perPage} OFFSET {$offset}");
$stmt->execute($params);
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$result = $koneksi->query("SELECT COUNT(*) total,SUM(jenis_feedback='tanggapan') tanggapan,SUM(jenis_feedback='aduan') aduan,ROUND(AVG(CASE WHEN jenis_feedback='tanggapan' THEN rating END),1) rata_rating,ROUND(AVG(CASE WHEN jenis_feedback='tanggapan' THEN {$serviceRatingExpression} END),1) rata_service_rating FROM tb_permohonan_feedback WHERE status='submitted'");
$summary = $result ? $result->fetch_assoc() : [];
function feedback_url(int $page, string $type, string $role, int $rating, string $search): string { return '?' . http_build_query(compact('page','type','role','rating','search') + ['rating_field'=>$GLOBALS['ratingField']]); }
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tanggapan Pemohon - Admin</title><link rel="icon" type="image/png" href="../../assets/prima.png"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"><link rel="stylesheet" href="dashboard_admin.css"><link rel="stylesheet" href="common.css"><style>
.feedback{padding:30px}.summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:18px}.card,.filters,.table-wrap{background:#fff;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,.06)}.card{padding:17px;border-left:5px solid #3498db}.card strong{display:block;font-size:26px;margin-top:6px}.filters{display:flex;gap:10px;align-items:end;flex-wrap:wrap;padding:15px;margin-bottom:18px}.filters label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600}.filters input,.filters select{min-width:165px;padding:9px;border:1px solid #cbd5e1;border-radius:7px}.btn{padding:9px 13px;border:0;border-radius:7px;background:#3498db;color:#fff;text-decoration:none;cursor:pointer}.btn.secondary{background:#64748b}.table-wrap{overflow-x:auto}table{width:100%;min-width:1100px;border-collapse:collapse}th,td{padding:12px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top;font-size:13px}th{background:#f8fafc}.pill{display:inline-block;padding:5px 9px;border-radius:999px;font-weight:700}.aduan{background:#fee2e2;color:#991b1b}.tanggapan{background:#dcfce7;color:#166534}.message{white-space:pre-wrap;min-width:230px}.pagination{display:flex;justify-content:space-between;align-items:center;margin-top:16px}.pagination a{padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:7px;text-decoration:none}.disabled{pointer-events:none;opacity:.45}@media(max-width:768px){.feedback{padding:18px 12px}.summary{grid-template-columns:1fr 1fr}.filters>*{width:100%}.filters input,.filters select{width:100%}}
.filters input,.filters select{font-size:16px;min-height:44px}.btn,.pagination a{min-height:44px;display:inline-flex;align-items:center}th{background:#e8f2fc;color:#234e73}</style></head><body><div class="layout"><aside class="sidebar"><div class="logo">Pelayanan Kependudukan</div><nav><ul><li><a href="dashboard_admin.php">Dashboard</a></li><li><a href="manajemen_operator.php">Manajemen Pengguna</a></li><li><a href="reset_password.php">Reset Password Pengguna</a></li><li><a href="verifikasi_pendaftaran.php">Verifikasi Pendaftaran</a></li><li><a href="laporan_admin.php">Laporan &amp; Analisis</a></li><li><a href="kinerja_operator.php">Kinerja Operator</a></li><li><a href="dokumen_belum_diterima.php">Dokumen Belum Diterima</a></li><li><a href="sip_pkk.php">SIP PKK</a></li><li class="active"><a href="tanggapan_pemohon.php">Tanggapan Pemohon</a></li><li><a href="whistleblowing.php">Whistleblowing</a></li><li><a href="formulir.php">Formulir Kependudukan</a></li><li><a href="manajemen_formulir_digital.php">Manajemen Formulir Digital</a></li><li><a href="pengaturan_layanan.php">Pengaturan Layanan</a></li><li><a href="aktivasi_layanan.php">Aktivasi Layanan</a></li>
                <li class="logout-item"><button id="logoutBtn" class="sidebar-btn">Logout</button></li></ul></nav></aside><div class="menu-toggle">☰</div><main class="main"><header class="header"><div class="left-header"><div class="title">Tanggapan Pemohon</div><div style="color:#7f8c8d;font-size:14px">Rating aplikasi, pelayanan petugas, dan aduan layanan</div></div><div class="user-info"><span>Hai, <?=e_feedback($_SESSION['nama']??'Admin')?></span><button class="logout" id="logoutBtn2">Logout</button></div></header><section class="feedback">
<?php if(!$hasServiceRating): ?><p role="status">Rating pelayanan belum tersedia. Administrator perlu menjalankan migrasi database rating pelayanan.</p><?php endif; ?><div class="summary"><div class="card">Total Masuk<strong><?=(int)($summary['total']??0)?></strong></div><div class="card">Tanggapan<strong><?=(int)($summary['tanggapan']??0)?></strong></div><div class="card">Aduan<strong><?=(int)($summary['aduan']??0)?></strong></div><div class="card">Rating Aplikasi<strong><?=e_feedback($summary['rata_rating']??'-')?> / 5</strong></div><div class="card">Rating Pelayanan<strong><?=e_feedback($summary['rata_service_rating']??'Belum dinilai')?> / 5</strong></div></div>
<form class="filters">
<label>Jenis<select name="type"><option value="">Semua</option><option value="tanggapan" <?=$type==='tanggapan'?'selected':''?>>Tanggapan</option><option value="aduan" <?=$type==='aduan'?'selected':''?>>Aduan</option></select></label>
<label>Pengirim<select name="role"><option value="">Semua</option><option value="pemohon" <?=$role==='pemohon'?'selected':''?>>Pemohon</option><option value="petugas_registrasi" <?=$role==='petugas_registrasi'?'selected':''?>>Petugas Registrasi</option></select></label>
<label>Aspek rating<select name="rating_field"><option value="rating" <?=$ratingField==='rating'?'selected':''?>>Aplikasi</option><option value="service_rating" <?=$ratingField==='service_rating'?'selected':''?>>Pelayanan petugas</option></select></label>
<label>Rating<select name="rating"><option value="0">Semua</option><?php for($i=5;$i>=1;$i--):?><option value="<?=$i?>" <?=$rating===$i?'selected':''?>><?=$i?> bintang</option><?php endfor;?></select></label>
<label>Pencarian<input name="search" value="<?=e_feedback($search)?>" placeholder="Nama, layanan, isi"></label><button class="btn">Cari</button><a class="btn secondary" href="tanggapan_pemohon.php">Reset</a>
</form>
<div class="table-wrap"><table><thead><tr><th>No</th><th>Waktu</th><th>Jenis</th><th>Pengirim</th><th>Layanan</th><th>Pemohon / Subjek</th><th>Rating Aplikasi</th><th>Rating Pelayanan</th><th>Isi</th><th>Pemicu</th></tr></thead><tbody><?php if(!$items):?><tr><td colspan="10" style="text-align:center;padding:28px">Belum ada tanggapan yang sesuai.</td></tr><?php endif;?><?php $no=$offset+1;foreach($items as $item):?><tr><td><?=$no++?></td><td><?=e_feedback($item['submitted_at'])?> WITA</td><td><span class="pill <?=e_feedback($item['jenis_feedback'])?>"><?=ucfirst(e_feedback($item['jenis_feedback']))?></span></td><td><?=$item['respondent_role']==='pemohon'?'Pemohon':'Petugas Registrasi'?></td><td><?=e_feedback($item['jenis_layanan'])?></td><td><?=e_feedback($item['nama_pemohon'])?><br><small><?=e_feedback($item['nama_subjek'])?></small></td><td><?=$item['rating'] ? str_repeat('★',(int)$item['rating']) : '-'?></td><td><?=!empty($item['service_rating']) ? str_repeat('★',min(5,(int)$item['service_rating'])) : 'Belum dinilai'?></td><td class="message"><?=e_feedback($item['pesan']?:'-')?></td><td><?=$item['trigger_type']==='download'?'Unduh dokumen':'Konfirmasi masuk'?></td></tr><?php endforeach;?></tbody></table></div>
<div class="pagination"><span>Menampilkan <?=count($items)?> dari <?=$total?> data · Halaman <?=$page?> dari <?=$pages?></span><div><a class="<?=$page<=1?'disabled':''?>" href="<?=e_feedback(feedback_url(max(1,$page-1),$type,$role,$rating,$search))?>">Sebelumnya</a> <a class="<?=$page>=$pages?'disabled':''?>" href="<?=e_feedback(feedback_url(min($pages,$page+1),$type,$role,$rating,$search))?>">Berikutnya</a></div></div>
</section></main></div><div class="modal-overlay" id="logoutModal"><div class="modal-box"><h3>Konfirmasi Logout</h3><p>Apakah Anda yakin ingin logout?</p><div class="modal-actions"><button id="confirmLogout" class="btn-yes">Ya, Logout</button><button id="cancelLogout" class="btn-no">Batal</button></div></div></div><script>document.addEventListener('DOMContentLoaded',()=>{const sidebar=document.querySelector('.sidebar'),modal=document.getElementById('logoutModal');document.querySelector('.menu-toggle')?.addEventListener('click',()=>sidebar?.classList.toggle('open'));const show=()=>modal?.classList.add('show'),hide=()=>modal?.classList.remove('show');document.getElementById('logoutBtn')?.addEventListener('click',show);document.getElementById('logoutBtn2')?.addEventListener('click',show);document.getElementById('cancelLogout')?.addEventListener('click',hide);document.getElementById('confirmLogout')?.addEventListener('click',()=>location.href='../logout.php');modal?.addEventListener('click',e=>{if(e.target===modal)hide()})});</script></body></html>
