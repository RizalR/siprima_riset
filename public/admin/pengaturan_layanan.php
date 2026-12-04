<?php
require_once '../error_handler.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../../app/middleware/admin_only.php';
require_once __DIR__ . '/../../app/config/service_hours.php';
function sh_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function sh_history_summary(string $payload): string {
    $s = json_decode($payload, true);
    if (!is_array($s)) return '<p>Riwayat tidak dapat dibaca.</p>';
    $names = [1=>'Senin',2=>'Selasa',3=>'Rabu',4=>'Kamis',5=>'Jumat',6=>'Sabtu',7=>'Minggu'];
    $days = array_map(function ($d) use ($names) { return $names[$d] ?? '-'; }, $s['days']);
    $html = '<p><strong>Jadwal rutin:</strong> ' . ($s['enabled'] ? 'Aktif' : 'Nonaktif') . '<br>'
        . sh_escape(implode(', ', $days).' • '.$s['open'].'–'.$s['close'].' WITA') . '</p>';
    $cetak = $s['cetak_kia'] ?? ['blangko' => true, 'tinta' => true, 'catatan' => ''];
    $html .= '<p><strong>Bahan cetak KIA:</strong> Blangko ' . ($cetak['blangko'] ? 'tersedia' : 'habis') . ', tinta ' . ($cetak['tinta'] ? 'tersedia' : 'habis')
        . ($cetak['catatan'] !== '' ? '<br>' . sh_escape($cetak['catatan']) : '') . '</p>';
    if (!$s['events']) return $html . '<p>Belum ada event.</p>';
    foreach ($s['events'] as $event) {
        $html .= '<p><strong>'.sh_escape($event['title']).'</strong> • '.($event['enabled']?'Aktif':'Nonaktif')
            . '<br>'.($event['kind']==='closure'?'Penutupan sementara':'Pemberitahuan saja')
            . '<br>Mulai tampil: '.sh_escape(str_replace('T',' ',$event['announce']))
            . '<br>'.sh_escape(str_replace('T',' ',$event['start']).' s.d. '.str_replace('T',' ',$event['end']).' WITA')
            . '<br>'.nl2br(sh_escape($event['message'])).'</p>';
    }
    return $html;
}
$error = '';
$preview = null;
$draft = null;
$db = null;
$row = null;
$settings = service_hours_defaults();
$audit = [];
$loaded = false;
try {
    $db = service_hours_db();
    $result = $db->query('SELECT payload, revision FROM tb_service_settings WHERE id=1');
    if (!$result || !($row = $result->fetch_assoc())) throw new RuntimeException('Pengaturan belum tersedia. Jalankan migrasi sql/20260906_service_settings.sql.');
    $settings = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
    service_hours_validate($settings);
    $loaded = true;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!csrf_validate()) throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        $action = (string)($_POST['action'] ?? '');
        $next = $settings;
        if ($action === 'schedule') {
            $next['enabled'] = isset($_POST['enabled']);
            $next['days'] = array_values(array_unique(array_map('intval', (array)($_POST['days'] ?? []))));
            sort($next['days']);
            $next['open'] = (string)($_POST['open'] ?? '');
            $next['close'] = (string)($_POST['close'] ?? '');
        } elseif (in_array($action, ['event','preview'], true)) {
            $id = (string)($_POST['event_id'] ?? '');
            if ($id !== '' && !in_array($id, array_column($settings['events'], 'id'), true)) throw new RuntimeException('Event tidak ditemukan.');
            $draft = ['id'=>$id ?: bin2hex(random_bytes(8)), 'enabled'=>isset($_POST['event_enabled']),
                'kind'=>(string)($_POST['kind'] ?? ''), 'title'=>trim((string)($_POST['title'] ?? '')),
                'message'=>trim((string)($_POST['message'] ?? '')), 'announce'=>(string)($_POST['announce'] ?? ''),
                'start'=>(string)($_POST['start'] ?? ''), 'end'=>(string)($_POST['end'] ?? '')];
            $next['events'] = array_values(array_filter($next['events'], function ($event) use ($id) { return $event['id'] !== $id; }));
            $next['events'][] = $draft;
        } elseif ($action === 'delete') {
            $id = (string)($_POST['event_id'] ?? '');
            if (!in_array($id, array_column($settings['events'], 'id'), true)) throw new RuntimeException('Event tidak ditemukan.');
            $next['events'] = array_values(array_filter($next['events'], function ($event) use ($id) {
                return $event['id'] !== $id;
            }));
        } elseif ($action === 'cetak_kia') {
            $next['cetak_kia'] = ['blangko' => ($_POST['blangko'] ?? '') === 'tersedia', 'tinta' => ($_POST['tinta'] ?? '') === 'tersedia',
                'catatan' => trim((string)($_POST['catatan'] ?? ''))];
        } elseif ($action === 'cancel') {
            $found = false;
            foreach ($next['events'] as &$event) {
                if ($event['id'] === (string)($_POST['event_id'] ?? '')) { $event['enabled'] = false; $found = true; }
            }
            unset($event);
            if (!$found) throw new RuntimeException('Event tidak ditemukan.');
        } else {
            throw new RuntimeException('Aksi tidak valid.');
        }
        service_hours_validate($next);
        if ($action === 'preview') {
            $preview = [
                service_hours_notice_for($draft, service_hours_datetime($draft['announce']), $next),
                service_hours_notice_for($draft, service_hours_datetime($draft['start']), $next)
            ];
        } else {
            if (!$db->begin_transaction()) throw new RuntimeException('Tidak dapat memulai penyimpanan.');
            try {
                $lockedResult = $db->query('SELECT payload, revision FROM tb_service_settings WHERE id=1 FOR UPDATE');
                if (!$lockedResult || !($locked = $lockedResult->fetch_assoc())) throw new RuntimeException('Pengaturan tidak dapat dibaca.');
                if ((int)$locked['revision'] !== (int)($_POST['revision'] ?? 0)) {
                    throw new RuntimeException('Pengaturan telah diubah admin lain. Muat ulang halaman sebelum menyimpan.');
                }
                $payload = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $stmt = $db->prepare('UPDATE tb_service_settings SET payload=?, revision=revision+1 WHERE id=1');
                if (!$stmt) throw new RuntimeException('Penyimpanan gagal.');
                $stmt->bind_param('s', $payload);
                if (!$stmt->execute()) throw new RuntimeException('Penyimpanan gagal.');
                $stmt->close();
                $adminId = (int)$_SESSION['id_user'];
                $at = (new DateTimeImmutable('now', new DateTimeZone(SERVICE_HOURS_TIMEZONE)))->format('Y-m-d H:i:s');
                $stmt = $db->prepare('INSERT INTO tb_service_settings_audit (admin_id,changed_at,action,before_payload,after_payload) VALUES (?,?,?,?,?)');
                if (!$stmt) throw new RuntimeException('Riwayat tidak dapat disimpan.');
                $before = $locked['payload'];
                $stmt->bind_param('issss', $adminId, $at, $action, $before, $payload);
                if (!$stmt->execute()) throw new RuntimeException('Riwayat tidak dapat disimpan.');
                $stmt->close();
                if (!$db->commit()) throw new RuntimeException('Penyimpanan gagal.');
                $_SESSION['service_settings_saved'] = true;
                header('Location: pengaturan_layanan.php');
                exit;
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            }
        }
    }
    $history = $db->query('SELECT id,admin_id,changed_at,action,before_payload,after_payload FROM tb_service_settings_audit ORDER BY id DESC LIMIT 30');
    if ($history) $audit = $history->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    $error = $e instanceof mysqli_sql_exception || $e instanceof JsonException ? 'Database pengaturan tidak dapat diproses. Hubungi pengelola aplikasi.' : $e->getMessage();
}
if (!$loaded) { $settings = service_hours_defaults(); $row = null; }
$saved = !empty($_SESSION['service_settings_saved']);
unset($_SESSION['service_settings_saved']);
$now = new DateTimeImmutable('now', new DateTimeZone(SERVICE_HOURS_TIMEZONE));
$status = service_hours_status($now, $row ? $settings : array_merge($settings, ['unavailable'=>true]));
$edit = $draft;
if (!$edit && isset($_GET['edit'])) {
    foreach ($settings['events'] as $event) { if ($event['id'] === $_GET['edit']) $edit = $event; }
}
$edit = $edit ?? ['id'=>'','enabled'=>true,'kind'=>'closure','title'=>'','message'=>'','announce'=>'','start'=>'','end'=>''];
// A preview of a new event must remain a new event when submitted again.
if ($draft && empty($_POST['event_id'])) $edit['id'] = '';
$nextChange = service_hours_next_change($now, $row ? $settings : array_merge($settings, ['unavailable'=>true]));
$dayNames = [1=>'Senin',2=>'Selasa',3=>'Rabu',4=>'Kamis',5=>'Jumat',6=>'Sabtu',7=>'Minggu'];
$events = $settings['events'];
usort($events, function ($a, $b) { return strcmp($b['start'], $a['start']); });
$revision = (int)($row['revision'] ?? 0);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pengaturan Layanan - Admin ST PRIMA</title>
<link rel="icon" href="../assets/prima1.png">
<link rel="stylesheet" href="common.css">
<link rel="stylesheet" href="css/pengaturan_layanan.css?v=20260907-1">
</head>
<body>
<div class="layout">
<aside class="sidebar">
        <div class="logo">Pelayanan Kependudukan</div>
        <?php include __DIR__ . '/admin_sidebar.php'; ?>
    </aside>
