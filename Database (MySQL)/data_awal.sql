-- ==================================================
-- DATA AWAL MENGGUNAKAN WAWANCARA RINGKAS DARI SALAH SATU UMKM
-- ==================================================
USE spk_restok_umkm;

-- --------------------------------------------------
-- 1. USERS
-- Ganti nilai password di bawah dengan hash dari password_hash() PHP.
-- Hash di bawah ini = password "owner123" (hanya untuk belajar).
-- --------------------------------------------------
INSERT INTO users (nama, username, password, role) VALUES
('Owner Kopi Begadang', 'owner', '$2y$10$aNSPpR3KwG8FZBXS/RuHIe7Ma2h/BDbUX7Uc7TBx4EQl3n5jNuByO', 'owner');

-- --------------------------------------------------
-- 2. BAHAN BAKU
-- --------------------------------------------------
INSERT INTO bahan_baku (kode_bahan, nama_bahan, kategori, satuan, stok_minimum) VALUES
('A01', 'Susu UHT',      'Minuman', 'liter', 10),
('A02', 'Krimer',        'Minuman', 'kg',      2),
('A03', 'Cup dan tutup', 'Kemasan', 'pcs',   300),
('A04', 'Sosis',         'Makanan', 'kg',      3),
('A05', 'Biji kopi',     'Minuman', 'kg',      3);

-- --------------------------------------------------
-- 3. KRITERIA
-- --------------------------------------------------
INSERT INTO kriteria (kode_kriteria, nama_kriteria, atribut, deskripsi, satuan_ukur, urutan) VALUES
('C1', 'Ketersediaan stok',       'cost',    'Stok tersedia / stok minimum x 100%',          '%',         1),
('C2', 'Tingkat pemakaian',       'benefit', 'Rata-rata pemakaian bahan baku per hari',       'per hari',  2),
('C3', 'Ketahanan stok',          'cost',    'Stok tersedia / rata-rata pemakaian harian',    'hari',      3),
('C4', 'Biaya pengadaan',         'cost',    'Harga satuan x jumlah rencana pembelian',       'Rupiah',    4),
('C5', 'Kepentingan operasional', 'benefit', 'Penilaian owner skala 1-5 berdasarkan dampak',  'skala 1-5', 5);

-- --------------------------------------------------
-- 4. PERHITUNGAN (satu contoh yang sudah selesai)
-- --------------------------------------------------
INSERT INTO perhitungan
    (kode_perhitungan, tanggal, dibuat_oleh, lambda_max, ci, cr, status, catatan)
VALUES
    ('P-20261205-001', '2026-12-05', 1, 5.091700, 0.022900, 0.020500, 'selesai',
     'Contoh perhitungan dummy');

-- --------------------------------------------------
-- 5. PERBANDINGAN AHP (segitiga atas; kriteria id 1-5 = C1-C5)
-- --------------------------------------------------
INSERT INTO perbandingan_ahp (perhitungan_id, kriteria_i_id, kriteria_j_id, nilai_perbandingan) VALUES
(1, 1, 2, 2.0000),
(1, 1, 3, 0.5000),
(1, 1, 4, 3.0000),
(1, 1, 5, 0.5000),
(1, 2, 3, 0.3333),
(1, 2, 4, 2.0000),
(1, 2, 5, 0.5000),
(1, 3, 4, 4.0000),
(1, 3, 5, 2.0000),
(1, 4, 5, 0.3333);

-- --------------------------------------------------
-- 6. BOBOT AHP
-- --------------------------------------------------
INSERT INTO bobot_ahp (perhitungan_id, kriteria_id, bobot) VALUES
(1, 1, 0.189285),
(1, 2, 0.120325),
(1, 3, 0.370425),
(1, 4, 0.073317),
(1, 5, 0.246648);

-- --------------------------------------------------
-- 7. DATA PENILAIAN (data mentah dari form)
-- urutan kolom: perhitungan, bahan, stok, stok_min, pakai/hari, harga, rencana, kepentingan
-- --------------------------------------------------
INSERT INTO data_penilaian
    (perhitungan_id, bahan_baku_id, stok_tersedia, stok_minimum, pemakaian_harian,
     harga_satuan, rencana_pembelian, kepentingan)
VALUES
(1, 1,  12,  10,   8.00,  18000,   30, 5),   -- Susu UHT
(1, 2,   3,   2,   1.50,  65000,    5, 3),   -- Krimer
(1, 3, 400, 300, 120.00,    700, 1000, 5),   -- Cup dan tutup
(1, 4,   2,   3,   1.00,  55000,    5, 2),   -- Sosis
(1, 5,   4,   3,   2.00, 120000,    6, 5);   -- Biji kopi

-- --------------------------------------------------
-- 8. PENILAIAN ALTERNATIF (nilai C1-C5 hasil hitung; 5 bahan x 5 kriteria)
-- --------------------------------------------------
INSERT INTO penilaian_alternatif (perhitungan_id, bahan_baku_id, kriteria_id, nilai) VALUES
-- Susu UHT
(1, 1, 1,    120.0000), (1, 1, 2,      8.0000), (1, 1, 3,    1.5000), (1, 1, 4,  540000.0000), (1, 1, 5, 5.0000),
-- Krimer
(1, 2, 1,    150.0000), (1, 2, 2,      1.5000), (1, 2, 3,    2.0000), (1, 2, 4,  325000.0000), (1, 2, 5, 3.0000),
-- Cup dan tutup
(1, 3, 1,    133.3333), (1, 3, 2,    120.0000), (1, 3, 3,    3.3333), (1, 3, 4,  700000.0000), (1, 3, 5, 5.0000),
-- Sosis
(1, 4, 1,     66.6667), (1, 4, 2,      1.0000), (1, 4, 3,    2.0000), (1, 4, 4,  275000.0000), (1, 4, 5, 2.0000),
-- Biji kopi
(1, 5, 1,    133.3333), (1, 5, 2,      2.0000), (1, 5, 3,    2.0000), (1, 5, 4,  720000.0000), (1, 5, 5, 5.0000);

-- --------------------------------------------------
-- 9. HASIL TOPSIS (sudah terurut menurut ranking)
-- --------------------------------------------------
INSERT INTO hasil_topsis
    (perhitungan_id, bahan_baku_id, d_plus, d_minus, nilai_preferensi, ranking)
VALUES
(1, 1, 0.118900, 0.158100, 0.570800, 1),   -- Susu UHT
(1, 3, 0.144600, 0.143200, 0.497600, 2),   -- Cup dan tutup
(1, 5, 0.134400, 0.126400, 0.484600, 3),   -- Biji kopi
(1, 4, 0.147500, 0.116500, 0.441400, 4),   -- Sosis
(1, 2, 0.146300, 0.104300, 0.416100, 5);   -- Krimer

-- --------------------------------------------------
-- PEMERIKSAAN: ranking dengan nama bahan (harus urut Susu UHT ... Krimer)
-- --------------------------------------------------
SELECT h.ranking, b.nama_bahan, h.nilai_preferensi
FROM hasil_topsis h
JOIN bahan_baku b ON b.id = h.bahan_baku_id
WHERE h.perhitungan_id = 1
ORDER BY h.ranking;
