<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/detail.php';

$langkahAda = ['matriks' => 'Matriks Keputusan', 'normalisasi' => 'Normalisasi & Pembobotan',
               'ideal' => 'Solusi Ideal & Jarak', 'ranking' => 'Hasil Perangkingan'];
$menuKunci  = ['matriks' => 'tp_matriks', 'normalisasi' => 'tp_norm', 'ideal' => 'tp_ideal', 'ranking' => 'tp_rank'];
$langkah = (string)($_GET['langkah'] ?? 'matriks');
if (!isset($langkahAda[$langkah])) $langkah = 'matriks';

$id = (int)($_GET['id'] ?? perhitungan_aktif_id());
$st = db()->prepare('SELECT * FROM perhitungan WHERE id = :id');
$st->execute([':id' => $id]);
$hitung = $st->fetch();
if (!$hitung) {
    flash_set('gagal', 'Pilih atau buat perhitungan terlebih dahulu.');
    redirect('perhitungan.php');
}
set_perhitungan_aktif($id);

$judul_halaman = 'TOPSIS - ' . $langkahAda[$langkah];
$menu_aktif    = $menuKunci[$langkah];
require __DIR__ . '/includes/header.php';

echo nav_langkah($langkahAda, $langkah, 'topsis.php', $id);

function berhenti_dengan_pesan(string $html): never
{
    echo '<div class="card"><p class="kosong">' . $html . '</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

if ($hitung['status'] !== 'selesai') {
    berhenti_dengan_pesan('Perhitungan ' . e($hitung['kode_perhitungan']) . ' belum dihitung (status: '
        . e(label_status($hitung['status'])) . '). Selesaikan <a href="' . e(url('penilaian.php')) . '">penilaian alternatif</a> '
        . 'lalu tekan Hitung Prioritas Restok.');
}

$data = muat_data_perhitungan(db(), $id);
try {
    $d = hitung_detail($data);
} catch (InvalidArgumentException $ex) {
    berhenti_dengan_pesan(e($ex->getMessage()));
}
$krit = $data['krit'];
$bahan = $data['bahan'];
$n = count($krit);
$mAlt = count($bahan);
$t = $d['topsis'];
$bobot = $d['ahp']['bobot'];
$cocok = cocok_dengan_tersimpan($data, $d, muat_hasil_tersimpan(db(), $id));

$fmtX = fn($v) => angka($v, floor($v) == $v ? 0 : 2);
?>

<?php if ($langkah === 'matriks'): ?>
    <div class="card">
        <h2>Matriks Keputusan (X)</h2>
        <div class="rumus">Nilai C1-C5 tiap bahan baku dihitung dari data di halaman Penilaian Alternatif.
            Baris atas memperlihatkan <strong>atribut</strong> dan <strong>bobot AHP</strong> tiap kriteria.</div>
        <div class="tabel-wrap"><table>
            <tr><th>Alternatif</th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
            <tr class="baris-ringkas"><td>Atribut</td>
                <?php foreach ($krit as $k): ?><td class="angka"><?= e(ucfirst($k['atribut'])) ?></td><?php endforeach; ?></tr>
            <tr class="baris-ringkas"><td>Bobot (w)</td>
                <?php foreach ($krit as $j => $k): ?><td class="angka"><?= angka($bobot[$j], 4) ?></td><?php endforeach; ?></tr>
            <?php foreach ($bahan as $i => $b): ?>
                <tr><td><?= e($b['nama_bahan']) ?> <small>(<?= e($b['satuan']) ?>)</small></td>
                    <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= $fmtX($d['X'][$i][$j]) ?></td><?php endfor; ?></tr>
            <?php endforeach; ?>
        </table></div>
        <p class="kosong">Cost: makin kecil makin baik. Benefit: makin besar makin baik.</p>
    </div>

<?php elseif ($langkah === 'normalisasi'): ?>
    <div class="card tabel-gap">
        <h2>1. Normalisasi (R)</h2>
        <div class="rumus"><code>r<sub>ij</sub> = x<sub>ij</sub> / &radic;(&Sigma; x<sub>ij</sub>&sup2;)</code>.
            Pembagi tiap kolom ditunjukkan pada baris atas. Normalisasi menyamakan skala kriteria yang satuannya berbeda (persen, hari, rupiah).</div>
        <div class="tabel-wrap"><table>
            <tr><th>Alternatif</th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
            <tr class="baris-ringkas"><td>Pembagi &radic;&Sigma;x&sup2;</td>
                <?php foreach ($krit as $j => $k): ?><td class="angka"><?= angka($t['pembagi'][$j], 4) ?></td><?php endforeach; ?></tr>
            <?php foreach ($bahan as $i => $b): ?>
                <tr><td><?= e($b['nama_bahan']) ?></td>
                    <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($t['R'][$i][$j], 4) ?></td><?php endfor; ?></tr>
            <?php endforeach; ?>
        </table></div>
    </div>

    <div class="card">
        <h2>2. Normalisasi Terbobot (Y)</h2>
        <div class="rumus"><code>y<sub>ij</sub> = w<sub>j</sub> &times; r<sub>ij</sub></code>. Kriteria berbobot besar (hasil AHP) membuat
            selisih antar bahan pada kriteria itu lebih menentukan.</div>
        <div class="tabel-wrap"><table>
            <tr><th>Alternatif</th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
            <tr class="baris-ringkas"><td>Bobot (w)</td>
                <?php foreach ($krit as $j => $k): ?><td class="angka"><?= angka($bobot[$j], 4) ?></td><?php endforeach; ?></tr>
            <?php foreach ($bahan as $i => $b): ?>
                <tr><td><?= e($b['nama_bahan']) ?></td>
                    <?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($t['Y'][$i][$j], 4) ?></td><?php endfor; ?></tr>
            <?php endforeach; ?>
        </table></div>
    </div>

<?php elseif ($langkah === 'ideal'): ?>
    <div class="card tabel-gap">
        <h2>1. Solusi Ideal Positif (A+) dan Negatif (A&minus;)</h2>
        <div class="rumus">Kriteria <strong>benefit</strong>: A+ = nilai terbesar, A&minus; = terkecil.
            Kriteria <strong>cost</strong>: A+ = nilai terkecil, A&minus; = terbesar.
            Untuk restok, A+ menggambarkan bahan yang paling mendesak.</div>
        <div class="tabel-wrap"><table>
            <tr><th></th><?php foreach ($krit as $k): ?><th class="angka"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
            <tr class="baris-ringkas"><td>Atribut</td>
                <?php foreach ($krit as $k): ?><td class="angka"><?= e(ucfirst($k['atribut'])) ?></td><?php endforeach; ?></tr>
            <tr><td><strong>A+</strong></td><?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($t['a_plus'][$j], 4) ?></td><?php endfor; ?></tr>
            <tr><td><strong>A&minus;</strong></td><?php for ($j = 0; $j < $n; $j++): ?><td class="angka"><?= angka($t['a_min'][$j], 4) ?></td><?php endfor; ?></tr>
        </table></div>
    </div>

    <div class="card">
        <h2>2. Jarak ke Solusi Ideal</h2>
        <div class="rumus"><code>D+<sub>i</sub> = &radic;&Sigma;(y<sub>ij</sub> &minus; A+<sub>j</sub>)&sup2;</code> dan
            <code>D&minus;<sub>i</sub> = &radic;&Sigma;(y<sub>ij</sub> &minus; A&minus;<sub>j</sub>)&sup2;</code>.
            D+ kecil berarti dekat ke bahan paling mendesak.</div>
        <div class="tabel-wrap"><table>
            <tr><th>Alternatif</th><th class="angka">D+</th><th class="angka">D&minus;</th></tr>
            <?php foreach ($bahan as $i => $b): ?>
                <tr><td><?= e($b['nama_bahan']) ?></td>
                    <td class="angka"><?= angka($t['d_plus'][$i], 4) ?></td>
                    <td class="angka"><?= angka($t['d_min'][$i], 4) ?></td></tr>
            <?php endforeach; ?>
        </table></div>
    </div>

<?php else: ?>
    <?php
        $urut = range(0, $mAlt - 1);
        usort($urut, fn($a, $b) => $t['ranking'][$a] <=> $t['ranking'][$b]);
    ?>
    <div class="card">
        <h2>Hasil Perangkingan Prioritas Restok</h2>
        <div class="rumus"><code>V<sub>i</sub> = D&minus;<sub>i</sub> / (D+<sub>i</sub> + D&minus;<sub>i</sub>)</code>.
            Makin besar V, makin dekat ke bahan paling mendesak, jadi makin diprioritaskan.</div>
        <div class="tabel-wrap"><table>
            <tr><th>Rank</th><th>Bahan baku</th><th class="angka">Nilai preferensi (V)</th>
                <th class="angka">Ketahanan stok</th><th>Keterangan</th></tr>
            <?php foreach ($urut as $i): $b = $bahan[$i]; ?>
                <tr class="<?= $t['ranking'][$i] === 1 ? 'peringkat-1' : '' ?>">
                    <td><?= (int)$t['ranking'][$i] ?></td>
                    <td><?= e($b['nama_bahan']) ?> <small>(<?= e($b['satuan']) ?>)</small></td>
                    <td class="angka"><?= angka($t['v'][$i], 4) ?></td>
                    <td class="angka"><?= angka($d['nilaiC'][$i]['C3'], 2) ?> hari</td>
                    <td><?php if ((float)$b['stok_tersedia'] < (float)$b['stok_minimum']): ?>
                            <span class="lencana gagal">Di bawah stok minimum</span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
        <p class="kosong">Ini ranking prioritas, bukan jumlah pembelian optimal. Bahan yang berada di bawah stok minimum
           tetap perlu diperhatikan walau peringkatnya rendah.</p>
        <p><span class="lencana <?= $cocok ? 'ok' : 'gagal' ?>">
            <?= $cocok ? 'Hitung ulang cocok dengan hasil tersimpan' : 'Tidak sesuai dengan hasil tersimpan, hitung ulang di halaman Penilaian' ?></span></p>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
