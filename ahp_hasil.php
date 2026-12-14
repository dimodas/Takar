<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/detail.php';

$langkahAda = ['bobot' => 'Bobot Kriteria', 'konsistensi' => 'Uji Konsistensi'];
$langkah = (string)($_GET['langkah'] ?? 'bobot');
if (!isset($langkahAda[$langkah])) $langkah = 'bobot';

$id = (int)($_GET['id'] ?? perhitungan_aktif_id());
$st = db()->prepare('SELECT * FROM perhitungan WHERE id = :id');
$st->execute([':id' => $id]);
$hitung = $st->fetch();
if (!$hitung) {
    flash_set('gagal', 'Pilih atau buat perhitungan terlebih dahulu.');
    redirect('perhitungan.php');
}
set_perhitungan_aktif($id);

$judul_halaman = 'AHP - ' . $langkahAda[$langkah];
$menu_aktif    = $langkah === 'bobot' ? 'ahp_bobot' : 'ahp_cr';
require __DIR__ . '/includes/header.php';

echo nav_langkah($langkahAda, $langkah, 'ahp_hasil.php', $id);

// Perbandingan harus lengkap
$data = muat_data_perhitungan(db(), $id);
$krit = $data['krit'];
$n = count($krit);
try {
    $d = hitung_ahp_detail($data);
} catch (InvalidArgumentException $ex) {
    echo '<div class="card"><p class="kosong">' . e($ex->getMessage())
       . ' <a href="' . e(url('perbandingan_ahp.php?id=' . $id)) . '">Isi perbandingan kriteria</a> terlebih dahulu.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}
$m = $d['matriks'];
$a = $d['ahp'];
?>

<?php if ($langkah === 'bobot'): ?>
    <div class="card tabel-gap">
        <h2>1. Matriks Perbandingan Berpasangan</h2>
        <div class="rumus">Dari penilaian owner. Sel di bawah diagonal adalah kebalikan: <code>a<sub>ji</sub> = 1 / a<sub>ij</sub></code>.
            Baris terakhir adalah jumlah tiap kolom.</div>
        <div class="tabel-wrap"><table>
            <tr><th></th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
            <?php foreach ($krit as $i => $k): ?>
                <tr><th><?= e($k['kode_kriteria']) ?></th>
                    <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($m[$i][$j], 4) ?></td><?php endfor; ?></tr>
            <?php endforeach; ?>
            <tr class="baris-ringkas"><th>Jumlah</th>
                <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($a['jumlah_kolom'][$j], 4) ?></td><?php endfor; ?></tr>
        </table></div>
    </div>

    <div class="card tabel-gap">
        <h2>2. Normalisasi dan Bobot</h2>
        <div class="rumus">Setiap sel dibagi jumlah kolomnya: <code>n<sub>ij</sub> = a<sub>ij</sub> / &Sigma; kolom j</code>.
            Bobot kriteria adalah <strong>rata-rata tiap baris</strong>.</div>
        <div class="tabel-wrap"><table>
            <tr><th></th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?>
                <th class="angka">Bobot</th><th class="angka">Persen</th></tr>
            <?php foreach ($krit as $i => $k): ?>
                <tr><th><?= e($k['kode_kriteria']) ?> &middot; <?= e($k['nama_kriteria']) ?></th>
                    <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($a['normalisasi'][$i][$j], 4) ?></td><?php endfor; ?>
                    <td class="angka"><strong><?= angka($a['bobot'][$i], 4) ?></strong></td>
                    <td class="angka"><?= angka($a['bobot'][$i] * 100, 2) ?>%</td></tr>
            <?php endforeach; ?>
            <tr class="baris-ringkas"><th>Jumlah</th><td colspan="<?= $n ?>"></td>
                <td class="angka"><?= angka(array_sum($a['bobot']), 4) ?></td><td class="angka"><?= angka(array_sum($a['bobot']) * 100, 2) ?>%</td></tr>
        </table></div>
        <?php $maks = max($a['bobot']); foreach ($krit as $i => $k): ?>
            <div class="batang-baris">
                <div class="nama"><?= e($k['kode_kriteria']) ?> &middot; <?= e($k['nama_kriteria']) ?></div>
                <div class="batang"><span style="width: <?= round($a['bobot'][$i] / $maks * 100) ?>%"></span></div>
                <div class="persen"><?= angka($a['bobot'][$i] * 100, 1) ?>%</div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <div class="card tabel-gap">
        <h2>1. Menghitung &lambda; maks</h2>
        <div class="rumus">Kalikan matriks perbandingan dengan vektor bobot: <code>(A &times; w)<sub>i</sub> = &Sigma; a<sub>ij</sub> &middot; w<sub>j</sub></code>,
            lalu <code>&lambda;<sub>i</sub> = (A &times; w)<sub>i</sub> / w<sub>i</sub></code>. Nilai &lambda; maks adalah rata-rata semua &lambda;<sub>i</sub>.</div>
        <div class="tabel-wrap"><table>
            <tr><th>Kriteria</th><th class="angka">Bobot (w)</th><th class="angka">A &times; w</th><th class="angka">&lambda;<sub>i</sub></th></tr>
            <?php foreach ($krit as $i => $k): ?>
                <tr><td><?= e($k['kode_kriteria']) ?> &middot; <?= e($k['nama_kriteria']) ?></td>
                    <td class="angka"><?= angka($a['bobot'][$i], 4) ?></td>
                    <td class="angka"><?= angka($a['aw'][$i], 4) ?></td>
                    <td class="angka"><?= angka($a['lambda_baris'][$i], 4) ?></td></tr>
            <?php endforeach; ?>
            <tr class="baris-ringkas"><th>&lambda; maks (rata-rata)</th><td colspan="2"></td>
                <td class="angka"><?= angka($a['lambda_max'], 4) ?></td></tr>
        </table></div>
    </div>

    <div class="card">
        <h2>2. Consistency Index dan Ratio</h2>
        <div class="tabel-wrap"><table>
            <tr><th>Ukuran</th><th>Rumus</th><th class="angka">Nilai</th></tr>
            <tr><td>Jumlah kriteria (n)</td><td></td><td class="angka"><?= $n ?></td></tr>
            <tr><td>CI</td><td><code>(&lambda; maks &minus; n) / (n &minus; 1)</code></td><td class="angka"><?= angka($a['ci'], 4) ?></td></tr>
            <tr><td>RI (tabel Saaty, n = <?= $n ?>)</td><td></td><td class="angka"><?= angka($a['ri'], 2) ?></td></tr>
            <tr class="baris-ringkas"><td>CR</td><td><code>CI / RI</code></td><td class="angka"><?= angka($a['cr'], 4) ?></td></tr>
        </table></div>
        <p style="margin-top:12px"><span class="lencana <?= $a['konsisten'] ? 'ok' : 'gagal' ?>">
            <?= $a['konsisten'] ? 'Konsisten: CR ' . angka($a['cr'], 4) . ' ≤ 0,10, bobot dapat dipakai' : 'Tidak konsisten: CR ' . angka($a['cr'], 4) . ' > 0,10, perbaiki penilaian perbandingan' ?>
        </span></p>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
