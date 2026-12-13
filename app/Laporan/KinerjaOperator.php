<?php
/** Read-only calculations for operator performance; never infer an operator from a region. */
function kinerjaServices(): array {
    return [
        'tb_kartukeluarga'=>['Kartu Keluarga','Dukcapil'],
        'tb_akta_kelahiran'=>['Akta Kelahiran','Dukcapil'],
        'tb_akta_kematian'=>['Akta Kematian','Dukcapil'],
        'tb_pindah_alamat'=>['Pindah Alamat','Dukcapil'],
        'tb_pindah_online'=>['Pindah Masuk','Dukcapil'],
        'tb_cetak_ktp'=>['Cetak KTP-el','Dukcapil'],
        'tb_kia'=>['KIA','Dukcapil'],
        'tb_kartukeluarga_kua'=>['KK KUA (PASUTRI)','KUA'],
        'tb_akta_kelahiran_ahlak'=>['Akta Kelahiran (AHLAK)','Puskesmas'],
        'tb_akta_kelahiran_rs'=>['Akta Kelahiran RS','Rumah Sakit'],
        'tb_akta_kematian_rs'=>['Akta Kematian RS','Rumah Sakit'],
    ];
}
/** Subjek KIA tersimpan sebagai JSON data_anak; tampilkan nama anak dipisah koma. */
function kinerjaNamaAnak(?string $json): string {
    $anak = json_decode((string)$json, true);
    return is_array($anak) ? implode(', ', array_filter(array_map(static fn($a) => is_array($a) ? trim((string)($a['nama'] ?? '')) : '', $anak))) : '';
}
function kinerjaDate(string $value): ?DateTimeImmutable {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Makassar'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}
function kinerjaEmpty(): array {
    return ['selesai'=>0,'ditolak'=>0,'diproses'=>0,'durations'=>[],'waits'=>[],'totals'=>[],'rows'=>[],'service_ratings'=>[]];
}
/** Applicant service rating as stars plus average, e.g. "★★★★☆ 4,2 / 5". */
function kinerjaStars(array $ratings): string {
    $mean = kinerjaMean($ratings);
    if ($mean === null) return 'Belum dinilai';
    $full = (int)round($mean);
    return str_repeat('★', $full).str_repeat('☆', 5 - $full).' '.number_format($mean, 1, ',', '.').' / 5';
}
function kinerjaDuration(?float $seconds): string {
    if ($seconds === null) return 'Belum dapat dinilai';
    $minutes = (int)round($seconds / 60);
    return $minutes >= 1440 ? floor($minutes / 1440).' hari '.floor(($minutes % 1440) / 60).' jam'
        : ($minutes >= 60 ? floor($minutes / 60).' jam '.($minutes % 60).' menit' : $minutes.' menit');
}
function kinerjaMean(array $values): ?float { return $values ? array_sum($values) / count($values) : null; }
function kinerjaMedian(array $values): ?float {
    if (!$values) return null;
    sort($values); $n = count($values); $middle = intdiv($n, 2);
    return $n % 2 ? (float)$values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
}
/** Collapse status events into submission cycles. Upload/comment events do not change outcomes. */
function kinerjaCycles(array $events): array {
    $cycles = []; $cycle = null; $previous = null;
    foreach ($events as $event) {
        $status = $event['status'];
        $type = $event['event_type'] ?? '';
        if (!in_array($status, ['diajukan','diproses','selesai','ditolak'], true)
            || (!in_array($type, ['', 'submission','resubmission','resubmit','status_update','progress_update'], true))) continue;
        $epoch = (int)$event['epoch'];
        $terminal = $cycle && in_array($cycle['status'], ['selesai','ditolak'], true);
        if ($terminal && $status === $cycle['status']) continue;
        if ($cycle === null || ($status === 'diajukan' && $previous !== 'diajukan')
            || ($terminal && $status === 'diproses')) {
            if ($cycle !== null) $cycles[] = $cycle;
            // submitted = when the cycle was filed; null when it starts at diproses (no wait can be measured).
            $cycle = ['status'=>$status,'start'=>null,'end'=>$epoch,'actors'=>[],'unknown'=>false,
                'reason'=>'','began'=>$epoch,'cycle'=>count($cycles) + 1,'duration'=>null,'wait'=>null,'total'=>null,
                'submitted'=>$status === 'diajukan' ? $epoch : null];
        }
        if ($status === 'diproses' && $previous !== 'diproses' && $cycle['start'] === null && $type !== 'progress_update') {
            $cycle['start'] = $epoch;
        }
        if ($status !== 'diajukan') {
            $actor = (int)($event['actor_id'] ?? 0);
            if ($actor > 0 && ($event['actor_role'] ?? '') === 'operator') $cycle['actors'][$actor] = true;
            else $cycle['unknown'] = true;
        }
        if ($terminal && in_array($status, ['selesai','ditolak'], true)) $cycle['unknown'] = true;
        $cycle['status'] = $status; $cycle['end'] = $epoch;
        $cycle['reason'] = (string)($event['alasan'] ?? '');
        $previous = $status;
    }
    if ($cycle !== null) $cycles[] = $cycle;
    foreach ($cycles as &$item) {
        $item['operator'] = count($item['actors']) === 1 && !$item['unknown'] ? (int)array_key_first($item['actors']) : null;
        $item['shared'] = count($item['actors']) > 1;
        // Waiting time: filed -> processing started. Service time: processing started -> selesai/ditolak.
        if ($item['submitted'] !== null && $item['start'] !== null && $item['start'] >= $item['submitted']) {
            $item['wait'] = $item['start'] - $item['submitted'];
        }
        if (in_array($item['status'], ['selesai','ditolak'], true) && $item['start'] !== null && $item['end'] >= $item['start']) {
            $item['duration'] = $item['end'] - $item['start'];
        }
        // Total service time: filed -> selesai/ditolak, only when both parts are known.
        if ($item['wait'] !== null && $item['duration'] !== null) $item['total'] = $item['wait'] + $item['duration'];
    }
    unset($item);
    return $cycles;
}
/** Match an applicant rating to its completed cycle; app-only ratings stay separate. */
function kinerjaFeedbackRating(array $cycle, ?array $next, ?array $feedback): ?int {
    if (!$feedback || $cycle['status'] !== 'selesai' || $cycle['operator'] === null
        || ($feedback['respondent_role'] ?? '') !== 'pemohon'
        || ($feedback['status'] ?? '') !== 'submitted' || ($feedback['jenis_feedback'] ?? '') !== 'tanggapan') return null;
    $rating = (int)($feedback['service_rating'] ?? 0);
    $triggered = (int)($feedback['trigger_epoch'] ?? 0);
    $submitted = (int)($feedback['submitted_epoch'] ?? 0);
    if ($rating < 1 || $rating > 5 || $triggered < $cycle['end'] || $submitted < $triggered
        || ($next && ($triggered >= $next['began'] || $submitted >= $next['began']))) return null;
    return $rating;
}
/** Fastest average total service time (seconds) first, then higher applicant rating, then name.
 *  Missing time or rating goes last within its key. Keeps operator-ID keys. */
function kinerjaSortByTotal(array &$operators): void {
    uasort($operators, static function (array $a, array $b): int {
        $ta = kinerjaMean($a['totals'] ?? []); $tb = kinerjaMean($b['totals'] ?? []);
        $ra = kinerjaMean($a['service_ratings'] ?? []); $rb = kinerjaMean($b['service_ratings'] ?? []);
        return (($ta === null) <=> ($tb === null)) ?: ($ta === null ? 0 : $ta <=> $tb)
            ?: (($ra === null) <=> ($rb === null)) ?: ($ra === null ? 0 : $rb <=> $ra)
            ?: strnatcasecmp($a['name'], $b['name']);
    });
}
function kinerjaAdd(array &$stats, array $row): void {
    if (isset($row['service_rating'])) $stats['service_ratings'][] = $row['service_rating'];
    $stats[$row['status']]++;
    if ($row['duration'] !== null && in_array($row['status'], ['selesai','ditolak'], true)) $stats['durations'][] = $row['duration'];
    if (($row['wait'] ?? null) !== null) $stats['waits'][] = $row['wait'];
    if (($row['total'] ?? null) !== null && in_array($row['status'], ['selesai','ditolak'], true)) $stats['totals'][] = $row['total'];
    $stats['rows'][] = $row;
}
/** Read existing history only. Missing schemas are surfaced; no CREATE/UPDATE or fabricated dates. */
function kinerjaLoad(mysqli $db, int $from, int $until, string $service, string $unit): array {
    $data = ['operators'=>[], 'total'=>kinerjaEmpty(), 'excluded'=>[], 'untracked'=>0, 'missing'=>[],
        'history'=>false, 'trend'=>[]];
    $users = $db->query("SELECT id, nama FROM tb_users WHERE role='operator' ORDER BY nama");
    while ($user = $users->fetch_assoc()) {
        $data['operators'][(int)$user['id']] = ['name'=>$user['nama']] + kinerjaEmpty();
    }
    $tables = [];
    $result = $db->query('SHOW TABLES');
    while ($table = $result->fetch_row()) $tables[$table[0]] = true;
    $data['history'] = isset($tables['tb_permohonan_status_history']);
    $feedbackByRequest = [];
    if (isset($tables['tb_permohonan_feedback'])) {
        $column = $db->query("SHOW COLUMNS FROM tb_permohonan_feedback LIKE 'service_rating'");
        if ($column && $column->num_rows) {
            $stmt = $db->prepare("SELECT source_table,permohonan_id,status,jenis_feedback,respondent_role,service_rating,
                UNIX_TIMESTAMP(triggered_at) AS trigger_epoch,UNIX_TIMESTAMP(submitted_at) AS submitted_epoch
                FROM tb_permohonan_feedback WHERE status='submitted' AND jenis_feedback='tanggapan'
                AND respondent_role='pemohon' AND service_rating BETWEEN 1 AND 5 AND submitted_at < FROM_UNIXTIME(?)");
            $stmt->bind_param('i',$until); $stmt->execute();
            $feedbackRows = $stmt->get_result();
            while ($feedback = $feedbackRows->fetch_assoc()) $feedbackByRequest[$feedback['source_table']][(int)$feedback['permohonan_id']] = $feedback;
            $stmt->close();
        }
    }
    $trendFrom = (new DateTimeImmutable('@'.$until))->setTimezone(new DateTimeZone('Asia/Makassar'))
        ->modify('-1 second')->modify('first day of this month')->setTime(0,0)->modify('-5 months')->getTimestamp();
    foreach (kinerjaServices() as $table => [$label,$group]) {
        if (($service !== '' && $service !== $table) || ($unit !== '' && $unit !== $group)) continue;
        if (!isset($tables[$table])) { $data['missing'][] = $label; continue; }
        $key = $table === 'tb_laporan_peristiwa' ? 'id_lapor' : 'id';
        // Coverage audit uses submitted records in the selected interval, not inferred completion dates.
        $sql = "SELECT COUNT(*) AS n FROM $table p WHERE UNIX_TIMESTAMP(p.created_at)>=? AND UNIX_TIMESTAMP(p.created_at)<?";
        if ($data['history']) $sql .= " AND NOT EXISTS (SELECT 1 FROM tb_permohonan_status_history h WHERE h.source_table=? AND h.permohonan_id=p.$key AND UNIX_TIMESTAMP(h.created_at)<?)";
        $stmt = $db->prepare($sql);
        if ($data['history']) $stmt->bind_param('iisi', $from, $until, $table, $until);
        else $stmt->bind_param('ii', $from, $until);
        $stmt->execute(); $data['untracked'] += (int)$stmt->get_result()->fetch_assoc()['n']; $stmt->close();
        if (!$data['history']) continue;
        $applicantField = $table === 'tb_laporan_peristiwa' ? 'nama_pelapor' : 'nama_pemohon';
        $subjectField = match ($table) {
            'tb_akta_kelahiran', 'tb_akta_kelahiran_ahlak', 'tb_akta_kelahiran_rs' => 'nama_bayi',
            'tb_akta_kematian', 'tb_akta_kematian_rs' => 'nama_meninggal',
            'tb_laporan_peristiwa' => 'nama_subjek',
            'tb_cetak_ktp' => 'nama_pemilik',
            'tb_kia' => 'data_anak',
            default => 'nama_kepalaKeluarga',
        };
        $stmt = $db->prepare("SELECT h.permohonan_id,h.status,h.actor_id,h.actor_role,h.event_type,h.alasan,
            UNIX_TIMESTAMP(h.created_at) AS epoch, p.status AS record_status, UNIX_TIMESTAMP(p.updated_at) AS record_epoch, p.$applicantField AS applicant_name, p.$subjectField AS subject_name
            FROM tb_permohonan_status_history h INNER JOIN $table p ON p.$key=h.permohonan_id
            WHERE h.source_table=? AND h.created_at < FROM_UNIXTIME(?)
            ORDER BY h.permohonan_id,h.created_at,h.id");
        $stmt->bind_param('si', $table, $until); $stmt->execute();
        $stmt->bind_result($requestId,$status,$actorId,$actorRole,$eventType,$reason,$epoch,$recordStatus,$recordEpoch,$applicantName,$subjectName);
        $events = []; $lastId = null;
        $consume = static function(array $events, int $id) use (&$data,$table,$label,$group,$from,$until,$trendFrom,$feedbackByRequest): void {
            $cycles = kinerjaCycles($events);
            foreach ($cycles as $index => $row) {
                if ($row['status'] === 'diproses' && $index !== count($cycles) - 1) continue;
                $row += ['id'=>$id,'table'=>$table,'service'=>$label,'unit'=>$group];
                $latest = end($events);
                $row['applicant_name'] = $latest['applicant_name'];
                $row['subject_name'] = $table === 'tb_kia' ? kinerjaNamaAnak($latest['subject_name']) : $latest['subject_name'];
                if ($index === count($cycles) - 1 && !empty($latest['record_epoch'])
                    && $latest['record_epoch'] < $until && $latest['record_status'] !== $row['status']) {
                    $row['operator'] = null;
                    $row['conflict'] = true;
                }
                if ($row['operator'] !== null && !isset($data['operators'][$row['operator']])) {
                    $data['operators'][$row['operator']] = ['name'=>'Operator #'.$row['operator'].' (arsip)'] + kinerjaEmpty();
                }
                if (in_array($row['status'], ['selesai','ditolak'], true) && $row['end'] >= $trendFrom && $row['operator'] !== null) {
                    $month = (new DateTimeImmutable('@'.$row['end']))->setTimezone(new DateTimeZone('Asia/Makassar'))->format('Y-m');
                    $data['trend'][$row['operator']][$month][$row['status']] =
                        ($data['trend'][$row['operator']][$month][$row['status']] ?? 0) + 1;
                }
                if (!in_array($row['status'], ['selesai','ditolak','diproses'], true)) continue;
                if ($row['status'] !== 'diproses' && $row['end'] < $from) continue;
                if ($row['status'] === 'diproses') $row['age'] = $row['start'] !== null ? max(0, $until - $row['start']) : null;
                if ($row['operator'] === null) { $data['excluded'][] = $row; continue; }
                $row['service_rating'] = kinerjaFeedbackRating($row, $cycles[$index + 1] ?? null, $feedbackByRequest[$table][$id] ?? null);
                kinerjaAdd($data['operators'][$row['operator']], $row);
                kinerjaAdd($data['total'], $row);
            }
        };
        while ($stmt->fetch()) {
            if ($lastId !== null && $lastId !== (int)$requestId) { $consume($events, $lastId); $events = []; }
            $lastId = (int)$requestId;
            $events[] = ['status'=>$status,'actor_id'=>$actorId,'actor_role'=>$actorRole,'event_type'=>$eventType,'alasan'=>$reason,'epoch'=>$epoch,'record_status'=>$recordStatus,'record_epoch'=>$recordEpoch,'applicant_name'=>$applicantName,'subject_name'=>$subjectName];
        }
        if ($lastId !== null) $consume($events,$lastId);
        $stmt->close();
    }
    kinerjaSortByTotal($data['operators']); // page table and Excel share this order
    return $data;
}
/** Per-operator recap as an HTML table served as .xls (same pattern as admin/export_laporan.php). */
function kinerjaExcel(array $data, string $periode, string $filter): string {
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $row = static function (string $no, string $name, array $s) use ($e): string {
        $total = $s['selesai'] + $s['ditolak'] + $s['diproses'];
        $pct = static fn(int $n): string => ($total ? number_format(100 * $n / $total, 2, ',', '.') : '0,00').'%';
        return '<tr><td>'.$no.'</td><td>'.$e($name).'</td><td>'.$total.'</td>'
            .'<td>'.$s['selesai'].'</td><td>'.$pct($s['selesai']).'</td>'
            .'<td>'.$s['ditolak'].'</td><td>'.$pct($s['ditolak']).'</td>'
            .'<td>'.$s['diproses'].'</td><td>'.$pct($s['diproses']).'</td>'
            .'<td>'.(($t = kinerjaMean($s['totals'] ?? [])) === null ? '' : (int)round($t)).'</td>'
            .'<td>'.$e(kinerjaDuration($t)).'</td>'
            .'<td>'.$e(kinerjaDuration(kinerjaMedian($s['totals'] ?? []))).'</td>'
            .'<td>'.count($s['totals'] ?? []).' / '.($s['selesai'] + $s['ditolak']).'</td>'
            .'<td>'.$e(kinerjaDuration(kinerjaMean($s['waits'] ?? []))).'</td>'
            .'<td>'.$e(kinerjaDuration(kinerjaMedian($s['waits'] ?? []))).'</td>'
            .'<td>'.count($s['waits'] ?? []).' / '.$total.'</td>'
            .'<td>'.$e(kinerjaDuration(kinerjaMean($s['durations']))).'</td>'
            .'<td>'.$e(kinerjaDuration(kinerjaMedian($s['durations']))).'</td>'
            .'<td>'.count($s['durations']).' / '.($s['selesai'] + $s['ditolak']).'</td>'
            .'<td>'.$e(kinerjaStars($s['service_ratings'] ?? [])).'</td>'
            .'<td>'.count($s['service_ratings'] ?? []).'</td></tr>';
    };
    $html = "\xEF\xBB\xBF<html><head><meta charset=\"utf-8\"><style>table{border-collapse:collapse}th,td{border:1px solid #777;padding:6px}th{background:#e8eef5}</style></head><body>"
        .'<h3>Rekap Kinerja Operator</h3><p>Periode: '.$e($periode).' | '.$e($filter).'</p>'
        .'<table><thead><tr><th>No</th><th>Operator</th><th>Total Siklus</th><th>Selesai</th><th>% Selesai</th>'
        .'<th>Ditolak</th><th>% Ditolak</th><th>Masih Diproses</th><th>% Diproses</th>'
        .'<th>Rata-rata Total (detik)</th><th>Rata-rata Total</th><th>Median Total</th><th>Sampel Total</th>'
        .'<th>Rata-rata Tunggu</th><th>Median Tunggu</th><th>Sampel Tunggu</th>'
        .'<th>Rata-rata Pelayanan</th><th>Median Pelayanan</th><th>Sampel Pelayanan</th><th>Nilai Pelayanan</th><th>Jumlah Tanggapan</th></tr></thead><tbody>';
    $no = 1;
    foreach ($data['operators'] as $s) $html .= $row((string)$no++, $s['name'], $s);
    $html .= str_replace('<tr>', '<tr style="font-weight:bold">', $row('', 'Total', $data['total']));
    return $html.'</tbody></table>'
        .'<p>Persentase = jumlah status ÷ total siklus (selesai + ditolak + masih diproses). Selesai dan ditolak dihitung berdasarkan tanggal keputusan dalam periode; masih diproses adalah posisi pada akhir periode.</p>'
        .'<p>Waktu total = waktu tunggu + waktu pelayanan, yaitu sejak diajukan sampai selesai atau ditolak (sampel dari siklus selesai + ditolak yang kedua waktunya lengkap). Operator diurutkan dari rata-rata waktu total tercepat (dalam detik); jika sama, nilai pelayanan lebih tinggi didahulukan.</p>'
        .'<p>Waktu tunggu = waktu kalender sejak diajukan sampai mulai diproses (sampel dari semua siklus dinilai yang waktunya lengkap). Waktu pelayanan = waktu kalender sejak mulai diproses sampai selesai atau ditolak (sampel dari siklus selesai + ditolak yang waktunya lengkap). Malam dan hari libur ikut terhitung.</p>'
        .'<p>Nilai pelayanan = rata-rata rating pelayanan (1–5) dari tanggapan pemohon pada siklus selesai dalam periode ini. Rating aplikasi tidak dihitung.</p>'
        .'<p>'.count($data['excluded']).' siklus tidak dinilai per individu (pekerjaan bersama, identitas pelaku belum lengkap, atau status tidak cocok dengan riwayat).</p>'
        .'</body></html>';
}