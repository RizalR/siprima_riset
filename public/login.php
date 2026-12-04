<?php
require_once __DIR__ . '/error_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Token diminta ulang tepat sebelum form login dikirim: sesi bisa sudah diganti/dihapus
// (mis. polling tab lain saat sesi lama berakhir) sejak halaman dimuat. Token tetap terikat
// pada session cookie yang sama dan tidak bisa dibaca situs lain, jadi CSRF tidak dilemahkan.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['csrf_refresh'] ?? '') === '1') {
    $freshCsrfToken = csrf_token();
    session_write_close();
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['csrf_token' => $freshCsrfToken]);
    exit;
}
require_once __DIR__ . '/../app/security/login_security.php';
require_once __DIR__ . '/../app/config/service_hours.php';
$error_message = '';
$error_type = '';
$error_title = '';
$username_value = '';
$suggestion = '';
$service_hours = service_hours_status();
$service_event_notice = service_hours_event_notice();

// Tampilkan error dari session jika ada
if (isset($_SESSION['login_error'])) {
    $error_message = $_SESSION['login_error'];
    $error_type = $_SESSION['error_type'] ?? 'general';
    $error_title = $_SESSION['error_title'] ?? 'Error';
    $suggestion = $_SESSION['suggestion'] ?? '';
    
    unset($_SESSION['login_error'], $_SESSION['error_type'], $_SESSION['error_title'], $_SESSION['suggestion']);
}

// Tampilkan kembali username jika login gagal
if (isset($_SESSION['login_username'])) {
    $username_value = $_SESSION['login_username'];
    unset($_SESSION['login_username']);
}

// Tampilkan pesan ramah pengguna berdasarkan query error (mis. redirect dari middleware)
$query_error = $_GET['error'] ?? '';
if (empty($error_message) && $query_error === 'service_hour_ended') {
    if ($service_event_notice !== null && $service_event_notice['state'] === 'active') {
        $error_type = 'service_event';
        $error_title = $service_event_notice['title'];
        $error_message = $service_event_notice['message'];
    } else {
        $error_type = 'general';
        $error_title = 'Pengajuan sementara tidak tersedia';
        $error_message = $service_hours['is_open'] ? 'Anda tetap dapat login untuk menggunakan layanan.' : service_hours_closed_message();
    }
}
if (empty($error_message) && $query_error === 'service_closed_holiday') {
    $error_type = 'general';
    $error_title = 'Pengajuan sementara tidak tersedia';
    $error_message = service_hours_closed_message();
}
if (empty($error_message) && $query_error === 'session_expired') {
    $error_type = 'general';
    $error_title = 'Sesi berakhir';
    $error_message = 'Silakan login kembali. Data formulir yang belum terkirim perlu diisi ulang.';
}

