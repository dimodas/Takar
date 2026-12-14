<?php
/**
 * includes/init.php
 * Dimuat paling awal di setiap halaman: koneksi, fungsi bantu, sesi, dan pemeriksaan login.
 * Halaman yang memproses form (POST) wajib me-require file ini SEBELUM header.php,
 * karena redirect hanya bisa dilakukan sebelum ada HTML yang dikirim.
 * Halaman publik (hanya login.php) harus menulis define('HALAMAN_PUBLIK', true) sebelum memuat file ini.
 */
date_default_timezone_set('Asia/Makassar');   // WITA

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/auth.php';

mulai_sesi();

if (!defined('HALAMAN_PUBLIK')) {
    wajib_login();
}
