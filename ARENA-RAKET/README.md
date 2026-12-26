# ARENA RAKET SPORTS CENTER

## Pembaruan lanjutan (Desember 2026)

Fitur yang ditambahkan di atas versi awal:

- **Sewa peralatan** pada form reservasi (per olahraga, tarif per sesi, stok diperiksa per jam sehingga tidak terjual ganda). Biaya masuk ke total reservasi dan tersimpan di `reservation_equipment`.
- **Unggah bukti pembayaran** oleh pelanggan (JPG/PNG/PDF maks. 2 MB) lewat `arena_proof.php`. Berkas disimpan di folder `arena_uploads/` (diblokir dari akses langsung) dan hanya dapat dilihat oleh pemilik reservasi, Admin, atau Manager.
- **Aturan baru**: pembayaran non-tunai baru dapat ditandai *Berhasil* setelah ada bukti, dan reservasi baru dapat *Disetujui* setelah pembayaran berhasil (atau metode tunai).
- **Check-in dan Selesai** oleh Admin/Manager (status `CHECKED_IN` dan `COMPLETED`). Check-in hanya pada hari reservasi.
- **Jadwal pelanggan akurat**: slot yang sudah dipesan pelanggan lain kini tampil terisi (tanpa data pribadi).
- Jam mulai yang sudah lewat ditolak, zona waktu server dipaksa `Asia/Jakarta`, dan fungsi pembatalan ganda di `script.js` dibersihkan.
- **Konfigurasi hosting**: salin `arena_config.local.php.contoh` menjadi `arena_config.local.php` bila variabel lingkungan tidak tersedia.

### Pasang
Lihat **BACA_DULU.txt** (ekstrak ke `htdocs`, impor `database/1_DATABASE_BARU_hapus_dan_buat_ulang.sql`, buka `http://localhost/ARENA-RAKET/`). Untuk database lama yang datanya ingin dipertahankan, impor `database/2_UPGRADE_tanpa_hapus_data.sql`.

## Konfigurasi database

Secara default, aplikasi menggunakan MySQL di `127.0.0.1:3306`, username `root`,
password kosong, dan database `arena_raket`. Jika konfigurasi MySQL berbeda, atur
environment variables sebelum menjalankan Apache:

- `ARENA_DB_HOST`
- `ARENA_DB_PORT`
- `ARENA_DB_USER`
- `ARENA_DB_PASSWORD`
- `ARENA_DB_NAME`

## Catatan

- Gunakan `http://localhost`, jangan membuka halaman login langsung sebagai file.
- Jangan bagikan kredensial Admin atau file dump database berisi data pengguna.
- Untuk hosting publik, konfigurasi kredensial database, aktifkan HTTPS, lalu hapus
  `setup_admin.php` setelah akun Admin pertama dibuat.
