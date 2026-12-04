<?php
// Popup survei kepuasan setelah permohonan Selesai: bintang aplikasi & pelayanan, SKM 9 unsur, SPKP 8, SPAK 5.
// Wajib diisi, tidak bisa ditutup/dilewati, cukup sekali sehari (dijaga server). Dibuka oleh: aksi cek saat halaman
// dimuat, tombol unduh bertanda data-feedback-table/id, kartu bertanda data-feedback-auto, atau requestPermohonanFeedback().
require_once __DIR__ . '/functions/permohonan_survei.php';
$feedbackCsrf = csrf_token();
$fbEsc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$fbChips = static function (string $name, array $labels, string $kelas, ?int $bawaan = null) use ($fbEsc): string {
    $html = '<div class="fb-chips ' . $kelas . '">';
    foreach ($labels as $nilai => $label) {
        $html .= '<label class="fb-chip"><input type="radio" name="' . $fbEsc($name) . '" value="' . (int)$nilai . '"' . ($bawaan === (int)$nilai ? ' checked' : '') . '><span><b>' . (int)$nilai . '</b> ' . $fbEsc($label) . '</span></label>';
    }
    return $html . '</div>';
};
$fbProfil = permohonan_survei_profil();
?>
<style>
.feedback-overlay{position:fixed;inset:0;background:rgba(15,23,42,.72);display:none;align-items:center;justify-content:center;padding:12px;z-index:10050}
.feedback-overlay.show{display:flex}
.feedback-overlay [hidden]{display:none!important}
.feedback-box{width:min(640px,100%);max-height:calc(100dvh - 24px);display:flex;flex-direction:column;overflow:hidden;background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(0,0,0,.3);color:#0f172a;font-size:16px;line-height:1.5}
.fb-head{padding:16px 18px 12px;border-bottom:1px solid #e2e8f0}
.fb-head h3{margin:0;font-size:20px;color:#114f57}
.fb-sub{margin:2px 0 0;color:#0a7885;font-weight:600;overflow-wrap:anywhere}
.fb-steps{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;list-style:none;margin:10px 0 0;padding:0}
.fb-steps li{padding:6px 4px;border-radius:999px;background:#f1f5f9;color:#64748b;font-size:13px;font-weight:600;text-align:center}
.fb-steps li.aktif{background:#0a7885;color:#fff}
.fb-steps li.selesai{background:#ccfbf1;color:#115e59}
.fb-body{padding:14px 18px 4px;overflow-y:auto;flex:1 1 auto;overscroll-behavior:contain}
.fb-note{margin:0 0 12px;padding:10px 12px;border-radius:10px;background:#f0fdfa;color:#134e4a;font-size:14px}
.feedback-box fieldset{min-width:0;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px 12px;margin:0 0 12px}
.feedback-box legend{padding:0 6px;font-weight:700;font-size:15px;color:#114f57}
.fb-tanya{margin:0 0 8px;font-size:15px}
.fb-q.fb-kurang{border-color:#dc2626;background:#fef2f2}
.fb-q.fb-kurang legend::after{content:" — belum dijawab";color:#b91c1c;font-weight:600}
.fb-chips{display:grid;gap:8px;grid-template-columns:1fr 1fr}
.fb-chips--5{grid-template-columns:repeat(5,1fr)}
@media(min-width:560px){.fb-chips--4{grid-template-columns:repeat(4,1fr)}.fb-chips--6{grid-template-columns:repeat(3,1fr)}}
.fb-chip{position:relative;display:block;margin:0}
.fb-chip input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer}
.fb-chip span{display:flex;align-items:center;justify-content:center;gap:6px;height:100%;min-height:44px;box-sizing:border-box;padding:8px;border:1.5px solid #cbd5e1;border-radius:10px;background:#fff;font-size:14px;line-height:1.3;text-align:center}
.fb-chip b{flex:none;display:inline-grid;place-items:center;min-width:22px;height:22px;border-radius:50%;background:#e2e8f0;font-size:13px}
.fb-chips--5 .fb-chip b{background:none;min-width:0}
.fb-chip input:checked+span{border-color:#0a7885;background:#ccfbf1;color:#134e4a;font-weight:700}
.fb-chip input:checked+span b{background:#0a7885;color:#fff}
.fb-chips--5 .fb-chip input:checked+span b{background:none;color:inherit}
.fb-chip input:focus-visible+span{outline:3px solid #0891b2;outline-offset:2px}
.fb-field{display:block;font-weight:600;font-size:15px}
.fb-field small{font-weight:400;color:#475569}
.fb-field select,.fb-field input,.fb-field textarea{display:block;width:100%;box-sizing:border-box;margin-top:4px;min-height:44px;padding:9px 10px;border:1px solid #94a3b8;border-radius:10px;background:#fff;color:#0f172a;font:inherit;font-size:16px;font-weight:400}
.fb-profil{display:grid;gap:10px;grid-template-columns:1fr 1fr}
.fb-seksi{margin:6px 0 8px;font-size:16px;color:#114f57}
.fb-skala{margin:0 0 10px;font-size:14px;color:#475569}
.feedback-error{color:#b91c1c;font-size:14px;font-weight:600;margin:0}
.feedback-error:not(:empty){padding:8px 18px 0}
.fb-foot{display:flex;gap:10px;justify-content:flex-end;padding:12px 18px 14px;border-top:1px solid #e2e8f0}
.fb-foot button{min-height:48px;padding:10px 18px;border:0;border-radius:10px;font:inherit;font-weight:700;cursor:pointer}
.fb-utama{background:#0a7885;color:#fff;flex:1 1 auto;max-width:260px}
.fb-utama:disabled{opacity:.6;cursor:wait}
.fb-kedua{background:#e2e8f0;color:#0f172a}
.feedback-done{padding:24px 20px;text-align:center}
.feedback-done .fb-ikon{display:inline-grid;place-items:center;width:56px;height:56px;margin:0 auto 10px;border-radius:50%;background:#ccfbf1;color:#0a7885;font-size:28px;font-weight:700}
.feedback-done p{color:#475569}
.feedback-done .fb-foot{justify-content:center;border:0;padding-bottom:0}
@media(max-width:480px){.feedback-overlay{padding:0;align-items:flex-end}.feedback-box{max-height:100dvh;border-radius:16px 16px 0 0}.fb-profil{grid-template-columns:1fr}}
</style>
<div class="feedback-overlay" id="feedbackOverlay" role="dialog" aria-modal="true" aria-labelledby="feedbackTitle">
  <form class="feedback-box" id="feedbackForm" novalidate>
    <div class="fb-head">
      <h3 id="feedbackTitle">Survei Kepuasan Layanan</h3>
      <p class="fb-sub" id="feedbackSubject"></p>
      <ol class="fb-steps" aria-label="Langkah survei"><li class="aktif">1. Penilaian</li><li>2. Unsur layanan</li><li>3. Pernyataan</li></ol>
    </div>
    <div class="fb-body" id="feedbackBody">
      <section class="fb-step" data-step="1">
        <p class="fb-note">Permohonan Anda sudah selesai. Mohon isi survei singkat ini (sekali sehari, sekitar 3 menit) untuk membantu kami meningkatkan pelayanan.</p>
        <fieldset><legend>Kemudahan aplikasi ST PRIMA</legend>
          <?= $fbChips('feedback_rating', array_combine(range(1, 5), array_fill(0, 5, '★')), 'fb-chips--5', 5) ?>
        </fieldset>
        <fieldset><legend>Pelayanan petugas</legend>
          <p class="fb-tanya"><small>Kejelasan informasi dan bantuan selama permohonan diproses.</small></p>
          <?= $fbChips('feedback_service_rating', array_combine(range(1, 5), array_fill(0, 5, '★')), 'fb-chips--5', 5) ?>
        </fieldset>
        <label class="fb-field" for="feedbackMessage">Saran / pengaduan <small id="feedbackMessageHint">(opsional)</small>
          <textarea id="feedbackMessage" name="pesan" rows="3" maxlength="1000" placeholder="Tuliskan saran atau pengaduan Anda"></textarea>
        </label>
      </section>
      <section class="fb-step" data-step="2" hidden>
        <fieldset><legend>Profil responden (opsional)</legend>
          <div class="fb-profil">
            <label class="fb-field">Jenis kelamin<select name="jenis_kelamin"><option value="">— Tidak diisi —</option><?php foreach ($fbProfil['jenis_kelamin'] as $k => $v): ?><option value="<?= $fbEsc($k) ?>"><?= $fbEsc($v) ?></option><?php endforeach; ?></select></label>
            <label class="fb-field">Usia (tahun)<input type="number" name="usia" min="15" max="120" inputmode="numeric" placeholder="Contoh: 35"></label>
            <label class="fb-field">Pendidikan terakhir<select name="pendidikan"><option value="">— Tidak diisi —</option><?php foreach ($fbProfil['pendidikan'] as $k => $v): ?><option value="<?= $fbEsc($k) ?>"><?= $fbEsc($v) ?></option><?php endforeach; ?></select></label>
            <label class="fb-field">Pekerjaan<select name="pekerjaan"><option value="">— Tidak diisi —</option><?php foreach ($fbProfil['pekerjaan'] as $k => $v): ?><option value="<?= $fbEsc($k) ?>"><?= $fbEsc($v) ?></option><?php endforeach; ?></select></label>
          </div>
        </fieldset>
        <h4 class="fb-seksi">Survei Kepuasan Masyarakat</h4>
        <?php $no = 0; foreach (permohonan_survei_skm() as $kode => [$judul, $tanya, $label]): $no++; ?>
        <fieldset class="fb-q" data-wajib="<?= $fbEsc($kode) ?>"><legend><?= $no ?>. <?= $fbEsc($judul) ?></legend>
          <p class="fb-tanya"><?= $fbEsc($tanya) ?></p>
          <?= $fbChips($kode, array_combine(range(1, 4), $label), 'fb-chips--4') ?>
        </fieldset>
        <?php endforeach; ?>
      </section>
      <section class="fb-step" data-step="3" hidden>
        <p class="fb-skala">Pilih seberapa setuju Anda: 1 = sangat tidak setuju sampai 6 = sangat setuju.</p>
        <h4 class="fb-seksi">Kualitas pelayanan</h4>
        <?php $no = 0; foreach (permohonan_survei_spkp() as $kode => [$judul, $tanya]): $no++; ?>
        <fieldset class="fb-q" data-wajib="<?= $fbEsc($kode) ?>"><legend><?= $no ?>. <?= $fbEsc($judul) ?></legend>
          <p class="fb-tanya"><?= $fbEsc($tanya) ?></p>
          <?= $fbChips($kode, permohonan_survei_likert(), 'fb-chips--6') ?>
        </fieldset>
        <?php endforeach; ?>
        <h4 class="fb-seksi">Pelayanan bebas korupsi</h4>
        <?php foreach (permohonan_survei_spak() as $kode => [$judul, $tanya]): $no++; ?>
        <fieldset class="fb-q" data-wajib="<?= $fbEsc($kode) ?>"><legend><?= $no ?>. <?= $fbEsc($judul) ?></legend>
          <p class="fb-tanya"><?= $fbEsc($tanya) ?></p>
          <?= $fbChips($kode, permohonan_survei_likert(), 'fb-chips--6') ?>
        </fieldset>
        <?php endforeach; ?>
      </section>
    </div>
    <p class="feedback-error" id="feedbackError" role="alert"></p>
    <div class="fb-foot">
      <button type="button" class="fb-kedua" id="feedbackBack" hidden>Kembali</button>
      <button type="button" class="fb-utama" id="feedbackNext">Lanjut</button>
      <button type="submit" class="fb-utama" id="feedbackSend" hidden>Kirim Survei</button>
    </div>
  </form>
  <section class="feedback-box feedback-done" id="feedbackDone" hidden>
    <div class="fb-ikon" aria-hidden="true">✓</div>
    <h3 id="feedbackDoneTitle">Terima kasih</h3>
    <p id="feedbackDoneText">Survei Anda tersimpan dan membantu kami meningkatkan pelayanan.</p>
    <div class="fb-foot"><button type="button" class="fb-utama" id="feedbackDoneClose">Tutup</button></div>
  </section>
</div>
<script>
(()=>{const endpoint=new URL('../user/permohonan_feedback.php',window.location.href).href,csrf=<?=json_encode($feedbackCsrf)?>,overlay=document.getElementById('feedbackOverlay'),form=document.getElementById('feedbackForm'),done=document.getElementById('feedbackDone'),message=document.getElementById('feedbackMessage'),error=document.getElementById('feedbackError'),body=document.getElementById('feedbackBody'),back=document.getElementById('feedbackBack'),next=document.getElementById('feedbackNext'),send=document.getElementById('feedbackSend');
const steps=Array.from(form.querySelectorAll('.fb-step')),marks=Array.from(form.querySelectorAll('.fb-steps li'));let context=null,busy=false,step=0;
const post=data=>fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},credentials:'same-origin',body:new URLSearchParams({csrf_token:csrf,...data})}).then(r=>r.json().then(j=>({ok:r.ok,data:j})));
const selectedRating=name=>Number(form.querySelector('input[name="'+name+'"]:checked')?.value||0);
const updateFeedbackRules=()=>{
    const low=selectedRating('feedback_rating')<=3||selectedRating('feedback_service_rating')<=3;
    message.required=low;
    document.getElementById('feedbackMessageHint').textContent=low?'(wajib)':'(opsional)';
    message.placeholder=low?'Mohon ceritakan kendala Anda untuk rating 3 bintang atau kurang':'Tuliskan saran atau pengaduan Anda';
};
const showStep=n=>{step=n;steps.forEach((s,i)=>{s.hidden=i!==n;});marks.forEach((m,i)=>{m.classList.toggle('aktif',i===n);m.classList.toggle('selesai',i<n);});back.hidden=n===0;next.hidden=n===steps.length-1;send.hidden=n!==steps.length-1;error.textContent='';body.scrollTop=0;};
// Langkah lengkap? Pertanyaan wajib yang belum dijawab ditandai dan difokuskan.
const checkStep=n=>{
    if(n===0){updateFeedbackRules();if(message.required&&!message.value.trim()){error.textContent='Mohon ceritakan kendala Anda untuk rating 3 bintang atau kurang.';message.focus();return false;}return true;}
    if(n===1){const usia=form.querySelector('input[name="usia"]');if(usia.value!==''&&!usia.checkValidity()){error.textContent='Usia diisi angka 15 sampai 120, atau dikosongkan.';usia.focus();return false;}}
    let first=null;steps[n].querySelectorAll('[data-wajib]').forEach(q=>{const ok=!!q.querySelector('input:checked');q.classList.toggle('fb-kurang',!ok);if(!ok&&!first)first=q;});
    if(first){error.textContent='Masih ada pertanyaan yang belum dijawab (ditandai merah).';first.scrollIntoView({block:'center'});first.querySelector('input')?.focus({preventScroll:true});return false;}
    return true;
};
const finish=()=>{overlay.classList.remove('show');document.body.style.overflow='';const callback=context?.callback;context=null;if(typeof callback==='function')callback();};
const showDone=text=>{form.hidden=true;done.hidden=false;document.getElementById('feedbackDoneText').textContent=text||'Survei Anda tersimpan dan membantu kami meningkatkan pelayanan.';overlay.setAttribute('aria-labelledby','feedbackDoneTitle');document.getElementById('feedbackDoneClose').focus();};
const open=(table,id,info,callback)=>{context={table,id:String(id),callback};form.reset();form.querySelectorAll('.fb-kurang').forEach(q=>q.classList.remove('fb-kurang'));
    const subjek=info&&info.nama_subjek&&info.nama_subjek!=='-'?' • '+info.nama_subjek:'';document.getElementById('feedbackSubject').textContent=info&&info.layanan?info.layanan+subjek:'';
    form.hidden=false;done.hidden=true;overlay.setAttribute('aria-labelledby','feedbackTitle');updateFeedbackRules();showStep(0);overlay.classList.add('show');document.body.style.overflow='hidden';};
form.addEventListener('change',e=>{const q=e.target.closest?.('[data-wajib]');if(q)q.classList.remove('fb-kurang');updateFeedbackRules();});
back.addEventListener('click',()=>{if(step>0)showStep(step-1);});
next.addEventListener('click',()=>{if(checkStep(step))showStep(step+1);});
document.getElementById('feedbackDoneClose').addEventListener('click',finish);
form.addEventListener('submit',e=>{e.preventDefault();if(!context||busy)return;
    for(let i=0;i<steps.length;i++){if(!checkStep(i)){if(i!==step){showStep(i);checkStep(i);}return;}}
    const payload={action:'submit',source_table:context.table,permohonan_id:context.id,jenis_feedback:'tanggapan',rating:String(selectedRating('feedback_rating')),service_rating:String(selectedRating('feedback_service_rating')),pesan:message.value.trim()};
    form.querySelectorAll('[data-wajib]').forEach(q=>{payload[q.dataset.wajib]=q.querySelector('input:checked')?.value||'';});
    ['jenis_kelamin','usia','pendidikan','pekerjaan'].forEach(n=>{payload[n]=String(form.querySelector('[name="'+n+'"]')?.value||'').trim();});
    busy=true;send.disabled=true;error.textContent='';
    post(payload).then(({ok,data})=>{if(!ok||!data.success)throw new Error(data.message||'Survei gagal disimpan.');showDone(data.saved?'':data.message);}).catch(e=>{error.textContent=e.message||'Survei gagal disimpan. Periksa koneksi lalu coba lagi.';}).finally(()=>{busy=false;send.disabled=false;});});
window.requestPermohonanFeedback=(table,id,trigger,callback)=>{if(context){if(typeof callback==='function')callback();return;}post({action:'trigger',source_table:table,permohonan_id:String(id),trigger_type:trigger}).then(({ok,data})=>{if(!ok||!data.success||!data.should_prompt||context){if(typeof callback==='function')callback();return;}open(table,id,data,callback);}).catch(()=>{if(typeof callback==='function')callback();});};
document.addEventListener('click',e=>{const link=e.target.closest('a[data-feedback-table][data-feedback-id]');if(!link||!link.dataset.feedbackTable)return;e.preventDefault();const frame=document.createElement('iframe');frame.hidden=true;frame.src=link.href;document.body.appendChild(frame);setTimeout(()=>frame.remove(),60000);window.requestPermohonanFeedback(link.dataset.feedbackTable,link.dataset.feedbackId,'download');});
// Saat halaman dimuat: survei wajib yang tertunda (termasuk Cetak KTP-el/KIA Selesai) dibuka lagi, maksimal sekali sehari.
const cek=()=>{if(context)return;post({action:'cek'}).then(({ok,data})=>{if(ok&&data.success&&data.should_prompt&&!context)open(data.source_table,data.permohonan_id,data);}).catch(()=>{});};
const auto=document.querySelector('[data-feedback-auto="1"]');if(auto)window.requestPermohonanFeedback(auto.dataset.feedbackTable,auto.dataset.feedbackId,'konfirmasi',cek);else cek();
})();
</script>
