<?php
require __DIR__ . '/includes/init.php';

// Keluar harus lewat POST + CSRF: tautan atau gambar di situs lain tidak boleh bisa mengeluarkan pengguna
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    sesi_hancurkan();
    mulai_sesi();
    flash_set('ok', 'Anda telah keluar.');
    redirect('login.php');
}
redirect('dashboard.php');
