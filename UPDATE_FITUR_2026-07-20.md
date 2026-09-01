# Rangkuman Update Fitur — 20 Juli 2026

Dokumen ini merangkum pengembangan dan perbaikan fitur SIPRIMA yang dilakukan pada 20 Juli 2026.

## 1. Fitur Notifikasi

- Menambahkan ikon notifikasi di kanan atas, berdekatan dengan nama pengguna.
- Notifikasi tersedia untuk operator, user umum, dan petugas desa.
- Saat ikon diklik, sistem menampilkan daftar notifikasi dalam bentuk dropdown.
- Isi notifikasi menampilkan:
  - jenis permohonan;
  - nama pemohon;
  - nama subjek permohonan;
  - status atau aktivitas terbaru.
- Notifikasi perubahan status dan balasan komentar dapat diklik untuk membuka detail permohonan terkait.
- Memperbaiki respons `401 Unauthorized` pada endpoint notifikasi user.
- Memperbaiki perhitungan waktu relatif notifikasi agar menggunakan zona waktu WITA dan waktu pembuatan notifikasi.
- Menambahkan metadata target permohonan pada `tb_notifikasi`:
  - `target_url`;
  - `source_table`;
  - `permohonan_id`.
- Migrasi metadata notifikasi dibuat idempotent agar aman dijalankan lebih dari satu kali.

File terkait:

- `public/user/notification_widget.php`
- `public/user/get_notifikasi.php`
- `public/functions/notifikasi.php`
- `sql/2026-07-20_add_notifikasi_permohonan_target.sql`

## 2. Konfirmasi Penerimaan Dokumen melalui Email

- Menambahkan fitur konfirmasi untuk permohonan berstatus **Selesai**.
- Tombol konfirmasi muncul 30 menit setelah status berubah menjadi selesai.
- User dapat memilih:
  - **Sudah Masuk** apabila dokumen telah diterima melalui email;
  - **Belum Masuk** apabila dokumen belum diterima.
- Pilihan **Belum Masuk** membuka modal untuk mengisi catatan pemohon.
- Hasil konfirmasi langsung diperbarui pada kolom **Konfirmasi Dokumen** tanpa menunggu pembaruan manual berikutnya.
- Kolom Konfirmasi Dokumen ditempatkan di sebelah kanan kolom Aksi pada halaman status permohonan.
- Menambahkan pemberitahuan di bagian atas halaman status permohonan agar pemohon memeriksa email dari SIAK Online Ditjen Dukcapil Kemendagri.
- Menyamakan dasar waktu antara detail permohonan dan kolom konfirmasi dokumen.

File terkait:

- `public/functions/email_delivery.php`
- `public/user/confirm_email_delivery.php`
- `public/user/email_delivery_note_modal.php`
- `sql/2026-07-20_create_email_delivery_confirmation.sql`
- `sql/2026-07-20_add_catatan_konfirmasi_email.sql`

## 3. Halaman Operator — Dokumen Belum Diterima

- Menambahkan halaman operator untuk melihat laporan dokumen yang belum diterima pemohon melalui email.
- Menampilkan informasi:
  - jenis layanan;
  - nama pemohon;
  - nama subjek;
  - kecamatan;
  - desa;
  - catatan pemohon;
  - waktu laporan;
  - status penanganan.
- Operator dapat membuka detail permohonan langsung dari daftar.
- Operator dapat mengunggah sampai tiga dokumen PDF dalam satu proses.
- Operator tetap dapat menambahkan dokumen setelah unggahan sebelumnya selesai.
- Operator dapat mengunduh dan menghapus dokumen yang salah unggah.
- Menambahkan filter status, filter kecamatan, dan pencarian berdasarkan pemohon, subjek, atau layanan.
- Menambahkan polling otomatis setiap 60 detik.
- Polling tidak mengganti isi tabel ketika operator sedang memilih file atau membuka formulir tambah dokumen.
- Menambahkan pagination server-side dengan maksimal 10 data per halaman.
- Parameter pencarian dan filter tetap dipertahankan saat berpindah halaman.
- Memperbaiki tampilan kolom Detail agar tombol tidak terpotong dan tabel dapat digeser horizontal pada layar sempit.

File terkait:

- `public/user/dokumen_email_belum_masuk.php`
- `public/user/download_email_delivery.php`

## 4. Penyimpanan Dokumen Operator

- Dokumen hasil yang diunggah operator disimpan berdasarkan kategori permohonan.
- Pola nama file menggunakan informasi kecamatan, desa, NIK pemohon, nama pemohon, nama subjek, tanggal, dan waktu.
- Contoh pola:

  ```text
  pulubala_ayumolingo_7371061612950002_rizal_rivai_tes_20260331_153725.pdf
  ```