<button type="button" class="menu-toggle" aria-label="Buka atau tutup menu admin">☰</button>
<main class="main">
    <header class="header">
        <div class="left-header">
            <h1 class="title">Pengaturan Layanan</h1>
            <p class="settings-subtitle">Jadwal pengajuan dan pemberitahuan LINE/Umum dan ADD • WITA</p>
        </div>
        <div class="user-info">
            <span>Hai, <?= sh_escape($_SESSION['nama'] ?? 'Admin') ?></span>
            <button type="button" class="logout" id="logoutBtn2">Logout</button>
        </div>
    </header>
    <div class="content service-settings">
<?php if ($saved): ?><p class="notice success" role="status">Pengaturan berhasil disimpan. Perubahan berlaku pada pemeriksaan pengajuan berikutnya.</p><?php endif; ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=sh_escape($error)?></p><?php endif; ?>
<section class="panel">
<h2>Status pengajuan saat ini <span class="badge <?=$status['is_open']?'open':'closed'?>"><?=$status['is_open']?'Aktif':'Dibatasi'?></span></h2>
<p><?=$status['is_open'] ? 'Pengajuan baru, edit, dan ajukan kembali tersedia.' : sh_escape(service_hours_closed_message($status))?></p>
<p><strong>Jadwal rutin:</strong> <?=sh_escape($status['label'])?></p>
<?php if ($nextChange): ?><p><strong>Perubahan berikutnya:</strong> Pengajuan <?=$nextChange['is_open']?'aktif':'dibatasi'?> pada <?=sh_escape($nextChange['at'])?>.</p><?php endif; ?>
<p class="muted">Login, status permohonan, dan unduh dokumen tetap tersedia. KUA/PASUTRI, AHLAK, ST SEHATI, admin, dan operator tetap dapat bekerja.</p>
</section>
<nav class="tabs" aria-label="Bagian pengaturan"><a href="#jadwal">Jam rutin</a><a href="#event">Event & pemberitahuan</a><a href="#cetak-kia">Bahan cetak KIA</a><a href="#riwayat">Riwayat</a></nav>
<section class="panel" id="jadwal">
<h2>Jam layanan rutin</h2>
<form method="post">
<?=csrf_input()?><input type="hidden" name="revision" value="<?=$revision?>"><input type="hidden" name="action" value="schedule">
<label class="check"><input type="checkbox" name="enabled" <?=$settings['enabled']?'checked':''?>> Batasi pengajuan sesuai jadwal rutin</label>
<p class="muted">Jika dinonaktifkan, pengajuan tersedia 24 jam kecuali ada event penutupan aktif.</p>
<fieldset><legend>Hari layanan</legend><div class="days"><?php foreach ($dayNames as $day=>$name): ?><label class="check"><input type="checkbox" name="days[]" value="<?=$day?>" <?=in_array($day,$settings['days'],true)?'checked':''?>><?=$name?></label><?php endforeach; ?></div></fieldset>
<div class="grid"><label>Jam buka<input type="time" name="open" required value="<?=sh_escape($settings['open'])?>"></label><label>Jam tutup<input type="time" name="close" required value="<?=sh_escape($settings['close'])?>"></label></div>
<button <?=$row?'':'disabled'?>>Simpan jadwal</button>
</form>
</section>
<section class="panel" id="event">
<h2><?=$edit['id']?'Edit event':'Tambah event / hari libur'?></h2>
<p>Untuk libur sehari, pilih penutupan dari pukul 00.00 sampai 00.00 hari berikutnya. Event selesai otomatis; setelah itu pengajuan mengikuti jadwal rutin.</p>
<form method="post" id="event-form">
<?=csrf_input()?><input type="hidden" name="revision" value="<?=$revision?>"><input type="hidden" name="event_id" value="<?=sh_escape($edit['id'])?>">
<div class="grid"><label>Jenis<select name="kind"><option value="closure" <?=$edit['kind']==='closure'?'selected':''?>>Penutupan sementara + pemberitahuan</option><option value="notice" <?=$edit['kind']==='notice'?'selected':''?>>Pemberitahuan saja</option></select></label><label class="check"><input type="checkbox" name="event_enabled" <?=$edit['enabled']?'checked':''?>>Aktifkan / jadwalkan event</label></div>
<label>Judul<input name="title" required maxlength="200" value="<?=sh_escape($edit['title'])?>" placeholder="Contoh: Perbaikan jaringan"></label>
<label>Pesan / alasan<textarea name="message" required maxlength="4000" rows="3" placeholder="Tuliskan informasi untuk masyarakat. Keterangan waktu dan layanan terdampak ditambahkan otomatis untuk penutupan."><?=sh_escape($edit['message'])?></textarea></label>
<div class="grid three"><?php foreach (['announce'=>'Mulai tampil pemberitahuan','start'=>'Mulai event','end'=>'Selesai event'] as $key=>$label): ?><label><?=$label?> (WITA)<input type="datetime-local" name="<?=$key?>" required value="<?=sh_escape($edit[$key])?>"></label><?php endforeach; ?></div>
<p class="muted">Penutupan hanya membatasi pengajuan baru, edit, dan ajukan kembali LINE/Umum dan ADD. Jadwal penutupan yang bertabrakan tidak dapat disimpan. Jika beberapa pengumuman bersamaan, penutupan aktif ditampilkan lebih dahulu.</p>
<div class="actions"><button name="action" value="preview" class="secondary" <?=$row?'':'disabled'?>>Pratinjau pesan</button><button name="action" value="event" <?=$row?'':'disabled'?>>Simpan event</button><?php if ($edit['id']): ?><a href="pengaturan_layanan.php#event">Batal edit</a><?php endif; ?></div>
</form>
<?php if ($preview): ?><div class="preview"><h3>Pratinjau pemberitahuan</h3><?php foreach ($preview as $i=>$notice): ?><h4><?=$i?'Saat event berlangsung':'Saat mulai diumumkan'?> — <?=sh_escape($notice['title'])?></h4><p><?=nl2br(sh_escape($notice['message']))?></p><?php endforeach; ?></div><?php endif; ?>
</section>
<section class="panel">
<h2>Daftar event</h2>
<?php if (!$events): ?><p class="muted">Belum ada event. Tambahkan pemberitahuan atau jadwal penutupan melalui formulir di atas.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Event</th><th>Mulai tampil</th><th>Periode WITA</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($events as $event):
$stamp=$now->format('Y-m-d\TH:i');
$label=!$event['enabled']?'Nonaktif':($stamp >= $event['end']?'Selesai':($stamp >= $event['start']?'Berlangsung':'Terjadwal'));
?>
<tr><td><strong><?=sh_escape($event['title'])?></strong><br><?=$event['kind']==='closure'?'Penutupan sementara':'Pemberitahuan saja'?></td><td><?=sh_escape(str_replace('T',' ',$event['announce']))?></td><td><?=sh_escape(str_replace('T',' ',$event['start']))?><br>s.d. <?=sh_escape(str_replace('T',' ',$event['end']))?></td><td><?=$label?></td><td><a href="?edit=<?=sh_escape($event['id'])?>#event">Edit</a>
<?php if ($event['enabled'] && $stamp < $event['end']): ?><form method="post" class="inline"><?=csrf_input()?><input type="hidden" name="revision" value="<?=$revision?>"><input type="hidden" name="event_id" value="<?=sh_escape($event['id'])?>"><button class="secondary" name="action" value="cancel">Nonaktifkan</button></form><?php endif; ?>
<form method="post" class="inline" onsubmit="return confirm('Hapus event ini? Pengumuman dan penutupannya akan dihapus. Layanan kembali mengikuti jadwal dan event lain yang berlaku. Riwayat perubahan tetap tersimpan.');">
<?=csrf_input()?>
<input type="hidden" name="revision" value="<?=$revision?>">
<input type="hidden" name="event_id" value="<?=sh_escape($event['id'])?>">
<button type="submit" class="event-delete" name="action" value="delete" aria-label="Hapus event <?=sh_escape($event['title'])?>">Hapus</button>
</form>
</td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php $cetakKia = $settings['cetak_kia'] ?? ['blangko' => true, 'tinta' => true, 'catatan' => '']; ?>
<section class="panel" id="cetak-kia">
<h2>Bahan cetak kartu fisik KIA <span class="badge <?=$cetakKia['blangko'] && $cetakKia['tinta']?'open':'closed'?>"><?=$cetakKia['blangko'] && $cetakKia['tinta']?'Tersedia':'Ditahan'?></span></h2>
<p class="muted">Bila blangko atau tinta habis, PDF KIA tetap terbit dan dapat diunduh. Pemohon diminta belum datang ke kantor atau memesan kurir; operator tidak dapat Konfirmasi Hadir dan membuat nomor antrian KIA sampai bahan kembali tersedia.</p>
<form method="post">
<?=csrf_input()?><input type="hidden" name="revision" value="<?=$revision?>"><input type="hidden" name="action" value="cetak_kia">
<div class="grid"><?php foreach (['blangko'=>'Blangko KIA','tinta'=>'Tinta / ribbon printer'] as $key=>$label): ?><label><?=$label?><select name="<?=$key?>"><option value="tersedia" <?=$cetakKia[$key]?'selected':''?>>Tersedia</option><option value="habis" <?=$cetakKia[$key]?'':'selected'?>>Habis</option></select></label><?php endforeach; ?></div>
<label>Catatan untuk pemohon (opsional)<textarea name="catatan" maxlength="300" rows="2" placeholder="Contoh: Blangko dijadwalkan tiba minggu depan."><?=sh_escape($cetakKia['catatan'])?></textarea></label>
<button <?=$row?'':'disabled'?>>Simpan bahan cetak</button>
</form>
</section>
<section class="panel" id="riwayat"><h2>Riwayat perubahan</h2><p class="muted">30 perubahan terakhir. Riwayat lengkap tetap tersimpan.</p>
<?php if (!$audit): ?><p>Belum ada perubahan.</p><?php endif; ?>
<?php foreach ($audit as $item): ?><details><summary><?=sh_escape($item['changed_at'])?> WITA • Admin #<?=(int)$item['admin_id']?> • <?=sh_escape(['schedule'=>'Jadwal rutin','event'=>'Simpan event','cancel'=>'Nonaktifkan event','delete'=>'Hapus event','cetak_kia'=>'Bahan cetak KIA'][$item['action']] ?? $item['action'])?></summary><div class="grid"><div><h4>Sebelum</h4><div class="history-snapshot"><?=sh_history_summary($item['before_payload'])?></div></div><div><h4>Sesudah</h4><div class="history-snapshot"><?=sh_history_summary($item['after_payload'])?></div></div></div></details><?php endforeach; ?>
</section>
    </div>
</main>
</div>
<div class="modal-overlay" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <div class="modal-box">
        <h3 id="logoutTitle">Konfirmasi Logout</h3>
        <p>Apakah Anda yakin ingin logout?</p>
        <div class="modal-actions">
            <button type="button" id="confirmLogout" class="btn-danger">Ya, Logout</button>
            <button type="button" id="cancelLogout" class="btn-cancel">Batal</button>
        </div>
    </div>
</div>
<script src="common.js"></script>
</body></html>