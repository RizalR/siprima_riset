<?php
if (!function_exists('csrf_token')) {
    require_once __DIR__ . '/../error_handler.php';
}
$notificationCsrfToken = csrf_token();
?>
<style>
.notification-widget{position:relative;display:inline-flex;align-items:center}.notification-button{position:relative;width:38px;height:38px;border:0;border-radius:50%;background:#f1f5f9;color:#334155;cursor:pointer;display:inline-flex;align-items:center;justify-content:center}.notification-button:hover,.notification-button:focus{background:#e2e8f0;outline:2px solid transparent}.notification-badge{position:absolute;top:-4px;right:-5px;min-width:18px;height:18px;padding:0 5px;border-radius:10px;background:#dc2626;color:#fff;font-size:11px;font-weight:700;line-height:18px;text-align:center}.notification-badge[hidden]{display:none}.notification-dropdown{position:absolute;right:0;top:46px;width:min(360px,calc(100vw - 24px));max-height:430px;overflow:hidden;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 16px 40px rgba(15,23,42,.18);z-index:1200;display:none;color:#1e293b;text-align:left}.notification-dropdown.show{display:block}.notification-title{padding:14px 16px;border-bottom:1px solid #e2e8f0;font-weight:700}.notification-list{max-height:370px;overflow-y:auto}.notification-item{padding:12px 16px;border-bottom:1px solid #f1f5f9;background:#fff}.notification-item.unread{background:#eff6ff}.notification-item-title{font-size:14px;font-weight:700;margin-bottom:4px}.notification-item-message{font-size:13px;line-height:1.4;color:#475569;white-space:normal}.notification-item-time{font-size:11px;color:#94a3b8;margin-top:6px}.notification-item.success{border-left:4px solid #16a34a}.notification-item.danger{border-left:4px solid #dc2626}.notification-item.warning{border-left:4px solid #d97706}.notification-item.info{border-left:4px solid #2563eb}.notification-empty{padding:28px 16px;text-align:center;color:#64748b;font-size:13px}@media(max-width:640px){.notification-dropdown{position:fixed;top:64px;right:12px;left:12px;width:auto}}
.notification-item{display:block;color:inherit;text-decoration:none;cursor:default}.notification-item[href]{cursor:pointer}.notification-item[href]:hover{background:#f8fafc}
</style>
<div class="notification-widget" data-notification-widget data-endpoint="get_notifikasi.php" data-csrf="<?= htmlspecialchars($notificationCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <button type="button" class="notification-button" data-notification-button aria-label="Notifikasi" aria-expanded="false">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
        <span class="notification-badge" data-notification-badge hidden></span>
    </button>
    <div class="notification-dropdown" data-notification-dropdown>
        <div class="notification-title">Notifikasi</div>
        <div class="notification-list" data-notification-list><div class="notification-empty">Memuat notifikasi...</div></div>
    </div>
</div>
<script>
(() => {
  const widget = document.currentScript.previousElementSibling;
  if (!widget || !widget.matches('[data-notification-widget]')) return;
  const button = widget.querySelector('[data-notification-button]');
  const dropdown = widget.querySelector('[data-notification-dropdown]');
  const badge = widget.querySelector('[data-notification-badge]');
  const list = widget.querySelector('[data-notification-list]');
  const endpoint = widget.dataset.endpoint;
  const csrf = widget.dataset.csrf;
  const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[char]));

  const render = data => {
    const count = Number(data.unread_count || 0);
    badge.hidden = count < 1;
    badge.textContent = count > 99 ? '99+' : String(count);
    const items = Array.isArray(data.items) ? data.items : [];
    list.innerHTML = items.length ? items.map(item => {
      const tag = item.target_url ? 'a' : 'div';
      const href = item.target_url ? ` href="${escapeHtml(item.target_url)}"` : '';
      return `
      <${tag}${href} class="notification-item ${escapeHtml(item.tipe || 'info')} ${item.dibaca ? '' : 'unread'}">
        <div class="notification-item-title">${escapeHtml(item.judul)}</div>
        <div class="notification-item-message">${escapeHtml(item.pesan)}</div>
        <div class="notification-item-time">${escapeHtml(item.waktu_relatif || item.created_at)}</div>
      </${tag}>`;
    }).join('') : '<div class="notification-empty">Belum ada notifikasi.</div>';
  };

  const load = () => fetch(endpoint, {headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store'})
    .then(response => response.ok ? response.json() : Promise.reject())
    .then(data => { if (data.success) render(data); })
    .catch(() => { if (dropdown.classList.contains('show')) list.innerHTML = '<div class="notification-empty">Notifikasi gagal dimuat.</div>'; });

  window.addEventListener('siprima:notification-refresh', load);

  const markAllRead = () => {
    const body = new URLSearchParams({action:'mark_all_read',csrf_token:csrf});
    return fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},credentials:'same-origin',body})
      .then(() => { badge.hidden = true; widget.querySelectorAll('.notification-item.unread').forEach(item => item.classList.remove('unread')); })
      .catch(() => {});
  };

  button.addEventListener('click', event => {
    event.stopPropagation();
    const open = dropdown.classList.toggle('show');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) load().then(markAllRead);
  });
  dropdown.addEventListener('click', event => event.stopPropagation());
  document.addEventListener('click', () => { dropdown.classList.remove('show'); button.setAttribute('aria-expanded','false'); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') { dropdown.classList.remove('show'); button.setAttribute('aria-expanded','false'); } });
  load();
  window.setInterval(() => { if (!document.hidden) load(); }, 30000);
})();
</script>
