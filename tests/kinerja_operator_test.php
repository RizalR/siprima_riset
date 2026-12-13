<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Laporan/KinerjaOperator.php';
$count = 0;
function checkK($ok,$label) { global $count; if (!$ok) throw new RuntimeException($label); $count++; }
function eventK($status,$time,$actor=7,$type='status_update',$role='operator') {
    return ['status'=>$status,'epoch'=>$time,'actor_id'=>$actor,'actor_role'=>$role,'event_type'=>$type,'alasan'=>'Syarat belum lengkap'];
}
$a = [eventK('diajukan',100,1,'submission','user'),eventK('diproses',200),eventK('selesai',3800)];
$r = kinerjaCycles($a);
checkK(count($r)===1 && $r[0]['duration']===3600 && $r[0]['operator']===7,'Complete cycle attributed to real actor');
$b = $a; array_splice($b,2,0,[eventK('diproses',300,7,'progress_update')]);
checkK(kinerjaCycles($b)[0]['duration']===3600,'Progress does not reset start');
$b = $a; $b[2]['actor_id']=8;
checkK(kinerjaCycles($b)[0]['shared'] && kinerjaCycles($b)[0]['operator']===null,'Shared work excluded');
$b = $a; $b[2]['actor_role']='admin';
checkK(kinerjaCycles($b)[0]['operator']===null,'Admin intervention not credited to operator');
checkK(kinerjaCycles([eventK('selesai',3800)])[0]['duration']===null,'Missing process start not fabricated');
$b = [eventK('diproses',200,7,'progress_update'),eventK('diproses',300),eventK('selesai',3800)];
checkK(kinerjaCycles($b)[0]['duration']===null,'Incomplete progress history cannot fabricate start');
$b = [eventK('diproses',200),eventK('ditolak',300),eventK('diajukan',400,1,'resubmit','user'),eventK('diproses',600,8),eventK('selesai',1200,8)];
$r = kinerjaCycles($b);
checkK(count($r)===2 && $r[0]['operator']===7 && $r[1]['operator']===8 && $r[1]['duration']===600,'Resubmit resets operator and time');
$b = $a; $b[]=eventK('selesai',4000); $b[]=eventK('selesai',4500,8,'document_upload');
checkK(count(kinerjaCycles($b))===1 && kinerjaCycles($b)[0]['end']===3800,'Duplicate terminal and upload not counted twice');
checkK(kinerjaCycles([])===[],'Empty history');
checkK(kinerjaMean([])===null && kinerjaMedian([])===null,'Empty metrics not zero');
checkK(kinerjaMean([60,180,300])===180.0 && kinerjaMedian([60,180,300])===180.0,'Mean and odd median');
checkK(kinerjaMedian([60,180])===120.0,'Even median');
checkK(kinerjaDate('2026-02-30')===null && kinerjaDate('2026-02-28')!==null,'Date boundaries');
$b = [eventK('diproses',200),eventK('selesai',100)];
checkK(kinerjaCycles($b)[0]['duration']===null,'Negative duration excluded');
$b = [eventK('diproses',200),eventK('selesai',300),eventK('ditolak',400)];
checkK(kinerjaCycles($b)[0]['operator']===null,'Conflicting final decisions excluded');
// Waiting time (diajukan -> diproses) and service time (diproses -> selesai/ditolak).
$r = kinerjaCycles($a);
checkK($r[0]['wait']===100 && $r[0]['duration']===3600,'Wait and service time on complete cycle');
$r = kinerjaCycles([eventK('diajukan',100,1,'submission','user'),eventK('diproses',400),eventK('ditolak',1000)]);
checkK($r[0]['wait']===300 && $r[0]['duration']===600,'Rejection has service time');
checkK(kinerjaCycles([eventK('diproses',200),eventK('selesai',800)])[0]['wait']===null,'No submission event, no fabricated wait');
$r = kinerjaCycles([eventK('diajukan',100,1,'submission','user'),eventK('diproses',200),eventK('ditolak',300),eventK('diajukan',1000,1,'resubmit','user'),eventK('diproses',1600,8),eventK('selesai',2000,8)]);
checkK($r[0]['wait']===100 && $r[1]['wait']===600 && $r[1]['duration']===400,'Resubmission starts a new wait');
$r = kinerjaCycles([eventK('diajukan',100,1,'submission','user'),eventK('diajukan',150,1,'submission','user'),eventK('diproses',500),eventK('selesai',900)]);
checkK($r[0]['wait']===400,'Wait starts at first submission of the cycle');
$b = $a; array_splice($b,2,0,[eventK('diproses',300,7,'progress_update')]);
checkK(kinerjaCycles($b)[0]['wait']===100,'Progress does not move wait end');
checkK(kinerjaCycles([eventK('diajukan',100,1,'submission','user'),eventK('selesai',500)])[0]['wait']===null,'No processing start, no wait');
// Total service time = wait + service time (diajukan -> selesai/ditolak).
checkK(kinerjaCycles($a)[0]['total']===3700,'Total = wait + service on completed cycle');
checkK(kinerjaCycles([eventK('diajukan',100,1,'submission','user'),eventK('diproses',400),eventK('ditolak',1000)])[0]['total']===900,'Rejection has total time');
checkK(kinerjaCycles([eventK('diproses',200),eventK('selesai',800)])[0]['total']===null,'No submission event, no fabricated total');
checkK(kinerjaCycles([eventK('diajukan',100,1,'submission','user'),eventK('diproses',400)])[0]['total']===null,'Still processing has no total');
checkK(kinerjaStars([])==='Belum dinilai' && kinerjaStars([4,5])==='★★★★★ 4,5 / 5' && kinerjaStars([4,4,5])==='★★★★☆ 4,3 / 5','Star rating text');
$s = kinerjaEmpty();
kinerjaAdd($s,['status'=>'selesai','duration'=>3600,'wait'=>600,'total'=>4200,'service_rating'=>4]); kinerjaAdd($s,['status'=>'selesai','duration'=>null,'service_rating'=>5]);
kinerjaAdd($s,['status'=>'ditolak','duration'=>1800,'wait'=>1200,'total'=>3000]);
kinerjaAdd($s,['status'=>'diproses','duration'=>null,'wait'=>300,'total'=>999]); kinerjaAdd($s,['status'=>'diproses','duration'=>null]);
checkK($s['durations']===[3600,1800] && $s['waits']===[600,1200,300],'Service time includes rejections; wait from all cycles');
checkK($s['totals']===[4200,3000],'Total time only from selesai/ditolak');
$x = kinerjaExcel(['operators'=>[7=>['name'=>'Op <b>x</b>']+$s],'total'=>$s,'excluded'=>[]],'01/10/2026 s.d. 30/10/2026','Unit: Semua unit');
checkK(str_contains($x,'<td>40,00%</td>') && str_contains($x,'<td>20,00%</td>') && str_contains($x,'<td>45 menit</td>'),'Excel percentages and service time');
checkK(str_contains($x,'<td>12 menit</td><td>10 menit</td><td>3 / 5</td>') && str_contains($x,'<td>2 / 3</td>') && str_contains($x,'Median Tunggu'),'Excel waiting time columns');
checkK(str_contains($x,'<td>★★★★★ 4,5 / 5</td><td>2</td>'),'Excel applicant service rating');
checkK(str_contains($x,'Rata-rata Total (detik)') && str_contains($x,'<td>3600</td><td>1 jam 0 menit</td><td>1 jam 0 menit</td><td>2 / 3</td>'),'Excel total time in seconds');
checkK(str_contains($x,'Op &lt;b&gt;x') && !str_contains($x,'<b>x'),'Excel escapes operator name');
checkK(str_contains(kinerjaExcel(['operators'=>[],'total'=>kinerjaEmpty(),'excluded'=>[]],'-','-'),'0,00%'),'Excel empty data');
$ops = [3=>['name'=>'Citra','totals'=>[]]+kinerjaEmpty(), 5=>['name'=>'Budi','totals'=>[600]]+kinerjaEmpty(),
    9=>['name'=>'Ani','totals'=>[100,140]]+kinerjaEmpty(), 4=>['name'=>'Dedi','totals'=>[600]]+kinerjaEmpty(), 2=>['name'=>'Andi','totals'=>[]]+kinerjaEmpty(),
    6=>['name'=>'Eka','totals'=>[600],'service_ratings'=>[3]]+kinerjaEmpty(), 8=>['name'=>'Fani','totals'=>[600],'service_ratings'=>[5]]+kinerjaEmpty()];
