<?php
$judul_halaman = 'Master Data - Kriteria';
$menu_aktif    = 'kriteria';
require __DIR__ . '/includes/header.php';

$daftar = db()->query(
    'SELECT id, kode_kriteria, nama_kriteria, atribut, deskripsi, satuan_ukur, status_aktif
     FROM kriteria ORDER BY urutan'
)->fetchAll();

// Bobot ditampilkan dari perhitungan aktif bila sudah punya bobot, selain itu dari yang terbaru
$sumber = false;
if ($aktifId = perhitungan_aktif_id()) {
    $st = db()->prepare(
        'SELECT p.id, p.kode_perhitungan, p.tanggal FROM perhitungan p
         WHERE p.id = :id AND EXISTS (SELECT 1 FROM bobot_ahp b WHERE b.perhitungan_id = p.id)'
    );
    $st->execute([':id' => $aktifId]);
    $sumber = $st->fetch();
}
if (!$sumber) {
    $sumber = db()->query(
        'SELECT p.id, p.kode_perhitungan, p.tanggal FROM perhitungan p
         WHERE EXISTS (SELECT 1 FROM bobot_ahp b WHERE b.perhitungan_id = p.id)
         ORDER BY p.id DESC LIMIT 1'
    )->fetch();
}
$bobot = [];
if ($sumber) {
    $st = db()->prepare('SELECT kriteria_id, bobot FROM bobot_ahp WHERE perhitungan_id = :id');
    $st->execute([':id' => $sumber['id']]);
    $bobot = array_column($st->fetchAll(), 'bobot', 'kriteria_id');
}
$bobotMaks = $bobot ? max($bobot) : 1;
?>

<div class="card">
    <h2>Tabel Kriteria</h2>
    <div class="tabel-wrap">
        <table>
            <tr><th>Kode</th><th>Kriteria</th><th>Definisi operasional</th><th>Satuan</th><th>Atribut</th>
                <th>Bobot AHP</th></tr>
            <?php foreach ($daftar as $k): ?>
                <tr class="<?= $k['status_aktif'] ? '' : 'nonaktif' ?>">
                    <td><?= e($k['kode_kriteria']) ?></td>
                    <td><?= e($k['nama_kriteria']) ?>
                        <?php if (!$k['status_aktif']): ?><span class="lencana off">Nonaktif</span><?php endif; ?></td>
                    <td><?= e($k['deskripsi'] ?? '-') ?></td>
                    <td><?= e($k['satuan_ukur'] ?? '-') ?></td>
                    <td><span class="lencana <?= $k['atribut'] === 'benefit' ? 'info' : 'off' ?>"><?= e(ucfirst($k['atribut'])) ?></span></td>
                    <td>
                        <?php if (isset($bobot[$k['id']])): ?>
                            <div class="batang-baris" style="grid-template-columns: 90px 1fr; margin:0">
                                <div class="persen" style="text-align:left"><?= angka($bobot[$k['id']] * 100, 1) ?>%</div>
                                <div class="batang"><span style="width: <?= round($bobot[$k['id']] / $bobotMaks * 100) ?>%"></span></div>
                            </div>
                        <?php else: ?>-<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <p class="kosong">
        <?php if ($sumber): ?>
            Bobot berasal dari perhitungan <strong><?= e($sumber['kode_perhitungan']) ?></strong> (<?= e($sumber['tanggal']) ?>).
        <?php else: ?>
            Belum ada bobot karena belum ada perbandingan kriteria yang konsisten.
        <?php endif; ?>
        Bobot bukan isian manual: bobot dihasilkan dari <a href="<?= url('perbandingan_ahp.php') ?>">perbandingan berpasangan</a> oleh owner.
    </p>
</div>

<div class="card" style="margin-top:16px">
    <h2>Mengapa kriteria tidak dapat ditambah?</h2>
    <p>Setiap kriteria punya rumus perhitungan dan atribut sendiri (Benefit atau Cost). Menambah kriteria berarti mengubah ukuran matriks AHP,
       menghitung ulang semua bobot dan CR, dan mengisi nilai baru untuk seluruh bahan baku. Karena itu kelima kriteria ditetapkan tetap
       berdasarkan hasil pembahasan dengan UMKM, agar riwayat perhitungan tetap sebanding dari waktu ke waktu.</p>
    <p class="kosong"><strong>Cost</strong>: makin kecil nilainya makin diprioritaskan (misalnya stok yang makin sedikit).
       <strong>Benefit</strong>: makin besar nilainya makin diprioritaskan (misalnya pemakaian harian yang makin tinggi).</p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
