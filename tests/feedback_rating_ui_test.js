// Uji logika popup survei (permohonan_feedback_modal.php) dengan DOM tiruan di VM:
// bintang default 5, pesan wajib bila rating <= 3, semua pertanyaan survei wajib per langkah, tidak bisa dilewati,
// isi kiriman lengkap, layar terima kasih, dan aksi cek saat halaman dimuat. Jalankan: node tests/feedback_rating_ui_test.js
const fs = require('fs');
const vm = require('vm');
const assert = require('assert/strict');
const source = fs.readFileSync('public/user/permohonan_feedback_modal.php','utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1].replace(/<\?=json_encode\(\$feedbackCsrf\)\?>/,'"test-token"');
const kode = {1:['u1','u2','u3','u4','u5','u6','u7','u8','u9'], 2:['p1','p2','p3','p4','p5','p6','p7','p8','a1','a2','a3','a4','a5']};
const answers = {};
const profil = {jenis_kelamin:'',usia:'',pendidikan:'',pekerjaan:''};
const requests = [];
let usiaValid = true;
let reply = {success:true,should_prompt:true,saved:true,layanan:'Kartu Keluarga',nama_subjek:'Budi'};
function node(extra = {}) {
    const classes = new Set();
    return Object.assign({value:'',hidden:false,required:false,disabled:false,textContent:'',placeholder:'',style:{},listeners:{},dataset:{},
        addEventListener(type,fn){(this.listeners[type] ||= []).push(fn);},
        fire(type,event = {}){(this.listeners[type] || []).forEach(fn=>fn({preventDefault(){},target:{},...event}));},
        setAttribute(){},focus(){this.focused=true;},scrollIntoView(){},
        classList:{add:c=>classes.add(c),remove:c=>classes.delete(c),contains:c=>classes.has(c),toggle:(c,on)=>on?classes.add(c):classes.delete(c)}
    }, extra);
}
const questions = {};
const steps = [0,1,2].map(i=>node({querySelectorAll:()=>(kode[i] || []).map(k=>questions[k])}));
for (const k of [...kode[1],...kode[2]]) {
    questions[k] = node({dataset:{wajib:k},querySelector:sel=>sel==='input:checked'?(answers[k]?{value:answers[k]}:null):node()});
}
const marks = [node(),node(),node()];
const elements = {};
const el = id => elements[id] ||= node();
const form = el('feedbackForm');
form.querySelectorAll = sel => sel==='.fb-step'?steps:sel==='.fb-steps li'?marks:sel==='[data-wajib]'?Object.values(questions)
    :sel==='.fb-kurang'?Object.values(questions).filter(q=>q.classList.contains('fb-kurang')):[];
form.querySelector = sel => {
    const checked = sel.match(/^input\[name="([^"]+)"\]:checked$/);
    if (checked) return answers[checked[1]] ? {value:answers[checked[1]]} : null;
    if (sel==='input[name="usia"]') return {value:profil.usia,checkValidity:()=>usiaValid,focus(){}};
    const named = sel.match(/^\[name="([^"]+)"\]$/);
    return named ? {value:profil[named[1]]} : null;
};
form.reset = () => {
    for (const k of Object.keys(answers)) delete answers[k];
    answers.feedback_rating='5';answers.feedback_service_rating='5';
    Object.keys(profil).forEach(k=>profil[k]='');el('feedbackMessage').value='';
};
const documentListeners = {};
const document = {getElementById:el,body:{style:{}},querySelector:()=>null,createElement:()=>node(),
    addEventListener(type,fn){(documentListeners[type] ||= []).push(fn);}};
const window = {location:{href:'http://siprima_gorontalokab_riset.test:8080/public_html/public/user/status_permohonan.php'}};
const context = {document,window,URL,URLSearchParams,setTimeout,fetch:async(url,opts)=>{
    assert.equal(url,'http://siprima_gorontalokab_riset.test:8080/public_html/public/user/permohonan_feedback.php');
    const payload=Object.fromEntries(opts.body);requests.push(payload);
    return {ok:true,json:async()=>payload.action==='cek'?{success:true,should_prompt:false}:reply};
}};
const tick = () => new Promise(resolve=>setImmediate(resolve));
const overlayShown = () => el('feedbackOverlay').classList.contains('show');
const visibleStep = () => steps.findIndex(s=>!s.hidden);
const answer = (codes, value) => codes.forEach(k=>{answers[k]=value;});
async function open(cb){window.requestPermohonanFeedback('tb_kartukeluarga',1,'download',cb);await tick();}
async function submit(){form.fire('submit');await tick();await tick();}
vm.runInNewContext(script,context);
(async()=>{
    await tick();
    assert.equal(requests[0].action,'cek','halaman dimuat memeriksa survei tertunda');
    assert.equal(overlayShown(),false);
    assert.equal(documentListeners.keydown,undefined,'Escape tidak menutup popup');
    assert.equal(el('feedbackOverlay').listeners.click,undefined,'klik di luar tidak menutup popup');
    assert.equal(elements.feedbackSkip,undefined,'tidak ada tombol Lewati');

    let closed=0;await open(()=>closed++);
    assert.equal(requests.at(-1).action,'trigger');
    assert.equal(overlayShown(),true);assert.equal(visibleStep(),0);
    assert.equal(el('feedbackSubject').textContent,'Kartu Keluarga • Budi');
    assert.equal(answers.feedback_rating,'5');assert.equal(answers.feedback_service_rating,'5');
    assert.equal(el('feedbackMessage').required,false);

    // Rating rendah: pesan wajib sebelum lanjut.
    answers.feedback_service_rating='3';form.fire('change');
    assert.equal(el('feedbackMessage').required,true);
    el('feedbackNext').fire('click');assert.equal(visibleStep(),0);assert.match(el('feedbackError').textContent,/3 bintang/);
    el('feedbackMessage').value='Mohon informasi lebih jelas';el('feedbackNext').fire('click');assert.equal(visibleStep(),1);

    // Langkah 2: semua unsur SKM wajib; usia opsional tetapi harus valid bila diisi.
    el('feedbackNext').fire('click');assert.equal(visibleStep(),1);
    assert.ok(kode[1].every(k=>questions[k].classList.contains('fb-kurang')),'pertanyaan kosong ditandai');
    answer(kode[1],'3');form.fire('change',{target:{closest:()=>questions.u1}});
    profil.usia='9';usiaValid=false;el('feedbackNext').fire('click');assert.equal(visibleStep(),1);assert.match(el('feedbackError').textContent,/Usia/);
    profil.usia='';usiaValid=true;el('feedbackNext').fire('click');assert.equal(visibleStep(),2);
    assert.equal(el('feedbackBack').hidden,false);assert.equal(el('feedbackSend').hidden,false);assert.equal(el('feedbackNext').hidden,true);

    // Langkah 3: kirim ditolak bila SPKP/SPAK belum lengkap.
    let before=requests.length;await submit();assert.equal(requests.length,before);
    answer(kode[2],'6');delete answers.a5;await submit();assert.equal(requests.length,before);assert.ok(questions.a5.classList.contains('fb-kurang'));
    answers.a5='5';profil.jenis_kelamin='P';profil.pekerjaan='irt';await submit();
    const sent=requests.at(-1);
    assert.equal(sent.action,'submit');assert.equal(sent.jenis_feedback,'tanggapan');
    assert.equal(sent.rating,'5');assert.equal(sent.service_rating,'3');assert.equal(sent.pesan,'Mohon informasi lebih jelas');
    assert.ok(kode[1].every(k=>sent[k]==='3') && kode[2].every(k=>sent[k]===(k==='a5'?'5':'6')),'semua jawaban terkirim');
    assert.equal(sent.jenis_kelamin,'P');assert.equal(sent.usia,'');assert.equal(sent.pekerjaan,'irt');
    assert.equal(el('feedbackDone').hidden,false);assert.equal(form.hidden,true);assert.equal(closed,0);
    el('feedbackDoneClose').fire('click');assert.equal(overlayShown(),false);assert.equal(closed,1);

    // Gagal simpan: popup tetap terbuka dengan pesan galat.
    reply={success:true,should_prompt:true,saved:true};await open();
    assert.equal(overlayShown(),true);assert.equal(visibleStep(),0);
    answer(kode[1],'4');answer(kode[2],'6');
    el('feedbackNext').fire('click');el('feedbackNext').fire('click');
    reply={success:false,message:'Survei belum dapat disimpan.'};await submit();
    assert.equal(overlayShown(),true);assert.equal(el('feedbackError').textContent,'Survei belum dapat disimpan.');
    reply={success:true,saved:false,message:'Anda sudah mengisi survei hari ini. Terima kasih.'};await submit();
    assert.equal(el('feedbackDoneText').textContent,'Anda sudah mengisi survei hari ini. Terima kasih.');
    console.log('PASS: cek saat dimuat, default bintang, pesan rating rendah, semua pertanyaan wajib, tanpa lewati, kiriman lengkap, layar terima kasih');
})().catch(error=>{console.error(error);process.exitCode=1;});
