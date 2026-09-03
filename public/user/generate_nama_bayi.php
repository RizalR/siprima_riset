<?php
require_once '../error_handler.php';
include '../../app/middleware/user_or_petugas_desa.php';
$isPetugasDesa = ($_SESSION['role'] ?? '') === 'petugas_desa';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Generator Nama Bayi</title>
  <link rel="stylesheet" href="css/ajukan_permohonan.css">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
  <link rel="stylesheet" href="css/petugas_desa_shell.css?v=20260825-1">
  <style>
    .generator-content{padding:28px;max-width:1100px;margin:0 auto}.generator-hero{padding:30px;border-radius:18px;background:linear-gradient(135deg,#eff6ff,#f5f3ff);border:1px solid #dbeafe;margin-bottom:22px}.generator-hero h1{font-size:30px;color:#172554;margin:0 0 8px}.generator-hero p{color:#475569;margin:0;line-height:1.65}.generator-panel{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:22px;box-shadow:0 10px 30px rgba(15,23,42,.06)}.generator-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:14px;align-items:end}.field{display:flex;flex-direction:column;gap:7px}.field label{font-weight:600;color:#334155}.field select,.field input{width:100%;height:44px;padding:0 12px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#0f172a}.generate-btn,.copy-btn{border:0;border-radius:9px;cursor:pointer;font-weight:600}.generate-btn{height:44px;padding:0 20px;background:#2563eb;color:#fff}.generate-btn:hover{background:#1d4ed8}.form-note{grid-column:1/-1;margin:0;color:#64748b;font-size:12px}.results-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:26px 0 12px}.results-head h2{margin:0;color:#1e293b}.name-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.name-card{border:1px solid #e2e8f0;border-radius:13px;padding:18px;background:#fff}.name-title{font-size:21px;font-weight:700;color:#1d4ed8;margin:0 0 10px}.word-meanings{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}.meaning-chip{font-size:12px;background:#eff6ff;color:#1e40af;padding:5px 8px;border-radius:999px}.combined-meaning{color:#475569;line-height:1.55;margin:0 0 14px}.copy-btn{padding:8px 12px;background:#e2e8f0;color:#334155}.copy-btn:hover{background:#cbd5e1}.empty-state{text-align:center;padding:35px;color:#64748b;border:1px dashed #cbd5e1;border-radius:12px}.empty-state.error{color:#b91c1c;background:#fef2f2;border-color:#fecaca}.back-link{display:inline-block;margin-bottom:15px;color:#2563eb;text-decoration:none;font-weight:600}@media(max-width:760px){.generator-content{padding:16px}.generator-form{grid-template-columns:1fr}.name-grid{grid-template-columns:1fr}.generator-hero h1{font-size:25px}.results-head{align-items:flex-start;flex-direction:column}}
  </style>
</head>
<body<?= $isPetugasDesa ? ' class="petugas-desa-ui"' : '' ?>>
<div class="layout">
  <?php if ($isPetugasDesa): ?>
    <?php include __DIR__ . '/petugas_desa_sidebar.php'; ?>
  <?php else: ?>
    <aside class="sidebar"><div class="logo">Pelayanan Kependudukan</div><nav><ul><li><a href="dashboard_user.php">Dashboard</a></li><li class="active"><a href="ajukan_permohonan.php">Ajukan Permohonan</a></li><li><a href="status_permohonan.php">Status Permohonan</a></li><li><a href="formulir_user.php">Formulir Kependudukan</a></li><li><a href="profil.php">Profil</a></li><li><a href="../logout.php">Logout</a></li></ul></nav></aside>
  <?php endif; ?>
  <div class="menu-toggle">☰</div>
  <main class="main">
    <header class="header<?= $isPetugasDesa ? ' petugas-desa-header' : ' user-general-header' ?>">
      <?php if ($isPetugasDesa): ?>
        <?php
        require_once __DIR__ . '/petugas_desa_header_brand.php';
        render_petugas_desa_header_brand('Generator Nama Bayi', 'Adminduk Dari Desa (ADD)');
        ?>
      <?php else: ?>
        <?php
        require_once __DIR__ . '/user_header_brand.php';
        render_user_header_brand('Generator Nama Bayi');
        ?>
      <?php endif; ?>
      <div class="user-info">Hai, <?= htmlspecialchars($_SESSION['nama'] ?? 'Pengguna', ENT_QUOTES, 'UTF-8') ?></div>
    </header>
    <section class="generator-content">
      <a class="back-link" href="<?= $isPetugasDesa ? 'petugas_desa_ajukan_permohonan.php' : 'ajukan_permohonan.php' ?>">← Kembali ke Ajukan Permohonan</a>
      <div class="generator-hero"><h1>Temukan inspirasi nama terbaik</h1><p>Buat rangkaian nama bayi minimal dua kata beserta makna setiap kata dan arti keseluruhannya. Nama yang dihasilkan merupakan referensi dan tetap dapat disesuaikan oleh keluarga.</p></div>
      <div class="generator-panel">
        <div class="generator-form">
          <div class="field"><label for="birthDay">Hari lahir</label><select id="birthDay" required></select></div>
          <div class="field"><label for="birthMonth">Bulan lahir</label><select id="birthMonth" required><option value="1">Januari</option><option value="2">Februari</option><option value="3">Maret</option><option value="4">April</option><option value="5">Mei</option><option value="6">Juni</option><option value="7">Juli</option><option value="8">Agustus</option><option value="9">September</option><option value="10">Oktober</option><option value="11">November</option><option value="12">Desember</option></select></div>
          <div class="field"><label for="birthYear">Tahun lahir</label><input id="birthYear" type="number" min="1900" max="<?= date('Y') ?>" value="<?= date('Y') ?>" required></div>
          <div class="field"><label for="gender">Jenis kelamin</label><select id="gender"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
          <div class="field"><label for="wordCount">Jumlah kata</label><select id="wordCount"><option value="2">2 kata</option><option value="3">3 kata</option><option value="4">4 kata</option></select></div>
          <button type="button" class="generate-btn" id="generateButton">Generate Nama</button>
          <p class="form-note">Tanggal lahir digunakan sebagai dasar pengacakan yang konsisten dari data Kamus Nama Bayi, bukan sebagai ramalan karakter atau nasib.</p>
        </div>
        <div class="results-head"><h2>Rekomendasi nama</h2><span id="resultInfo">Klik Generate Nama untuk memulai</span></div>
        <div id="nameResults" class="empty-state">Pilih jenis kelamin dan jumlah kata, kemudian tekan tombol Generate Nama.</div>
      </div>
    </section>
  </main>
</div>
<script>
(() => {
  const names = {
    L: [
      ['Ahmad','yang sangat terpuji'],['Azzam','tekad yang kuat'],['Arka','cahaya matahari'],['Arya','mulia dan bangsawan'],['Fahri','kebanggaan'],['Faiz','pemenang'],['Farhan','bahagia'],['Hafiz','penjaga'],['Ilham','inspirasi'],['Irfan','pengetahuan dan kebijaksanaan'],['Malik','pemimpin'],['Naufal','dermawan'],['Rafi','luhur dan tinggi'],['Raihan','harum dan penuh rezeki'],['Satria','pemberani'],['Tegar','kuat dan kokoh'],['Zaidan','bertumbuh dan maju'],['Zaki','suci dan cerdas'],['Mahendra','pemimpin yang agung'],['Fauzan','kemenangan']
    ],
    P: [
      ['Aisyah','hidup dan sejahtera'],['Amira','putri dan pemimpin'],['Aqila','cerdas dan bijaksana'],['Azka','suci dan murni'],['Anindya','sempurna dan tak bercela'],['Hana','kebahagiaan'],['Humaira','jelita'],['Indira','indah dan membawa keberuntungan'],['Kirana','sinar dan cahaya'],['Laila','keindahan malam'],['Maryam','taat beribadah'],['Nadira','langka dan berharga'],['Naila','peraih keberhasilan'],['Najwa','bisikan hati'],['Ratna','permata'],['Salsabila','mata air surga'],['Syifa','kesembuhan'],['Zahra','bunga yang bersinar'],['Nirmala','bersih dan suci'],['Ulfah','kasih sayang']
    ]
  };
  const results = document.getElementById('nameResults');
  const info = document.getElementById('resultInfo');

  function hashSeed(value) {
    let hash = 2166136261;
    for (let i = 0; i < value.length; i++) {
      hash ^= value.charCodeAt(i);
      hash = Math.imul(hash, 16777619);
    }
    return hash >>> 0;
  }

  function seededRandom(seed) {
    return function() {
      seed |= 0; seed = seed + 0x6D2B79F5 | 0;
      let t = Math.imul(seed ^ seed >>> 15, 1 | seed);
      t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
      return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
  }

  function shuffle(items, random) {
    const copy = items.slice();
    for (let i = copy.length - 1; i > 0; i--) {
      const j = Math.floor(random() * (i + 1));
      [copy[i], copy[j]] = [copy[j], copy[i]];
    }
    return copy;
  }

  function buildCombination(pool, count, random) {
    return shuffle(pool, random).slice(0, count);
  }

  function selectedBirthDate() {
    const day = Number(document.getElementById('birthDay').value);
    const month = Number(document.getElementById('birthMonth').value);
    const year = Number(document.getElementById('birthYear').value);
    const currentYear = new Date().getFullYear();
    if (!day || !month || year < 1900 || year > currentYear) return null;
    const date = new Date(year, month - 1, day);
    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) return null;
    const today = new Date(); today.setHours(23, 59, 59, 999);
    if (date > today) return null;
    return { day, month, year, date };
  }

  function generate() {
    const birth = selectedBirthDate();
    if (!birth) {
      results.className = 'empty-state error';
      results.textContent = 'Tanggal lahir tidak valid. Periksa kembali hari, bulan, dan tahun lahir.';
      info.textContent = 'Data belum dapat diproses';
      return;
    }
    const gender = document.getElementById('gender').value;
    const count = Math.max(2, Number(document.getElementById('wordCount').value) || 2);
    const dateKey = [birth.year, String(birth.month).padStart(2, '0'), String(birth.day).padStart(2, '0')].join('-');
    const random = seededRandom(hashSeed(dateKey + '-' + gender + '-' + count));
    const combinations = [];
    const used = new Set();
    while (combinations.length < 8) {
      const words = buildCombination(names[gender], count, random);
      const key = words.map(item => item[0]).join(' ');
      if (!used.has(key)) { used.add(key); combinations.push(words); }
    }
    results.className = 'name-grid';
    results.innerHTML = '';
    combinations.forEach(words => {
      const fullName = words.map(item => item[0]).join(' ');
      const meanings = words.map(item => item[1]);
      const card = document.createElement('article');
      card.className = 'name-card';
      const title = document.createElement('h3'); title.className = 'name-title'; title.textContent = fullName;
      const chips = document.createElement('div'); chips.className = 'word-meanings';
      words.forEach(item => { const chip = document.createElement('span'); chip.className = 'meaning-chip'; chip.textContent = item[0] + ': ' + item[1]; chips.appendChild(chip); });
      const meaning = document.createElement('p'); meaning.className = 'combined-meaning'; meaning.textContent = 'Makna rangkaian: pribadi yang ' + meanings.join(', ')+'.';
      const copy = document.createElement('button'); copy.type = 'button'; copy.className = 'copy-btn'; copy.textContent = 'Salin nama';
      copy.addEventListener('click', async () => { try { await navigator.clipboard.writeText(fullName); copy.textContent = 'Tersalin ✓'; setTimeout(() => copy.textContent = 'Salin nama', 1500); } catch (_) { copy.textContent = 'Gagal menyalin'; } });
      card.append(title, chips, meaning, copy); results.appendChild(card);
    });
    const birthLabel = new Intl.DateTimeFormat('id-ID', {day:'numeric', month:'long', year:'numeric'}).format(birth.date);
    info.textContent = combinations.length + ' rekomendasi untuk ' + birthLabel;
  }

  const daySelect = document.getElementById('birthDay');
  for (let day = 1; day <= 31; day++) {
    const option = document.createElement('option'); option.value = String(day); option.textContent = String(day); daySelect.appendChild(option);
  }
  daySelect.value = String(new Date().getDate());
  document.getElementById('birthMonth').value = String(new Date().getMonth() + 1);
  document.getElementById('generateButton').addEventListener('click', generate);
  document.querySelector('.menu-toggle')?.addEventListener('click', () => document.querySelector('.sidebar')?.classList.toggle('open'));
  generate();
})();
</script>
<?php if ($isPetugasDesa): ?>
  <?php include __DIR__ . '/petugas_desa_mobile_bottom_nav.php'; ?>
<?php else: ?>
  <?php include __DIR__ . '/mobile_bottom_nav.php'; ?>
<?php endif; ?>
</body>
</html>
