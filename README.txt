KOSTKU v2 - PHP NATIVE + MYSQL
================================

FITUR
- Beranda responsif dengan pencarian, filter jenis kost dan batas harga.
- Registrasi/login pencari kost dan pemilik; admin berdasarkan kolom role.
- Pemilik dapat menambahkan properti dengan judul promosi, deskripsi, harga, fasilitas, dan unggah beberapa foto.
- Kategori foto dipilih untuk satu batch upload. Foto pertama dalam batch menjadi cover galeri.
- Format foto JPG/JPEG, PNG, WebP; maksimal 5 MB per file; nama file dibuat acak dan MIME diperiksa.
- Detail properti menampilkan foto cover dan galeri.
- Pengajuan survei tanpa akun.
- Admin memverifikasi properti, memperbarui status survei, mencatat transaksi dan moderasi ulasan.
- Biaya layanan Rp100.000 per transaksi berhasil.

INSTALASI BARU
1. Ekstrak folder kostku_web ke C:\xampp\htdocs\kostku
2. Jalankan Apache dan MySQL dari XAMPP.
3. Buka http://localhost/phpmyadmin
4. Import database.sql (membuat db_kost dan tabel).
5. Buka http://localhost/kostku/
6. Daftar akun pemilik melalui menu Daftar.
7. Untuk membuat admin, setelah daftar jalankan SQL berikut di database db_kost:
   UPDATE users SET role='admin' WHERE email='email-akun-anda';
   Logout lalu login kembali. Buka http://localhost/kostku/?page=admin

PENGGUNA DATABASE LAMA (PENTING)
- Jangan import ulang database.sql ke database yang sudah berisi data tanpa backup.
- Backup db_kost melalui phpMyAdmin > Export terlebih dahulu.
- Jalankan database_upgrade.sql SATU KALI pada database db_kost yang lama.
- File upgrade menambah kolom rooms.headline dan tabel room_photos; tidak menghapus data akun/properti.
- Jika kolom headline sudah pernah ditambahkan, hapus/bariskan perintah ALTER TABLE tersebut sebelum menjalankan ulang; CREATE TABLE IF NOT EXISTS aman dijalankan ulang.

UPLOAD FOTO
- Pastikan folder uploads/rooms dapat ditulisi oleh Apache.
- Foto diunggah per batch dengan satu kategori dan satu keterangan yang berlaku untuk semua foto di batch tersebut.
- Pilih kategori Tampak depan dan urutkan foto depan sebagai file pertama untuk cover. Upload batch lain untuk kategori kamar, kamar mandi, pantry, fasilitas, dan area lainnya.
- Di XAMPP, jika batas upload PHP terlalu kecil, sesuaikan upload_max_filesize dan post_max_size di php.ini lalu restart Apache.

CATATAN
- Paket ini adalah MVP lokal/prototipe. Sebelum online, aktifkan HTTPS, batasi akses database, tinjau izin folder upload, buat backup rutin, dan lakukan pengujian keamanan.
- Data contoh diberi label (Contoh); hapus melalui database/admin sebelum penggunaan publik.
- Email/OTP, pembayaran online, notifikasi WhatsApp, verifikasi identitas, dan penghapusan/edit foto individual belum termasuk.
- Kategori foto dan keterangan dalam satu batch upload berlaku sama untuk semua foto yang dipilih. Untuk kebutuhan kategori/keterangan berbeda per foto, perlu tahap editor galeri lanjutan.


UPDATE DASHBOARD PENYEWA
- Untuk database lama, backup dahulu melalui phpMyAdmin.
- Jalankan database_upgrade_tenant.sql satu kali pada database db_kost. Jangan jalankan ulang karena kolom dan constraint akan sudah ada.
- Setelah itu, login menggunakan akun dengan role tenant. Menu Akun Saya menampilkan profil, ubah password, dan riwayat survei.
- Pengajuan survei baru akan masuk ke riwayat jika penyewa login saat mengirimkannya. Pengajuan lama yang dibuat tanpa login tidak otomatis terhubung ke akun.
- Penyewa hanya dapat mengubah tanggal atau membatalkan survei yang masih berstatus 'new'. Jika admin sudah memprosesnya, perubahan dilakukan melalui admin/pemilik.
