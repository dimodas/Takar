<?php
require __DIR__ . '/includes/init.php';

// ---- Proses aksi aktifkan / nonaktifkan (sebelum ada output HTML) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect('bahan_baku.php');
    }
    if (!adalah_owner()) {
        flash_set('gagal', 'Hanya owner yang dapat mengubah data bahan baku.');
        redirect('bahan_baku.php');
    }

    $id   = (int)($_POST['id'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';

    if ($id > 0 && in_array($aksi, ['aktifkan', 'nonaktifkan'], true)) {
        $stmt = db()->prepare('UPDATE bahan_baku SET status_aktif = :s WHERE id = :id');
        $stmt->execute([':s' => $aksi === 'aktifkan' ? 1 : 0, ':id' => $id]);
        flash_set('ok', $aksi === 'aktifkan' ? 'Bahan baku diaktifkan.' : 'Bahan baku dinonaktifkan.');
    }
    redirect('bahan_baku.php');
}

$judul_halaman = 'Master Data - Bahan Baku';
$menu_aktif    = 'bahan';
require __DIR__ . '/includes/header.php';

$daftar = db()->query(
    'SELECT id, kode_bahan, nama_bahan, kategori, satuan, stok_minimum, status_aktif
     FROM bahan_baku ORDER BY status_aktif DESC, kode_bahan'
)->fetchAll();
?>

<div class="card">
    <div class="kepala-kartu">
        <h2>Tabel Bahan Baku</h2>
        <?php if (adalah_owner()): ?>
            <a class="btn" href="<?= url('bahan_baku_form.php') ?>">+ Tambah Bahan Baku</a>
        <?php endif; ?>
    </div>

    <?php if (!$daftar): ?>
        <p class="kosong">Belum ada data bahan baku.</p>
    <?php else: ?>
        <div class="tabel-wrap">
            <table>
                <tr>
                    <th>Kode</th><th>Nama bahan</th><th>Kategori</th><th>Satuan</th>
                    <th class="angka">Stok minimum</th><th>Status</th><th>Aksi</th>
                </tr>
                <?php foreach ($daftar as $b): ?>
                    <tr class="<?= $b['status_aktif'] ? '' : 'nonaktif' ?>">
                        <td><?= e($b['kode_bahan']) ?></td>
                        <td><?= e($b['nama_bahan']) ?></td>
                        <td><?= e($b['kategori']) ?></td>
                        <td><?= e($b['satuan']) ?></td>
                        <td class="angka"><?= angka($b['stok_minimum']) ?></td>
                        <td>
                            <span class="lencana <?= $b['status_aktif'] ? 'ok' : 'off' ?>">
                                <?= $b['status_aktif'] ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td>
                            <?php if (!adalah_owner()): ?>-<?php else: ?>
                            <div class="aksi">
                                <a class="btn btn-kecil btn-garis"
                                   href="<?= url('bahan_baku_form.php?id=' . (int)$b['id']) ?>">Ubah</a>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                    <?php if ($b['status_aktif']): ?>
                                        <input type="hidden" name="aksi" value="nonaktifkan">
                                        <button class="btn btn-kecil btn-bahaya" type="submit">Nonaktifkan</button>
                                    <?php else: ?>
                                        <input type="hidden" name="aksi" value="aktifkan">
                                        <button class="btn btn-kecil btn-garis" type="submit">Aktifkan</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <p class="kosong">Bahan baku tidak dihapus, hanya dinonaktifkan, agar riwayat perhitungan lama tetap utuh.
           Bahan nonaktif tidak ikut penilaian baru.</p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
