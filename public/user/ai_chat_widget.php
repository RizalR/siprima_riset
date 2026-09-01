<?php
$sipAiCsrfToken = function_exists('csrf_token') ? csrf_token() : '';
$sipAiRole = (string)($_SESSION['role'] ?? '');
$sipAiIsPetugasDesa = $sipAiRole === 'petugas_desa';
$sipAiTitle = 'AsPrima';
$sipAiSubtitle = 'Asisten SIPRIMA chat AI yang membantu penggunaan website';
$sipAiToggleText = 'AsPrima';
$sipAiToggleLabel = 'Buka bantuan AsPrima';
$sipAiWelcome = 'Halo, saya AsPrima. Saya bisa bantu menjelaskan penggunaan website SI PRIMA.';
?>
<!-- AI_CHAT_WIDGET_LOADED -->
<link rel="stylesheet" href="css/ai_chat_widget.css">
<style>
/* Fallback agar tombol tetap terlihat jika CSS eksternal belum termuat/cache lama. */
.sip-ai-widget{position:fixed;right:18px;bottom:18px;z-index:30000;font-family:Inter,Arial,sans-serif}.sip-ai-toggle{min-width:112px;height:58px;border:0;border-radius:999px;background:#0f766e;color:#fff;box-shadow:0 14px 30px rgba(15,23,42,.24);cursor:pointer;display:grid;place-items:center;padding:0 20px}.sip-ai-toggle-mark{font-size:14px;font-weight:800;letter-spacing:0;white-space:nowrap}
</style>

<div class="sip-ai-widget" data-endpoint="ai_chat_faq.php" data-csrf-token="<?= htmlspecialchars($sipAiCsrfToken, ENT_QUOTES, 'UTF-8') ?>" data-user-role="<?= htmlspecialchars($sipAiRole, ENT_QUOTES, 'UTF-8') ?>">
    <button type="button" class="sip-ai-toggle" aria-label="<?= htmlspecialchars($sipAiToggleLabel, ENT_QUOTES, 'UTF-8') ?>" aria-expanded="false">
        <span class="sip-ai-toggle-mark"><?= htmlspecialchars($sipAiToggleText, ENT_QUOTES, 'UTF-8') ?></span>
    </button>

    <section class="sip-ai-panel" aria-label="<?= htmlspecialchars($sipAiTitle, ENT_QUOTES, 'UTF-8') ?>" hidden>
        <header class="sip-ai-header">
            <div>
                <strong><?= htmlspecialchars($sipAiTitle, ENT_QUOTES, 'UTF-8') ?></strong>
                <span><?= htmlspecialchars($sipAiSubtitle, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <button type="button" class="sip-ai-close" aria-label="Tutup bantuan">&times;</button>
        </header>

        <div class="sip-ai-messages" role="log" aria-live="polite">
            <div class="sip-ai-message sip-ai-message-bot">
                <?= htmlspecialchars($sipAiWelcome, ENT_QUOTES, 'UTF-8') ?>
            </div>
        </div>

        <div class="sip-ai-suggestions" aria-label="Pertanyaan cepat">
            <button type="button" data-question="Bagaimana cara cek status permohonan?">Cek status</button>
            <button type="button" data-question="Apa arti status permohonan selesai?">Status selesai</button>
            <button type="button" data-question="Apa yang harus dilakukan jika permohonan ditolak?">Ditolak</button>
            <?php if ($sipAiIsPetugasDesa): ?>
            <button type="button" data-question="Bagaimana cara membuat laporan peristiwa?">Laporan</button>
            <?php endif; ?>
            <button type="button" data-question="Dokumen apa saja yang wajib diupload?">Dokumen</button>
            <button type="button" data-question="Jika ada kendala dan ingin konsultasi, harus menghubungi siapa?">Konsultasi</button>
        </div>

        <form class="sip-ai-form">
            <input type="text" name="message" maxlength="500" autocomplete="off" placeholder="Tulis pertanyaan..." aria-label="Tulis pertanyaan">
            <button type="submit">Kirim</button>
        </form>
    </section>
</div>

<script src="js/ai_chat_widget.js?v=20260722-faq4" defer></script>
