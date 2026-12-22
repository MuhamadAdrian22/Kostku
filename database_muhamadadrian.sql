CREATE DATABASE IF NOT EXISTS db_kost CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_kost;
CREATE TABLE IF NOT EXISTS users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
 phone VARCHAR(25) NOT NULL, password_hash VARCHAR(255) NOT NULL, role ENUM('tenant','owner','admin') NOT NULL DEFAULT 'tenant',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS rooms (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NULL, name VARCHAR(160) NOT NULL,
 headline VARCHAR(100) NULL, address VARCHAR(255) NOT NULL, area VARCHAR(100) NOT NULL DEFAULT 'Kebon Jeruk', gender ENUM('Putra','Putri','Campur') NOT NULL DEFAULT 'Campur',
 price INT UNSIGNED NOT NULL, available_rooms SMALLINT UNSIGNED NOT NULL DEFAULT 1, facilities TEXT NULL,
 description TEXT NULL, photo VARCHAR(255) NULL, status ENUM('pending','active','rejected') NOT NULL DEFAULT 'pending',
 is_sample TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_room_owner FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE SET NULL, INDEX idx_room_search(status,area,price)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS room_photos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id BIGINT UNSIGNED NOT NULL,
 category ENUM('front','bedroom','bathroom','pantry','facility','other') NOT NULL DEFAULT 'other',
 photo_path VARCHAR(255) NOT NULL, description VARCHAR(180) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_room_photos_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE, INDEX idx_room_photos_room(room_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS survey_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id BIGINT UNSIGNED NOT NULL, tenant_user_id BIGINT UNSIGNED NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(25) NOT NULL,
 survey_date DATE NOT NULL, status ENUM('new','contacted','visited','rented','cancelled') NOT NULL DEFAULT 'new', referral_code CHAR(36) NOT NULL UNIQUE,
 owner_confirmed TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_survey_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE, CONSTRAINT fk_survey_tenant FOREIGN KEY(tenant_user_id) REFERENCES users(id) ON DELETE SET NULL, INDEX idx_survey_status(status), INDEX idx_survey_tenant(tenant_user_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS rentals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, survey_id BIGINT UNSIGNED NOT NULL UNIQUE, room_id BIGINT UNSIGNED NOT NULL,
 owner_id BIGINT UNSIGNED NULL, tenant_name VARCHAR(120) NOT NULL, success_fee INT UNSIGNED NOT NULL DEFAULT 100000,
 payment_status ENUM('unpaid','paid','waived') NOT NULL DEFAULT 'unpaid', rented_at DATE NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(survey_id) REFERENCES survey_requests(id), FOREIGN KEY(room_id) REFERENCES rooms(id), FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reviews (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, rental_id BIGINT UNSIGNED NOT NULL UNIQUE, reviewer_name VARCHAR(120) NOT NULL,
 rating TINYINT UNSIGNED NOT NULL, review_text TEXT NOT NULL, status ENUM('pending','published','hidden') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(rental_id) REFERENCES rentals(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL, action VARCHAR(120) NOT NULL, detail TEXT NULL,
 ip_address VARCHAR(45) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
INSERT INTO rooms(name,headline,address,area,gender,price,available_rooms,facilities,description,status,is_sample)
SELECT 'Kost Melati (Contoh)','Kost nyaman dan praktis di Kebon Jeruk','Kebon Jeruk, Jakarta Barat','Kebon Jeruk','Putri',1500000,2,'AC, Kamar mandi dalam, Wi-Fi, CCTV','Data contoh untuk uji coba. Ganti dengan informasi properti sebenarnya.','active',1
WHERE NOT EXISTS(SELECT 1 FROM rooms WHERE name='Kost Melati (Contoh)');
INSERT INTO rooms(name,headline,address,area,gender,price,available_rooms,facilities,description,status,is_sample)
SELECT 'Kost Jeruk Manis (Contoh)','Pilihan kost simpel dekat aktivitas harian','Kebon Jeruk, Jakarta Barat','Kebon Jeruk','Campur',1100000,4,'Wi-Fi, Dapur, Parkir motor','Data contoh untuk uji coba.','active',1
WHERE NOT EXISTS(SELECT 1 FROM rooms WHERE name='Kost Jeruk Manis (Contoh)');

CREATE TABLE IF NOT EXISTS comments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 rating TINYINT UNSIGNED NULL, body VARCHAR(1000) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_komen(room_id,user_id),
 FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS password_resets (
 user_id BIGINT UNSIGNED PRIMARY KEY, code_hash VARCHAR(255) NULL, expires_at DATETIME NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE OR REPLACE VIEW v_rating AS
 SELECT rt.room_id, rv.rating FROM reviews rv JOIN rentals rt ON rt.id=rv.rental_id WHERE rv.status='published'
 UNION ALL SELECT room_id, rating FROM comments WHERE rating IS NOT NULL;
