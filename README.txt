KOSTKU - PHP NATIVE + MYSQL
Database: db_kost

INSTALASI XAMPP
1. Ekstrak folder kostku_web ke C:\xampp\htdocs\kostku
2. Jalankan Apache dan MySQL dari XAMPP.
3. Buka http://localhost/phpmyadmin
4. Import file database.sql. File ini membuat database db_kost dan tabel-tabelnya.
5. Periksa config.php. Default XAMPP: host localhost, database db_kost, user root, password kosong.
6. Buka http://localhost/kostku/

MEMBUAT AKUN ADMIN
Demi keamanan, admin tidak dibuat dengan password bawaan. Buat akun biasa melalui halaman Daftar, lalu jalankan SQL berikut di phpMyAdmin (ganti alamat email dengan email akun Anda):
UPDATE users SET role='admin' WHERE email='email-anda@example.com';
Keluar lalu masuk kembali. Lindungi akun admin dengan password kuat dan jangan bagikan aksesnya.

FITUR MVP
- Pencarian kost, filter jenis, batas harga, detail properti.
- Pendaftaran dan login tenant/pemilik, password_hash, session regeneration.
- Pengajuan survei tanpa login dan kode referensi unik.
- Pemilik mengajukan properti; admin memverifikasi.
- Admin mencatat status penyewa berhasil dan sistem membuat catatan biaya Rp100.000.
- Admin mencatat pembayaran biaya layanan.
- Rating/ulasan hanya tersedia untuk penyewa yang terverifikasi melalui nomor telepon yang sama; admin melakukan moderasi.
- Prepared statements PDO, CSRF token, output escaping, cookie session HttpOnly/SameSite.

CATATAN PENTING
- Ini adalah MVP untuk pengembangan dan pengujian lokal, belum siap langsung menangani transaksi produksi.
- Data properti yang memiliki label (Contoh) adalah data dummy.
- Upload foto, verifikasi identitas pemilik, notifikasi WhatsApp/email, reset password, pembatalan/dispute, dan proteksi rate limit belum tersedia.
- Admin perlu memeriksa bukti bahwa penyewa benar-benar menyewa sebelum mengubah status survei menjadi rented. Jangan menandai transaksi hanya berdasarkan perkiraan.
- Sebelum online: gunakan HTTPS, password database yang kuat, nonaktifkan error display, batasi akses phpMyAdmin, buat backup rutin, dan lakukan pengujian keamanan.
- Atur kredensial database di config.php sesuai hosting.