kinerjaSortByTotal($ops);
checkK(array_keys($ops)===[9,8,6,5,4,2,3],'Operators sorted by fastest average total, then higher rating, then name, no data last, IDs kept');
echo "$count calculation checks passed\n";
if (!in_array('--read-only-integration',$argv,true)) exit;
require_once __DIR__.'/../app/config/env_loader.php';
loadEnv(__DIR__.'/../app/config/.env');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $db = new mysqli((string)env('DB_HOST','localhost'),(string)env('DB_USER','root'),(string)env('DB_PASS',''),(string)env('DB_NAME'));
} catch (mysqli_sql_exception $e) {
    fwrite(STDERR, "Integration unavailable: database connection failed.\n");
    exit(2);
}
$db->set_charset('utf8mb4');
$db->query('SET SESSION TRANSACTION READ ONLY');
$today = new DateTimeImmutable('today',new DateTimeZone('Asia/Makassar'));
$data = kinerjaLoad($db,$today->modify('first day of this month')->getTimestamp(),time(),'','');
echo json_encode(['history_available'=>$data['history'],'operator_count'=>count($data['operators']),'completed'=>$data['total']['selesai'],'rejected'=>$data['total']['ditolak'],'processing'=>$data['total']['diproses'],'untracked'=>$data['untracked'],'excluded'=>count($data['excluded']),'missing_sources'=>$data['missing']],JSON_UNESCAPED_UNICODE)."\n";
$db->close();