- Apabila nama file sama, sistem menambahkan sufiks agar file tidak saling menimpa.

Lokasi penyimpanan baru:

```text
public/uploads/email_delivery/{kategori}/
```

## 5. Generator Nama Bayi

- Menambahkan halaman Generator Nama Bayi untuk user umum dan petugas desa.
- Menambahkan card **Generator Nama Bayi** setelah card Akta Kelahiran pada halaman Ajukan Permohonan.
- Pengguna dapat memilih:
  - hari lahir;
  - bulan lahir;
  - tahun lahir;
  - jenis kelamin;
  - jumlah rangkaian 2, 3, atau 4 kata.
- Generator mengambil nama dan arti dari koleksi Kamus Nama Bayi.
- Tanggal lahir, jenis kelamin, dan jumlah kata digunakan sebagai dasar pengacakan yang konsisten.
- Pilihan yang sama akan menghasilkan rangkaian yang sama.
- Tanggal tidak valid dan tanggal di masa depan akan ditolak.
- Setiap rekomendasi menampilkan:
  - rangkaian nama;
  - arti setiap kata;
  - makna rangkaian;
  - tombol salin nama.
- Menambahkan middleware bersama agar halaman generator dapat diakses secara aman oleh user umum dan petugas desa.
- Navigasi dan tombol kembali menyesuaikan peran pengguna.

File terkait:

- `public/kamus-nama-bayi.html`
- `public/user/generate_nama_bayi.php`
- `public/user/ajukan_permohonan.php`
- `public/user/petugas_desa_ajukan_permohonan.php`
- `app/middleware/user_or_petugas_desa.php`

## 6. Perbaikan Halaman Ajukan Permohonan

- Menemukan file `public/user/css/ajukan_permohonan.css` dalam kondisi kosong.
- Memulihkan styling lokal untuk:
  - sidebar;
  - header;
  - grid layanan;
  - card permohonan;
  - tombol;
  - toast;
  - modal logout;
  - tampilan responsif desktop dan mobile.
- Memastikan seluruh link card mengarah ke halaman yang tersedia.

File terkait:

- `public/user/ajukan_permohonan.php`
- `public/user/css/ajukan_permohonan.css`

## 7. Pengaturan Sementara

### Service Hour

- Pembatasan jam layanan dinonaktifkan sementara melalui konfigurasi pusat.
- Selama dinonaktifkan:
  - user umum dan petugas desa dapat mengakses layanan kapan saja;
  - popup layanan tutup tidak muncul;
  - auto-logout berdasarkan jam layanan tidak dijalankan.
- Untuk mengaktifkan kembali, ubah konfigurasi berikut menjadi `true`:

  ```php
  const SERVICE_HOURS_ENABLED = true;
  ```

File konfigurasi:

- `app/config/service_hours.php`

### Fitur Dokumen Hasil Lama

- Fitur dokumen hasil lama masih dinonaktifkan sementara selama proses pengujian alur konfirmasi email dan unggahan operator.
- Pengaturan dapat diaktifkan kembali melalui konfigurasi fitur dokumen hasil.

File konfigurasi:

- `public/functions/dokumen_hasil.php`

## 8. Database

Migrasi yang digunakan pada update ini:

1. `sql/2026-07-20_add_notifikasi_permohonan_target.sql`
2. `sql/2026-07-20_create_email_delivery_confirmation.sql`
3. `sql/2026-07-20_add_catatan_konfirmasi_email.sql`

Tabel utama yang ditambahkan:

- `tb_konfirmasi_dokumen_email`
- `tb_konfirmasi_dokumen_email_file`

## 9. Pemeriksaan Teknis

- File PHP yang diubah telah diperiksa menggunakan PHP lint.
- Migrasi metadata notifikasi dibuat aman untuk dijalankan ulang.
- Upload dokumen dibatasi untuk berkas PDF.
- Akses konfirmasi dan dokumen diperiksa berdasarkan user, peran, serta wilayah operator.
- Fitur baru menggunakan zona waktu `Asia/Makassar` atau WITA untuk informasi waktu yang ditampilkan.

## 10. Perubahan Lanjutan

### Status Permohonan User dan Petugas Desa

- Menambahkan fitur pencarian pada halaman Status Permohonan user umum dan petugas desa.
- Menambahkan pemberitahuan **Konfirmasi penerimaan dokumen diperlukan** pada dashboard atau halaman utama user umum dan petugas desa.
- Memperbaiki pembaruan tampilan kolom Konfirmasi Dokumen agar hasil pilihan **Sudah Masuk** atau **Belum Masuk** langsung terlihat.
- Pilihan **Belum Masuk** menggunakan modal catatan sehingga pemohon dapat menjelaskan dokumen yang belum diterima.
- Memperbaiki mekanisme token CSRF pada konfirmasi dokumen untuk mencegah respons `403 Forbidden — CSRF token invalid`, terutama pada lingkungan produksi atau halaman yang terbuka cukup lama.

