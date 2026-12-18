USE db_kost;
-- Jalankan satu kali pada database KostKu yang sudah digunakan.
-- Menambahkan relasi pengajuan survei ke akun penyewa tanpa menghapus data lama.
ALTER TABLE survey_requests ADD COLUMN tenant_user_id BIGINT UNSIGNED NULL AFTER room_id;
ALTER TABLE survey_requests ADD CONSTRAINT fk_survey_tenant FOREIGN KEY (tenant_user_id) REFERENCES users(id) ON DELETE SET NULL;
CREATE INDEX idx_survey_tenant ON survey_requests(tenant_user_id);
