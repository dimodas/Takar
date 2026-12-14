<?php
/**
 * lib/db.php - koneksi database (PDO)
 * Dipakai di semua halaman: require_once __DIR__ . '/lib/db.php';
 * Lalu panggil db() setiap butuh koneksi.
 */

// ---- Pengaturan (sesuaikan dengan XAMPP/Laragon Anda) ----
const DB_HOST = 'localhost';
const DB_PORT = 3306;
const DB_NAME = 'spk_restok_umkm';
const DB_USER = 'root';
const DB_PASS = '';          // XAMPP bawaan: kosong

function db(): PDO
{
    // static = koneksi dibuat sekali saja lalu dipakai ulang
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            DB_HOST, DB_PORT, DB_NAME
        );

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // error jadi exception
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // hasil berupa array asosiatif
                PDO::ATTR_EMULATE_PREPARES   => false,                  // prepared statement asli
            ]);
        } catch (PDOException $e) {
            // Jangan tampilkan detail error ke pengguna di versi final.
            error_log('Koneksi DB gagal: ' . $e->getMessage());
            http_response_code(500);
            exit('Tidak dapat terhubung ke database. Periksa pengaturan di lib/db.php.');
        }
    }

    return $pdo;
}
