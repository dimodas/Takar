<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/detail.php';

$id = (int)($_GET['id'] ?? perhitungan_aktif_id());
$st = db()->prepare(
    'SELECT p.*, u.nama AS pembuat FROM perhitungan p
     LEFT JOIN users u ON u.id = p.dibuat_oleh WHERE p.id = :id'
);
$st->execute([':id' => $id]);
$hitung = $st->fetch();
if (!$hitung) {
    flash_set('gagal', 'Pilih perhitungan yang sudah selesai dari Riwayat Perhitungan.');
    redirect('riwayat.php');
}

$judul_halaman = 'Laporan SPK';
$menu_aktif    = 'laporan';
require __DIR__ . '/includes/header.php';

if ($hitung['status'] !== 'selesai') {
    echo '<div class="card"><p class="kosong">Perhitungan ' . e($hitung['kode_perhitungan']) . ' belum selesai (status: '
       . e(label_status($hitung['status'])) . '), jadi laporannya belum tersedia. Lihat '
       . '<a href="' . e(url('riwayat.php')) . '">Riwayat Perhitungan</a>.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$data = muat_data_perhitungan(db(), $id);
try {
    $d = hitung_detail($data);
} catch (InvalidArgumentException $ex) {
    echo '<div class="alert alert-gagal">' . e($ex->getMessage()) . '</div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}
$krit  = $data['krit'];
$bahan = $data['bahan'];
$n     = count($krit);
$t     = $d['topsis'];
$ahp   = $d['ahp'];
$cocok = cocok_dengan_tersimpan($data, $d, muat_hasil_tersimpan(db(), $id));

$urut = range(0, count($bahan) - 1);
usort($urut, fn($a, $b) => $t['ranking'][$a] <=> $t['ranking'][$b]);
$teratas = $bahan[$urut[0]];
$fmtX = fn($v) => angka($v, floor($v) == $v ? 0 : 2);
?>

<div class="alat-laporan no-print">
    <button type="button" class="btn" data-cetak>Cetak / Simpan PDF</button>
    <a class="btn btn-garis" href="<?= e(url('laporan_csv.php?id=' . $id)) ?>">Unduh CSV</a>
    <a class="btn btn-garis" href="<?= e(url('riwayat.php')) ?>">Kembali ke Riwayat</a>
</div>

<?php if (!$cocok): ?>
    <div class="alert alert-gagal no-print">Perhatian: hasil yang tersimpan tidak sesuai dengan hitung ulang dari data mentah.
        Hitung ulang perhitungan ini sebelum laporan dipakai.</div>
<?php endif; ?>

<article class="laporan">
    <div class="kop">
        <h2>Laporan Sistem Pendukung Keputusan</h2>
        <p>Prioritas Restok Bahan Baku &ndash; <?= e(NAMA_USAHA) ?></p>
        <p>Metode AHP-TOPSIS</p>
    </div>

    <table class="identitas">
        <tr><td>Kode perhitungan</td><td>: <?= e($hitung['kode_perhitungan']) ?></td></tr>
        <tr><td>Tanggal penilaian</td><td>: <?= e(tanggal_id($hitung['tanggal'])) ?></td></tr>
        <tr><td>Dibuat oleh</td><td>: <?= e($hitung['pembuat'] ?? '-') ?></td></tr>
        <tr><td>Dicetak pada</td><td>: <?= e(tanggal_id(date('Y-m-d')) . ', ' . date('H:i') . ' WITA') ?></td></tr>
        <?php if (!empty($hitung['catatan'])): ?>
            <tr><td>Catatan</td><td>: <?= e($hitung['catatan']) ?></td></tr>
        <?php endif; ?>
    </table>

    <h3>1. Ringkasan</h3>
    <p>Dari <?= count($bahan) ?> bahan baku yang dinilai, prioritas restok tertinggi adalah
       <strong><?= e($teratas['nama_bahan']) ?></strong> (nilai preferensi <?= angka($t['v'][$urut[0]], 4) ?>).
       Bobot kriteria ditentukan dengan AHP melalui perbandingan berpasangan oleh owner
       (Consistency Ratio <?= angka($ahp['cr'], 4) ?>,
       <?= $ahp['konsisten'] ? 'konsisten karena ≤ 0,10' : 'TIDAK konsisten karena > 0,10' ?>),
       kemudian bahan baku diurutkan dengan TOPSIS.</p>

    <h3>2. Bobot Kriteria</h3>
    <div class="tabel-wrap"><table>
        <tr><th>Kode</th><th>Kriteria</th><th>Atribut</th><th class="angka">Bobot</th></tr>
        <?php foreach ($krit as $j => $k): ?>
            <tr><td><?= e($k['kode_kriteria']) ?></td><td><?= e($k['nama_kriteria']) ?></td>
                <td><?= e(ucfirst($k['atribut'])) ?></td>
                <td class="angka"><?= angka($ahp['bobot'][$j] * 100, 1) ?>%</td></tr>
        <?php endforeach; ?>
    </table></div>

    <h3>3. Matriks Keputusan</h3>
    <div class="tabel-wrap"><table>
        <tr><th>Bahan baku</th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
        <?php foreach ($bahan as $i => $b): ?>
            <tr><td><?= e($b['nama_bahan']) ?> (<?= e($b['satuan']) ?>)</td>
                <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= $fmtX($d['X'][$i][$j]) ?></td><?php endfor; ?></tr>
        <?php endforeach; ?>
    </table></div>

    <h3>4. Hasil Perangkingan Prioritas Restok</h3>
    <div class="tabel-wrap"><table>
        <tr><th>Rank</th><th>Bahan baku</th><th class="angka">Nilai preferensi</th>
            <th class="angka">Stok / minimum</th><th class="angka">Ketahanan stok</th><th>Keterangan</th></tr>
        <?php foreach ($urut as $i): $b = $bahan[$i]; ?>
            <tr>
                <td><?= (int)$t['ranking'][$i] ?></td>
                <td><?= e($b['nama_bahan']) ?></td>
                <td class="angka"><?= angka($t['v'][$i], 4) ?></td>
                <td class="angka"><?= angka($b['stok_tersedia'], 2) ?> / <?= angka($b['stok_minimum'], 2) ?> <?= e($b['satuan']) ?></td>
                <td class="angka"><?= angka($d['nilaiC'][$i]['C3'], 2) ?> hari</td>
                <td><?= (float)$b['stok_tersedia'] < (float)$b['stok_minimum'] ? 'Di bawah stok minimum' : '' ?></td>
            </tr>
        <?php endforeach; ?>
    </table></div>

    <h3>5. Catatan</h3>
    <p>Hasil ini adalah urutan prioritas restok, bukan jumlah pembelian optimal. Penentuan jumlah beli memerlukan kebijakan
       persediaan tambahan seperti reorder point dan safety stock. Bahan baku yang stoknya berada di bawah minimum
       tetap perlu diperhatikan meskipun peringkatnya rendah.</p>

    <div class="ttd"><div>Mengetahui,<br>Owner<div class="garis">&nbsp;</div></div></div>
</article>

<?php require __DIR__ . '/includes/footer.php'; ?>
