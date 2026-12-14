-- ==================================================
-- SKEMA DATABASE SPK RESTOK BAHAN BAKU (AHP-TOPSIS)
-- Revisi dari skema awal. Butuh MySQL 8.0.16+ agar CHECK aktif.
-- ==================================================
CREATE DATABASE IF NOT EXISTS spk_restok_umkm
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE spk_restok_umkm;

-- Hapus tabel lama (urutan terbalik dari pembuatan).
-- HANYA untuk tahap belajar/data dummy. Hapus blok ini bila sudah ada data asli.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS percobaan_login;
DROP TABLE IF EXISTS hasil_topsis;
DROP TABLE IF EXISTS bobot_ahp;
DROP TABLE IF EXISTS data_penilaian;
DROP TABLE IF EXISTS penilaian_alternatif;
DROP TABLE IF EXISTS perbandingan_ahp;
DROP TABLE IF EXISTS perhitungan;
DROP TABLE IF EXISTS kriteria;
DROP TABLE IF EXISTS bahan_baku;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;


-- ==================================================
-- TABEL 1: USERS
-- ==================================================
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,              -- isi dengan hash, bukan teks biasa
    role ENUM('owner', 'staff') NOT NULL DEFAULT 'staff',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 2: BAHAN BAKU
-- stok_saat_ini, pemakaian_harian, lead_time_hari DIHAPUS
-- (pindah ke data_penilaian karena berubah tiap perhitungan)
-- ==================================================
CREATE TABLE bahan_baku (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_bahan VARCHAR(20) NOT NULL UNIQUE,
    nama_bahan VARCHAR(100) NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    stok_minimum DECIMAL(12,2) NOT NULL DEFAULT 1,   -- nilai bawaan untuk form penilaian
    status_aktif TINYINT(1) NOT NULL DEFAULT 1,      -- 1 aktif, 0 nonaktif (jangan di-DELETE)
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT chk_bahan_stok_min CHECK (stok_minimum > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 3: KRITERIA
-- ==================================================
CREATE TABLE kriteria (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_kriteria VARCHAR(10) NOT NULL UNIQUE,
    nama_kriteria VARCHAR(100) NOT NULL,
    atribut ENUM('benefit', 'cost') NOT NULL,
    deskripsi TEXT NULL,                             -- definisi operasional
    satuan_ukur VARCHAR(30) NULL,                    -- %, hari, Rupiah, skala 1-5
    urutan TINYINT UNSIGNED NOT NULL UNIQUE,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 4: PERHITUNGAN
-- lambda_max, ci, cr boleh NULL: baru terisi setelah AHP dihitung
-- ==================================================
CREATE TABLE perhitungan (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_perhitungan VARCHAR(30) NOT NULL UNIQUE,
    tanggal DATE NOT NULL,
    dibuat_oleh INT UNSIGNED NOT NULL,
    lambda_max DECIMAL(12,6) NULL,
    ci DECIMAL(12,6) NULL,
    cr DECIMAL(12,6) NULL,
    status ENUM('draft', 'ahp_selesai', 'selesai') NOT NULL DEFAULT 'draft',
    catatan TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_perhitungan_user
        FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 5: PERBANDINGAN AHP (hanya segitiga atas, 10 baris untuk 5 kriteria)
-- ==================================================
CREATE TABLE perbandingan_ahp (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perhitungan_id INT UNSIGNED NOT NULL,
    kriteria_i_id INT UNSIGNED NOT NULL,
    kriteria_j_id INT UNSIGNED NOT NULL,
    nilai_perbandingan DECIMAL(6,4) NOT NULL,

    UNIQUE KEY unik_perbandingan (perhitungan_id, kriteria_i_id, kriteria_j_id),

    CONSTRAINT chk_ahp_nilai CHECK (nilai_perbandingan BETWEEN 0.1111 AND 9),
    CONSTRAINT chk_ahp_beda CHECK (kriteria_i_id <> kriteria_j_id),

    CONSTRAINT fk_ahp_perhitungan
        FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_ahp_kriteria_i
        FOREIGN KEY (kriteria_i_id) REFERENCES kriteria(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_ahp_kriteria_j
        FOREIGN KEY (kriteria_j_id) REFERENCES kriteria(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 6: BOBOT AHP (BARU)
-- ==================================================
CREATE TABLE bobot_ahp (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perhitungan_id INT UNSIGNED NOT NULL,
    kriteria_id INT UNSIGNED NOT NULL,
    bobot DECIMAL(8,6) NOT NULL,

    UNIQUE KEY unik_bobot (perhitungan_id, kriteria_id),

    CONSTRAINT chk_bobot CHECK (bobot BETWEEN 0 AND 1),

    CONSTRAINT fk_bobot_perhitungan
        FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_bobot_kriteria
        FOREIGN KEY (kriteria_id) REFERENCES kriteria(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 7: DATA PENILAIAN (BARU) - data mentah dari form
-- ==================================================
CREATE TABLE data_penilaian (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perhitungan_id INT UNSIGNED NOT NULL,
    bahan_baku_id INT UNSIGNED NOT NULL,
    stok_tersedia DECIMAL(12,2) NOT NULL,
    stok_minimum DECIMAL(12,2) NOT NULL,             -- salinan, supaya riwayat tidak berubah
    pemakaian_harian DECIMAL(12,2) NOT NULL,
    harga_satuan DECIMAL(14,2) NOT NULL,
    rencana_pembelian DECIMAL(12,2) NOT NULL,
    kepentingan TINYINT UNSIGNED NOT NULL,           -- skala 1-5

    UNIQUE KEY unik_data_penilaian (perhitungan_id, bahan_baku_id),

    CONSTRAINT chk_dp_stok CHECK (stok_tersedia >= 0),
    CONSTRAINT chk_dp_stok_min CHECK (stok_minimum > 0),
    CONSTRAINT chk_dp_pakai CHECK (pemakaian_harian > 0),
    CONSTRAINT chk_dp_harga CHECK (harga_satuan >= 0),
    CONSTRAINT chk_dp_rencana CHECK (rencana_pembelian >= 0),
    CONSTRAINT chk_dp_penting CHECK (kepentingan BETWEEN 1 AND 5),

    CONSTRAINT fk_dp_perhitungan
        FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_dp_bahan
        FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 8: PENILAIAN ALTERNATIF - nilai C1-C5 hasil hitung
-- ==================================================
CREATE TABLE penilaian_alternatif (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perhitungan_id INT UNSIGNED NOT NULL,
    bahan_baku_id INT UNSIGNED NOT NULL,
    kriteria_id INT UNSIGNED NOT NULL,
    nilai DECIMAL(18,4) NOT NULL,

    UNIQUE KEY unik_penilaian (perhitungan_id, bahan_baku_id, kriteria_id),

    CONSTRAINT fk_pa_perhitungan
        FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_pa_bahan
        FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_pa_kriteria
        FOREIGN KEY (kriteria_id) REFERENCES kriteria(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 9: HASIL TOPSIS (BARU)
-- ==================================================
CREATE TABLE hasil_topsis (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perhitungan_id INT UNSIGNED NOT NULL,
    bahan_baku_id INT UNSIGNED NOT NULL,
    d_plus DECIMAL(10,6) NOT NULL,
    d_minus DECIMAL(10,6) NOT NULL,
    nilai_preferensi DECIMAL(10,6) NOT NULL,
    ranking SMALLINT UNSIGNED NOT NULL,

    UNIQUE KEY unik_hasil_bahan (perhitungan_id, bahan_baku_id),
    UNIQUE KEY unik_hasil_rank (perhitungan_id, ranking),

    CONSTRAINT chk_hasil_pref CHECK (nilai_preferensi BETWEEN 0 AND 1),

    CONSTRAINT fk_hasil_perhitungan
        FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_hasil_bahan
        FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- TABEL 10: PERCOBAAN LOGIN GAGAL (pembatas serangan tebak kata sandi)
-- ==================================================
CREATE TABLE percobaan_login (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pl_username_waktu (username, waktu),
    KEY idx_pl_ip_waktu (ip, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================================================
-- PEMERIKSAAN
-- ==================================================
SHOW TABLES;
DESCRIBE data_penilaian;   -- ganti nama tabel untuk memeriksa tabel lain
