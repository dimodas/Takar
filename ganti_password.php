<?php
require __DIR__ . '/includes/init.php';

$error = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect('ganti_password.php');
    }
    $lama = (string)($_POST['password_lama'] ?? '');
    $baru = (string)($_POST['password_baru'] ?? '');
    $konf = (string)($_POST['konfirmasi'] ?? '');
    $user = pengguna_login();

    $st = db()->prepare('SELECT password FROM users WHERE id = :id');
    $st->execute([':id' => $user['id']]);
    $hashLama = (string)$st->fetchColumn();

    if ($lama === '' || !password_verify($lama, $hashLama)) {
        $error['password_lama'] = 'Kata sandi saat ini salah.';
    }
    if ($msg = periksa_kata_sandi_baru($baru, $user['username'])) {
        $error['password_baru'] = $msg;
    } elseif ($baru === $lama) {
        $error['password_baru'] = 'Kata sandi baru harus berbeda dari yang lama.';
    }
    if ($konf !== $baru) {
        $error['konfirmasi'] = 'Konfirmasi tidak sama dengan kata sandi baru.';
    }

    if (!$error) {
        $hashBaru = password_hash($baru, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password = :p WHERE id = :id')->execute([':p' => $hashBaru, ':id' => $user['id']]);

        // Sesi ini tetap masuk; sesi di perangkat lain otomatis tidak berlaku lagi (stempel berubah)
        session_regenerate_id(true);
        $_SESSION['stamp'] = hash('sha256', $hashBaru);
        unset($_SESSION['pw_bawaan']);
        flash_set('ok', 'Kata sandi berhasil diganti. Sesi di perangkat lain telah dikeluarkan.');
        redirect('dashboard.php');
    }
}

$judul_halaman = 'Ganti Kata Sandi';
$menu_aktif    = 'ganti_password';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:520px">
    <h2>Ganti Kata Sandi</h2>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <?php foreach (['password_lama' => ['Kata sandi saat ini', 'current-password'],
                        'password_baru' => ['Kata sandi baru', 'new-password'],
                        'konfirmasi'    => ['Ulangi kata sandi baru', 'new-password']] as $nama => [$label, $ac]): ?>
            <div class="<?= isset($error[$nama]) ? 'bidang-error' : '' ?>" style="margin-bottom:14px">
                <label for="<?= $nama ?>"><?= e($label) ?></label>
                <input type="password" id="<?= $nama ?>" name="<?= $nama ?>" maxlength="200" autocomplete="<?= $ac ?>">
                <?php if (isset($error[$nama])): ?><div class="pesan-error"><?= e($error[$nama]) ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <p class="kosong">Minimal 8 karakter dan tidak boleh sama dengan username atau kata sandi bawaan.</p>
        <div class="form-aksi"><button class="btn" type="submit">Simpan Kata Sandi</button>
            <a class="btn btn-garis" href="<?= url('dashboard.php') ?>">Batal</a></div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
