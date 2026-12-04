<?php
require_once __DIR__ . '/error_handler.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../app/security/login_security.php';
require_once __DIR__ . '/../app/config/service_hours.php';
$error_message = '';
$error_type = '';
$error_title = '';
$username_value = '';
$suggestion = '';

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

$throttle_status = login_throttle_status($username_value);
$show_captcha = $throttle_status['requires_captcha'];
$captcha_question = $show_captcha ? login_captcha_prepare() : '';
$service_hours = service_hours_status();
$service_event_notice = service_hours_event_notice();
$show_service_notice = !$service_hours['is_open'];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1b5e20">
    <title>Login - ST PRIMA</title>
    <link rel="icon" type="image/png" href="assets/prima1.png">
    <link rel="stylesheet" href="assets/css/daftar_akun.css?v=20261203-3">
    <style>
        /* Portal Petugas Desa (ADD): tata letak sama, warna hijau sesuai logo ADD. */
        :root {
            --primary: #1b5e20; --secondary: #2f7d32; --secondary-gelap: #256428;
            --accent: #2f7d32; --accent-rgb: 47, 125, 50; --latar: linear-gradient(135deg, #2f7d32 0%, #1b5e20 100%);
            --blob-1: #4caf50; --blob-2: #1b5e20;
        }
    </style>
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
            <img src="assets/petugas/add.png" alt="Logo ADD" width="96" height="96">
            <span class="logo-titik" aria-hidden="true"></span>
        </div>
        <h1>ST PRIMA</h1>
        <p>Portal Petugas Register Adminduk (ADD)</p>
    </div>

    <section class="kartu-kaca kartu-kaca--sempit" aria-labelledby="judulLogin">
        <div class="kartu-kepala">
            <h2 id="judulLogin"><span aria-hidden="true">👋</span> Selamat Datang!</h2>
            <p>Silakan masuk untuk melanjutkan.</p>
        </div>

        <!-- NOTIFIKASI ERROR YANG DIPERBAIKI -->
        <?php if (!empty($error_message) && !$throttle_status['is_locked']): ?>
            <div class="error-notification <?= in_array($error_type, ['nik_not_found', 'password_wrong', 'credentials_invalid'], true) ? 'error-credentials-invalid' : ($error_type === 'password_wrong' ? 'error-password-wrong' : '') ?>" role="alert" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title"><?= htmlspecialchars($error_title) ?></div>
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
                    <div class="error-title">Terlalu Banyak Percobaan</div>
                    <p class="error-message">Login dikunci sementara. Coba lagi dalam <?= (int)ceil($throttle_status['remaining_lock_seconds'] / 60) ?> menit.</p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($service_event_notice !== null): ?>
            <div class="error-notification service-event-notification" role="status">
                <div class="error-notification-content">
                    <div class="error-title"><?= htmlspecialchars($service_event_notice['title'], ENT_QUOTES, 'UTF-8') ?></div>
                    <p class="error-message"><?= htmlspecialchars($service_event_notice['message'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($show_service_notice): ?>
            <div class="error-notification" role="alert" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title">Pengajuan sementara tidak tersedia</div>
                    <p class="error-message"><?= htmlspecialchars(service_hours_closed_message()) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <form action="proses_login.php?type=petugas_desa" method="POST" id="loginForm" class="form-daftar">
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

        <a href="register_petugas_desa.php" class="tombol-kedua">
            <span class="ikon ikon-tambah-user" aria-hidden="true"></span>
            <span>Daftar Petugas Desa</span>
        </a>
    </section>

    <p class="pil-bantuan">
        Cek registrasi Petugas ADD?
        <a href="https://api.whatsapp.com/send?phone=6281243425557" target="_blank" rel="noopener noreferrer">
            <span class="ikon ikon-pesan" aria-hidden="true"></span>
            Hubungi Admin
        </a>
    </p>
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
            } else if (this.value.length > 0) {
                nikError.style.display = 'block';
                this.classList.add('error');
                this.setAttribute('aria-invalid', 'true');
            } else {
                nikError.style.display = 'none';
                this.classList.remove('error');
                this.removeAttribute('aria-invalid');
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
            isValid = false;
        }
        
        // Validate Password
        const password = passwordInput.value;
        if (password.length === 0) {
            passwordError.style.display = 'block';
            passwordInput.classList.add('error');
            passwordInput.setAttribute('aria-invalid', 'true');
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
        }
    });
    
    // Auto-focus on NIK field
    if (nikInput) {
        nikInput.focus();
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
});
</script>

</body>
</html>
