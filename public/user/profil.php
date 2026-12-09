<?php
require_once '../error_handler.php';
include '../../app/middleware/user_only.php';
include '../../app/config/koneksi.php';

$user_id = $_SESSION['id_user'];
$csrf_token_value = csrf_token();

// Ambil info user
$stmt = $koneksi->prepare("SELECT id, nama, nik, email, no_hp, role, alamat, id_kua, id_rs, id_puskes FROM tb_users WHERE id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Hapus akun mandiri hanya untuk pemohon umum. Akun instansi (KUA/RS/Puskesmas) dihapus melalui admin.
$canDeleteAccount = $user
    && ($user['role'] ?? '') === 'user'
    && empty($user['id_kua']) && empty($user['id_rs']) && empty($user['id_puskes']);

// Notifikasi WhatsApp: hanya pemohon umum (syarat sama dengan hapus akun) dan bila fitur aktif di .env.
$waProfil = null;
if ($canDeleteAccount) {
    require_once __DIR__ . '/../functions/whatsapp.php';
    if (wa_aktif()) $waProfil = wa_status_pemohon($koneksi, (int)$user_id);
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_contact') {
        $email = trim($_POST['email'] ?? '');
        $no_hp = trim($_POST['no_hp'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }

        // cek email unik (kecuali milik user ini)
        $q = $koneksi->prepare("SELECT id FROM tb_users WHERE email = ? AND id != ? LIMIT 1");
        $q->bind_param('si', $email, $user_id);
        $q->execute();
        $r = $q->get_result();
        if ($r && $r->num_rows > 0) {
            $errors[] = 'Email sudah digunakan oleh pengguna lain.';
        }

        if (empty($errors)) {
            $u = $koneksi->prepare("UPDATE tb_users SET email = ?, no_hp = ? WHERE id = ?");
            $u->bind_param('ssi', $email, $no_hp, $user_id);
            if ($u->execute()) {
                $_SESSION['success_message'] = 'Profil berhasil diperbarui.';
                header('Location: profil.php');
                exit;
            } else {
                $errors[] = 'Database error: ' . $koneksi->error;
            }
        }

    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (empty($current) || empty($new) || empty($confirm)) $errors[] = 'Semua field password wajib diisi.';
        if ($new !== $confirm) $errors[] = 'Password baru dan konfirmasi tidak cocok.';
        if (($passwordError = siprima_password_error($new)) !== null) $errors[] = $passwordError;
        if ($current !== '' && $new !== '' && hash_equals($current, $new)) {
            $errors[] = 'Password baru harus berbeda dari password saat ini.';
        }

        // ambil hash saat ini
        $q = $koneksi->prepare("SELECT password FROM tb_users WHERE id = ?");
        $q->bind_param('i', $user_id);
        $q->execute();
        $res = $q->get_result()->fetch_assoc();
        $hash = $res['password'] ?? '';

        if (!password_verify($current, $hash)) {
            $errors[] = 'Password saat ini salah.';
        }

        if (empty($errors)) {
            $newhash = password_hash($new, PASSWORD_DEFAULT);
            $u = $koneksi->prepare("UPDATE tb_users SET password = ? WHERE id = ?");
            $u->bind_param('si', $newhash, $user_id);
            if ($u->execute()) {
                $_SESSION['success_message'] = 'Password berhasil diubah.';
                header('Location: profil.php');
                exit;
            } else {
                error_log('Gagal mengubah password pengguna ID ' . $user_id . ': ' . $u->error);
                $errors[] = 'Password gagal diubah. Silakan coba lagi.';
            }
        }

    } elseif ($action === 'wa_notifikasi') {
        $aksiWa = (string)($_POST['aksi'] ?? '');
        if ($waProfil === null) {
            $errors[] = 'Notifikasi WhatsApp belum tersedia untuk akun ini.';
        } elseif (!in_array($aksiWa, ['aktifkan', 'matikan'], true)) {
            $errors[] = 'Aksi tidak valid.';
        } elseif ($aksiWa === 'aktifkan' && $waProfil['nomor'] === null) {
            $errors[] = 'No HP tidak valid untuk WhatsApp. Perbarui No HP terlebih dahulu.';
        } elseif (wa_atur_pemohon($koneksi, (int)$user_id, $aksiWa === 'aktifkan')) {
            $_SESSION['success_message'] = $aksiWa === 'aktifkan' ? 'Notifikasi WhatsApp diaktifkan.' : 'Notifikasi WhatsApp dimatikan.';
            header('Location: profil.php');
            exit;
        } else {
            $errors[] = 'Pengaturan WhatsApp gagal disimpan. Silakan coba lagi.';
        }

    } elseif ($action === 'delete_account') {
        $current = (string)($_POST['delete_password'] ?? '');
        $confirmText = trim((string)($_POST['delete_confirm'] ?? ''));

        if (!$canDeleteAccount) {
            $errors[] = 'Akun ini tidak dapat dihapus sendiri. Silakan hubungi admin Disdukcapil.';
        } elseif (strtoupper($confirmText) !== 'HAPUS') {
            $errors[] = 'Ketik kata HAPUS (bukan password) untuk mengonfirmasi penghapusan akun.';
        } else {
            $koneksi->begin_transaction();
            try {
                $q = $koneksi->prepare("SELECT password FROM tb_users WHERE id = ? AND is_active = 1 FOR UPDATE");
                $q->bind_param('i', $user_id);
                $q->execute();
                $hash = (string)($q->get_result()->fetch_assoc()['password'] ?? '');
                $q->close();

                // Permohonan yang belum selesai/ditolak masih membutuhkan kontak pemohon.
                $q = $koneksi->prepare("
                    SELECT COUNT(*) AS total FROM (
                        SELECT status FROM tb_akta_kelahiran WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_akta_kematian WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_kartukeluarga WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_pindah_alamat WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_pindah_online WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_laporan_peristiwa WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_cetak_ktp WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_kia WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_konsultasi_data WHERE id_user = ?
                        UNION ALL SELECT status FROM tb_sip_mantap WHERE id_user = ?
                    ) AS semua WHERE status NOT IN ('selesai', 'ditolak')
                ");
                $q->bind_param('iiiiiiiiii', $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id);
                $q->execute();
                $activeCount = (int)($q->get_result()->fetch_assoc()['total'] ?? 0);
                $q->close();

                if ($hash === '' || !password_verify($current, $hash)) {
                    $errors[] = 'Password saat ini salah.';
                } elseif ($activeCount > 0) {
                    $errors[] = 'Akun belum dapat dihapus karena masih ada ' . $activeCount . ' permohonan yang sedang diproses. Tunggu hingga selesai atau ditolak.';
                } else {
                    // Anonimkan data login; nama dan arsip permohonan tetap disimpan sesuai ketentuan kearsipan.
                    $randomHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
                    $u = $koneksi->prepare("UPDATE tb_users SET nik = NULL, email = NULL, no_hp = NULL, alamat = NULL, password = ?, is_active = 0, deleted_at = NOW() WHERE id = ?");
                    $u->bind_param('si', $randomHash, $user_id);
                    $u->execute();
                    $u->close();

                    $d = $koneksi->prepare("DELETE FROM tb_mobile_sessions WHERE user_id = ?");
                    $d->bind_param('i', $user_id);
                    $d->execute();
                    $d->close();
                }

                if (empty($errors)) {
                    $koneksi->commit();
                    siprima_auth_logout();
                    header('Location: ../login.php?akun_dihapus=1');
                    exit;
                }
                $koneksi->rollback();
            } catch (Throwable $e) {
                $koneksi->rollback();
                error_log('Gagal menghapus akun pengguna ID ' . $user_id . ': ' . $e->getMessage());
                $errors[] = 'Akun gagal dihapus. Silakan coba lagi.';
            }
        }
    }
}

// flash messages (from redirect)
$flash_success = null;
if (isset($_SESSION['success_message'])) {
    $flash_success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Profil Saya - Pelayanan Layanan Identitas Online (LINE)</title>
  <meta name="csrf-token" content="<?= htmlspecialchars($csrf_token_value, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="css/profil.css?v=20261204-1">
  <link rel="stylesheet" href="css/mobile_bottom_nav.css?v=20260903-1">
  <link rel="stylesheet" href="css/user_sidebar.css?v=20260824-1">
  <link rel="stylesheet" href="../assets/css/form-kit.css?v=20261204-1">
  <script src="../assets/js/security_password.js?v=20261204-1" defer></script>
</head>
<body class="tema-form tema-line">

  <div class="layout">
    <!-- Sidebar SAMA dengan ajukan_permohonan.php -->
    <?php include __DIR__ . '/user_sidebar.php'; ?>

    <main class="main">
      <header class="header user-general-header">
        <?php
        require_once __DIR__ . '/user_header_brand.php';
        render_user_header_brand('Profil Saya');
        ?>
        <div class="user-info">
          Hai, <?= htmlspecialchars($_SESSION['nama']) ?>
          <button class="logout" id="logoutBtn2">Logout</button>
        </div>
      </header>

      <section class="content">
        <!-- Flash Toast - SAMA dengan ajukan_permohonan.php -->
        <?php if (!empty($flash_success)): ?>
          <div class="toast toast-success">
            <?= htmlspecialchars($flash_success) ?>
          </div>
          <script>window._userUtils?.removeToasts(5000);</script>
        <?php endif; ?>

        <div class="form-card">
          <?php $namaProfil = trim((string)($user['nama'] ?? '')); ?>
          <div class="form-header profil-banner">
            <div class="profil-avatar" aria-hidden="true"><?= htmlspecialchars($namaProfil !== '' ? mb_strtoupper(mb_substr($namaProfil, 0, 1, 'UTF-8'), 'UTF-8') : 'U', ENT_QUOTES, 'UTF-8') ?></div>
            <div class="profil-banner__info">
              <p class="profil-banner__sapa">Data Profil</p>
              <h2 class="form-title"><?= htmlspecialchars($namaProfil !== '' ? $namaProfil : 'Pengguna', ENT_QUOTES, 'UTF-8') ?></h2>
              <p class="helper"><?= htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?><?= !empty($user['email']) ? ' · ' : '' ?>Perbarui email, nomor HP, atau ubah password Anda.</p>
            </div>
          </div>

          <?php if (!empty($errors)): ?>
            <div class="error-box">
              <?php foreach ($errors as $err): ?>
                <p><?= htmlspecialchars($err) ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token_value, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="update_contact">
            <div class="form-grid-2">
              <div>
                <label class="field-label">Nama</label>
                <input type="text" value="<?= htmlspecialchars($user['nama'] ?? '') ?>" readonly class="input">
              </div>

              <div>
                <label class="field-label">NIK</label>
                <input type="text" value="<?= htmlspecialchars($user['nik'] ?? '') ?>" readonly class="input">
              </div>
            </div>

            <div class="form-grid-2">
              <div>
                <label class="field-label">Email</label>
                <input type="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required class="input">
              </div>

              <div>
                <label class="field-label">No HP</label>
                <input type="text" name="no_hp" value="<?= htmlspecialchars($user['no_hp'] ?? '') ?>" required class="input">
              </div>
            </div>

            <button type="submit" class="btn-primary">Simpan Perubahan</button>
          </form>

          <?php if ($waProfil !== null): ?>
          <hr class="my-6">

          <div class="space-y-6">
            <div class="password-section-header">
              <h3 class="password-section-title">Notifikasi WhatsApp</h3>
              <p class="helper">Pesan WhatsApp dikirim saat permohonan Anda Selesai atau Ditolak (beserta alasannya), ke No HP di atas.</p>
            </div>
            <?php if ($waProfil['nomor'] === null): ?>
              <p class="helper">No HP di atas tidak valid untuk WhatsApp. Perbarui No HP lalu klik Simpan Perubahan, kemudian aktifkan di sini.</p>
            <?php else: ?>
              <p style="margin:0 0 12px">Status: <strong><?= $waProfil['aktif'] ? 'Aktif' : 'Nonaktif' ?></strong> · <?= htmlspecialchars(wa_samarkan_nomor($waProfil['nomor']), ENT_QUOTES, 'UTF-8') ?></p>
              <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token_value, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="wa_notifikasi">
                <input type="hidden" name="aksi" value="<?= $waProfil['aktif'] ? 'matikan' : 'aktifkan' ?>">
                <button type="submit" class="<?= $waProfil['aktif'] ? 'btn-secondary' : 'btn-primary' ?>"><?= $waProfil['aktif'] ? 'Matikan Notifikasi WhatsApp' : 'Aktifkan Notifikasi WhatsApp' ?></button>
              </form>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <hr class="my-6">

          <form method="POST" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token_value, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="change_password">
            <div class="password-section-header">
              <h3 class="password-section-title">Ganti Password</h3>
              <p class="helper"><?= htmlspecialchars(SIPRIMA_PASSWORD_HELP, ENT_QUOTES, 'UTF-8') ?> Password baru harus berbeda dari password saat ini.</p>
            </div>

            <div>
              <label class="field-label" for="current_password">Password Saat Ini</label>
              <div class="password-input"><input type="password" name="current_password" id="current_password" autocomplete="current-password" class="input" required><button type="button" class="password-toggle" data-password-target="current_password" aria-label="Tampilkan password saat ini" aria-pressed="false" hidden>Lihat</button></div>
            </div>
            
            <div class="form-grid-2">
              <div>
                <label class="field-label" for="new_password">Password Baru</label>
                <div class="password-input"><input type="password" name="new_password" id="new_password" autocomplete="new-password" minlength="8" class="input" required><button type="button" class="password-toggle" data-password-target="new_password" aria-label="Tampilkan password baru" aria-pressed="false" hidden>Lihat</button></div>
              </div>
              <div>
                <label class="field-label" for="confirm_password">Konfirmasi Password Baru</label>
                <div class="password-input"><input type="password" name="confirm_password" id="confirm_password" autocomplete="new-password" minlength="8" class="input" required><button type="button" class="password-toggle" data-password-target="confirm_password" aria-label="Tampilkan konfirmasi password baru" aria-pressed="false" hidden>Lihat</button></div>
              </div>
            </div>

            <button type="submit" class="btn-primary">Ganti Password</button>
          </form>

          <hr class="my-6">

          <div class="danger-zone">
            <h3 class="password-section-title">Hapus Akun</h3>
            <?php if ($canDeleteAccount): ?>
              <p class="helper">NIK, email, nomor HP, alamat, dan password akan dihapus sehingga akun tidak dapat digunakan lagi. Nama dan data permohonan yang sudah diajukan tetap disimpan sebagai arsip pelayanan Disdukcapil. Akun hanya dapat dihapus jika tidak ada permohonan yang sedang diproses. Lihat <a href="../kebijakan_privasi.php" target="_blank" rel="noopener">Kebijakan Privasi</a>.</p>
              <form method="POST" class="space-y-6" id="deleteAccountForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token_value, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="delete_account">
                <div class="form-grid-2">
                  <div>
                    <label class="field-label" for="delete_password">Password Saat Ini</label>
                    <div class="password-input"><input type="password" name="delete_password" id="delete_password" autocomplete="current-password" class="input" required><button type="button" class="password-toggle" data-password-target="delete_password" aria-label="Tampilkan password untuk hapus akun" aria-pressed="false" hidden>Lihat</button></div>
                  </div>
                  <div>
                    <label class="field-label" for="delete_confirm">Ketik kata HAPUS (bukan password)</label>
                    <input type="text" name="delete_confirm" id="delete_confirm" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="HAPUS" class="input" required>
                  </div>
                </div>
                <button type="submit" class="btn-danger">Hapus Akun Saya</button>
              </form>
            <?php else: ?>
              <p class="helper">Akun ini tidak dapat dihapus sendiri. Untuk penghapusan akun, silakan hubungi admin Disdukcapil di dkpskabgor@gmail.com.</p>
            <?php endif; ?>
          </div>
        </div>
      </section>
    </main>
  </div>

  <?php include __DIR__ . '/mobile_bottom_nav.php'; ?>

  <!-- Modal Logout - SAMA dengan ajukan_permohonan.php -->
  <div class="modal-overlay" id="logoutModal">
    <div class="modal-box">
      <h3>Konfirmasi Logout</h3>
      <p>Apakah Anda yakin ingin logout?</p>
      <div class="modal-actions">
        <button id="confirmLogout" class="btn-yes">Ya, Logout</button>
        <button id="cancelLogout" class="btn-no">Batal</button>
      </div>
    </div>
  </div>

  <script>
  document.addEventListener('DOMContentLoaded', function() {
    // Logout Modal - SAMA dengan ajukan_permohonan.php
    const logoutBtn = document.getElementById('logoutBtn');
    const logoutBtn2 = document.getElementById('logoutBtn2');
    const logoutModal = document.getElementById('logoutModal');
    const confirmLogout = document.getElementById('confirmLogout');
    const cancelLogout = document.getElementById('cancelLogout');
    
    function showLogoutModal() {
      logoutModal.classList.add('show');
      document.body.style.overflow = 'hidden';
    }
    
    function hideLogoutModal() {
      logoutModal.classList.remove('show');
      document.body.style.overflow = '';
    }
    
    if (logoutBtn) {
      logoutBtn.addEventListener('click', showLogoutModal);
    }
    
    if (logoutBtn2) {
      logoutBtn2.addEventListener('click', showLogoutModal);
    }
    
    if (confirmLogout) {
      confirmLogout.addEventListener('click', function() {
        window.location.href = '../logout.php';
      });
    }
    
    if (cancelLogout) {
      cancelLogout.addEventListener('click', hideLogoutModal);
    }
    
    // Close modal when clicking outside
    if (logoutModal) {
      logoutModal.addEventListener('click', function(event) {
        if (event.target === logoutModal) {
          hideLogoutModal();
        }
      });
    }
    
    // Close modal with ESC key
    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape' && logoutModal.classList.contains('show')) {
        hideLogoutModal();
      }
    });
    
    const deleteConfirm = document.getElementById('delete_confirm');
    deleteConfirm?.addEventListener('input', function() {
      // Huruf besar/kecil dan spasi di ujung diabaikan, sama seperti validasi server.
      const ok = this.value.trim().toUpperCase() === 'HAPUS';
      this.setCustomValidity(ok || this.value === '' ? '' : 'Ketik kata HAPUS di kolom ini, bukan password.');
    });

    document.getElementById('deleteAccountForm')?.addEventListener('submit', function(event) {
      if (!confirm('Hapus akun secara permanen? Tindakan ini tidak dapat dibatalkan.')) {
        event.preventDefault();
      }
    });

    // Defensive fallback: ensure csrf_token is always posted with profile forms.
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    document.querySelectorAll('form.space-y-6').forEach(function(form) {
      form.addEventListener('submit', function() {
        let csrfInput = form.querySelector('input[name="csrf_token"]');
        if (!csrfInput) {
          csrfInput = document.createElement('input');
          csrfInput.type = 'hidden';
          csrfInput.name = 'csrf_token';
          form.appendChild(csrfInput);
        }
        if (!csrfInput.value && csrfToken) {
          csrfInput.value = csrfToken;
        }
      });
    });
  });
  </script>
<?php include __DIR__ . '/ai_chat_widget.php'; ?>
</body>
</html>
