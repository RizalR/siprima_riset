/*
 * Izin cookie ST PRIMA.
 * Cookie esensial (sesi login, CSRF) selalu aktif. Skrip analitik/pelacak HANYA dimuat setelah izin:
 *   <script type="text/plain" data-consent="analytics" data-src="https://..."></script>
 * atau skrip inline: <script type="text/plain" data-consent="analytics">...</script>
 * Buka ulang pengaturan: elemen [data-cookie-settings] atau window.SiprimaConsent.open().
 */
(function () {
    'use strict';
    if (window.SiprimaConsent) return;

    var COOKIE = 'siprima_consent';
    var VERSION = '1';
    var MAX_AGE = 180 * 24 * 60 * 60;
    var script = document.currentScript;
    var base = script && script.src ? script.src.replace(/js\/cookie_consent\.js.*$/, '') : '';
    var privacyUrl = base ? new URL('../kebijakan_privasi.php', base).href : 'kebijakan_privasi.php';
    var banner = null;

    function read() {
        var match = document.cookie.match(/(?:^|;\s*)siprima_consent=([^;]*)/);
        if (!match) return null;
        var parts = decodeURIComponent(match[1]).split('.');
        return parts[0] === VERSION && (parts[1] === '0' || parts[1] === '1') ? parts[1] === '1' : null;
    }

    function write(allowed) {
        var secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = COOKIE + '=' + encodeURIComponent(VERSION + '.' + (allowed ? '1' : '0')) +
            '; Max-Age=' + MAX_AGE + '; Path=/; SameSite=Lax' + secure;
    }

    function activate() {
        var nodes = document.querySelectorAll('script[type="text/plain"][data-consent="analytics"]');
        Array.prototype.forEach.call(nodes, function (node) {
            var s = document.createElement('script');
            if (node.dataset.src) {
                s.src = node.dataset.src;
                s.async = true;
            } else {
                s.text = node.text;
            }
            node.parentNode.replaceChild(s, node);
        });
    }

    function choose(allowed) {
        var previous = read();
        write(allowed);
        if (banner) banner.hidden = true;
        if (allowed) {
            activate();
        } else if (previous === true) {
            // Skrip yang sudah berjalan tidak bisa dihentikan; muat ulang agar pelacak tidak aktif lagi.
            location.reload();
        }
    }

    function build() {
        if (!document.querySelector('link[data-siprima-cookie]') && base) {
            var css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = base + 'css/cookie_consent.css?v=20261108-1';
            css.setAttribute('data-siprima-cookie', '');
            document.head.appendChild(css);
        }
        banner = document.createElement('div');
        banner.className = 'siprima-cookie';
        banner.setAttribute('role', 'dialog');
        banner.setAttribute('aria-live', 'polite');
        banner.setAttribute('aria-label', 'Pengaturan cookie');
        banner.hidden = true;

        var text = document.createElement('p');
        text.appendChild(document.createTextNode('ST PRIMA memakai cookie esensial agar Anda dapat login dan mengajukan permohonan. Dengan izin Anda, kami juga dapat memakai cookie analitik untuk meningkatkan layanan. '));
        var link = document.createElement('a');
        link.href = privacyUrl;
        link.textContent = 'Kebijakan Privasi';
        text.appendChild(link);

        var actions = document.createElement('div');
        actions.className = 'siprima-cookie__actions';
        [['0', 'Tolak'], ['1', 'Izinkan']].forEach(function (item) {
            var b = document.createElement('button');
            b.type = 'button';
            b.dataset.choice = item[0];
            b.textContent = item[1];
            b.addEventListener('click', function () { choose(item[0] === '1'); });
            actions.appendChild(b);
        });

        banner.appendChild(text);
        banner.appendChild(actions);
        document.body.appendChild(banner);
    }

    function open() {
        if (!banner) build();
        banner.hidden = false;
        var first = banner.querySelector('button');
        if (first) first.focus();
    }

    function init() {
        build();
        var state = read();
        if (state === true) activate();
        if (state === null) banner.hidden = false;
        document.addEventListener('click', function (e) {
            var t = e.target && e.target.closest ? e.target.closest('[data-cookie-settings]') : null;
            if (t) {
                e.preventDefault();
                open();
            }
        });
    }

    window.SiprimaConsent = { open: open, analyticsAllowed: function () { return read() === true; } };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
