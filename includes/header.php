<?php
/**
 * includes/header.php
 * Sebelum require, isi dulu di halaman:
 *   $judul_halaman = 'Dashboard';
 *   $menu_aktif    = 'dashboard';   // harus sama dengan kunci di sidebar.php
 */
require_once __DIR__ . '/init.php';

$judul_halaman = $judul_halaman ?? 'Halaman';
$menu_aktif    = $menu_aktif ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul_halaman) ?> - Restok SPK</title>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
<div class="app">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="overlay" id="overlay"></div>

    <main class="content">
        <header class="topbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Buka menu">&#9776;</button>
            <h1><?= e($judul_halaman) ?></h1>
            <?php if ($aktif = perhitungan_aktif()): ?>
                <a class="badge-aktif" href="<?= url('perhitungan.php') ?>" title="Perhitungan yang sedang dikerjakan">
                    <?= e($aktif['kode_perhitungan']) ?> &middot; <?= e(label_status($aktif['status'])) ?>
                </a>
            <?php endif; ?>
        </header>

        <?php if ($flash = flash_ambil()): ?>
            <div class="alert <?= $flash['tipe'] === 'ok' ? 'alert-ok' : 'alert-gagal' ?>">
                <?= e($flash['pesan']) ?>
            </div>
        <?php endif; ?>
