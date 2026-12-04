// Pasfoto KIA (diadaptasi dari rancangan Ratna): foto yang dipilih langsung dipotong 4:5 menjadi 480x600 JPEG,
// pratinjau tampil, dan tombol "Sesuaikan" membuka jendela geser/zoom. Hasil potongan menggantikan isi input file
// (DataTransfer) sehingga alur kirim (stable-upload) tetap sama. Juga menampilkan petunjuk warna latar pasfoto dari
// tahun lahir anak. Tanpa JavaScript, unggahan biasa tetap jalan dan server memotong bagian tengah.
(function () {
    'use strict';
    var LEBAR = 480, TINGGI = 600;
    var asli = new WeakMap(); // input -> { file, gambar, posisi }

    function bacaGambar(file) {
        return new Promise(function (selesai, gagal) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { URL.revokeObjectURL(url); selesai(img); };
            img.onerror = function () { URL.revokeObjectURL(url); gagal(new Error('gambar')); };
            img.src = url;
        });
    }

    // Posisi awal: menutup seluruh bingkai, tengah mendatar, kelebihan tinggi dipotong 20% dari atas agar kepala masuk.
    function posisiAwal(img) {
        var skala = Math.max(LEBAR / img.naturalWidth, TINGGI / img.naturalHeight);
        return batasi({ skala: skala, dasar: skala,
            x: (LEBAR - img.naturalWidth * skala) / 2, y: -(img.naturalHeight * skala - TINGGI) * 0.2 }, img);
    }
    function batasi(p, img) {
        var w = img.naturalWidth * p.skala, h = img.naturalHeight * p.skala;
        p.x = Math.min(0, Math.max(LEBAR - w, p.x));
        p.y = Math.min(0, Math.max(TINGGI - h, p.y));
        return p;
    }
    function gambar(kanvas, img, p) {
        var ctx = kanvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, LEBAR, TINGGI);
        ctx.drawImage(img, p.x, p.y, img.naturalWidth * p.skala, img.naturalHeight * p.skala);
    }
    function keFile(img, p, namaAsli) {
        var kanvas = document.createElement('canvas');
        kanvas.width = LEBAR;
        kanvas.height = TINGGI;
        gambar(kanvas, img, p);
        return new Promise(function (selesai) {
            kanvas.toBlob(function (blob) {
                var nama = String(namaAsli || 'pasfoto').replace(/\.[^.]+$/, '') + '_pasfoto.jpg';
                selesai(blob ? new File([blob], nama, { type: 'image/jpeg', lastModified: Date.now() }) : null);
            }, 'image/jpeg', 0.92);
        });
    }

    function pasang(input, file) {
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        input.dataset.pasfotoCrop = '1';
        input.dispatchEvent(new Event('change', { bubbles: true }));
        tampilkanPratinjau(input, file);
    }

    function tampilkanPratinjau(input, file) {
        var grup = input.closest('.file-input-group');
        var kotak = grup.querySelector('.pasfoto-pratinjau');
        if (!kotak) {
            kotak = document.createElement('div');
            kotak.className = 'pasfoto-pratinjau';
            var img = document.createElement('img');
            img.alt = 'Pratinjau pasfoto';
            var teks = document.createElement('div');
            var p = document.createElement('p');
            p.textContent = 'Foto sudah dipotong ke ukuran pasfoto (4:5). Geser atau perbesar bila wajah belum pas.';
            var tombol = document.createElement('button');
            tombol.type = 'button';
            tombol.className = 'pasfoto-sesuaikan';
            tombol.textContent = 'Sesuaikan';
            tombol.addEventListener('click', function () { bukaJendela(input); });
            teks.appendChild(p);
            teks.appendChild(tombol);
            kotak.appendChild(img);
            kotak.appendChild(teks);
            (grup.querySelector('.file-wrapper') || grup).insertAdjacentElement('afterend', kotak);
        }
        var gambarPratinjau = kotak.querySelector('img');
        if (gambarPratinjau.dataset.url) URL.revokeObjectURL(gambarPratinjau.dataset.url);
        gambarPratinjau.dataset.url = URL.createObjectURL(file);
        gambarPratinjau.src = gambarPratinjau.dataset.url;
        kotak.hidden = false;
    }

    // Jendela "Sesuaikan": satu <dialog> dipakai bersama semua slot pasfoto.
    var jendela = null;
    function buatJendela() {
        var d = document.createElement('dialog');
        d.className = 'pasfoto-jendela';
        d.setAttribute('aria-labelledby', 'pasfotoJudul');
        var judul = document.createElement('h3');
        judul.id = 'pasfotoJudul';
        judul.textContent = 'Sesuaikan pasfoto';
        var bantuan = document.createElement('p');
        bantuan.textContent = 'Geser foto agar wajah berada di dalam garis oval, lalu atur perbesaran.';
        var area = document.createElement('div');
        area.className = 'pasfoto-area';
        var kanvas = document.createElement('canvas');
        kanvas.width = LEBAR;
        kanvas.height = TINGGI;
        kanvas.setAttribute('role', 'img');
        kanvas.setAttribute('aria-label', 'Area potong pasfoto');
        var oval = document.createElement('div');
        oval.className = 'pasfoto-oval';
        oval.setAttribute('aria-hidden', 'true');
        area.appendChild(kanvas);
        area.appendChild(oval);
        var label = document.createElement('label');
        label.className = 'pasfoto-zoom';
        label.textContent = 'Perbesar';
        var zoom = document.createElement('input');
        zoom.type = 'range';
        label.appendChild(zoom);
        var aksi = document.createElement('div');
        aksi.className = 'pasfoto-aksi';
        var tombol = {};
        [['reset', 'Atur ulang'], ['batal', 'Batal'], ['simpan', 'Simpan']].forEach(function (t) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'pasfoto-' + t[0];
            b.textContent = t[1];
            aksi.appendChild(b);
            tombol[t[0]] = b;
        });
        d.appendChild(judul);
        d.appendChild(bantuan);
        d.appendChild(area);
        d.appendChild(label);
        d.appendChild(aksi);
        document.body.appendChild(d);
        jendela = { d: d, kanvas: kanvas, area: area, zoom: zoom, tombol: tombol, input: null, img: null, p: null };

        var geser = null;
        kanvas.addEventListener('pointerdown', function (e) {
            if (!jendela.img) return;
            geser = { id: e.pointerId, x: e.clientX, y: e.clientY };
            kanvas.setPointerCapture(e.pointerId);
        });
        kanvas.addEventListener('pointermove', function (e) {
            if (!geser || geser.id !== e.pointerId) return;
            var rasio = LEBAR / kanvas.getBoundingClientRect().width;
            jendela.p.x += (e.clientX - geser.x) * rasio;
            jendela.p.y += (e.clientY - geser.y) * rasio;
            geser.x = e.clientX;
            geser.y = e.clientY;
            batasi(jendela.p, jendela.img);
            gambar(kanvas, jendela.img, jendela.p);
        });
        ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (n) {
            kanvas.addEventListener(n, function () { geser = null; });
        });
        zoom.addEventListener('input', function () {
            var p = jendela.p, img = jendela.img;
            // Perbesar di sekitar titik tengah bingkai.
            var cx = (LEBAR / 2 - p.x) / p.skala, cy = (TINGGI / 2 - p.y) / p.skala;
            p.skala = p.dasar * Number(zoom.value);
            p.x = LEBAR / 2 - cx * p.skala;
            p.y = TINGGI / 2 - cy * p.skala;
            batasi(p, img);
            gambar(kanvas, img, p);
        });
        tombol.reset.addEventListener('click', function () {
            jendela.p = posisiAwal(jendela.img);
            zoom.value = '1';
            gambar(kanvas, jendela.img, jendela.p);
        });
        tombol.batal.addEventListener('click', function () { d.close(); });
        tombol.simpan.addEventListener('click', function () {
            var input = jendela.input, data = asli.get(input);
            if (!data) { d.close(); return; }
            tombol.simpan.disabled = true;
            keFile(jendela.img, jendela.p, data.file.name).then(function (file) {
                tombol.simpan.disabled = false;
                if (file) {
                    data.posisi = Object.assign({}, jendela.p);
                    pasang(input, file);
                }
                d.close();
            });
        });
    }
    function bukaJendela(input) {
        var data = asli.get(input);
        if (!data || typeof HTMLDialogElement === 'undefined') return;
        if (!jendela) buatJendela();
        jendela.input = input;
        jendela.img = data.gambar;
        jendela.p = Object.assign({}, data.posisi);
        jendela.zoom.min = '1';
        jendela.zoom.max = '3';
        jendela.zoom.step = '0.02';
        jendela.zoom.value = String(jendela.p.skala / jendela.p.dasar);
        gambar(jendela.kanvas, jendela.img, jendela.p);
        jendela.d.showModal();
    }

    function saatBerkasDipilih(input) {
        if (input.dataset.pasfotoCrop === '1') { delete input.dataset.pasfotoCrop; return; }
        var file = input.files && input.files[0];
        if (!file || !/^image\/(jpeg|png)$/.test(file.type)) return;
        bacaGambar(file).then(function (img) {
            var posisi = posisiAwal(img);
            asli.set(input, { file: file, gambar: img, posisi: posisi });
            return keFile(img, posisi, file.name);
        }).then(function (hasil) {
            if (hasil) pasang(input, hasil);
        }).catch(function () { /* gambar tidak terbaca: biarkan file asli, server tetap memotong */ });
    }

    // Petunjuk warna latar pasfoto dari tahun lahir (ganjil merah, genap biru). Hanya petunjuk, bukan validasi.
    function petunjukLatar(kartu) {
        var grup = kartu.querySelector('.file-input-group[data-doc-type="pasfoto"]');
        var tgl = kartu.querySelector('.anak-tgl');
        if (!grup) return;
        var el = grup.querySelector('.pasfoto-latar');
        if (!el) {
            el = document.createElement('p');
            el.className = 'pasfoto-latar';
            el.setAttribute('aria-live', 'polite');
            var label = grup.querySelector('.field-label');
            if (label) label.insertAdjacentElement('afterend', el); else grup.prepend(el);
        }
        var m = /^(\d{4})-\d{2}-\d{2}$/.exec(tgl ? tgl.value : '');
        el.replaceChildren();
        if (!m) {
            el.className = 'pasfoto-latar';
            el.textContent = 'Isi tanggal lahir anak untuk melihat warna latar pasfoto.';
            return;
        }
        var merah = Number(m[1]) % 2 !== 0;
        el.className = 'pasfoto-latar pasfoto-latar--' + (merah ? 'merah' : 'biru');
        var warna = document.createElement('span');
        warna.className = 'pasfoto-latar__warna';
        warna.setAttribute('aria-hidden', 'true');
        var teks = document.createElement('span');
        teks.textContent = 'Latar pasfoto: ' + (merah ? 'MERAH' : 'BIRU') + ' (tahun lahir ' + m[1] + ', ' + (merah ? 'ganjil' : 'genap')
            + '). Petunjuk saja; ikuti arahan petugas bila berbeda.';
        el.appendChild(warna);
        el.appendChild(teks);
    }

    function mulai() {
        var wadah = document.getElementById('anakWadah');
        if (!wadah) return;
        var semua = function () { wadah.querySelectorAll('.anak-kartu').forEach(petunjukLatar); };
        wadah.addEventListener('change', function (e) {
            var t = e.target;
            if (t.classList.contains('anak-tgl')) { petunjukLatar(t.closest('.anak-kartu')); return; }
            if (t.type === 'file' && t.closest('.file-input-group[data-doc-type="pasfoto"]')) saatBerkasDipilih(t);
        });
        wadah.addEventListener('input', function (e) {
            if (e.target.classList.contains('anak-tgl')) petunjukLatar(e.target.closest('.anak-kartu'));
        });
        new MutationObserver(semua).observe(wadah, { childList: true });
        semua();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai);
    else mulai();
})();
