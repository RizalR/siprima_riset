<?php
// Isi halaman FAQ yang dipakai bersama faq.php (pemohon umum) dan petugas_desa_faq.php (ADD).
// Wajib diset sebelum include: $faqPeran ('user' atau 'desa'). Daftar berkas, status formulir digital,
// dan jam layanan diambil dari sumber yang sama dengan formulir dan ASPRIMA agar tidak berbeda isi.
if (!isset($faqPeran) || !in_array($faqPeran, ['user', 'desa'], true)) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/asprima_helper.php';
require_once __DIR__ . '/../functions/kk_kategori.php';

$faqEsc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$faqDesa = $faqPeran === 'desa';
$faqAkun = ['kind' => $faqDesa ? 'desa' : 'user'];
$faqTeks = static fn(string $topik): string => (string)asprima_answer($faqAkun, $topik)['answer'];

// Daftar berkas per layanan, mengikuti sakelar formulir digital pintu yang sedang login.
$faqBerkas = asprima_requirement_lists($faqAkun);
$faqLayanan = asprima_services($faqAkun);
$faqDaftar = static function (array $butir) use ($faqEsc): string {
    $html = '<ul>';
    foreach ($butir as $b) $html .= '<li>' . $faqEsc(rtrim((string)$b, '.')) . '</li>';
    return $html . '</ul>';
};
$faqLabelLayanan = [
    'kk' => 'Kartu Keluarga baru, tambah anggota, atau pisah KK',
    'kelahiran' => 'Akta Kelahiran',
    'kematian' => 'Akta Kematian',
    'pindah' => 'Pindah Alamat (dalam Kabupaten Gorontalo)',
    'pindah_online' => 'Pindah Masuk dari luar Kabupaten Gorontalo',
];
$faqHtmlBerkas = '';
foreach ($faqLayanan as $kunci => $_) {
    if (!isset($faqBerkas[$kunci])) continue;
    $faqHtmlBerkas .= '<p class="faq-sub">' . $faqEsc($faqLabelLayanan[$kunci] ?? $kunci) . '</p>' . $faqDaftar($faqBerkas[$kunci]);
}
foreach (['kk_hilang', 'cetak_biodata', 'perubahan_data'] as $kategori) {
    $konfig = siprima_kk_layanan_config($kategori);
    if ($konfig) $faqHtmlBerkas .= '<p class="faq-sub">' . $faqEsc(siprima_kk_kategori_label($kategori)) . '</p>' . $faqDaftar(array_values($konfig['wajib']));
}

// Formulir yang dibuat sistem untuk pintu ini.
$faqFormulirAktif = [];
foreach (['f101' => 'Kartu Keluarga (F-1.01)', 'f201_kelahiran' => 'Akta Kelahiran (F-2.01)', 'f201_kematian' => 'Akta Kematian (F-2.01)'] as $jenis => $label) {
    if (document_features_formulir_aktif($jenis)) $faqFormulirAktif[] = $label;
}

// Jam layanan dari pengaturan admin (WITA).
$faqJam = service_hours_settings();
$faqNamaHari = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
$faqHari = array_values(array_unique(array_map('intval', (array)($faqJam['days'] ?? []))));
sort($faqHari);
$faqBerurutan = $faqHari && $faqHari === range($faqHari[0], end($faqHari));
$faqTeksHari = count($faqHari) > 2 && $faqBerurutan
    ? $faqNamaHari[$faqHari[0]] . '–' . $faqNamaHari[end($faqHari)]
    : implode(', ', array_map(static fn($h) => $faqNamaHari[$h] ?? '', $faqHari));
$faqJamAktif = !empty($faqJam['enabled']) && empty($faqJam['unavailable']);

$faqMenuLapor = $faqDesa
    ? 'menu <strong>Laporan Peristiwa</strong>'
    : 'menu <strong>Ajukan Permohonan</strong> → <strong>Laporkan Peristiwa</strong>';

