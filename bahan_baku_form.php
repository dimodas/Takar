<?php
require __DIR__ . '/includes/init.php';
wajib_owner();   // tambah/ubah bahan baku hanya untuk owner

$id    = (int)($_GET['id'] ?? 0);          // 0 = tambah baru, >0 = ubah
$ubah  = $id > 0;
$error = [];

$data = [
    'kode_bahan' => '', 'nama_bahan' => '', 'kategori' => '',
    'satuan' => '', 'stok_minimum' => '',
];

// Mode ubah: ambil data lama
if ($ubah) {
    $stmt = db()->prepare('SELECT kode_bahan, nama_bahan, kategori, satuan, stok_minimum
                           FROM bahan_baku WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        flash_set('gagal', 'Bahan baku tidak ditemukan.');
        redirect('bahan_baku.php');
    }
    $data = $row;
    $data['stok_minimum'] = angka_ke_input($row['stok_minimum']);
}

// ---- Proses simpan ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect('bahan_baku.php');
    }

    foreach ($data as $kolom => $_) {
        $data[$kolom] = trim((string)($_POST[$kolom] ?? ''));
    }

    // Validasi (di sisi server, wajib, jangan hanya mengandalkan browser)
    if ($data['kode_bahan'] === '') {
        $error['kode_bahan'] = 'Kode wajib diisi.';
    } elseif (!preg_match('/^[A-Za-z0-9_-]{1,20}$/', $data['kode_bahan'])) {
        $error['kode_bahan'] = 'Kode maksimal 20 karakter: huruf, angka, strip, atau garis bawah.';
    }
    if ($data['nama_bahan'] === '' || panjang($data['nama_bahan']) > 100) {
        $error['nama_bahan'] = 'Nama wajib diisi (maksimal 100 karakter).';
    }
    if ($data['kategori'] === '' || panjang($data['kategori']) > 50) {
        $error['kategori'] = 'Kategori wajib diisi (maksimal 50 karakter).';
    }
    if ($data['satuan'] === '' || panjang($data['satuan']) > 20) {
        $error['satuan'] = 'Satuan wajib diisi (maksimal 20 karakter).';
    }
    $stok_min = angka_dari_input($data['stok_minimum']);
    if ($stok_min === null || $stok_min <= 0 || $stok_min > 9999999999.99) {
        $error['stok_minimum'] = 'Stok minimum harus angka lebih dari 0. Pakai koma untuk desimal, tanpa pemisah ribuan.';
    }

    if (!$error) {
        try {
            if ($ubah) {
                $stmt = db()->prepare(
                    'UPDATE bahan_baku
                     SET kode_bahan = :kode, nama_bahan = :nama, kategori = :kat,
                         satuan = :sat, stok_minimum = :smin
                     WHERE id = :id'
                );
                $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            } else {
                $stmt = db()->prepare(
                    'INSERT INTO bahan_baku (kode_bahan, nama_bahan, kategori, satuan, stok_minimum)
                     VALUES (:kode, :nama, :kat, :sat, :smin)'
                );
            }
            $stmt->bindValue(':kode', $data['kode_bahan']);
            $stmt->bindValue(':nama', $data['nama_bahan']);
            $stmt->bindValue(':kat',  $data['kategori']);
            $stmt->bindValue(':sat',  $data['satuan']);
            $stmt->bindValue(':smin', $stok_min);
            $stmt->execute();

            flash_set('ok', $ubah ? 'Bahan baku berhasil diperbarui.' : 'Bahan baku berhasil ditambahkan.');
            redirect('bahan_baku.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {          // pelanggaran UNIQUE
                $error['kode_bahan'] = 'Kode sudah dipakai bahan lain.';
            } else {
                error_log('Simpan bahan baku gagal: ' . $ex->getMessage());
                $error['umum'] = 'Terjadi kesalahan saat menyimpan. Coba lagi.';
            }
        }
    }
}

$judul_halaman = $ubah ? 'Ubah Bahan Baku' : 'Tambah Bahan Baku';
$menu_aktif    = 'bahan';
require __DIR__ . '/includes/header.php';

// Saran isian (boleh tetap mengetik nilai lain)
$kategori_saran = ['Minuman', 'Makanan', 'Kemasan'];
$satuan_saran   = ['liter', 'kg', 'gram', 'ml', 'pcs', 'pak', 'pouch','botol'];
?>

<div class="card">
    <?php if (isset($error['umum'])): ?>
        <div class="alert alert-gagal"><?= e($error['umum']) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="<?= isset($error['kode_bahan']) ? 'bidang-error' : '' ?>">
                <label for="kode_bahan">Kode bahan</label>
                <input type="text" id="kode_bahan" name="kode_bahan" maxlength="20"
                       value="<?= e($data['kode_bahan']) ?>" placeholder="contoh: A06">
                <?php if (isset($error['kode_bahan'])): ?><div class="pesan-error"><?= e($error['kode_bahan']) ?></div><?php endif; ?>
            </div>

            <div class="<?= isset($error['nama_bahan']) ? 'bidang-error' : '' ?>">
                <label for="nama_bahan">Nama bahan baku</label>
                <input type="text" id="nama_bahan" name="nama_bahan" maxlength="100"
                       value="<?= e($data['nama_bahan']) ?>" placeholder="contoh: Susu kental manis">
                <?php if (isset($error['nama_bahan'])): ?><div class="pesan-error"><?= e($error['nama_bahan']) ?></div><?php endif; ?>
            </div>

            <div class="<?= isset($error['kategori']) ? 'bidang-error' : '' ?>">
                <label for="kategori">Kategori</label>
                <input type="text" id="kategori" name="kategori" maxlength="50" list="daftar-kategori"
                       value="<?= e($data['kategori']) ?>">
                <datalist id="daftar-kategori">
                    <?php foreach ($kategori_saran as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?>
                </datalist>
                <?php if (isset($error['kategori'])): ?><div class="pesan-error"><?= e($error['kategori']) ?></div><?php endif; ?>
            </div>

            <div class="<?= isset($error['satuan']) ? 'bidang-error' : '' ?>">
                <label for="satuan">Satuan</label>
                <input type="text" id="satuan" name="satuan" maxlength="20" list="daftar-satuan"
                       value="<?= e($data['satuan']) ?>">
                <datalist id="daftar-satuan">
                    <?php foreach ($satuan_saran as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?>
                </datalist>
                <?php if (isset($error['satuan'])): ?><div class="pesan-error"><?= e($error['satuan']) ?></div><?php endif; ?>
            </div>

            <div class="penuh <?= isset($error['stok_minimum']) ? 'bidang-error' : '' ?>">
                <label for="stok_minimum">Stok minimum
                    <span class="bantuan">(nilai bawaan untuk form penilaian; dipakai menghitung C1)</span></label>
                <input type="text" id="stok_minimum" name="stok_minimum" inputmode="decimal"
                       value="<?= e($data['stok_minimum']) ?>" placeholder="contoh: 10 atau 2,5">
                <?php if (isset($error['stok_minimum'])): ?><div class="pesan-error"><?= e($error['stok_minimum']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="form-aksi">
            <button class="btn" type="submit"><?= $ubah ? 'Simpan Perubahan' : 'Simpan' ?></button>
            <a class="btn btn-garis" href="<?= url('bahan_baku.php') ?>">Batal</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
