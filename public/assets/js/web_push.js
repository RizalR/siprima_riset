// Langganan Web Push pemohon umum: tombol [data-push-toggle] di lonceng dan banner [data-push-banner] di Status Permohonan.
// Elemen pembawa konfigurasi: [data-push-config] dengan data-vapid (kunci publik), data-endpoint (push_langganan.php),
// data-sw (sw_push.js), data-csrf. Izin notifikasi hanya diminta dari klik pengguna.
(function () {
  'use strict';

  function mulai() {
    const cfg = document.querySelector('[data-push-config]');
    if (!cfg) return;
    const didukung = window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    const tombol = Array.prototype.slice.call(document.querySelectorAll('[data-push-toggle]'));
    const label = Array.prototype.slice.call(document.querySelectorAll('[data-push-status]'));
    const banner = document.querySelector('[data-push-banner]');
    if (!didukung) return;

    function kunciBiner(b64u) {
      const pad = '='.repeat((4 - (b64u.length % 4)) % 4);
      const biner = atob((b64u + pad).replace(/-/g, '+').replace(/_/g, '/'));
      return Uint8Array.from(biner, (c) => c.charCodeAt(0));
    }

    function kirim(aksi, langganan) {
      return fetch(cfg.dataset.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': cfg.dataset.csrf },
        body: JSON.stringify({ aksi: aksi, csrf_token: cfg.dataset.csrf, langganan: langganan.toJSON() }),
      }).then((r) => (r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status))));
    }

    const registrasi = navigator.serviceWorker.register(cfg.dataset.sw);

    // Langganan lama yang dibuat dengan kunci VAPID berbeda (kunci server diganti) tidak bisa menerima push lagi.
    function kunciSama(langganan) {
      const lama = langganan && langganan.options && langganan.options.applicationServerKey;
      if (!lama) return true;
      const a = new Uint8Array(lama);
      const b = kunciBiner(cfg.dataset.vapid);
      return a.length === b.length && a.every((v, i) => v === b[i]);
    }

    function langgananBerlaku(reg) {
      return reg.pushManager.getSubscription().then((l) => {
        if (!l || kunciSama(l)) return l;
        return l.unsubscribe().then(() => null, () => null);
      });
    }

    function tampil(aktif, pesan) {
      tombol.forEach((t) => {
        t.hidden = false;
        t.disabled = Notification.permission === 'denied';
        t.textContent = aktif ? 'Matikan' : 'Aktifkan';
        t.dataset.aktif = aktif ? '1' : '0';
      });
      label.forEach((l) => {
        l.textContent = pesan || (Notification.permission === 'denied'
          ? 'Izin notifikasi diblokir. Aktifkan lewat pengaturan situs di browser.'
          : (aktif ? 'Notifikasi di perangkat ini aktif.' : 'Notifikasi di perangkat ini belum aktif.'));
      });
      if (banner) {
        let ditutup = false;
        try { ditutup = localStorage.getItem('stprima_push_banner') === 'tutup'; } catch (e) { /* abaikan */ }
        banner.hidden = aktif || ditutup || Notification.permission === 'denied';
      }
    }

    function segarkan() {
      return registrasi.then(langgananBerlaku).then((l) => tampil(!!l)).catch(() => {});
    }

    function aktifkan() {
      return Notification.requestPermission().then((izin) => {
        if (izin !== 'granted') { tampil(false); return; }
        return registrasi
          .then((reg) => langgananBerlaku(reg).then((ada) => ada || reg.pushManager.subscribe({
            userVisibleOnly: true, applicationServerKey: kunciBiner(cfg.dataset.vapid),
          })))
          .then((l) => kirim('simpan', l).then(() => tampil(true, 'Notifikasi aktif. Anda akan diberi tahu saat permohonan selesai atau ditolak.')));
      });
    }

    function matikan() {
      return registrasi.then((reg) => reg.pushManager.getSubscription()).then((l) => {
        if (!l) { tampil(false); return; }
        return kirim('hapus', l).catch(() => {}).then(() => l.unsubscribe()).then(() => tampil(false));
      });
    }

    function klik(event) {
      event.preventDefault();
      event.stopPropagation();
      const t = event.currentTarget;
      t.disabled = true;
      (t.dataset.aktif === '1' ? matikan() : aktifkan())
        .catch(() => tampil(false, 'Notifikasi belum dapat diaktifkan. Coba lagi nanti.'))
        .finally(() => { t.disabled = Notification.permission === 'denied'; });
    }

    tombol.forEach((t) => t.addEventListener('click', klik));
    const tutup = document.querySelector('[data-push-banner-tutup]');
    if (tutup && banner) {
      tutup.addEventListener('click', () => {
        banner.hidden = true;
        try { localStorage.setItem('stprima_push_banner', 'tutup'); } catch (e) { /* abaikan */ }
      });
    }
    segarkan();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai);
  else mulai();
})();