// Dapatkan tipe login dari URL (opsional)
$login_type = $_GET['type'] ?? 'general';
$login_types = [
    'general' => 'Sistem Terpadu Pelayanan Terintegrasi Identitas Masyarakat',
    'kua' => 'Sistem Pelayanan Kependudukan KUA',
    'puskesmas' => 'Sistem Pelayanan Kesehatan Masyarakat',
    'rs' => 'Sistem Pelayanan Rumah Sakit',
    'dasawisma' => 'SIP PKK - Sistem Informasi Pelaporan Peristiwa Kependudukan Kolaboratif'
];
$system_name = $login_types[$login_type] ?? $login_types['general'];
// Logo atas: login petugas memakai logo inovasinya; login umum tetap logo ST PRIMA.
$login_logo = [
    'kua' => ['assets/petugas/pasutri.png', 'Logo PASUTRI'],
    'puskesmas' => ['assets/petugas/ahlak.png', 'Logo AHLAK'],
    'rs' => ['assets/petugas/st-sehati.png', 'Logo ST SEHATI'],
    'dasawisma' => ['assets/petugas/sip-pkk.png', 'Logo SIP PKK'],
][$login_type] ?? ['assets/prima1.png', 'ST PRIMA Logo'];
// Tema warna sesuai logo: [utama, akhir gradien, hover, latar lembut, latar lebih lembut, RGB utama, latar halaman].
// RS: merah dan biru dipisah latar gelap (seperti logonya) agar tidak bercampur menjadi ungu.
$login_theme = [
    'kua' => ['#2e6b34', '#1b4020', '#234f27', '#e8f3e3', '#f3f9ef', '46, 107, 52', 'linear-gradient(135deg, #2e6b34 0%, #1b4020 100%)'],
    'puskesmas' => ['#0b7a6b', '#0b5f63', '#086256', '#dff5f0', '#effaf7', '11, 122, 107', 'linear-gradient(135deg, #0f8f7e 0%, #0b5f63 100%)'],
    'rs' => ['#1d4ed8', '#1e3a8a', '#1e40af', '#e0e7ff', '#eef2ff', '29, 78, 216', 'linear-gradient(135deg, #b91c1c 0%, #111827 50%, #1d4ed8 100%)'],
    'dasawisma' => ['#1e3a8a', '#0f2557', '#172f70', '#e0e7ff', '#eef2ff', '30, 58, 138', 'linear-gradient(135deg, #1e3a8a 0%, #0f2557 100%)'],
][$login_type] ?? ['#0b6e72', '#063b40', '#075257', '#e3f2f1', '#f0f8f7', '11, 110, 114', 'linear-gradient(135deg, #0b6e72 0%, #063b40 100%)'];
$login_theme = array_map(function ($v) { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }, $login_theme);
$throttle_status = login_throttle_status($username_value);
$show_captcha = $throttle_status['requires_captcha'];
$captcha_question = $show_captcha ? login_captcha_prepare() : '';
$is_always_open_type = in_array($login_type, ['kua', 'puskesmas', 'rs', 'dasawisma'], true);
$show_service_event_notice = $service_event_notice !== null
    && !$is_always_open_type
    && $error_type !== 'service_event';
