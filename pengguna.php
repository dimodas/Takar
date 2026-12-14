<?php
require __DIR__ . '/includes/init.php';
wajib_owner();

$error = [];
$form  = ['nama' => '', 'username' => '', 'role' => 'staff'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect('pengguna.php');
    }
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $form['nama']     = trim((string)($_POST['nama'] ?? ''));
        $form['username'] = strtolower(trim((string)($_POST['username'] ?? '')));
        $form['role']     = (string)($_POST['role'] ?? '');
        $password         = (string)($_POST['password'] ?? '');

        if ($form['nama'] === '' || panjang($form['nama']) > 100) $error['nama'] = 'Nama wajib diisi (maksimal 100 karakter).';
        if (!preg_match('/^[a-z0-9_.]{3,30}$/', $form['username'])) {
            $error['username'] = 'Username 3-30 karakter: huruf kecil, angka, titik, atau garis bawah.';
        }
        if (!in_array($form['role'], ['owner', 'staff'], true)) $error['role'] = 'Peran tidak valid.';
        if ($msg = periksa_kata_sandi_baru($password, $form['username'])) $error['password'] = $msg;

        if (!$error) {
            try {
                db()->prepare('INSERT INTO users (nama, username, password, role) VALUES (:n, :u, :p, :r)')
                    ->execute([':n' => $form['nama'], ':u' => $form['username'],
                               ':p' => password_hash($password, PASSWORD_DEFAULT), ':r' => $form['role']]);
                flash_set('ok', 'Pengguna ' . $form['username'] . ' ditambahkan. Minta ia mengganti kata sandi setelah masuk.');
                redirect('pengguna.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') $error['username'] = 'Username sudah dipakai.';
                else { error_log('Tambah pengguna gagal: ' . $ex->getMessage()); $error['umum'] = 'Terjadi kesalahan. Coba lagi.'; }
            }
        }
    }

    if ($aksi === 'reset') {
        $id = (int)($_POST['id'] ?? 0);
        $password = (string)($_POST['password'] ?? '');
        $st = db()->prepare('SELECT username FROM users WHERE id = :id');
        $st->execute([':id' => $id]);
        $username = $st->fetchColumn();
        if ($username === false) {
            flash_set('gagal', 'Pengguna tidak ditemukan.');
        } elseif ($msg = periksa_kata_sandi_baru($password, (string)$username)) {
            flash_set('gagal', 'Kata sandi tidak diubah: ' . $msg);
        } else {
            db()->prepare('UPDATE users SET password = :p WHERE id = :id')
                ->execute([':p' => password_hash($password, PASSWORD_DEFAULT), ':id' => $id]);
            db()->prepare('DELETE FROM percobaan_login WHERE username = :u')->execute([':u' => $username]);   // buka blokir
            // Bila owner mereset dirinya sendiri, sesi ini harus ikut diperbarui
            if ($id === pengguna_saat_ini()) {
                $_SESSION['stamp'] = hash('sha256', (string)db()->query('SELECT password FROM users WHERE id = ' . $id)->fetchColumn());
            }
            flash_set('ok', 'Kata sandi ' . $username . ' diatur ulang. Sesinya di perangkat lain otomatis keluar.');
        }
        redirect('pengguna.php');
    }
}

$daftar = db()->query('SELECT id, nama, username, role, created_at FROM users ORDER BY id')->fetchAll();

$judul_halaman = 'Kelola Pengguna';
$menu_aktif    = 'pengguna';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="margin-bottom:16px">
    <h2>Daftar Pengguna</h2>
    <div class="tabel-wrap"><table>
        <tr><th>Nama</th><th>Username</th><th>Peran</th><th>Dibuat</th><th>Atur ulang kata sandi</th></tr>
        <?php foreach ($daftar as $u): ?>
            <tr>
                <td><?= e($u['nama']) ?> <?= (int)$u['id'] === pengguna_saat_ini() ? '<span class="lencana info">Anda</span>' : '' ?></td>
                <td><?= e($u['username']) ?></td>
                <td><span class="lencana <?= $u['role'] === 'owner' ? 'info' : 'off' ?>"><?= e(ucfirst($u['role'])) ?></span></td>
                <td><?= e(substr($u['created_at'], 0, 10)) ?></td>
                <td>
                    <form method="post" class="aksi" onsubmit="return confirm('Atur ulang kata sandi pengguna ini?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="reset">
                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                        <input type="password" name="password" placeholder="Kata sandi baru" maxlength="72"
                               autocomplete="new-password" style="width:170px" aria-label="Kata sandi baru untuk <?= e($u['username']) ?>">
                        <button class="btn btn-kecil btn-garis" type="submit">Atur</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table></div>
    <p class="kosong">Akun tidak dihapus agar riwayat perhitungan tetap mencatat pembuatnya.</p>
</div>

<div class="card" style="max-width:640px">
    <h2>Tambah Pengguna</h2>
    <?php if (isset($error['umum'])): ?><div class="alert alert-gagal"><?= e($error['umum']) ?></div><?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tambah">
        <div class="form-grid">
            <div class="<?= isset($error['nama']) ? 'bidang-error' : '' ?>">
                <label for="nama">Nama</label>
                <input type="text" id="nama" name="nama" maxlength="100" value="<?= e($form['nama']) ?>">
                <?php if (isset($error['nama'])): ?><div class="pesan-error"><?= e($error['nama']) ?></div><?php endif; ?>
            </div>
            <div class="<?= isset($error['username']) ? 'bidang-error' : '' ?>">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="30" value="<?= e($form['username']) ?>" autocomplete="off">
                <?php if (isset($error['username'])): ?><div class="pesan-error"><?= e($error['username']) ?></div><?php endif; ?>
            </div>
            <div class="<?= isset($error['role']) ? 'bidang-error' : '' ?>">
                <label for="role">Peran</label>
                <select id="role" name="role">
                    <option value="staff" <?= $form['role'] === 'staff' ? 'selected' : '' ?>>Staf (input data stok)</option>
                    <option value="owner" <?= $form['role'] === 'owner' ? 'selected' : '' ?>>Owner (akses penuh)</option>
                </select>
                <?php if (isset($error['role'])): ?><div class="pesan-error"><?= e($error['role']) ?></div><?php endif; ?>
            </div>
            <div class="<?= isset($error['password']) ? 'bidang-error' : '' ?>">
                <label for="password">Kata sandi awal</label>
                <input type="password" id="password" name="password" maxlength="72" autocomplete="new-password">
                <?php if (isset($error['password'])): ?><div class="pesan-error"><?= e($error['password']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-aksi"><button class="btn" type="submit">Tambah Pengguna</button></div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
