-- ==================================================
-- MIGRASI: tabel pembatas percobaan login
-- Jalankan SEKALI pada database yang sudah ada (tidak menghapus data apa pun).
-- Instalasi baru cukup menjalankan skema.sql.
-- ==================================================
USE spk_restok_umkm;

CREATE TABLE IF NOT EXISTS percobaan_login (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pl_username_waktu (username, waktu),
    KEY idx_pl_ip_waktu (ip, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Opsional: akun staf contoh (kata sandi: staff123, WAJIB diganti setelah masuk).
-- Hapus tanda komentar bila ingin memakainya.
-- INSERT INTO users (nama, username, password, role)
-- SELECT 'Staf Gudang', 'staff', '$2y$10$gqDZeB2JRJKl8v3m0l4O5eABef5IyLwQ11POs8AZ.LLJlzSLBUWmi', 'staff'
-- WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'staff');