$show_service_notice = !$service_hours['is_open']
    && !$is_always_open_type
    && ($service_event_notice === null || $service_event_notice['type'] !== 'closure' || $service_event_notice['state'] !== 'active');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="<?= $login_theme[1] ?>">
    <title>Login - ST PRIMA</title>
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <link rel="stylesheet" href="assets/css/daftar_akun.css?v=20261203-3">
    <?php if (in_array($login_type, ['kua', 'puskesmas', 'rs', 'dasawisma'], true)): ?>
    <style>
        /* Portal petugas: tata letak sama, warna mengikuti logo portal ($login_theme, sudah di-escape). */
        :root {
            --primary: <?= $login_theme[1] ?>; --secondary: <?= $login_theme[0] ?>; --secondary-gelap: <?= $login_theme[2] ?>;
            --accent: <?= $login_theme[0] ?>; --accent-rgb: <?= $login_theme[5] ?>; --latar: <?= $login_theme[6] ?>;
            --blob-1: <?= $login_theme[0] ?>; --blob-2: <?= $login_theme[1] ?>;
        }
    </style>
    <?php endif; ?>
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
            <img src="<?= htmlspecialchars($login_logo[0], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($login_logo[1], ENT_QUOTES, 'UTF-8') ?>" width="96" height="96" onerror="this.style.display='none'">
            <span class="logo-titik" aria-hidden="true"></span>
        </div>
        <h1>ST PRIMA</h1>
        <p><?= htmlspecialchars($system_name, ENT_QUOTES, 'UTF-8') ?></p>
    </div>

    <section class="kartu-kaca kartu-kaca--sempit" aria-labelledby="judulLogin">
        <div class="kartu-kepala">
            <h2 id="judulLogin"><span aria-hidden="true">👋</span> Selamat Datang!</h2>
            <p><?= $login_type === 'general' ? 'Masuk untuk mengajukan dokumen kependudukan Anda secara online.' : 'Silakan masuk untuk melanjutkan.' ?></p>
        </div>

        <!-- System Type Indicator -->
        <?php if ($login_type !== 'general'): ?>
            <div class="system-type">
                <span aria-hidden="true">
                    <?php
                    if ($login_type === 'kua') echo '🏛️';
                    elseif ($login_type === 'puskesmas') echo '🏥';
                    elseif ($login_type === 'rs') echo '🏨';
                    elseif ($login_type === 'dasawisma') echo '📋';
                    else echo '👤';
                    ?>
                </span>
                <span>
                    <?php
                    if ($login_type === 'kua') echo 'Login untuk Pengguna KUA';
                    elseif ($login_type === 'puskesmas') echo 'Login Khusus Petugas AHLAK / Puskesmas';
                    elseif ($login_type === 'rs') echo 'Login untuk Pengguna Rumah Sakit';
                    elseif ($login_type === 'dasawisma') echo 'Login Khusus Petugas Dasawisma';
                    else echo 'Login Pengguna Umum';
                    ?>
                </span>
            </div>
        <?php endif; ?>

        <?php if ($login_type === 'dasawisma' && ($_GET['registered'] ?? '') === '1'): ?>
            <div class="system-type"><span>Pendaftaran berhasil. Silakan login sebagai Petugas Dasawisma.</span></div>
        <?php endif; ?>

        <?php if (($_GET['akun_dihapus'] ?? '') === '1'): ?>
            <div class="system-type"><span>Akun Anda telah dihapus. Terima kasih telah menggunakan ST PRIMA.</span></div>
        <?php endif; ?>

        <!-- NOTIFIKASI ERROR -->
        <?php if (!empty($error_message) && !$throttle_status['is_locked']): ?>
            <div class="error-notification <?= $error_type === 'service_event' ? 'service-event-notification' : (in_array($error_type, ['nik_not_found', 'password_wrong', 'credentials_invalid'], true) ? 'error-credentials-invalid' : ($error_type === 'password_wrong' ? 'error-password-wrong' : '')) ?>" role="alert" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title">
                        <span aria-hidden="true"><?= $error_type === 'service_event' ? '📢' : '⚠️' ?></span>
                        <?= htmlspecialchars($error_title) ?>
                    </div>
                    <p class="error-message"><?= htmlspecialchars($error_message) ?></p>

                    <?php if (!empty($suggestion)): ?>
                        <div class="suggestion-box">
                            <?= $suggestion ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($throttle_status['is_locked']): ?>
            <div class="error-notification" role="alert" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title"><span aria-hidden="true">⏳</span>Terlalu Banyak Percobaan</div>
                    <p class="error-message">Login dikunci sementara. Coba lagi dalam <?= (int)ceil($throttle_status['remaining_lock_seconds'] / 60) ?> menit.</p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($show_service_event_notice): ?>
            <div class="error-notification service-event-notification" role="status" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title"><span aria-hidden="true">📢</span><?= htmlspecialchars($service_event_notice['title']) ?></div>
                    <p class="error-message"><?= htmlspecialchars($service_event_notice['message']) ?></p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($show_service_notice): ?>
            <div class="error-notification" role="alert" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title"><span aria-hidden="true">🕒</span>Pengajuan sementara tidak tersedia</div>
                    <p class="error-message"><?= htmlspecialchars(service_hours_closed_message()) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <form action="proses_login.php<?= in_array($login_type, ['petugas_desa', 'kua', 'puskesmas', 'rs', 'dasawisma'], true) ? '?type=' . htmlspecialchars($login_type, ENT_QUOTES, 'UTF-8') : '' ?>" method="POST" id="loginForm" class="form-daftar">
            <?php echo csrf_input(); ?>
            <div class="grup">
                <label for="nikInput">Nomor Induk Kependudukan (NIK)</label>
                <div class="kolom kolom--lencana">
                    <span class="ikon ikon-kartu" aria-hidden="true"></span>
                    <input type="text"
                           name="username"
                           id="nikInput"
                           placeholder="Masukkan 16 digit NIK"
                           maxlength="16"
                           inputmode="numeric"
                           autocomplete="username"
                           value="<?= htmlspecialchars($username_value) ?>"
                           aria-describedby="nikError"
                           required
                           autofocus
                           <?= in_array($error_type, ['nik_not_found', 'credentials_invalid'], true) ? 'class="error" aria-invalid="true"' : '' ?>>
                    <span id="nikCounter" class="lencana<?= strlen($username_value) === 16 ? ' lencana--ok' : '' ?>" aria-hidden="true"><?= min(16, strlen((string) $username_value)) ?>/16</span>
                </div>
                <div id="nikError" class="validation-error">
                    NIK harus 16 digit angka
                </div>
            </div>

            <div class="grup">
                <label for="password">Password</label>
                <div class="kolom kolom--sandi password-wrapper">
                    <span class="ikon ikon-kunci" aria-hidden="true"></span>
                    <input type="password"
                           id="password"
                           name="password"
                           placeholder="Masukkan password"
                           autocomplete="current-password"
                           aria-describedby="passwordError"
                           required
                           <?= in_array($error_type, ['password_wrong', 'credentials_invalid'], true) ? 'class="error" aria-invalid="true"' : '' ?>>
                    <button type="button" id="togglePassword" class="tombol-mata" aria-controls="password" aria-label="Tampilkan password" aria-pressed="false">
                        <span class="ikon ikon-mata" aria-hidden="true"></span>
                    </button>
                </div>
                <div id="passwordError" class="validation-error">
                    Password harus diisi
                </div>
                <div class="tautan-kanan">
                    <a href="https://api.whatsapp.com/send?phone=6281243425557" target="_blank" rel="noopener noreferrer">Lupa Password? Hubungi Admin</a>
                </div>
            </div>
            <?php if ($show_captcha): ?>
                <div class="grup">
                    <label for="captchaAnswer">Verifikasi CAPTCHA: <?= htmlspecialchars($captcha_question) ?> = ?</label>
                    <div class="kolom">
                        <span class="ikon ikon-cek" aria-hidden="true"></span>
                        <input type="text" name="captcha_answer" id="captchaAnswer" placeholder="Masukkan hasil perhitungan" inputmode="numeric" autocomplete="off" required>
                    </div>
                </div>
            <?php endif; ?>

            <div class="aksi">
                <button type="submit" class="tombol-utama btn-login ikon-panah">MASUK SEKARANG</button>
            </div>
        </form>

        <div class="pemisah" aria-hidden="true">Belum punya akun?</div>

        <a href="<?= $login_type === 'dasawisma' ? 'register_dasawisma.php' : 'register.php' ?>" class="tombol-kedua">
            <span class="ikon ikon-tambah-user" aria-hidden="true"></span>
            <span>Daftar Sekarang</span>
        </a>
    </section>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Toggle password visibility
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    
    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            // Ikon mata berganti lewat CSS berdasarkan aria-pressed.
            this.setAttribute('aria-pressed', type === 'text' ? 'true' : 'false');
            this.setAttribute('aria-label', type === 'text' ? 'Sembunyikan password' : 'Tampilkan password');
        });
    }
    
    // Form validation
    const loginForm = document.getElementById('loginForm');
    const nikInput = document.getElementById('nikInput');
    const nikError = document.getElementById('nikError');
    const nikCounter = document.getElementById('nikCounter');
    const passwordError = document.getElementById('passwordError');
    let loginSubmitting = false;
    
    // Real-time NIK validation
    if (nikInput) {
        nikInput.addEventListener('input', function() {
            const value = this.value;
            
            // Only allow numbers
            this.value = value.replace(/\D/g, '');
            
            // Limit to 16 digits
            if (this.value.length > 16) {
                this.value = this.value.slice(0, 16);
            }
            if (nikCounter) {
                nikCounter.textContent = this.value.length + '/16';
                nikCounter.classList.toggle('lencana--ok', this.value.length === 16);
            }
            
            // Validate and show/hide error
            if (this.value.length === 16) {
                nikError.style.display = 'none';
                this.classList.remove('error');
                this.removeAttribute('aria-invalid');
                this.style.borderColor = '#10b981';
                this.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.1)';
                
                // Remove green border after 1 second
                setTimeout(() => {
                    this.style.borderColor = '';
                    this.style.boxShadow = '';
                }, 1000);
            } else if (this.value.length > 0) {
                nikError.style.display = 'block';
                this.classList.add('error');
                this.setAttribute('aria-invalid', 'true');
                this.style.borderColor = '';
                this.style.boxShadow = '';
            } else {
                nikError.style.display = 'none';
                this.classList.remove('error');
                this.removeAttribute('aria-invalid');
                this.style.borderColor = '';
                this.style.boxShadow = '';
            }
        });
    }
    
    // Real-time password validation
    if (passwordInput) {
        passwordInput.addEventListener('input', function() {
            if (this.value.length > 0) {
                passwordError.style.display = 'none';
                this.classList.remove('error');
                this.removeAttribute('aria-invalid');
            } else {
                passwordError.style.display = 'block';
                this.classList.add('error');
                this.setAttribute('aria-invalid', 'true');
            }
        });
    }
    
    // Form submission validation
    loginForm.addEventListener('submit', function(event) {
        let isValid = true;
        
        // Validate NIK
        const nik = nikInput.value.trim();
        if (!/^\d{16}$/.test(nik)) {
            nikError.style.display = 'block';
            nikInput.classList.add('error');
            nikInput.setAttribute('aria-invalid', 'true');
            nikInput.style.animation = 'pulseError 0.6s ease';
            isValid = false;
        }
        
        // Validate Password
        const password = passwordInput.value;
        if (password.length === 0) {
            passwordError.style.display = 'block';
            passwordInput.classList.add('error');
            passwordInput.setAttribute('aria-invalid', 'true');
            passwordInput.style.animation = 'pulseError 0.6s ease';
            isValid = false;
        }
        
        if (!isValid) {
            event.preventDefault();
            
            // Focus on first error field
            if (!/^\d{16}$/.test(nik)) {
                nikInput.focus();
            } else if (password.length === 0) {
                passwordInput.focus();
            }
            
            // Remove animation after completion
            setTimeout(() => {
                const errorFields = document.querySelectorAll('input.error');
                errorFields.forEach(field => {
                    field.style.animation = '';
                });
            }, 600);
        } else {
            event.preventDefault();
            if (loginSubmitting) return;
            loginSubmitting = true;
            // Add loading state to button
            const submitBtn = this.querySelector('.btn-login');
            if (submitBtn) {
                submitBtn.innerHTML = 'Memproses...';
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.7';
            }
            // Ambil token dari sesi yang aktif saat ini; bila gagal, kirim dengan token halaman.
            if (typeof fetch !== 'function' || typeof URL !== 'function') {
                loginForm.submit();
                return;
            }
            const csrfUrl = new URL(window.location.href);
            csrfUrl.search = '';
            csrfUrl.hash = '';
            csrfUrl.searchParams.set('csrf_refresh', '1');
            csrfUrl.searchParams.set('_', Date.now().toString());
            const controller = typeof AbortController === 'function' ? new AbortController() : null;
            const timeoutId = controller ? setTimeout(() => controller.abort(), 8000) : null;
            fetch(csrfUrl.toString(), {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' },
                signal: controller ? controller.signal : undefined
            })
                .then(response => response.ok ? response.json() : null)
                .then(data => {
                    const csrfInput = loginForm.querySelector('input[name="csrf_token"]');
                    if (csrfInput && data && typeof data.csrf_token === 'string' && data.csrf_token !== '') {
                        csrfInput.value = data.csrf_token;
                    }
                })
                .catch(() => {})
                .then(() => {
                    if (timeoutId !== null) clearTimeout(timeoutId);
                    loginForm.submit();
                });
        }
    });
    
    // Auto-focus on NIK field
    if (nikInput) {
        setTimeout(() => {
            nikInput.focus();
        }, 300);
    }
    
    // Jika ada error, tambahkan animasi pulse pada field yang error
    setTimeout(() => {
        const errorFields = document.querySelectorAll('input.error');
        errorFields.forEach(field => {
            field.style.animation = 'pulseError 0.6s ease';
            setTimeout(() => {
                field.style.animation = '';
            }, 600);
        });
    }, 500);
    
    // Keyboard shortcuts
    document.addEventListener('keydown', function(event) {
        // Ctrl + Enter to submit form
        if (event.ctrlKey && event.key === 'Enter') {
            const submitBtn = loginForm.querySelector('.btn-login');
            if (submitBtn) {
                submitBtn.click();
            }
        }
        
        // Escape to clear form
        if (event.key === 'Escape') {
            nikInput.value = '';
            passwordInput.value = '';
            nikInput.focus();
        }
    });
});
</script>

<script src="assets/js/cookie_consent.js?v=20261108-1" defer></script>
</body>
</html>