// Setiap butir: [id, pertanyaan, jawaban HTML (teks statis tepercaya + nilai dinamis yang sudah di-escape), dasar hukum].
$faqBagian = [
    [
        'id' => 'pengajuan',
        'judul' => 'Cara pengajuan di ST PRIMA',
        'butir' => [
            ['cara-mengajukan', 'Bagaimana cara mengajukan permohonan?',
                '<p>' . $faqEsc($faqTeks('apply')) . '</p>'
                . ($faqDesa ? '<p>Sebagai petugas desa, Anda mengajukan untuk warga desa Anda sendiri. Kecamatan dan desa pada formulir otomatis terkunci sesuai wilayah tugas.</p>' : ''), ''],
            ['layanan', 'Layanan apa saja yang bisa diajukan lewat ST PRIMA?',
                '<ul><li>Kartu Keluarga: KK baru, tambah anggota, pisah KK, KK hilang, cetak biodata, dan perubahan data</li>'
                . '<li>Akta Kelahiran: bayi baru lahir, sudah punya NIK tetapi belum punya akta, akta hilang, dan pembaruan akta lama ke akta ber-TTE</li>'
                . '<li>Akta Kematian</li><li>Pindah Alamat di dalam Kabupaten Gorontalo</li><li>Pindah Masuk dari luar Kabupaten Gorontalo</li>'
                . '<li>Cetak KTP-el: KTP-el milik sendiri atau milik orang lain (dengan Surat Kuasa F-1.07 bermaterai)</li>'
                . '<li>Lapor peristiwa lewat ' . $faqMenuLapor . '</li></ul>'
                . '<p>Perekaman KTP-el memerlukan foto dan sidik jari secara langsung, sehingga belum bisa diajukan lewat ST PRIMA. Menu Cetak KTP-el hanya untuk yang sudah pernah merekam.</p>', ''],
            ['berkas', 'Berkas apa saja yang perlu disiapkan?',
                '<p>Siapkan foto berkas berikut sesuai layanan yang dipilih:</p>' . $faqHtmlBerkas
                . '<p>Berkas lain bisa ditambahkan di bagian dokumen opsional bila diperlukan.</p>', ''],
            ['foto-asli', 'Bolehkah memotret fotokopi dokumen?',
                '<p>Tidak. Untuk layanan daring, berkas yang difoto atau dipindai harus dari dokumen <strong>asli</strong>. Pastikan foto terang, tidak terpotong, dan tulisannya terbaca.</p>',
                'Catatan layanan daring, Perpres Nomor 96 Tahun 2018'],
            ['formulir-digital', 'Apakah formulir F-1.01 dan F-2.01 masih harus dicetak?',
                $faqFormulirAktif
                    ? '<p>Untuk <strong>' . $faqEsc(implode(', ', $faqFormulirAktif)) . '</strong>, formulir dibuat otomatis oleh sistem dari isian Anda. Anda cukup mencentang pernyataan dan menandatangani di layar dengan jari atau tetikus, lalu menekan <strong>Lihat Pratinjau Formulir</strong> untuk memeriksanya.</p>'
                      . ($faqDesa ? '<p>Tanda tangan diberikan oleh petugas desa sebagai pemohon.</p>' : '')
                      . (count($faqFormulirAktif) < 3 ? '<p>Untuk layanan lain, unduh formulirnya di menu <strong>Formulir Kependudukan</strong>, isi, tanda tangani, lalu unggah fotonya.</p>' : '')
                    : '<p>Ya. Unduh formulir di menu <strong>Formulir Kependudukan</strong>, isi dan tanda tangani, lalu unggah fotonya bersama berkas lain.</p>', ''],
            ['ubah-data-kk', 'Bagaimana jika ingin mengubah pekerjaan, status kawin, atau golongan darah di KK?',
                '<p>Saat mengajukan KK baru, tambah anggota, atau pisah KK, buka <strong>Ubah data lainnya</strong> pada anggota yang datanya berubah, lalu isi kolom yang berubah saja. Kolom yang dibiarkan kosong berarti tidak ada perubahan.</p>'
                . '<p>Bila hanya ingin mengubah data tanpa membuat KK baru, pilih kategori <strong>Perubahan Data Kartu Keluarga</strong> di menu Kartu Keluarga dan lampirkan bukti perubahannya, misalnya ijazah atau buku nikah.</p>', ''],
            ['jam-layanan', 'Kapan pengajuan bisa dikirim?',
                $faqJamAktif
                    ? '<p>Pengajuan dibuka <strong>' . $faqEsc($faqTeksHari) . '</strong>, pukul <strong>' . $faqEsc($faqJam['open']) . '–' . $faqEsc($faqJam['close']) . ' WITA</strong>. ' . $faqEsc($faqTeks('closed')) . '</p>'
                    : '<p>Pengajuan bisa dikirim kapan saja. Bila suatu saat pengajuan ditutup sementara, pengumumannya tampil di halaman Ajukan Permohonan.</p>', ''],
            ['arti-status', 'Apa arti status permohonan?',
                '<p>' . $faqEsc($faqTeks('meaning')) . '</p>', ''],
            ['ditolak', 'Permohonan saya ditolak. Apa yang harus dilakukan?',
                '<p>Buka <strong>Status Permohonan</strong>, baca alasan penolakan dari operator, lalu tekan <strong>Edit &amp; Ajukan Kembali</strong> pada permohonan tersebut. Perbaiki isian atau ganti berkas yang diminta, lalu ajukan kembali. Bila formulir dibuat sistem, formulirnya dibuat ulang dari isian terbaru dan Anda perlu tanda tangan lagi.</p>', ''],
            ['hasil-email', 'Bagaimana saya menerima dokumen hasil?',
                '<p>Dokumen hasil dikirim lewat email setelah status menjadi <strong>Selesai</strong>. Sekitar 30 menit kemudian, tombol <strong>Sudah Masuk</strong> dan <strong>Belum Masuk</strong> aktif di Status Permohonan.</p>'
                . '<p>Bila email belum masuk, periksa folder spam lalu tekan <strong>Belum Masuk</strong>. Operator akan mengunggah dokumennya agar bisa diunduh, atau meminta pengajuan baru bila diperlukan.</p>', ''],
            ['unggah-gagal', 'Berkas gagal diunggah. Apa yang harus dicek?',
                '<p>' . $faqEsc($faqTeks('upload')) . '</p><p>Format yang diterima umumnya JPG/PNG dengan ukuran maksimal 5 MB per berkas. Foto dikompres otomatis.</p>', ''],
            ['profil', 'Bagaimana mengganti nomor HP, email, atau kata sandi?',
                '<p>' . $faqEsc($faqTeks('profile')) . '</p>', ''],
        ],
    ],
    [
        'id' => 'adminduk',
        'judul' => 'Tentang administrasi kependudukan',
        'butir' => [
            ['nik-tetap', 'Apakah NIK bisa berubah, misalnya karena pindah atau tidak cocok dengan tanggal lahir?',
                '<p>Tidak. NIK berlaku seumur hidup, tidak pernah berubah, dan tidak mengikuti perubahan domisili, walaupun angkanya tidak sesuai dengan tanggal lahir.</p>',
                'Pasal 30 ayat (2) PP Nomor 40 Tahun 2019'],
            ['nik-beda', 'NIK di KTP-el berbeda dengan NIK di dokumen lain. Mana yang berlaku?',
                '<p>Yang berlaku adalah NIK yang tercantum di KTP-el. Dokumen lain, misalnya data BPJS atau bank, disesuaikan dengan NIK di KTP-el.</p>',
                'Pasal 33 PP Nomor 40 Tahun 2019'],
            ['nomor-kk', 'Apakah nomor KK berubah bila ada anggota yang pindah?',
                '<p>Nomor KK berlaku selamanya, kecuali kepala keluarganya berganti. Bila kepala keluarga pindah sendiri tanpa anggota keluarga, diterbitkan KK dengan nomor baru. Bila hanya anggota yang pindah, KK yang ditinggalkan tetap memakai nomor lama.</p>',
                'Pasal 61 ayat (3) UU Nomor 23 Tahun 2006; Pasal 25 Perpres Nomor 96 Tahun 2018'],
            ['kk-sendiri', 'Saya tinggal sendiri. Bisakah punya KK sendiri?',
                '<p>Bisa. Penduduk yang sudah memiliki KTP-el dan tinggal seorang diri dapat diterbitkan KK dengan status kepala keluarga. Satu alamat rumah juga boleh memiliki lebih dari satu KK.</p>',
                'Penjelasan Pasal 61 ayat (1) UU Nomor 23 Tahun 2006'],
            ['anak-tiri', 'Bagaimana anak tiri atau anak sambung dicatat di KK?',
                '<p>Bila orang tuanya menikah secara sah dan dapat menunjukkan buku nikah atau akta perkawinan, anak tiri dicatat dengan status hubungan <strong>Anak</strong>. Nama orang tua yang dicantumkan tetap nama orang tua kandungnya. Bila buku nikah tidak ada, statusnya dicatat <strong>Lainnya</strong>.</p>',
                'Petunjuk pengisian KK, Permendagri Nomor 109 Tahun 2019'],
            ['pppk', 'Pekerjaan saya PPPK. Apa yang ditulis di kolom pekerjaan?',
                '<p>PPPK belum menjadi jenis pekerjaan tersendiri di formulir F-1.01, jadi diisi sesuai jenis jabatannya:</p><ul>'
                . '<li>PPPK tenaga teknis: tulis <strong>ASN</strong>.</li>'
                . '<li>PPPK guru: tulis <strong>Guru</strong>.</li></ul>',
                ''],
            ['ktp-pertama', 'Kapan seseorang wajib memiliki KTP-el dan apa syaratnya?',
                '<p>Saat berusia 17 tahun, atau sudah/pernah kawin walaupun belum 17 tahun. Syaratnya KK. Perekaman foto dan sidik jari dilakukan secara langsung.</p>',
                'Pasal 15 Perpres Nomor 96 Tahun 2018'],
            ['ktp-luar', 'Bisakah mencetak KTP-el di luar Kabupaten Gorontalo?',
                '<p>Bisa, bila sudah pernah melakukan perekaman dan KTP-el hilang atau rusak di luar domisili, dengan syarat tidak ada perubahan data.</p>',
                'Pasal 15 Permendagri Nomor 8 Tahun 2016'],
            ['ktp-cetak', 'Apa syarat Cetak KTP-el lewat ST PRIMA dan kapan KTP-el bisa diambil?',
                '<p>KTP-el milik sendiri: foto KTP-el atau Surat Keterangan Hilang KTP-el dari Polsek, dan foto selfie memegang KTP-el/surat keterangan hilang tersebut.</p>'
                . '<p>KTP-el milik sendiri bersama anggota yang masih 1 KK: foto KTP-el atau Surat Keterangan Hilang KTP-el tiap anggota, satu foto KK, dan satu foto selfie pemohon memegang KK atau surat keterangan hilang. Tidak perlu surat kuasa.</p>'
                . '<p>KTP-el milik orang lain: untuk setiap pemilik, foto KTP-el/surat keterangan hilang, foto Formulir F-1.07 Surat Kuasa yang ditandatangani di atas materai, dan foto selfie pemohon bersama pemilik KTP-el memegang surat kuasa tersebut.</p>'
                . '<p>Pengajuan lewat petugas desa: tanpa surat kuasa. Untuk setiap pemilik, foto KTP-el/surat keterangan hilang dan foto selfie petugas desa bersama pemilik yang memegangnya.</p>'
                . '<p>Satu permohonan maksimal untuk 5 pemilik KTP-el.</p>'
                . '<p>Cara pengambilan dipilih saat mengajukan. <strong>Ambil di kantor</strong>: KTP-el dicetak setelah Anda datang dan lapor ke petugas front office. <strong>COD</strong>: pesan kurir resmi (Gojek, Grab, Maxim, atau InDrive), lalu unggah screenshot pesanan di menu Status Permohonan. Bila alasan cetak Rusak, Perubahan elemen data, atau Lainnya, gunting KTP-el lama dan unggah juga fotonya. KTP-el dicetak setelah kurir lapor ke petugas front office, dan ongkos dibayar langsung kepada kurir.</p>',
                ''],
            ['ktp-ubah', 'Data di KTP-el berubah atau alamat terdampak pemekaran wilayah. Apakah wajib lapor?',
                '<p>Ya. Setiap perubahan data di KTP-el wajib dilaporkan ke Disdukcapil untuk diganti, termasuk perubahan alamat karena pemekaran wilayah. Hal ini juga berlaku untuk KK dan KIA.</p><p>Pas foto KTP-el dapat diganti bila terjadi perubahan fisik yang permanen atau KTP-el rusak.</p>',
                'Pasal 64 ayat (8) UU Nomor 24 Tahun 2013; Pasal 13 Permendagri Nomor 74 Tahun 2015'],
            ['pindah-dalam', 'Bagaimana pindah alamat di dalam Kabupaten Gorontalo?',
                '<p>Ajukan lewat layanan <strong>Pindah Alamat</strong> dengan formulir F-1.03 dan KK. Pindah di dalam satu kabupaten tidak memerlukan SKPWNI. Bila menumpang KK, menyewa, kontrak, atau kos, lampirkan surat pernyataan tidak keberatan dari pemilik rumah.</p><p>Setelah pindah, KK, KTP-el, dan KIA diganti dengan alamat baru.</p>',
                'Pasal 25 ayat (3) Perpres Nomor 96 Tahun 2018'],
            ['skpwni', 'Berapa lama SKPWNI berlaku? Bagaimana jika sudah kedaluwarsa?',
                '<p>SKPWNI (surat keterangan pindah antarkabupaten/kota) berlaku 100 hari. Bila kedaluwarsa, minta penerbitan ulang ke Disdukcapil daerah asal. Bila Anda sudah menetap di Kabupaten Gorontalo, Disdukcapil Kabupaten Gorontalo dapat membantu berkoordinasi dengan daerah asal.</p><p>Pindah dari luar Kabupaten Gorontalo diajukan lewat layanan <strong>Pindah Masuk</strong>.</p>',
                'Pasal 30 dan 31 Permendagri Nomor 108 Tahun 2019'],
            ['pindah-anak', 'Anak di bawah 17 tahun pindah tanpa orang tua. Apa syarat tambahannya?',
                '<p>Lampirkan surat kuasa pengasuhan anak dari orang tua atau wali, dan surat pernyataan bersedia menerima sebagai anggota keluarga dari kepala keluarga KK yang ditumpangi.</p>',
                'Pasal 12 Permendagri Nomor 108 Tahun 2019'],
            ['akta-daring', 'Apakah akta kelahiran yang diurus daring perlu diambil ke kantor?',
                '<p>Tidak. Pencatatan kelahiran secara daring tidak memerlukan tanda tangan pelapor pada register, dan kutipan akta yang sudah dicetak sendiri tidak perlu diambil ke Disdukcapil.</p>',
                'Lampiran Permendagri Nomor 109 Tahun 2019'],
            ['sptjm', 'Tidak punya buku nikah. Bisakah anak dibuatkan akta kelahiran atas nama ayah dan ibu?',
                '<p>Bisa, bila di KK status hubungan keduanya tercatat sebagai suami istri. Orang tua membuat <strong>SPTJM kebenaran data sebagai suami istri</strong> dengan dua orang saksi. Akta kelahiran mencantumkan anak dari ayah dan ibu, dengan tambahan frasa "yang perkawinannya belum tercatat sesuai dengan ketentuan peraturan perundang-undangan".</p>',
                'Pasal 34 Perpres Nomor 96 Tahun 2018; Pasal 48 ayat (2) Permendagri Nomor 108 Tahun 2019'],
            ['lahir-sebelum-nikah', 'Anak lahir sebelum perkawinan orang tuanya dicatat di KUA. Bagaimana aktanya?',
                '<p>Bila perkawinan baru dicatatkan setelah anak lahir, akta kelahiran mencatat anak tersebut sebagai anak seorang ibu.</p>',
                'Surat Dirjen Dukcapil Nomor 472.11/431/DUKCAPIL Tahun 2020'],
            ['akta-lama', 'Apakah akta kelahiran lama yang ditandatangani manual harus diganti?',
                '<p>Tidak harus. Akta pencatatan sipil berlaku selamanya, sehingga akta format lama tetap sah. Bila suatu lembaga tetap meminta akta ber-QR code/TTE, misalnya untuk bekerja di luar negeri, ajukan lewat layanan <strong>Pembaruan Akta Kelahiran</strong>. Akta lama akan ditarik.</p>',
                'Pasal 66 ayat (2) UU Nomor 23 Tahun 2006; Pasal 92 Permendagri Nomor 108 Tahun 2019'],
            ['tempat-lahir', 'Tempat lahir di akta ditulis nama desa atau kabupaten?',
                '<p>Tempat lahir ditulis nama <strong>kabupaten/kota</strong>, dan tidak dapat diubah menjadi nama desa/kelurahan walaupun di ijazah tertulis nama desa.</p>',
                'Petunjuk pengisian F-2.01, Permendagri Nomor 109 Tahun 2019'],
            ['kematian', 'Kapan kematian harus dilaporkan, dan siapa yang boleh melapor?',
                '<p>Kematian wajib dilaporkan paling lambat <strong>30 hari</strong> sejak tanggal kematian. Pelapor tidak harus suami/istri, anak, atau ahli waris; bisa juga ketua RT atau orang lain. Syaratnya surat keterangan kematian dan KK/KTP orang yang meninggal.</p>',
                'Pasal 44 UU Nomor 24 Tahun 2013; Pasal 45 Perpres Nomor 96 Tahun 2018'],
            ['kawin-belum-tercatat', 'Bisakah status "Kawin Belum Tercatat" diubah menjadi "Belum Kawin"?',
                '<p>Tidak bisa hanya berdasarkan keterangan yang bersangkutan. Perubahan status memerlukan penetapan atau putusan pengadilan, misalnya putusan cerai dari proses isbat nikah (status menjadi Cerai Hidup Tercatat), atau penetapan yang membatalkan perkawinan.</p>',
                'Pasal 33 Permendagri Nomor 108 Tahun 2019; Surat Dirjen Dukcapil Nomor 472.2/9172/DUKCAPIL Tahun 2022'],
            ['ganti-nama', 'Nama atau tanggal lahir saya berbeda dengan ijazah. Bagaimana memperbaikinya?',
                '<p>Bedakan dulu antara <strong>salah tulis</strong> dan <strong>perubahan</strong>:</p><ul>'
                . '<li>Salah tulis nama atau tempat/tanggal lahir di KK/KTP-el dibetulkan dengan melampirkan kutipan akta kelahiran atau ijazah.</li>'
                . '<li>Mengganti nama, atau mengganti tanggal lahir yang sudah sama di semua dokumen, memerlukan penetapan pengadilan.</li></ul>',
                'Pasal 53 Perpres Nomor 96 Tahun 2018; Pasal 3, 6, dan 15 Permendagri Nomor 74 Tahun 2015'],
        ],
    ],
];
?>
<div class="faq">
  <div class="faq-kepala">
    <p class="faq-lead">Jawaban singkat seputar cara mengajukan di ST PRIMA dan aturan administrasi kependudukan. Ketuk pertanyaan untuk membuka jawabannya.</p>
    <label class="faq-cari" for="faqCari">
      <span class="faq-cari__label">Cari pertanyaan</span>
      <input type="search" id="faqCari" placeholder="Contoh: SKPWNI, NIK, akta lama" autocomplete="off">
    </label>
    <nav class="faq-lompat" aria-label="Bagian FAQ">
      <?php foreach ($faqBagian as $bagian): ?>
        <a href="#<?= $faqEsc($bagian['id']) ?>"><?= $faqEsc($bagian['judul']) ?></a>
      <?php endforeach; ?>
      <a href="#kontak">Kontak</a>
    </nav>
  </div>

  <p class="faq-kosong" id="faqKosong" hidden>Tidak ada pertanyaan yang cocok. Coba kata lain, atau tanyakan ke ASPRIMA.</p>

  <?php foreach ($faqBagian as $bagian): ?>
  <section class="faq-bagian" id="<?= $faqEsc($bagian['id']) ?>" aria-labelledby="judul-<?= $faqEsc($bagian['id']) ?>">
    <h2 id="judul-<?= $faqEsc($bagian['id']) ?>"><?= $faqEsc($bagian['judul']) ?></h2>
    <?php foreach ($bagian['butir'] as [$id, $tanya, $jawab, $dasar]): ?>
    <details class="faq-item" id="faq-<?= $faqEsc($id) ?>">
      <summary><?= $faqEsc($tanya) ?></summary>
      <div class="faq-jawab">
        <?= $jawab ?>
        <?php if ($dasar !== ''): ?><p class="faq-dasar">Dasar: <?= $faqEsc($dasar) ?></p><?php endif; ?>
      </div>
    </details>
    <?php endforeach; ?>
    <?php if ($bagian['id'] === 'adminduk'): ?>
    <p class="faq-sumber">Jawaban pada bagian ini disarikan dari <em>Buku Saku Pendaftaran Penduduk dan Pencatatan Sipil</em>, Direktorat Jenderal Kependudukan dan Pencatatan Sipil, Kementerian Dalam Negeri. Untuk keadaan khusus, tanyakan langsung ke Disdukcapil Kabupaten Gorontalo.</p>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>

  <section class="faq-bagian faq-kontak" id="kontak" aria-labelledby="judul-kontak">
    <h2 id="judul-kontak">Masih ada pertanyaan?</h2>
    <p>Tanyakan ke <strong>ASPRIMA</strong> lewat tombol obrolan di pojok layar, atau hubungi Disdukcapil Kabupaten Gorontalo:</p>
    <ul>
      <li>Telepon/WhatsApp admin: <strong>081243425557</strong></li>
      <li>Email: <strong>dkpskabgor@gmail.com</strong></li>
      <li>Kantor: Jl. Kolonel Rauf Mo'o</li>
    </ul>
  </section>
</div>

<script>
(function () {
  var input = document.getElementById('faqCari');
  var kosong = document.getElementById('faqKosong');
  if (!input) return;
  var items = Array.prototype.slice.call(document.querySelectorAll('.faq-item'));
  var bagian = Array.prototype.slice.call(document.querySelectorAll('.faq-bagian:not(.faq-kontak)'));
  input.addEventListener('input', function () {
    var kata = input.value.toLowerCase().trim();
    var ada = 0;
    items.forEach(function (item) {
      var cocok = kata === '' || item.textContent.toLowerCase().indexOf(kata) !== -1;
      item.hidden = !cocok;
      item.open = kata !== '' && cocok;
      if (cocok) ada++;
    });
    bagian.forEach(function (b) { b.hidden = !b.querySelector('.faq-item:not([hidden])'); });
    kosong.hidden = ada !== 0;
  });
  // Tautan langsung ke satu pertanyaan (#faq-...) membuka jawabannya.
  var tujuan = location.hash && document.getElementById(location.hash.slice(1));
  if (tujuan && tujuan.tagName === 'DETAILS') tujuan.open = true;
})();
</script>
