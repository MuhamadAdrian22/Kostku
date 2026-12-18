KOSTKU v4 - PHP NATIVE + MYSQL
================================
Versi ini merapikan UX untuk PEMILIK KOST. Tidak ada perubahan struktur database,
jadi database lama tetap dipakai tanpa upgrade tambahan.

NAMA FILE
Semua file diakhiri _muhamadadrian. Halaman utama: index_muhamadadrian.php
(.htaccess sudah mengatur DirectoryIndex, jadi http://localhost/kostku/ tetap berfungsi).
- config_muhamadadrian.php        koneksi database, sesi, pesan
- helpers_muhamadadrian.php       label status, format tanggal/rupiah, validasi, unggah foto
- owner_actions_muhamadadrian.php aksi pemilik (tambah/ubah/hapus kost, foto, kamar kosong)
- owner_views_muhamadadrian.php   tampilan pemilik
- assets/style_muhamadadrian.css, assets/app_muhamadadrian.js

INSTALASI BARU
1. Ekstrak folder kostku_web ke C:\xampp\htdocs\kostku
2. Jalankan Apache dan MySQL dari XAMPP.
3. phpMyAdmin > Import database_muhamadadrian.sql
4. Buka http://localhost/kostku/ lalu daftar sebagai Pemilik kost.
5. Membuat admin: UPDATE users SET role='admin' WHERE email='email-anda';
   lalu logout dan login lagi. Buka ?page=admin

UPGRADE DARI v2/v3
- Timpa semua file dengan isi folder ini (file lama index.php, config.php, style.css,
  app.js boleh dihapus). Database tidak perlu diubah.
- Folder uploads/rooms lama tetap dipakai.

YANG BARU UNTUK PEMILIK
- Menu jelas: Kost saya | Jadwal survei | + Tambah kost.
- Ringkasan angka dan daftar "Perlu perhatian" (kost ditolak, kost tanpa foto, survei mendatang).
- Kamar kosong diubah cukup dengan tombol - dan + (langsung berlaku, tanpa verifikasi ulang).
- Form dipecah per bagian: info, harga dan kamar, fasilitas (centang), deskripsi, foto.
  Harga diketik dengan titik otomatis. Isian tidak hilang jika ada yang salah.
- Edit kost di halaman sendiri. Hanya perubahan nama, judul, alamat, atau deskripsi yang
  memicu pemeriksaan ulang admin. Harga, fasilitas, dan jumlah kamar langsung berlaku.
- Foto: grid, pratinjau sebelum unggah, jadikan foto utama, ganti satu klik, ubah
  keterangan, hapus. Maksimal 15 foto per kost.
- Hapus kost dengan dialog konfirmasi. Kost yang punya riwayat sewa tidak bisa dihapus.
- Pratinjau halaman kost yang belum tayang (hanya pemilik dan admin).
- Jadwal survei untuk pemilik (tanpa nomor telepon calon penyewa) dan tombol
  "Konfirmasi jadi menyewa" yang diteruskan ke admin.
- Pesan sukses/gagal berwarna, status berbahasa Indonesia, zona waktu WIB.

CATATAN
- Paket ini MVP lokal. Sebelum online: HTTPS, batasi akses database, cek izin folder
  upload, backup rutin, dan uji keamanan.
- Data contoh bertanda (Contoh); hapus sebelum penggunaan publik.
- Pastikan folder uploads/rooms dapat ditulisi Apache. Jika unggah gagal, naikkan
  upload_max_filesize dan post_max_size di php.ini lalu restart Apache.
