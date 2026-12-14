<?php
define('HALAMAN_PUBLIK', true);
require __DIR__ . '/includes/init.php';

if (pengguna_login()) {
    redirect('dashboard.php');
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $username = substr(trim((string)($_POST['username'] ?? '')), 0, 50);
        $hasil = proses_login($username, (string)($_POST['password'] ?? ''));
        if ($hasil['ok']) {
            // Kembali ke halaman yang semula dituju (sudah divalidasi saat disimpan), bila ada
            $tujuan = (string)($_SESSION['tujuan'] ?? '');
            unset($_SESSION['tujuan']);
            if (!preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $tujuan) || $tujuan === 'login.php') {
                $tujuan = 'dashboard.php';
            }
            redirect($tujuan);
        }
        $error = $hasil['pesan'];
    }
}
$flash = flash_ambil();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk</title>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body class="halaman-login">
    <main class="login-kotak">
        <div class="brand" style="padding:0 0 18px">
            <span class="brand-ikon">&#9749;</span>
            <div><strong style="color:var(--navy)">TAKAR</strong>
                <small style="color:var(--muted)"><?= e(NAMA_USAHA) ?></small></div>
        </div>
        <h1>Masuk</h1>
        <p class="kosong" style="margin-top:0">Sistem pendukung keputusan prioritas restok bahan baku.</p>

        <?php if ($flash): ?>
            <div class="alert <?= $flash['tipe'] === 'ok' ? 'alert-ok' : 'alert-gagal' ?>"><?= e($flash['pesan']) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-gagal"><?= e($error) ?></div><?php endif; ?>

        <form method="post" autocomplete="on">
            <?= csrf_field() ?>
            <div style="margin-bottom:14px">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="50" autocomplete="username"
                       value="<?= e($username) ?>" autofocus>
            </div>
            <div style="margin-bottom:18px">
                <label for="password">Kata sandi</label>
                <input type="password" id="password" name="password" maxlength="200" autocomplete="current-password">
            </div>
            <button class="btn" type="submit" style="width:100%">Masuk</button>
        </form>
    </main>
</body>
</html>
