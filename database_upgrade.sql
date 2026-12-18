-- Jalankan SEKALI pada database db_kost yang sudah digunakan.
USE db_kost;

-- Tambahkan kolom judul promosi tanpa menghapus data lama.
ALTER TABLE rooms ADD COLUMN headline VARCHAR(100) NULL AFTER name;

-- Galeri foto per properti.
CREATE TABLE IF NOT EXISTS room_photos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 room_id BIGINT UNSIGNED NOT NULL,
 category ENUM('front','bedroom','bathroom','pantry','facility','other') NOT NULL DEFAULT 'other',
 photo_path VARCHAR(255) NOT NULL,
 description VARCHAR(180) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_room_photos_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE,
 INDEX idx_room_photos_room(room_id)
) ENGINE=InnoDB;
