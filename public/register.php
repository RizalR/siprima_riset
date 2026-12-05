<?php
require_once 'error_handler.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Halaman ini memuat token per-session dan tidak boleh disajikan dari cache lama.
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('Vary: Cookie', false);

// Token diminta ulang tepat sebelum form dikirim. Endpoint tetap bergantung pada
// session cookie yang sama, sehingga proteksi CSRF tidak dilemahkan.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['csrf_refresh'] ?? '') === '1') {
    $freshCsrfToken = csrf_token();
    header('Content-Type: application/json; charset=UTF-8');

    // Diagnosis: apakah browser mengirim cookie sesi yang masih berlaku, dan
    // apakah server berhasil menyimpan sesi. Hanya status boolean yang dikirim.
    $sessionCookie = $_COOKIE[session_name()] ?? null;
    $cookieReceived = is_string($sessionCookie) && $sessionCookie !== '';
    $sessionResumed = $cookieReceived && hash_equals(session_id(), $sessionCookie);

    // Lepaskan session lock sebelum respons dikirim agar permintaan berikutnya
    // dari browser yang sama tidak tertahan.
    $sessionSaved = session_write_close();

    if (!$sessionResumed || !$sessionSaved) {
        error_log(sprintf(
            'SESSION_CHECK path=register cookie=%s resumed=%d saved=%d inapp=%s request_id=%s',
            $cookieReceived ? 'present' : 'missing',
            (int)$sessionResumed,
            (int)$sessionSaved,
            preg_match('/FBAN|FBAV|Instagram|WhatsApp|Line\/|; wv\)/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')) ? 'yes' : 'no',
            siprima_request_id()
        ));
    }

    echo json_encode([
        'success' => true,
        'csrf_token' => $freshCsrfToken,
        'cookie_received' => $cookieReceived,
        'session_saved' => $sessionSaved,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Inisialisasi variabel
$errors = [];
$duplicateAlertMessage = '';
$formData = [
    'nama' => '',
    'nik' => '',
    'email' => '',
    'alamat' => '',
    'no_hp' => ''
];

// 1. PENGGUNAAN KONEKSI TERPUSAT
// Pastikan path ini sesuai dengan struktur folder yang Anda buat (misal di folder app/config/)
include '../app/config/koneksi.php'; 
require_once __DIR__ . '/../app/security/legal_consent.php';

// Proses form jika method POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ambil data dari form
    $formData = [
        'nama' => $_POST['nama'] ?? '',
        'nik' => $_POST['nik'] ?? '',
        'email' => $_POST['email'] ?? '',
        'alamat' => $_POST['alamat'] ?? '',
        'no_hp' => $_POST['no_hp'] ?? ''
    ];
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validasi (tetap sama)
    if (empty($formData['nama'])) $errors[] = 'Nama lengkap harus diisi';
    if (empty($formData['nik'])) $errors[] = 'NIK harus diisi';
    elseif (!preg_match("/^[0-9]{16}$/", $formData['nik'])) $errors[] = 'NIK harus 16 digit angka';
    
    if (empty($formData['email'])) $errors[] = 'Email harus diisi';
    elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid';
    
    if (empty($password)) $errors[] = 'Password harus diisi';
    elseif (($passwordError = siprima_password_error($password)) !== null) $errors[] = $passwordError;
    
    if ($password !== $confirm_password) $errors[] = 'Konfirmasi password tidak cocok';
    
    if (empty($formData['alamat'])) $errors[] = 'Alamat harus diisi';
    if (empty($formData['no_hp'])) $errors[] = 'Nomor HP harus diisi';
    if (!siprima_terms_accepted($_POST)) $errors[] = 'Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi';
    
    // Jika tidak ada error, proses ke database
    if (empty($errors)) {
        // Cek email atau NIK sudah terdaftar
        $stmt = $koneksi->prepare("SELECT MAX(LOWER(email) = LOWER(?)) AS email_used, MAX(nik = ?) AS nik_used FROM tb_users WHERE LOWER(email) = LOWER(?) OR nik = ?");
        $stmt->bind_param("ssss", $formData['email'], $formData['nik'], $formData['email'], $formData['nik']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $existing = $result ? $result->fetch_assoc() : null;
        $isEmailUsed = !empty($existing['email_used']);
        $isNikUsed = !empty($existing['nik_used']);

        if ($isEmailUsed || $isNikUsed) {

            if ($isEmailUsed && $isNikUsed) {
                $duplicateAlertMessage = 'Email dan NIK sudah terpakai. Silakan gunakan data lain.';
                $errors[] = 'Email dan NIK sudah terpakai.';
            } elseif ($isEmailUsed) {
                $duplicateAlertMessage = 'Email sudah terpakai. Silakan gunakan email lain.';
                $errors[] = 'Email sudah terpakai.';
            } elseif ($isNikUsed) {
                $duplicateAlertMessage = 'NIK sudah terpakai. Silakan gunakan NIK lain.';
                $errors[] = 'NIK sudah terpakai.';
            } else {
                $duplicateAlertMessage = 'Email atau NIK sudah terpakai.';
                $errors[] = 'Email atau NIK sudah terpakai.';
            }
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'user';
            $termsVersion = SIPRIMA_TERMS_VERSION;
            
            // Insert data
            $insert_stmt = $koneksi->prepare("INSERT INTO tb_users (nama, nik, email, password, role, alamat, no_hp, terms_accepted_at, terms_version, created_at) 
                                            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW())");
            $insert_stmt->bind_param("ssssssss", 
                $formData['nama'], 
                $formData['nik'], 
                $formData['email'], 
                $hashed_password, 
                $role, 
                $formData['alamat'], 
                $formData['no_hp'],
                $termsVersion
            );
            
            if ($insert_stmt->execute()) {
                // Notifikasi WhatsApp aktif otomatis untuk pemohon baru (keterangan di form; bisa dimatikan di Profil).
                // Gagal (mis. kolom wa_notif_at belum dimigrasi) tidak membatalkan pendaftaran.
                try {
                    require_once __DIR__ . '/functions/whatsapp.php';
                    if (wa_normalisasi_nomor($formData['no_hp']) !== null) wa_atur_pemohon($koneksi, (int)$insert_stmt->insert_id, true);
                } catch (Throwable $e) {
                    error_log('WA default pendaftaran: ' . $e->getMessage());
                }
                echo "<script>
                        alert('Registrasi berhasil! Silakan login.');
                        window.location.href = 'login.php';
                      </script>";
                exit;
            } else {
                $errors[] = 'Terjadi kesalahan saat menyimpan data.';
            }
            $insert_stmt->close();
        }
        $stmt->close();
    }
}

// Tutup koneksi di akhir script
if (isset($koneksi)) {
    $koneksi->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#114F57">
    <title>Register - ST PRIMA</title>
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <link rel="stylesheet" href="assets/css/password_rules.css?v=20260922-1">
    <link rel="stylesheet" href="assets/css/daftar_akun.css?v=20261203-3">
</head>
<body class="daftar">

<div class="latar-blob" aria-hidden="true">
    <span class="blob blob-1"></span>
    <span class="blob blob-2"></span>
</div>

<header class="daftar-kepala">
    <a href="index.php" class="pil-beranda" aria-label="Kembali ke halaman utama ST PRIMA">
        <span class="ikon ikon-home" aria-hidden="true"></span>
        <span>Beranda</span>
    </a>
</header>

<main class="daftar-utama">
    <div class="daftar-merek">
        <div class="logo-melayang">
            <img src="assets/prima1.png" alt="Logo ST PRIMA" width="96" height="96">
            <span class="logo-titik" aria-hidden="true"></span>
        </div>
        <h1>ST PRIMA</h1>
    </div>

    <section class="kartu-kaca" aria-labelledby="judulDaftar">
        <div class="kartu-kepala">
            <h2 id="judulDaftar"><span aria-hidden="true">📝</span> Daftar Akun Baru</h2>
            <p>Isi data diri Anda dengan benar untuk mengakses layanan kependudukan.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="kotak-error" role="alert">
                <strong>Perhatian:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div id="submitSecurityError" class="submit-security-error" role="alert" hidden></div>

        <form method="POST" id="registerForm" class="form-daftar">
            <?php echo csrf_input(); ?>

            <div class="grup">
                <label for="nama">Nama Lengkap</label>
                <div class="kolom">
                    <span class="ikon ikon-user" aria-hidden="true"></span>
                    <input type="text" id="nama" name="nama" value="<?= htmlspecialchars($formData['nama'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Masukkan nama sesuai KTP" autocomplete="name" required>
                </div>
            </div>

            <div class="grup">
                <label for="nik">Nomor Induk Kependudukan (NIK)</label>
                <div class="kolom kolom--lencana">
                    <span class="ikon ikon-kartu" aria-hidden="true"></span>
                    <input type="text" id="nik" name="nik" value="<?= htmlspecialchars($formData['nik'], ENT_QUOTES, 'UTF-8') ?>"
                           required placeholder="Masukkan 16 digit NIK" inputmode="numeric" autocomplete="off"
                           maxlength="16" aria-describedby="nikStatus" oninput="validateNikRealtime()">
                    <span id="nikCounter" class="lencana" aria-hidden="true">0/16</span>
                </div>
                <div id="nikError" class="error-message">NIK harus 16 digit angka</div>
                <div id="nikStatus" class="nik-status" role="status" aria-live="polite"></div>
            </div>

            <div class="grup">
                <label for="email">Email</label>
                <div class="kolom">
                    <span class="ikon ikon-mail" aria-hidden="true"></span>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8') ?>" placeholder="contoh@email.com" autocomplete="email" required>
                </div>
                <div id="emailError" class="error-message">Format email tidak valid</div>
            </div>

            <span data-password-rules-config="<?= htmlspecialchars(siprima_password_rules_json(), ENT_QUOTES, 'UTF-8') ?>" hidden></span>
            <div class="grid-2">
                <div class="grup">
                    <label for="password">Password</label>
                    <div class="kolom kolom--sandi password-wrapper">
                        <span class="ikon ikon-kunci" aria-hidden="true"></span>
                        <input type="password" id="password" name="password" placeholder="Password baru" autocomplete="new-password" required data-password-rules>
                        <button type="button" id="togglePassword" class="tombol-mata" aria-controls="password" aria-label="Tampilkan password" aria-pressed="false">
                            <span class="ikon ikon-mata" aria-hidden="true"></span>
                        </button>
                    </div>
                    <div id="passwordError" class="error-message"><?= htmlspecialchars(SIPRIMA_PASSWORD_HELP, ENT_QUOTES, 'UTF-8') ?></div>
                </div>

                <div class="grup">
                    <label for="confirm_password">Konfirmasi Password</label>
                    <div class="kolom kolom--sandi password-wrapper">
                        <span class="ikon ikon-cek" aria-hidden="true"></span>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password" autocomplete="new-password" required data-password-match="password">
                        <button type="button" id="toggleConfirmPassword" class="tombol-mata" aria-controls="confirm_password" aria-label="Tampilkan password" aria-pressed="false">
                            <span class="ikon ikon-mata" aria-hidden="true"></span>
                        </button>
                    </div>
                    <div id="confirmError" class="error-message">Konfirmasi password tidak cocok</div>
                </div>
            </div>

            <div class="grup">
                <label for="no_hp">No. Handphone / WhatsApp</label>
                <div class="kolom">
                    <span class="ikon ikon-telepon" aria-hidden="true"></span>
                    <input type="tel" id="no_hp" name="no_hp" value="<?= htmlspecialchars($formData['no_hp'], ENT_QUOTES, 'UTF-8') ?>" inputmode="numeric" autocomplete="tel" placeholder="Contoh: 08123456789" aria-describedby="noHpWaInfo" required>
                </div>
                <small id="noHpWaInfo" style="display:block;margin-top:6px;font-size:12px;line-height:1.4;color:#64748b">Notifikasi WhatsApp saat permohonan Selesai atau Ditolak aktif otomatis ke nomor ini. Dapat dimatikan kapan saja di menu Profil.</small>
            </div>

            <div class="grup">
                <label for="alamat">Alamat</label>
                <div class="kolom">
                    <span class="ikon ikon-pin" aria-hidden="true"></span>
                    <textarea id="alamat" name="alamat" rows="2" placeholder="Tempat tinggal Anda saat ini (contoh: Kecamatan, Desa, Dusun)" autocomplete="street-address" required><?= htmlspecialchars($formData['alamat'], ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
            </div>

            <div class="grup">
                <label class="persetujuan kotak-setuju">
                    <input type="checkbox" id="agree_privacy" name="agree_privacy" required>
                    <span>Saya telah membaca dan menyetujui <a href="syarat_ketentuan.php" target="_blank" rel="noopener">Syarat &amp; Ketentuan</a> serta <a href="kebijakan_privasi.php" target="_blank" rel="noopener">Kebijakan Privasi</a> ST PRIMA.</span>
                </label>
                <div id="privacyError" class="error-message">Anda harus menyetujui Syarat &amp; Ketentuan dan Kebijakan Privasi</div>
            </div>

            <div class="aksi">
                <button type="submit" class="tombol-utama ikon-tambah-user" id="registerButton">DAFTAR SEKARANG</button>
            </div>
        </form>

        <div class="pemisah" aria-hidden="true">Sudah punya akun?</div>

        <a href="login.php" class="tombol-kedua">
            <span class="ikon ikon-masuk" aria-hidden="true"></span>
            <span>Masuk Sekarang</span>
        </a>
    </section>

    <p class="pil-bantuan">
        Ada Kendala Daftar?
        <a href="https://api.whatsapp.com/send?phone=6281243425557" target="_blank" rel="noopener noreferrer">
            <span class="ikon ikon-pesan" aria-hidden="true"></span>
            Hubungi Admin
        </a>
    </p>
</main>

<?php if (!empty($duplicateAlertMessage)): ?>
<script>
window.addEventListener('DOMContentLoaded', function() {
    alert(<?= json_encode($duplicateAlertMessage) ?>);
});
</script>
<?php endif; ?>

<script>
// Fungsi validasi realtime untuk NIK
function validateNikRealtime() {
    const nikInput = document.getElementById('nik');
    const nikError = document.getElementById('nikError');
    const nikStatus = document.getElementById('nikStatus');
    const nikCounter = document.getElementById('nikCounter');

    // Keyboard HP tidak selalu memicu keypress, jadi karakter non-angka dibuang di sini.
    const nikBersih = nikInput.value.replace(/\D/g, '').slice(0, 16);
    if (nikInput.value !== nikBersih) {
        nikInput.value = nikBersih;
    }
    if (nikCounter) {
        nikCounter.textContent = nikBersih.length + '/16';
        nikCounter.classList.toggle('lencana--ok', nikBersih.length === 16);
    }
    const nikValue = nikInput.value.trim();
    
    // Reset tampilan
    nikInput.classList.remove('valid', 'invalid');
    nikError.style.display = 'none';
    nikStatus.className = 'nik-status';
    nikStatus.innerHTML = '';
    
    // Validasi kosong
    if (nikValue === '') {
        nikInput.classList.add('invalid');
        nikStatus.className = 'nik-status nik-empty';
        nikStatus.innerHTML = '⚠️ NIK wajib diisi';
        return false;
    }
    
    // Hanya angka yang diperbolehkan
    if (!/^\d+$/.test(nikValue)) {
        nikInput.classList.add('invalid');
        nikError.style.display = 'block';
        nikStatus.className = 'nik-status nik-invalid';
        nikStatus.innerHTML = '❌ NIK hanya boleh berisi angka';
        return false;
    }
    
    // Validasi panjang 16 digit
    if (nikValue.length !== 16) {
        nikInput.classList.add('invalid');
        nikStatus.className = 'nik-status nik-invalid';
        nikStatus.innerHTML = `❌ ${nikValue.length} digit - Harus tepat 16 digit`;
        return false;
    }
    
    // Validasi berhasil
    if (/^[0-9]{16}$/.test(nikValue)) {
        nikInput.classList.remove('invalid');
        nikInput.classList.add('valid');
        nikStatus.className = 'nik-status nik-valid';
        nikStatus.innerHTML = '✅ NIK valid (16 digit)';
        return true;
    }
    
    return false;
}

// Validasi saat form submit
function validateForm() {
    let isValid = true;
    
    // Reset error messages
    document.querySelectorAll('.error-message').forEach(el => {
        el.style.display = 'none';
    });
    
    // Validasi NIK
    const nik = document.getElementById('nik').value;
    if (!validateNikRealtime()) {
        document.getElementById('nikError').style.display = 'block';
        isValid = false;
    }
    
    // Validasi Email
    const email = document.getElementById('email').value;
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        document.getElementById('emailError').style.display = 'block';
        isValid = false;
    }
    
    // Validasi Password
    const password = document.getElementById('password').value;
    if (password.length < 8 || !/[A-Z]/.test(password) || !/[a-z]/.test(password) || !/[0-9]/.test(password) || !/[^a-zA-Z0-9\s]/.test(password)) {
        document.getElementById('passwordError').style.display = 'block';
        isValid = false;
    }
    
    // Validasi Konfirmasi Password
    const confirmPassword = document.getElementById('confirm_password').value;
    if (password !== confirmPassword) {
        document.getElementById('confirmError').style.display = 'block';
        isValid = false;
    }

    // Validasi persetujuan S&K dan Kebijakan Privasi
    if (!document.getElementById('agree_privacy').checked) {
        document.getElementById('privacyError').style.display = 'block';
        isValid = false;
    }
    
    return isValid;
}

// Meminta token dari session aktif. Cache-buster ditambahkan untuk mencegah
// browser/proxy menggunakan respons token yang lama.
async function requestFreshCsrfToken() {
    const csrfUrl = new URL(window.location.href);
    csrfUrl.search = '';
    csrfUrl.hash = '';
    csrfUrl.searchParams.set('csrf_refresh', '1');
    csrfUrl.searchParams.set('_', Date.now().toString() + '-' + Math.random().toString(16).slice(2));

    const controller = typeof AbortController === 'function' ? new AbortController() : null;
    const timeoutId = controller
        ? window.setTimeout(function() { controller.abort(); }, 12000)
        : null;
    const fetchOptions = {
        method: 'GET',
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store'
    };
    if (controller) {
        fetchOptions.signal = controller.signal;
    }

    const clearRequestTimeout = function() {
        if (timeoutId !== null) {
            window.clearTimeout(timeoutId);
        }
    };

    let response;
    try {
        response = await fetch(csrfUrl.toString(), fetchOptions);
    } catch (error) {
        clearRequestTimeout();
        if (error && error.name === 'AbortError') {
            throw new Error('Pemeriksaan sesi terlalu lama. Periksa koneksi internet lalu coba lagi.');
        }
        throw new Error('Token keamanan gagal diperbarui. Periksa koneksi internet lalu coba lagi.');
    }

    if (!response.ok) {
        clearRequestTimeout();
        throw new Error('Token keamanan tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
    }

    let data;
    try {
        data = await response.json();
    } catch (error) {
        if (error && error.name === 'AbortError') {
            throw new Error('Pemeriksaan sesi terlalu lama. Periksa koneksi internet lalu coba lagi.');
        }
        throw new Error('Respons token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
    } finally {
        clearRequestTimeout();
    }
    if (!data || data.success !== true || typeof data.csrf_token !== 'string' || data.csrf_token === '') {
        throw new Error('Respons token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
    }

    return data;
}

// Pesan dibedakan antara masalah server (sesi gagal disimpan) dan browser
// (cookie tidak dikirim balik, umumnya browser bawaan aplikasi/cookie diblokir).
function sessionProblemMessage(first, second) {
    if (first.session_saved === false || second.session_saved === false) {
        return 'Server sedang gagal menyimpan sesi. Silakan coba beberapa saat lagi atau hubungi petugas Disdukcapil.';
    }
    if (second.cookie_received === false) {
        return 'Browser Anda tidak menyimpan cookie. Jika membuka dari WhatsApp/Facebook/Instagram, pilih menu "Buka di browser" (Chrome/Safari), pastikan cookie diizinkan dan tidak memakai mode penyamaran, lalu coba lagi.';
    }
    return 'Sesi browser tidak tersimpan. Muat ulang halaman, izinkan cookie untuk situs ini, lalu coba lagi.';
}

function updateCsrfInput(form, token) {
    let csrfInput = form.querySelector('input[name="csrf_token"]');
    if (!csrfInput) {
        csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = 'csrf_token';
        form.appendChild(csrfInput);
    }
    csrfInput.value = token;
}

// Event listener untuk validasi realtime saat input berubah
document.addEventListener('DOMContentLoaded', function() {
    const nikInput = document.getElementById('nik');
    const registerForm = document.getElementById('registerForm');
    const registerButton = document.getElementById('registerButton');
    const submitSecurityError = document.getElementById('submitSecurityError');
    let registerSubmitting = false;
    
    // Validasi saat user mengetik
    if (nikInput) {
        nikInput.addEventListener('input', validateNikRealtime);
        nikInput.addEventListener('blur', validateNikRealtime);
        
        // Validasi saat halaman dimuat jika sudah ada nilai
        if (nikInput.value) {
            setTimeout(validateNikRealtime, 100);
        }
    }
    
    // Toggle password visibility
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    
    const toggleConfirm = document.getElementById('toggleConfirmPassword');
    const confirmInput = document.getElementById('confirm_password');
    
    // Ikon mata berganti lewat CSS berdasarkan aria-pressed.
    const pasangToggle = function(tombol, input) {
        if (!tombol || !input) return;
        tombol.addEventListener('click', function() {
            const tampil = input.getAttribute('type') === 'password';
            input.setAttribute('type', tampil ? 'text' : 'password');
            tombol.setAttribute('aria-pressed', tampil ? 'true' : 'false');
            tombol.setAttribute('aria-label', tampil ? 'Sembunyikan password' : 'Tampilkan password');
        });
    };
    pasangToggle(togglePassword, passwordInput);
    pasangToggle(toggleConfirm, confirmInput);
    
    // Mencegah input karakter non-angka pada NIK
    if (nikInput) {
        nikInput.addEventListener('keypress', function(e) {
            const char = String.fromCharCode(e.which);
            if (!/[0-9]/.test(char)) {
                e.preventDefault();
                return false;
            }
        });
        
        // Mencegah paste karakter non-angka
        nikInput.addEventListener('paste', function(e) {
            const pastedData = e.clipboardData.getData('text');
            if (!/^\d+$/.test(pastedData)) {
                e.preventDefault();
                alert('NIK hanya boleh berisi angka!');
                return false;
            }
        });
    }

    if (registerForm && registerButton) {
        const defaultButtonText = registerButton.textContent;
        const resetSubmitUi = function() {
            registerSubmitting = false;
            registerButton.disabled = false;
            registerButton.textContent = defaultButtonText;
        };

        // Firefox dan beberapa WebView dapat mempertahankan status disabled saat
        // halaman dikembalikan dari back-forward cache.
        resetSubmitUi();

        registerForm.addEventListener('submit', async function(event) {
            event.preventDefault();

            if (registerSubmitting || !validateForm()) {
                return;
            }

            if (submitSecurityError) {
                submitSecurityError.hidden = true;
                submitSecurityError.textContent = '';
            }

            registerSubmitting = true;
            registerButton.disabled = true;
            registerButton.textContent = 'Memeriksa sesi...';

            try {
                // Dua permintaan berurutan harus menghasilkan token yang sama.
                // Jika berbeda, cookie/session tidak tersimpan secara konsisten dan
                // POST sengaja tidak dilakukan agar tidak berakhir dengan 403.
                const freshCheck = await requestFreshCsrfToken();
                const verifiedCheck = await requestFreshCsrfToken();
                const verifiedToken = verifiedCheck.csrf_token;
                if (freshCheck.csrf_token !== verifiedToken) {
                    throw new Error(sessionProblemMessage(freshCheck, verifiedCheck));
                }

                updateCsrfInput(registerForm, verifiedToken);

                // Pengguna masih dapat mengubah field selama pemeriksaan jaringan.
                // Validasi ulang tepat sebelum native submit agar data invalid tidak
                // lolos ketika submit() melewati event validasi browser.
                const customValid = validateForm();
                const nativeValid = registerForm.checkValidity();
                if (!customValid || !nativeValid) {
                    resetSubmitUi();
                    registerForm.reportValidity();
                    return;
                }

                registerButton.textContent = 'Memproses...';

                // Native submit melewati listener ini, tetapi token tetap divalidasi
                // oleh error_handler.php sebelum data registrasi diproses.
                HTMLFormElement.prototype.submit.call(registerForm);
            } catch (error) {
                resetSubmitUi();

                const message = error instanceof Error
                    ? error.message
                    : 'Sesi keamanan gagal diperbarui. Muat ulang halaman lalu coba lagi.';

                if (submitSecurityError) {
                    submitSecurityError.textContent = message;
                    submitSecurityError.hidden = false;
                    submitSecurityError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    alert(message);
                }
            }
        });

        // Tidak melakukan fetch pada pageshow agar tidak berlomba dengan refresh
        // saat submit. Token selalu diminta dan diverifikasi tepat sebelum POST.
        window.addEventListener('pageshow', function(event) {
            if (!event.persisted) {
                return;
            }

            resetSubmitUi();
            if (submitSecurityError) {
                submitSecurityError.hidden = true;
                submitSecurityError.textContent = '';
            }
        });
    }
});
</script>

<script src="assets/js/password_rules.js?v=20260922-1" defer></script>
<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>
</body>
</html>
