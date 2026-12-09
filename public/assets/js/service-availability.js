(() => {
  const seed = document.getElementById('service-availability-state');
  if (!seed) return;
  let state = JSON.parse(seed.textContent);
  const banner = document.createElement('section');
  const noticeView = window.SiprimaServiceNotice.create(banner);
  const main = document.querySelector('main, .main, .main-content') || document.body;
  main.prepend(banner);
  const formPage = /^(?:(?:petugas_desa_)?(?:kk|akta_kelahiran|akta_kematian|pindah_alamat|pindah_online|konsultasi_data_ajukan)|lapor_peristiwa|edit_(?:kk|lapor_peristiwa|permohonan_akta_kelahiran|permohonan_akta_kematian|pindah_alamat|pindah_online)|petugas_desa_edit_(?:kk|akta_kelahiran|akta_kematian|pindah_alamat|pindah_online))\.php$/;
  // KIA dan Cetak KTP-el buka 24 jam: hanya ditutup oleh event penutupan atau pengaturan gagal dimuat.
  const allDayPage = /^(?:(?:petugas_desa_)?(?:edit_)?(?:kia|cetak_ktp)|(?:petugas_desa_)?sip_mantap_ajukan)\.php$/;
  const pageName = path => path.split('/').pop();
  function blocked(page, s) {
    if (s.is_open) return false;
    if (formPage.test(page)) return true;
    return allDayPage.test(page) && s.closed_reason !== 'outside_hours' && s.closed_reason !== 'holiday';
  }
  function apply(next) {
    state = next;
    noticeView.update(next);
    const here = pageName(location.pathname);
    if (formPage.test(here) || allDayPage.test(here)) {
      const closed = blocked(here, next);
      document.querySelectorAll('form button[type="submit"], form input[type="submit"]').forEach(button => {
        if (closed && !button.disabled) { button.dataset.serviceDisabled = '1'; button.disabled = true; }
        else if (!closed && button.dataset.serviceDisabled) { button.disabled = false; delete button.dataset.serviceDisabled; }
      });
    }
    document.querySelectorAll('a[href]').forEach(link => {
      const url = new URL(link.href, location.href);
      const page = pageName(url.pathname);
      if (url.origin !== location.origin || !(formPage.test(page) || allDayPage.test(page))) return;
      if (blocked(page, next)) { link.setAttribute('aria-disabled', 'true'); link.dataset.serviceBlocked = '1'; }
      else if (link.dataset.serviceBlocked) { link.removeAttribute('aria-disabled'); delete link.dataset.serviceBlocked; }
    });
  }
  document.addEventListener('click', event => {
    if (!state.is_open && event.target.closest('a[data-service-blocked]')) {
      event.preventDefault(); event.stopImmediatePropagation(); banner.scrollIntoView({block:'center'});
    }
  }, true);
  document.addEventListener('submit', event => {
    if (blocked(pageName(location.pathname), state)) {
      event.preventDefault(); event.stopImmediatePropagation(); banner.scrollIntoView({block:'center'});
    }
  }, true);
  async function refresh() {
    try {
      const response = await fetch('service_status.php', {credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
      if (response.ok) apply(await response.json());
    } catch (_) { /* Server checks every submission independently. */ }
  }
  apply(state);
  setInterval(refresh, 30000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();