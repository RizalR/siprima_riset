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
    <title>Login - ST PRIMA</title>
    <style>
        :root {
            --c: <?= $login_theme[0] ?>; --c2: <?= $login_theme[1] ?>; --c-hover: <?= $login_theme[2] ?>;
            --c-soft: <?= $login_theme[3] ?>; --c-softer: <?= $login_theme[4] ?>; --c-rgb: <?= $login_theme[5] ?>;
            --bg: <?= $login_theme[6] ?>;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: var(--bg);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            color: #333;
        }

        /* Top Navigation */
        .top-nav {
            background: white;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .nav-brand {
            display: flex;
            flex-direction: column;
        }

        .brand-icon {
            font-size: 22px;
            font-weight: 700;
            color: var(--c);
            background: linear-gradient(135deg, var(--c), var(--c2));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .brand-subtitle {
            font-size: 12px;
            color: #6b7280;
            margin-top: 2px;
        }

        .btn-home {
            display: flex;
            align-items: center;
            gap: 8px;
            background: var(--c);
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            font-size: 14px;
        }

        .btn-home:hover {
            background: var(--c-hover);
            transform: translateY(-1px);
        }

        /* Login Container */
        .login-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-box {
            background: white;
            border-radius: 16px;
            padding: 40px;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            animation: slideUp 0.5s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-logo {
            text-align: center;
            margin-bottom: 10px;
        }

        .login-logo-img {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 15px;
            border: 3px solid var(--c);
            padding: 5px;
        }

        h2 {
            text-align: center;
            color: #1f2937;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
            background: linear-gradient(135deg, var(--c), var(--c2));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .subtitle {
            text-align: center;
            color: #6b7280;
            margin-bottom: 30px;
            font-size: 15px;
        }

        .system-type {
            text-align: center;
            color: var(--c);
            font-weight: 600;
            margin-bottom: 25px;
            font-size: 14px;
            padding: 8px 16px;
            background: var(--c-soft);
            border-radius: 8px;
            display: inline-block;
            margin: 0 auto 25px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
        }

        .system-type .icon {
            font-size: 18px;
        }

        /* Error Notification */
        .error-notification {
            background: #fee2e2;
            border: 1px solid #fecaca;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
            animation: shake 0.5s ease-in-out;
        }

        .error-notification.error-nik-not-found {
            background: #fff7ed;
            border-color: #fed7aa;
        }

        .error-notification.error-credentials-invalid, .error-notification.error-password-wrong {
            background: #fef2f2;
            border-color: #fecaca;
        }

        .error-notification.service-event-notification {
            background: #fffbeb;
            border-color: #fde68a;
            animation: none;
        }

        .service-event-notification .error-title {
            color: #b45309;
        }

        .error-notification-content {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .error-title {
            color: #dc2626;
            font-weight: 700;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .error-nik-not-found .error-title {
            color: #ea580c;
        }

        .error-credentials-invalid .error-title, .error-password-wrong .error-title {
            color: #dc2626;
        }

        .error-message {
            color: #4b5563;
            font-size: 14px;
            line-height: 1.5;
        }

        .suggestion-box {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
            border-left: 4px solid var(--c);
        }

        .suggestion-box strong {
            color: #1f2937;
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .suggestion-box ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .suggestion-box li {
            padding: 4px 0;
            color: #4b5563;
            font-size: 13px;
            position: relative;
            padding-left: 15px;
        }

        .suggestion-box li:before {
            content: "•";
            position: absolute;
            left: 0;
            color: var(--c);
        }

        .suggestion-box a {
            color: var(--c);
            text-decoration: none;
            font-weight: 500;
        }

        .suggestion-box a:hover {
            text-decoration: underline;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }

        /* Form Styles */
        form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        label {
            color: #374151;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 6px;
            display: block;
        }

        input {
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.3s ease;
            width: 100%;
        }

        input:focus {
            outline: none;
            border-color: var(--c);
            box-shadow: 0 0 0 3px rgba(var(--c-rgb), 0.1);
        }

        input.error {
            border-color: #dc2626;
            background-color: #fef2f2;
            animation: pulseError 0.6s ease;
        }

        @keyframes pulseError {
            0% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.3); }
            70% { box-shadow: 0 0 0 6px rgba(220, 38, 38, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); }
        }

        .password-wrapper {
            position: relative;
        }

        .toggle {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            user-select: none;
            color: #6b7280;
            font-size: 18px;
            transition: color 0.3s ease;
        }

        .toggle:hover {
            color: var(--c);
        }

        .validation-error {
            color: #dc2626;
            font-size: 13px;
            margin-top: 5px;
            display: none;
        }

        /* Button Styles */
        .btn-login {
            background: linear-gradient(135deg, var(--c), var(--c2));
            color: white;
            padding: 16px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(var(--c-rgb), 0.2);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        /* Footer */
        .footer-text {
            text-align: center;
            color: #6b7280;
            margin-top: 25px;
            font-size: 14px;
        }

        .footer-text a {
            color: var(--c);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }

        .footer-text a:hover {
            color: var(--c2);
            text-decoration: underline;
        }

        /* Login Options */
        .login-options {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-login-option {
            background: white;
            border: 2px solid #e5e7eb;
            color: #6b7280;
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-login-option:hover {
            border-color: var(--c);
            color: var(--c);
            background: var(--c-softer);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .login-box {
                padding: 30px 25px;
                margin: 20px;
            }
            
            .top-nav {
                padding: 15px 20px;
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            h2 {
                font-size: 24px;
            }
            
            .login-options {
                flex-direction: column;
            }
            
            .btn-login-option {
                width: 100%;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .login-box {
                padding: 25px 20px;
            }
            
            input {
                padding: 12px 14px;
            }
            
            .btn-login {
                padding: 14px;
            }
            
            .error-notification {
                padding: 15px;
            }
        }
    </style>
</head>
<body>

<nav class="top-nav">
    <div class="nav-brand">
        <span class="brand-icon">ST PRIMA</span>
        <span class="brand-subtitle"><?= htmlspecialchars($system_name) ?></span>
    </div>
    <a href="index.php" class="btn-home">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            <polyline points="9 22 9 12 15 12 15 22"></polyline>
        </svg>
        Halaman Utama
    </a>
</nav>

<div class="login-container">
    <div class="login-box">
        <div class="login-logo">
            <img src="<?= htmlspecialchars($login_logo[0], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($login_logo[1], ENT_QUOTES, 'UTF-8') ?>" class="login-logo-img" onerror="this.style.display='none'">
        </div>

        <h2>Login</h2>
        <p class="subtitle">Silakan masuk untuk melanjutkan</p>
        
        <!-- System Type Indicator -->
        <?php if ($login_type !== 'general'): ?>
            <div class="system-type">
                <span class="icon">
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
                        <span><?= $error_type === 'service_event' ? '📢' : '⚠️' ?></span>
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
                    <div class="error-title"><span>⏳</span>Terlalu Banyak Percobaan</div>
                    <p class="error-message">Login dikunci sementara. Coba lagi dalam <?= (int)ceil($throttle_status['remaining_lock_seconds'] / 60) ?> menit.</p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($show_service_event_notice): ?>
            <div class="error-notification service-event-notification" role="status" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title"><span>📢</span><?= htmlspecialchars($service_event_notice['title']) ?></div>
                    <p class="error-message"><?= htmlspecialchars($service_event_notice['message']) ?></p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($show_service_notice): ?>
            <div class="error-notification" role="alert" aria-live="polite">
                <div class="error-notification-content">
                    <div class="error-title"><span>🕒</span>Pengajuan sementara tidak tersedia</div>
                    <p class="error-message"><?= htmlspecialchars(service_hours_closed_message()) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <form action="proses_login.php<?= in_array($login_type, ['petugas_desa', 'kua', 'puskesmas', 'rs', 'dasawisma'], true) ? '?type=' . htmlspecialchars($login_type, ENT_QUOTES, 'UTF-8') : '' ?>" method="POST" id="loginForm">
            <?php echo csrf_input(); ?>
            <div>
                <label for="nikInput">NIK</label>
                <input type="text" 
                       name="username" 
                       id="nikInput"
                       placeholder="Masukkan NIK (16 digit)" 
                       maxlength="16" 
                       value="<?= htmlspecialchars($username_value) ?>"
                       required 
                       autofocus
                       <?= in_array($error_type, ['nik_not_found', 'credentials_invalid'], true) ? 'class="error" aria-invalid="true"' : '' ?>>
                <div id="nikError" class="validation-error">
                    NIK harus 16 digit angka
                </div>
            </div>

            <div>
                <label for="password">Password</label>
                <div class="password-wrapper">
                    <input type="password" 
                           id="password" 
                           name="password" 
                           placeholder="Masukkan password" 
                           required
                           <?= in_array($error_type, ['password_wrong', 'credentials_invalid'], true) ? 'class="error" aria-invalid="true"' : '' ?>>
                    <span id="togglePassword" class="toggle">👁️</span>
                </div>
                <div id="passwordError" class="validation-error">
                    Password harus diisi
                </div>
            </div>
            <?php if ($show_captcha): ?>
                <div>
                    <label for="captchaAnswer">Verifikasi CAPTCHA: <?= htmlspecialchars($captcha_question) ?> = ?</label>
                    <input type="text" name="captcha_answer" id="captchaAnswer" placeholder="Masukkan hasil perhitungan" inputmode="numeric" autocomplete="off" required>
                </div>
            <?php endif; ?>

            <button type="submit" class="btn-login">Login</button>
        </form>

        <!-- Login Options (optional) 
        <div class="login-options">
            <a href="login.php" class="btn-login-option">Login Umum</a>
            <a href="login_kua.php" class="btn-login-option">Login KUA</a>
            <a href="login_ahlak.php" class="btn-login-option">Login AHLAK</a>
        </div>
        -->
        <p class="footer-text">Belum punya akun? <a href="<?= $login_type === 'dasawisma' ? 'register_dasawisma.php' : 'register.php' ?>">Register</a></p>
        <p class="footer-text" style="margin-top: 5px; font-size: 13px;">
            <a href="https://api.whatsapp.com/send?phone=6281243425557" target="_blank" rel="noopener noreferrer">Lupa Password? Hubungi Admin</a>
        </p>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Toggle password visibility
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    
    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.textContent = type === 'password' ? '👁️' : '🙈';
            
            // Add animation
            this.style.transform = 'translateY(-50%) scale(1.2)';
            setTimeout(() => {
                this.style.transform = 'translateY(-50%) scale(1)';
            }, 200);
        });
    }
    
    // Form validation
    const loginForm = document.getElementById('loginForm');
    const nikInput = document.getElementById('nikInput');
    const nikError = document.getElementById('nikError');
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
            
            // Validate and show/hide error
            if (this.value.length === 16) {
                nikError.style.display = 'none';
                this.classList.remove('error');
                this.removeAttribute('aria-invalid');
                this.style.borderColor = '#10b981';
                this.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.1)';
                
                // Remove green border after 1 second
                setTimeout(() => {
                    this.style.borderColor = '#e5e7eb';
                    this.style.boxShadow = 'none';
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
            // Add loading state to button
            const submitBtn = this.querySelector('.btn-login');
            if (submitBtn) {
                submitBtn.innerHTML = 'Memproses...';
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.7';
            }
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
