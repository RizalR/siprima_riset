/* Runs real HTTP requests against copied code and a disposable, synthetic MySQL instance.
 * Requires PHP_BINARY and MYSQLD_BINARY if not on PATH. Never imports resident records. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn, spawnSync} = require('node:child_process');
const contract = require('./mobile_api_contract_test.js');
const root = path.resolve(__dirname, '..');
const php = process.env.PHP_BINARY || 'php';
// Uploads re-encode through GD. Set PHP_TEST_GD=1 when the CLI php.ini does not load it.
const phpArgs = process.env.PHP_TEST_GD === '1' ? ['-d', 'extension=gd'] : [];
const mysqld = process.env.MYSQLD_BINARY;
if (!mysqld) throw Error('Set MYSQLD_BINARY to an installed mysqld executable.');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'siprima-mobile-'));
const app = path.join(tmp, 'app');
const children = [];
let env;
function run(binary, args, input='') {
  const r = spawnSync(binary, binary===php?[...phpArgs,...args]:args, {cwd:root, env, input, encoding:'utf8', maxBuffer:8*1024*1024});
  if(r.status!==0) throw Error(r.stderr+'\n'+r.stdout);
  return r.stdout;
}
function fixture(command, input={}) { return JSON.parse(run(php, ['tests/mobile_api_fixture.php', command], JSON.stringify(input))); }
function copy(file) { const to=path.join(app,file);fs.mkdirSync(path.dirname(to),{recursive:true});fs.copyFileSync(path.join(root,file),to); }
async function port() { const s=net.createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p; }
async function ready(p) {
  for(let i=0;i<150;i++) { if(await new Promise(r=>{const s=net.connect(p,'127.0.0.1');s.once('connect',()=>{s.destroy();r(true)});s.once('error',()=>r(false));}))return;await new Promise(r=>setTimeout(r,200)); }
  throw Error('Server did not start');
}
function worker(command,input) {
  return new Promise((resolve,reject)=>{const c=spawn(php,[...phpArgs,'tests/mobile_api_fixture.php',command],{cwd:root,env});let out='',err='';c.stdout.on('data',d=>out+=d);c.stderr.on('data',d=>err+=d);c.on('error',reject);c.on('exit',code=>code===0?resolve(JSON.parse(out)):reject(Error(err+out)));c.stdin.end(JSON.stringify(input));});
}
(async()=>{
  const dbPort=await port(), httpPort=await port();
  env={...process.env,SIPRIMA_ISOLATED_TEST:'1',MOBILE_API_TEST_ROOT:app,TEST_DB_PORT:String(dbPort),DB_HOST:'127.0.0.1',DB_PORT:String(dbPort),DB_USER:'root',DB_PASS:'',DB_NAME:'siprima_mobile_test',
    APP_ENV:'local',APP_PUBLIC_URL:'https://example.invalid',MOBILE_API_ENABLED:'true',MOBILE_API_ALLOW_HTTP:'true',APP_DEBUG:'false',SMTP_HOST:'',SMTP_USERNAME:'',LOGIN_THROTTLE_DIR:path.join(tmp,'throttle')};
  for(const dir of ['app/Api','app/security','public/functions']) for(const file of fs.readdirSync(path.join(root,dir))) if(file.endsWith('.php'))copy(dir+'/'+file);
  for(const file of ['app/config/env_loader.php','app/config/service_hours.php','app/config/document_features.php','app/config/layanan_aktif.php','public/api/v1/index.php','public/user/upload_compat.php','public/user/functions/feedback_validation.php','sql/mobile_api_migrate.php','sql/20260913_mobile_api.sql','tools/mobile_dev_router.php']) copy(file);
  for(const file of fs.readdirSync(path.join(root,'app/data/fonts'))) copy('app/data/fonts/'+file);
  const data=path.join(tmp,'mysql');
  run(mysqld,['--no-defaults','--initialize-insecure','--basedir='+path.dirname(path.dirname(mysqld)),'--datadir='+data]);
  const mysql=spawn(mysqld,['--no-defaults','--datadir='+data,'--port='+dbPort,'--bind-address=127.0.0.1','--mysqlx=0'],{env,stdio:'ignore',windowsHide:true});children.push(mysql);await ready(dbPort);
  fixture('setup');
  for(let i=0;i<2;i++) assert.match(run(php,[path.join(app,'sql/mobile_api_migrate.php'),'--apply']),/PASS mobile API migration/);
  console.log('PASS DDL-only synthetic schema and repeatable mobile migration');
  const log=fs.openSync(path.join(tmp,'php.log'),'a');
  const http=spawn(php,[...phpArgs,'-d','upload_max_filesize=5M','-d','post_max_size=6M','-d','log_errors=1','-d','error_log='+path.join(tmp,'php-errors.log'),'-S','127.0.0.1:'+httpPort,'-t',path.join(app,'public'),path.join(app,'tools/mobile_dev_router.php')],{cwd:root,env,stdio:['ignore',log,log],windowsHide:true});children.push(http);await ready(httpPort);
  const base='http://127.0.0.1:'+httpPort;
  async function request(url,{method='GET',body,token,headers={}}={}) {
    const multipart=body instanceof FormData;
    const res=await fetch(base+'/api/v1'+url,{method,redirect:'manual',headers:{...(body&&!multipart?{'Content-Type':'application/json'}:{}),...(token?{Authorization:'Bearer '+token}:{}),...headers},body:body?(multipart?body:JSON.stringify(body)):undefined});
    const text=await res.text();let json;try{json=JSON.parse(text)}catch{}
    return {status:res.status,json,text,headers:res.headers};
  }
  async function ok(url,opts={},status=200) {const r=await request(url,opts);assert.equal(r.status,status,r.text);assert.ok(r.json?.data!==undefined,r.text);contract.validateResponse(url,opts.method||'GET',status,r.json);return r.json.data;}
  async function denied(url,opts,status) {const r=await request(url,opts);assert.equal(r.status,status,r.text);assert.ok(r.json?.error?.code,r.text);return r.json.error;}
  async function login(id) {
    fixture('clear-rate');
    return ok('/auth/login',{method:'POST',body:{username:String(id).padStart(16,'0'),password:'Fixture9!Secret',device_name:'Synthetic Android'}});
  }
  assert.equal((await request('/me',{headers:{Cookie:'PHPSESSID=fake'}})).status,401);
  await denied('/auth/login',{method:'GET'},405);
  await denied('/unknown',{},404);
  const citizen=await login(1),other=await login(2),add=await login(3),otherAdd=await login(4);
  for(const id of [5,6,7,8]) {fixture('clear-rate');await denied('/auth/login',{method:'POST',body:{username:String(id).padStart(16,'0'),password:'Fixture9!Secret',device_name:'Android'}},401);}
  assert.equal((await ok('/me',{token:citizen.access_token})).persona,'citizen');
  await denied('/me',{method:'PATCH',token:citizen.access_token,body:{role:'admin'}},422);
  await denied('/me',{method:'PATCH',token:add.access_token,body:{id_desa:2}},422);
  await ok('/me',{method:'PATCH',token:citizen.access_token,body:{alamat:'Updated synthetic address'}});
  assert.equal((await request('/me',{token:citizen.access_token})).headers.get('set-cookie'),null);
  console.log('PASS bearer-only login, role/institution restrictions, protected profile and no cookie authentication');
  const temp=await login(9);
  assert.equal((await ok('/me',{token:temp.access_token})).must_change_password,true);
  await denied('/services',{token:temp.access_token},403);
  await ok('/auth/password/change',{method:'POST',token:temp.access_token,body:{current_password:'Fixture9!Secret',new_password:'Replacement9!Secret',confirm_password:'Replacement9!Secret'}});
  await denied('/me',{token:temp.access_token},401);
  console.log('PASS temporary password restriction, change and session revocation');
  const rotating=await login(10);
  const rotated=await ok('/auth/refresh',{method:'POST',body:{refresh_token:rotating.refresh_token}});
  await denied('/me',{token:rotating.access_token},401);
  await denied('/auth/refresh',{method:'POST',body:{refresh_token:rotating.refresh_token}},401);
  await denied('/me',{token:rotated.access_token},401);
  const exp=await login(10);fixture('expire-session',{id:exp.session_id,type:'idle'});await denied('/auth/refresh',{method:'POST',body:{refresh_token:exp.refresh_token}},401);
  const changed=await login(11);fixture('identity',{id:11,field:'id_desa',value:2});await denied('/me',{token:changed.access_token},401);
  const logout=await login(12);await ok('/auth/logout',{method:'POST',token:logout.access_token,body:{}});await denied('/auth/refresh',{method:'POST',body:{refresh_token:logout.refresh_token}},401);
  fixture('assert-private',{tokens:[citizen.access_token,citizen.refresh_token,rotated.refresh_token]});
  console.log('PASS refresh rotation/replay revokes family, idle expiry, identity change, logout and hashed storage');
  const concurrentSession=await login(10);
  const refreshes=await Promise.all([1,2].map(()=>worker('dispatch',{method:'POST',path:'/auth/refresh',body:{refresh_token:concurrentSession.refresh_token}})));
  assert.deepEqual(refreshes.map(r=>r.status).sort(),[200,401]);
  await denied('/me',{token:refreshes.find(r=>r.status===200).data.access_token},401);
  const absolute=await login(10);fixture('expire-session',{id:absolute.session_id,type:'absolute'});await denied('/auth/refresh',{method:'POST',body:{refresh_token:absolute.refresh_token}},401);
  const accessExpired=await login(10);fixture('expire-session',{id:accessExpired.session_id,type:'access'});await denied('/me',{token:accessExpired.access_token},401);await ok('/auth/refresh',{method:'POST',body:{refresh_token:accessExpired.refresh_token}});
  console.log('PASS simultaneous refresh replay, absolute deadline, and refresh after access expiry');
  const png=Buffer.from(fixture('image').base64,'base64');
  // F-1.01 and F-2.01 digital forms are on for citizens and off for ADD by default (document_features_defaults()).
  const signature=fixture('signature').data_url;const digital={signature,agreed:true};
  const withForm=(meta,p)=>meta.digital_form?{...p,digital_form:digital}:p;
  async function upload(code,type,token,bytes=png,name='fixture.png') {
    const f=new FormData();f.set('service_code',code);f.set('doc_type',type);f.set('file',new Blob([bytes],{type:'image/png'}),name);
    return request('/uploads',{method:'POST',body:f,token});
  }
  async function uploads(code,token) {
    const meta=await ok('/services/'+code,{token});const refs=[];
    for(const type of [...meta.required_documents,...meta.required_document_groups.map(g=>g[0])]) {const r=await upload(code,type,token);assert.equal(r.status,201,r.text);refs.push(r.json.data.upload_ref);}
    return refs;
  }
  // One synthetic person shaped by the category: biodata takes only name/NIK, a data change needs one changed field.
  function member(schema) {
    const m={nama:'Synthetic Member',nik:'0000000000000099'};
    if(schema.item_fields.includes('hubungan'))m.hubungan='anak';
    if(schema.item_fields.includes('nama_ayah'))m.nama_ayah='Synthetic Father';
    return m;
  }
  function fields(meta) {
    const f={};for(const [name,schema] of Object.entries(meta.field_schema)) {
      if(!schema.required)continue;
      f[name]=schema.type==='integer'?1:schema.type==='array'?[member(schema)]:schema.enum?schema.enum[0]:schema.format==='date'?'2020-01-01':name==='waktu'||name==='jam_kematian'?'10:00':name==='berat_bayi'?'3,2':name==='panjang_bayi'?'49,5':name.startsWith('nik_')||name==='no_kk'?'0000000000000099':'Synthetic';
    }return f;
  }
  async function uploadTypes(code,types,token) {
    const refs=[];for(const type of types) {const r=await upload(code,type,token);assert.equal(r.status,201,r.text);refs.push(r.json.data.upload_ref);}
    return refs;
  }
  async function categoryPayload(meta,category,token) {
    const c=meta.categories[category];
    return withForm(c,{service_code:meta.code,fields:{...fields(c),[meta.category_field]:category},uploads:await uploadTypes(meta.code,[...c.required_documents,...c.required_document_groups.map(g=>g[0])],token)});
  }
  assert.equal((await upload('kk','foto_selfie',citizen.access_token,Buffer.from('<?php echo 1;'),'file.png')).status,422);
  assert.equal((await upload('kk','foto_selfie',citizen.access_token,png,'file.php')).status,422);
  // Trailing zeroes after IEND keep the PNG decodable while hitting exactly the 5 MiB ceiling,
  // so this is the size a phone camera photo lands at and used to be rejected outright.
  const largePng=Buffer.concat([png,Buffer.alloc(5*1024*1024-png.length)]);
  const compressed=await upload('kk','foto_selfie',citizen.access_token,largePng);
  assert.equal(compressed.status,201,compressed.text);
  contract.validateResponse('/uploads','POST',201,compressed.json);
  assert.equal(compressed.json.data.original_file_size,5*1024*1024);
  assert.ok(compressed.json.data.file_size>0&&compressed.json.data.file_size<500000);
  const stored=path.join(app,'public/user/uploads/mobile',compressed.json.data.upload_ref+'.png');
  assert.equal(fs.statSync(stored).size,compressed.json.data.file_size);
  assert.equal((await upload('kk','foto_selfie',citizen.access_token,Buffer.concat([largePng,Buffer.from([0])]))).status,422);
  assert.equal((await upload('kk','foto_selfie',citizen.access_token,Buffer.alloc(6*1024*1024))).status,413);
  console.log('PASS 5 MiB upload, compressed persisted size, response contract and multipart limits');
  const refs=await uploads('kk',citizen.access_token);const kkService=await ok('/services/kk',{token:citizen.access_token});const kkFields=fields(kkService);
  const payload=withForm(kkService.categories[kkService.default_category],{service_code:'kk',fields:kkFields,uploads:refs});const createHeaders={'Idempotency-Key':'test-create-000000001'};
  await denied('/applications',{method:'POST',token:other.access_token,body:payload,headers:{'Idempotency-Key':'test-stolen-000000001'}},422);
  assert.equal(fixture('state').applications,0);
  const created=await ok('/applications',{method:'POST',token:citizen.access_token,body:payload,headers:createHeaders},201);const ref=created.application_ref;
  const retry=await ok('/applications',{method:'POST',token:citizen.access_token,body:payload,headers:createHeaders},201);assert.equal(retry.application_ref,ref);assert.equal(fixture('state').applications,1);
  await denied('/applications',{method:'POST',token:citizen.access_token,body:{...payload,fields:{...kkFields,dusun:'Changed'}},headers:createHeaders},409);
  await denied('/applications/'+ref,{token:other.access_token},404);await denied('/applications/'+ref,{token:add.access_token},404);
  const detail=await ok('/applications/'+ref,{token:citizen.access_token});assert.equal(detail.attachments.filter(a=>a.doc_type!=='formulir_f101').length,2);assert.equal(detail.attachments[0].doc_type,'formulir_f101');assert.deepEqual(detail.region,{kecamatan:'Synthetic District',desa:'Synthetic Village'});assert.ok(!JSON.stringify(detail).includes('uploads/mobile/'));
  // Clients that predate categories still create a KK Baru, and free-text relations are mapped to the website list.
  assert.equal(detail.fields.kategori_layanan,'kk_baru');assert.equal(detail.fields.anggotaKeluarga[0].hubungan,'Anak');
  // An uploaded document: generated form pages are replaced when a correction is signed again.
  const attachment=detail.attachments.find(a=>a.doc_type!=='formulir_f101').document_ref;
  assert.equal((await request('/documents/'+attachment+'/download',{token:citizen.access_token})).status,200);
  await denied('/documents/'+attachment+'/download',{token:other.access_token},404);
  assert.equal((await fetch(base+'/user/uploads/mobile/'+refs[0]+'.png')).status,404);
  fixture('web-change',{id:Number(ref.split('-')[1])});await denied('/applications/'+ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':detail.revision},body:{fields:{dusun:'New'}}},409);
  const fresh=await ok('/applications/'+ref,{token:citizen.access_token});await ok('/applications/'+ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':fresh.revision},body:{fields:{dusun:'New'},digital_form:digital}});
  console.log('PASS valid upload, invalid files, cross-owner denial, idempotent creation, private download and website-aware revisions');
  const parallelPayload={...payload,uploads:await uploads('kk',citizen.access_token)};
  const beforeParallel=fixture('state').applications;
  const parallel=await Promise.all(Array.from({length:6},()=>worker('dispatch',{method:'POST',path:'/applications',body:parallelPayload,headers:{authorization:'Bearer '+citizen.access_token,'idempotency-key':'parallel-create-000001'}})));
  parallel.forEach(r=>assert.equal(r.status,201,JSON.stringify(r)));
  assert.equal(new Set(parallel.map(r=>r.data.application_ref)).size,1);assert.equal(fixture('state').applications,beforeParallel+1);
  console.log('PASS six simultaneous submissions commit exactly one application');
  const rollbackPayload={...payload,uploads:await uploads('kk',citizen.access_token)};const beforeFault=fixture('state');
  fixture('fault',{kind:'history',enabled:true});
  const faultOptions={method:'POST',token:citizen.access_token,body:rollbackPayload,headers:{'Idempotency-Key':'rollback-create-000001'}};
  await denied('/applications',faultOptions,503);
  const failedState=fixture('state');assert.equal(failedState.applications,beforeFault.applications);assert.equal(failedState.form_pages,beforeFault.form_pages);assert.equal(failedState.temporary_uploads,beforeFault.temporary_uploads);
  fixture('fault',{kind:'history',enabled:false});await ok('/applications',faultOptions,201);
  console.log('PASS injected database failure rolls back application/upload claims; same-key retry succeeds');
  fixture('closed',{closed:true});assert.equal((await ok('/service-availability')).is_open,false);
  assert.equal((await ok('/applications/'+ref,{token:citizen.access_token})).capabilities.can_edit,false);
  await denied('/applications/'+ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':fresh.revision},body:{fields:{dusun:'Closed'}}},403);
  assert.equal((await request('/documents/'+attachment+'/download',{token:citizen.access_token})).status,200);
  fixture('closed',{closed:false});fixture('status',{ref,status:'ditolak'});
  const rejected=await ok('/applications/'+ref,{token:citizen.access_token});const resubmitOpts={method:'POST',token:citizen.access_token,body:{},headers:{'If-Match':rejected.revision,'Idempotency-Key':'test-resubmit-0000001'}};
  await ok('/applications/'+ref+'/resubmit',resubmitOpts);await ok('/applications/'+ref+'/resubmit',resubmitOpts);
  const history=await ok('/applications/'+ref+'/history',{token:citizen.access_token});assert.equal(history.items.filter(x=>x.event_type==='resubmitted').length,2);
  await denied('/applications?per_page=101',{token:citizen.access_token},422);
  console.log('PASS WITA closure gates writes but preserves reads/downloads, resubmit retry and bounded pagination');
  fixture('settings-missing');await denied('/uploads',{method:'POST',token:citizen.access_token,body:{}},415);assert.equal((await ok('/service-availability')).closed_reason,'unavailable');
  assert.equal((await upload('kk','foto_selfie',citizen.access_token)).status,503);await ok('/me',{token:citizen.access_token});fixture('closed',{closed:false});
  for(const [account,codes] of [[citizen,['kelahiran','kematian','pindah','pindah_online']],[add,['kk','kelahiran','kematian','pindah','pindah_online']]]) {
    fixture('clear-rate');
    for(const code of codes) {
      const meta=await ok('/services/'+code,{token:account.access_token});
      // A service with categories carries its digital form on the default category, like KK Baru.
      const p=withForm(meta.categories?meta.categories[meta.default_category]:meta,{service_code:code,fields:fields(meta),uploads:await uploads(code,account.access_token)});
      const made=await ok('/applications',{method:'POST',token:account.access_token,body:p,headers:{'Idempotency-Key':'all-services-'+account.user.id+'-'+code+'-00001'}},201);
      const detail=await ok('/applications/'+made.application_ref,{token:account.access_token});
      if(code==='kematian') {
        assert.equal(meta.field_schema.jam_kematian.required,true);assert.equal(meta.field_schema.anak_ke.required,true);assert.equal(meta.field_schema.anak_ke.maximum,20);
        assert.equal(detail.fields.anak_ke,1);assert.match(detail.fields.jam_kematian,/^10:00/);
        let n=0;for(const salah of [{jam_kematian:''},{jam_kematian:'25:00'},{anak_ke:0},{anak_ke:21},{anak_ke:''}]) {
          await denied('/applications',{method:'POST',token:account.access_token,body:{...p,fields:{...p.fields,...salah}},headers:{'Idempotency-Key':'kematian-wajib-'+account.user.id+'-'+(++n)+'-00001'}},422);
        }
      }
    }
  }
  {
    // Event reports are made by petugas dasawisma on the website, never from the app; old citizen reports stay readable.
    fixture('clear-rate');
    for(const account of [citizen,add]) {
      const meta=await ok('/services/peristiwa',{token:account.access_token});assert.equal(meta.can_create,false);
      const refused=await denied('/applications',{method:'POST',token:account.access_token,body:{service_code:'peristiwa',fields:fields(meta),uploads:[]},
        headers:{'Idempotency-Key':'peristiwa-closed-'+account.user.id+'-00001'}},403);
      assert.equal(refused.code,'ACTION_FORBIDDEN');assert.match(refused.message,/dasawisma/);
    }
    assert.equal((await upload('peristiwa','foto_selfie',add.access_token)).status,403);
    assert.equal((await upload('peristiwa','foto_selfie',citizen.access_token)).status,201,'a citizen may still fix an old report');
    const old=fixture('event-report').ref;
    assert.equal((await ok('/applications/'+old,{token:citizen.access_token})).capabilities.can_process_event,false);
    await denied('/applications/'+old,{token:otherAdd.access_token},404);
    const regional=await ok('/applications/'+old,{token:add.access_token});assert.equal(regional.capabilities.can_process_event,true);
    await ok('/applications/'+old+'/status',{method:'PATCH',token:add.access_token,headers:{'If-Match':regional.revision},body:{status:'diproses',reason:''}});
  }
  console.log('PASS five citizen and five ADD services, no new event reports from the app, ADD regional event processing');
  {const kk=await ok('/services/kk',{token:citizen.access_token});const change=kk.categories.perubahan_data.field_schema.anggotaKeluarga.item_labels;
   assert.equal(change.gol_darah,'Golongan Darah');assert.equal(change.nama_ayah,'Nama Ayah');assert.equal(kk.field_schema.anggotaKeluarga.item_labels.hubungan,'Hubungan Keluarga');
   assert.deepEqual(Object.keys(kk.categories.cetak_biodata.field_schema.anggotaKeluarga.item_labels),['nama','nik']);}
  for(const account of [citizen,add]) for(const [code,categories] of [['kk',['kk_hilang','cetak_biodata','perubahan_data']],['kelahiran',['baru_sudah_nik','pembaruan','hilang']]]) {
    const meta=await ok('/services/'+code,{token:account.access_token});
    for(const category of categories) {
      fixture('clear-rate');
      const made=await ok('/applications',{method:'POST',token:account.access_token,body:await categoryPayload(meta,category,account.access_token),headers:{'Idempotency-Key':'category-'+account.user.id+'-'+category+'-00001'}},201);
      const saved=await ok('/applications/'+made.application_ref,{token:account.access_token});
      assert.equal(saved.fields[meta.category_field],category);
      if(code==='kk'&&category!=='kk_hilang')assert.equal(saved.subject,'Synthetic Member');
    }
  }
  fixture('clear-rate');
  const kkMeta=await ok('/services/kk',{token:citizen.access_token});
  const bad=async(category,change,key)=>{const p=await categoryPayload(kkMeta,category,citizen.access_token);change(p);return denied('/applications',{method:'POST',token:citizen.access_token,body:p,headers:{'Idempotency-Key':key}},422);};
  await bad('kk_baru',p=>{p.fields.kategori_layanan='tidak_ada';},'category-unknown-000001');
  await bad('kk_baru',p=>{p.fields.anggotaKeluarga[0].hubungan='Tetangga';},'category-relation-00001');
  await bad('cetak_biodata',p=>{p.fields.anggotaKeluarga.push({nama:'Second',nik:'0000000000000099'});},'category-dupnik-000001');
  fixture('clear-rate');
  // Documents of another category are refused when attached, even though the upload itself was accepted.
  const wrongDoc=await categoryPayload(kkMeta,'cetak_biodata',citizen.access_token);wrongDoc.uploads.push(...await uploadTypes('kk',['surat_nikah'],citizen.access_token));
  assert.equal((await denied('/applications',{method:'POST',token:citizen.access_token,body:wrongDoc,headers:{'Idempotency-Key':'category-wrongdoc-0001'}},422)).code,'INVALID_UPLOAD');
  const biodata=await ok('/applications',{method:'POST',token:citizen.access_token,body:await categoryPayload(kkMeta,'cetak_biodata',citizen.access_token),headers:{'Idempotency-Key':'category-patch-0000001'}},201);
  const biodataDetail=await ok('/applications/'+biodata.application_ref,{token:citizen.access_token});
  await denied('/applications/'+biodata.application_ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':biodataDetail.revision},body:{fields:{kategori_layanan:'kk_hilang'}}},422);
  await ok('/applications/'+biodata.application_ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':biodataDetail.revision},body:{fields:{anggotaKeluarga:[{nama:'First',nik:'0000000000000101'},{nama:'Second',nik:'0000000000000102'}]}}});
  assert.equal((await ok('/applications/'+biodata.application_ref,{token:citizen.access_token})).subject,'First');
  console.log('PASS KK and birth categories for both personas, relation list, duplicate NIK, per-category documents and fixed category on edit');
  fixture('clear-rate');
  {
    const meta=await ok('/services/kk',{token:citizen.access_token});const baru=meta.categories.kk_baru;
    assert.equal(baru.digital_form.doc_type,'formulir_f101');assert.ok(!baru.required_documents.includes('formulir_f101'));assert.ok(baru.field_schema.jenis_permohonan.enum.length>0);
    assert.ok(!meta.categories.cetak_biodata.digital_form);
    const addMeta=await ok('/services/kk',{token:add.access_token});
    assert.ok(!addMeta.categories.kk_baru.digital_form);assert.ok(addMeta.categories.kk_baru.required_documents.includes('formulir_f101'));
    assert.equal((await upload('kk','formulir_f101',citizen.access_token)).status,422); // the server draws it; uploads are refused like kk.php
    const formBad=async(change,key)=>{const p=await categoryPayload(meta,'kk_baru',citizen.access_token);change(p);return denied('/applications',{method:'POST',token:citizen.access_token,body:p,headers:{'Idempotency-Key':key}},422);};
    await formBad(p=>{delete p.digital_form;},'form-missing-000000001');
    await formBad(p=>{p.digital_form={...p.digital_form,signature:fixture('signature',{ink:false}).data_url};},'form-blank-0000000001');
    await formBad(p=>{p.digital_form={...p.digital_form,agreed:false};},'form-agreed-000000001');
    await formBad(p=>{p.fields.jenis_permohonan='Bukan Pilihan';},'form-jenis-0000000001');
    const otherCategory=await categoryPayload(meta,'cetak_biodata',citizen.access_token);otherCategory.digital_form=digital;
    assert.equal((await denied('/applications',{method:'POST',token:citizen.access_token,body:otherCategory,headers:{'Idempotency-Key':'form-other-000000001'}},422)).code,'UNKNOWN_FIELDS');
    fixture('clear-rate');
    const pagesBefore=fixture('state').form_pages;
    const made=await ok('/applications',{method:'POST',token:citizen.access_token,body:await categoryPayload(meta,'kk_baru',citizen.access_token),headers:{'Idempotency-Key':'form-create-000000001'}},201);
    const saved=await ok('/applications/'+made.application_ref,{token:citizen.access_token});
    const pages=saved.attachments.filter(a=>a.doc_type==='formulir_f101');
    assert.ok(pages.length>=1);assert.equal(saved.attachments[0].doc_type,'formulir_f101');assert.ok(pages[0].name.includes('dibuat sistem'));
    assert.equal(saved.fields.jenis_permohonan,baru.field_schema.jenis_permohonan.enum[0]);
    assert.equal(fixture('state').form_pages,pagesBefore+pages.length);
    assert.equal((await request('/documents/'+pages[0].document_ref+'/download',{token:citizen.access_token})).status,200);
    // A correction is signed again and its form pages are replaced, as in edit_kk.php.
    await denied('/applications/'+made.application_ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':saved.revision},body:{fields:{dusun:'Signed again'}}},422);
    const edited=await ok('/applications/'+made.application_ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':saved.revision},body:{fields:{dusun:'Signed again'},digital_form:digital}});
    const newPages=edited.attachments.filter(a=>a.doc_type==='formulir_f101');
    assert.equal(newPages.length,pages.length);assert.notEqual(newPages[0].document_ref,pages[0].document_ref);
    fixture('clear-rate');
    const previewBody={fields:fields(baru),digital_form:{signature}};const pagesNow=fixture('state').form_pages;
    const preview=await ok('/forms/f101/preview',{method:'POST',token:citizen.access_token,body:previewBody});
    assert.match(preview.image,/^data:image\/jpeg;base64,/);assert.ok(preview.pages>=1);
    assert.equal(fixture('state').form_pages,pagesNow); // nothing written
    // Rapid previews: at most one per 2-second window, so three in a row cannot all pass.
    const burst=await Promise.all([1,2,3].map(()=>request('/forms/f101/preview',{method:'POST',token:citizen.access_token,body:previewBody})));
    assert.ok(burst.some(r=>r.status===429),burst.map(r=>r.status).join(','));
    fixture('clear-rate');
    await denied('/forms/f101/preview',{method:'POST',token:add.access_token,body:previewBody},404);
    await denied('/forms/f201/preview',{method:'POST',token:citizen.access_token,body:previewBody},404);
  }
  console.log('PASS digital F-1.01: catalog per persona, signature rules, generated pages, re-signed edit, preview without writes and rate limit');
  fixture('clear-rate');
  {
    const birth=await ok('/services/kelahiran',{token:citizen.access_token}),death=await ok('/services/kematian',{token:citizen.access_token});
    for(const category of ['baru_belum_nik','baru_sudah_nik','pembaruan']) {
      const v=birth.categories[category];
      assert.equal(v.digital_form.code,'f201_kelahiran');assert.equal(v.digital_form.doc_type,'formulir');assert.ok(!v.required_documents.includes('formulir'));
      assert.equal(v.field_schema.berat_bayi.unit,'kg');assert.equal(v.field_schema.panjang_bayi.unit,'cm');assert.equal(v.field_schema.berat_bayi.required,true);
      assert.equal(v.field_schema.jenis_kelahiran.options['1'],'Tunggal');assert.equal(v.field_schema.penolong_kelahiran.options['2'],'Bidan/Perawat');
    }
    assert.ok(!birth.categories.hilang.digital_form);assert.ok(!('berat_bayi' in birth.categories.hilang.field_schema));
    assert.equal(death.digital_form.code,'f201_kematian');assert.equal(death.digital_form.doc_type,'formulir_f201');assert.ok(!death.required_documents.includes('formulir_f201'));
    const addBirth=await ok('/services/kelahiran',{token:add.access_token}),addDeath=await ok('/services/kematian',{token:add.access_token});
    assert.ok(!addBirth.categories.baru_belum_nik.digital_form);assert.ok(addBirth.categories.baru_belum_nik.required_documents.includes('formulir_kelahiran'));
    assert.ok(!('berat_bayi' in addBirth.field_schema));assert.ok(!addDeath.digital_form);assert.ok(addDeath.required_documents.includes('formulir_kematian'));
    assert.equal((await upload('kelahiran','formulir',citizen.access_token)).status,422); // drawn by the server, like akta_kelahiran.php
    const birthBad=async(change,key)=>{const p=await categoryPayload(birth,'baru_belum_nik',citizen.access_token);change(p);return denied('/applications',{method:'POST',token:citizen.access_token,body:p,headers:{'Idempotency-Key':key}},422);};
    await birthBad(p=>{delete p.digital_form;},'f201-missing-00000001');
    assert.ok((await birthBad(p=>{p.fields.berat_bayi='12';},'f201-berat-000000001')).fields.berat_bayi);
    assert.ok((await birthBad(p=>{p.fields.jenis_kelahiran=9;},'f201-jenis-000000001')).fields.jenis_kelahiran);
    const move=await ok('/services/pindah',{token:citizen.access_token});
    assert.equal((await denied('/applications',{method:'POST',token:citizen.access_token,body:{service_code:'pindah',fields:fields(move),uploads:await uploads('pindah',citizen.access_token),digital_form:digital},headers:{'Idempotency-Key':'f201-pindah-00000001'}},422)).code,'UNKNOWN_FIELDS');
    for(const [meta,category,docType] of [[birth,'baru_belum_nik','formulir'],[death,null,'formulir_f201']]) {
      fixture('clear-rate');
      const p=category?await categoryPayload(meta,category,citizen.access_token):withForm(meta,{service_code:meta.code,fields:fields(meta),uploads:await uploads(meta.code,citizen.access_token)});
      const made=await ok('/applications',{method:'POST',token:citizen.access_token,body:p,headers:{'Idempotency-Key':'f201-create-'+meta.code+'-0001'}},201);
      const saved=await ok('/applications/'+made.application_ref,{token:citizen.access_token});
      assert.equal(saved.attachments[0].doc_type,docType);assert.ok(saved.attachments[0].name.includes('dibuat sistem'));
      assert.equal((await request('/documents/'+saved.attachments[0].document_ref+'/download',{token:citizen.access_token})).status,200);
      if(category) {assert.equal(saved.fields.berat_bayi,'3,20');assert.equal(saved.fields.panjang_bayi,'49,5');assert.equal(saved.fields.jenis_kelahiran,1);}
      // A correction is signed again and replaces the form page, as in edit_permohonan_akta_*.php.
      await denied('/applications/'+made.application_ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':saved.revision},body:{fields:{}}},422);
      const edited=await ok('/applications/'+made.application_ref,{method:'PATCH',token:citizen.access_token,headers:{'If-Match':saved.revision},body:{fields:category?{berat_bayi:'3.4'}:{tempat:'Synthetic again'},digital_form:digital}});
      const formPages=edited.attachments.filter(a=>a.doc_type===docType);
      assert.equal(formPages.length,1);assert.notEqual(formPages[0].document_ref,saved.attachments[0].document_ref);
      if(category) assert.equal(edited.fields.berat_bayi,'3,40');
    }
    fixture('clear-rate');
    const birthPreview=await ok('/forms/f201_kelahiran/preview',{method:'POST',token:citizen.access_token,body:{fields:{...fields(birth.categories.pembaruan),jenis_permohonan:'pembaruan'},digital_form:{signature}}});
    assert.match(birthPreview.image,/^data:image\/jpeg;base64,/);assert.equal(birthPreview.pages,1);
    fixture('clear-rate');
    assert.equal((await ok('/forms/f201_kematian/preview',{method:'POST',token:citizen.access_token,body:{fields:fields(death),digital_form:{signature}}})).pages,1);
    fixture('clear-rate');
    await denied('/forms/f201_kelahiran/preview',{method:'POST',token:citizen.access_token,body:{fields:{...fields(birth.categories.hilang),jenis_permohonan:'hilang'},digital_form:{signature}}},404);
    await denied('/forms/f201_kematian/preview',{method:'POST',token:add.access_token,body:{fields:fields(death),digital_form:{signature}}},404);
  }
  console.log('PASS digital F-2.01 birth/death: catalog per persona and category, size rules, generated page, re-signed edit, previews');
  fixture('clear-rate');
  const c=await ok('/applications/'+ref+'/comments',{method:'POST',token:citizen.access_token,body:{message:'Synthetic clarification'}},201);
  await denied('/applications/'+ref+'/comments',{method:'POST',token:other.access_token,body:{message:'No access'}},404);
  await denied('/applications/'+ref+'/comments',{method:'POST',token:citizen.access_token,body:{message:'Bad parent',parent_id:999999}},422);
  assert.equal((await ok('/applications/'+ref+'/comments',{token:citizen.access_token})).items[0].id,c.comment_id);
  fixture('future-status',{ref});await denied('/applications/'+ref+'/receipt',{method:'POST',token:citizen.access_token,body:{confirmation:'sudah_masuk',note:''}},422);
  fixture('status',{ref,status:'selesai'});
  await ok('/applications/'+ref+'/receipt',{method:'POST',token:citizen.access_token,body:{confirmation:'sudah_masuk',note:''}});
  await denied('/applications/'+ref+'/feedback',{method:'POST',token:citizen.access_token,body:{jenis_feedback:'tanggapan',rating:2,service_rating:5,pesan:''}},422);
  await ok('/applications/'+ref+'/feedback',{method:'POST',token:citizen.access_token,body:{jenis_feedback:'tanggapan',rating:4,service_rating:5,pesan:'Synthetic feedback'}});
  const emailDoc=fixture('email-document',{ref});
  const receipt=await ok('/applications/'+ref+'/receipt',{method:'POST',token:citizen.access_token,body:{confirmation:'belum_masuk',note:'Synthetic'}});assert.equal(receipt.changed,false);
  const docs=await ok('/applications/'+ref+'/documents',{token:citizen.access_token});assert.equal(docs.items[0].document_ref,emailDoc);assert.equal(docs.operator_results_enabled,false);
  assert.equal((await request('/documents/'+emailDoc+'/download',{token:citizen.access_token})).status,200);await denied('/documents/'+emailDoc+'/download',{token:other.access_token},404);
  const unread=async t=>(await ok('/notifications',{token:t})).unread_count;const unreadBefore=await unread(citizen.access_token),otherUnread=await unread(other.access_token);
  const n=fixture('notification',{id:1});assert.equal(await unread(citizen.access_token),unreadBefore+1);assert.equal(await unread(other.access_token),otherUnread);
  await ok('/notifications/notification-'+n,{method:'PATCH',token:citizen.access_token,body:{read:true}});await denied('/notifications/notification-'+n,{method:'PATCH',token:other.access_token,body:{read:true}},404);assert.equal(await unread(citizen.access_token),unreadBefore);
  const pending=fixture('state').outbox_pending;assert.ok(pending>0);
  fixture('fault',{kind:'notifications',enabled:true});assert.equal(fixture('outbox-attempt').ok,false);assert.equal(fixture('state').outbox_pending,pending);
  fixture('fault',{kind:'notifications',enabled:false});assert.equal(fixture('outbox'),pending);const notified=fixture('state').notifications;assert.equal(fixture('outbox'),0);assert.equal(fixture('state').notifications,notified);
  console.log('PASS comments, dual ratings, receipt delay/status preservation, email PDF, notification ownership and durable outbox');
  fixture('clear-rate');
  const expired=await upload('kk','foto_selfie',citizen.access_token);fixture('expire-upload',{id:expired.json.data.upload_ref});fixture('orphan');assert.ok(fixture('cleanup')>=2);
  await ok('/auth/register',{method:'POST',body:{nama:'Synthetic Registered',nik:'0000000000000300',email:'registered@example.invalid',alamat:'Synthetic',no_hp:'081234567890',password:'Registered9!Secret',confirm_password:'Registered9!Secret',agree_privacy:'on'}},201);
  await denied('/auth/register',{method:'POST',body:{nama:'Synthetic Registered',nik:'0000000000000302',email:'noconsent@example.invalid',alamat:'Synthetic',no_hp:'081234567890',password:'Registered9!Secret',confirm_password:'Registered9!Secret'}},422);
  await denied('/auth/register',{method:'POST',body:{nama:'Synthetic Registered',nik:'0000000000000300',email:'registered@example.invalid',alamat:'Synthetic',no_hp:'081234567890',password:'Registered9!Secret',confirm_password:'Registered9!Secret',agree_privacy:'on'}},409);
  const form=new FormData();for(const [k,v] of Object.entries({nama:'Synthetic Officer',nik:'0000000000000301',email:'officer@example.invalid',alamat:'Synthetic',no_hp:'081234567890',id_kecamatan:'1',id_desa:'1',jabatan:'lainnya',keterangan_jabatan:'Petugas',agree_terms:'on',agree_privacy:'on'}))form.set(k,v);
  form.set('surat_tugas',new Blob(['%PDF-1.4\n% fixture only\n%%EOF'],{type:'application/pdf'}),'assignment.pdf');
  assert.equal((await ok('/auth/register-village-officer',{method:'POST',body:form},201)).status,'pending');
  const token=fixture('reset-token',{id:2});await ok('/auth/password/reset',{method:'POST',body:{token,new_password:'Reset9!Secret',confirm_password:'Reset9!Secret'}});await denied('/me',{token:other.access_token},401);
  await denied('/auth/password/reset',{method:'POST',body:{token,new_password:'OtherReset9!Secret',confirm_password:'OtherReset9!Secret'}},422);
  const before=fixture('state');const forgot=await ok('/auth/password/forgot',{method:'POST',body:{email:'missing@example.invalid'}},202);assert.ok(!JSON.stringify(forgot).includes('token'));
  console.log('PASS temporary cleanup, citizen registration, ADD verification registration, single-use password reset and generic forgot response');
  const logs=fs.existsSync(path.join(tmp,'php-errors.log'))?fs.readFileSync(path.join(tmp,'php-errors.log'),'utf8'):'';
  for(const secret of ['Fixture9!Secret',citizen.access_token,citizen.refresh_token,token,'0000000000000300'])assert.ok(!logs.includes(secret),'Sensitive data leaked to logs');
  console.log('PASS no synthetic secrets in logs');
  console.log('PASS mobile API integration suite');
})().catch(e=>{console.error(e);console.error('Isolated diagnostics retained at '+tmp);process.exitCode=1;}).finally(async()=>{
  for(const c of children.reverse()) {if(c.exitCode===null)c.kill();await new Promise(r=>c.exitCode!==null?r():c.once('exit',r));}
});