### Penyempurnaan Halaman Dokumen Belum Diterima

- Menambahkan tombol **Batal** pada formulir upload apabila operator tidak jadi menambahkan dokumen.
- Memperbaiki nama subjek layanan Akta Kematian agar nama penduduk yang meninggal ditampilkan.
- Menyesuaikan navbar, urutan menu operator, modal logout, ikon notifikasi, dan badge dengan halaman Proses Pengajuan.
- Mengurutkan daftar berdasarkan data yang paling baru diperbarui.
- Menambahkan kolom **No** di sisi paling kiri tabel.
- Menampilkan tanggal dan jam ketika pemohon mengonfirmasi bahwa email belum masuk.
- Menambahkan halaman pemantauan **Dokumen Belum Diterima** pada sisi admin.
- Halaman admin menampilkan laporan pemohon serta status apakah operator sudah mengunggah dokumen pengganti.
- Sidebar dan tampilan halaman pemantauan admin disesuaikan dengan halaman admin lainnya.
- Memperbaiki pemeriksaan session admin ketika halaman pemantauan dibuka.
- Polling otomatis digunakan untuk memperbarui daftar tanpa perlu memuat ulang halaman secara manual.

### Keamanan Upload Dokumen Operator

- Memeriksa keamanan proses upload dokumen operator, termasuk validasi jenis berkas PDF dan pembatasan ukuran.
- Menambahkan `.htaccess` pada folder penyimpanan dokumen untuk mencegah eksekusi skrip dan akses langsung yang tidak diizinkan.
- Download dan penghapusan dokumen tetap dilakukan melalui endpoint aplikasi yang memeriksa session, peran, wilayah, dan kepemilikan data.

### Notifikasi Operator dan Komentar Pemohon

- Notifikasi pengajuan baru pada halaman Proses Pengajuan dipindahkan dari popup ke ikon lonceng.
- Notifikasi komentar pemohon dikirim kepada operator yang bertugas pada kecamatan permohonan.
- Pencarian operator menggunakan ID kecamatan dan nama kecamatan sebagai fallback agar tetap berfungsi pada data lama yang belum memiliki ID kecamatan lengkap.
- Detail permohonan operator melakukan polling komentar setiap 25 detik sehingga komentar baru dapat muncul tanpa memuat ulang halaman.
- Polling komentar tetap berjalan walaupun saat halaman dibuka belum terdapat komentar.
- Form balasan komentar operator tetap tersedia dan balasan dapat diarahkan kembali ke detail permohonan pemohon.
- Kegagalan menemukan operator penerima notifikasi dicatat ke PHP error log untuk membantu pemeriksaan konfigurasi wilayah tugas.

File tambahan terkait:

- `public/admin/dokumen_belum_diterima.php`
- `public/user/status_permohonan.php`
- `public/user/petugas_desa_status_permohonan.php`
- `public/user/proses_pengajuan.php`
- `public/user/submit_komentar_permohonan.php`
- `public/user/notify_operator_new_submission.php`
- `public/uploads/email_delivery/.htaccess`

## Catatan Pengujian Lanjutan

- Uji notifikasi pada ketiga peran: operator, user umum, dan petugas desa.
- Uji tombol konfirmasi tepat sebelum dan setelah 30 menit.
- Uji laporan Belum Masuk beserta catatan pemohon.
- Uji unggah satu sampai tiga PDF, tambah dokumen, unduh, dan hapus dokumen.
- Uji pagination, filter, pencarian, dan polling halaman operator.
- Uji generator nama pada tanggal lahir yang valid, tanggal kabisat, dan tanggal masa depan.
- Uji pencarian Status Permohonan pada user umum dan petugas desa.
- Uji halaman pemantauan admin beserta session, urutan data terbaru, dan status upload operator.
- Uji konfirmasi **Belum Masuk** pada lingkungan produksi setelah halaman dibiarkan terbuka untuk memastikan token CSRF diperbarui dengan benar.
- Uji komentar pemohon, notifikasi lonceng operator, polling detail, dan balasan operator dari awal sampai akhir.
- Pastikan file PDF tidak dapat dieksekusi atau diakses langsung dengan melewati endpoint aplikasi.
- Aktifkan kembali service hour dan fitur dokumen hasil lama hanya setelah pengujian dinyatakan selesai.
