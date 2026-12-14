<?php
require __DIR__ . '/includes/init.php';

$selesai = db()->query(
    "SELECT p.id, p.kode_perhitungan, p.tanggal, p.cr, u.nama AS pembuat,
            (SELECT COUNT(*) FROM hasil_topsis h WHERE h.perhitungan_id = p.id) AS jml_bahan,
            (SELECT b.nama_bahan FROM hasil_topsis h JOIN bahan_baku b ON b.id = h.bahan_baku_id
              WHERE h.perhitungan_id = p.id AND h.ranking = 1 LIMIT 1) AS teratas
     FROM perhitungan p LEFT JOIN users u ON u.id = p.dibuat_oleh
     WHERE p.status = 'selesai' ORDER BY p.tanggal DESC, p.id DESC"
)->fetchAll();
$idSelesai = array_column($selesai, 'kode_perhitungan', 'id');

// ---- Perbandingan dua perhitungan ----
$a = (int)($_GET['a'] ?? 0);
$b = (int)($_GET['b'] ?? 0);
$banding = null;
$pesanBanding = '';
if ($a || $b) {
    if (!isset($idSelesai[$a]) || !isset($idSelesai[$b])) {
        $pesanBanding = 'Pilih dua perhitungan yang sudah selesai.';
    } elseif ($a === $b) {
        $pesanBanding = 'Pilih dua perhitungan yang berbeda.';
    } else {
        $muat = function (int $id): array {
            $st = db()->prepare(
                'SELECT h.bahan_baku_id, b.nama_bahan, h.ranking, h.nilai_preferensi
                 FROM hasil_topsis h JOIN bahan_baku b ON b.id = h.bahan_baku_id WHERE h.perhitungan_id = :id'
            );
            $st->execute([':id' => $id]);
            $out = [];
            foreach ($st->fetchAll() as $r) $out[(int)$r['bahan_baku_id']] = $r;
            return $out;
        };
        $lama = $muat($a);
        $baru = $muat($b);
        $baris = [];
        foreach (($baru + $lama) as $bid => $_) {            // gabungan semua bahan dari kedua perhitungan
            $baris[] = ['nama' => ($baru[$bid] ?? $lama[$bid])['nama_bahan'],
                        'rank_a' => isset($lama[$bid]) ? (int)$lama[$bid]['ranking'] : null,
                        'rank_b' => isset($baru[$bid]) ? (int)$baru[$bid]['ranking'] : null,
                        'v_a' => $lama[$bid]['nilai_preferensi'] ?? null,
                        'v_b' => $baru[$bid]['nilai_preferensi'] ?? null];
        }
        usort($baris, fn($x, $y) => [$x['rank_b'] ?? PHP_INT_MAX, $x['rank_a'] ?? PHP_INT_MAX]
                                <=> [$y['rank_b'] ?? PHP_INT_MAX, $y['rank_a'] ?? PHP_INT_MAX]);
        $banding = $baris;
    }
}

$judul_halaman = 'Riwayat Perhitungan';
$menu_aktif    = 'riwayat';
require __DIR__ . '/includes/header.php';
?>

<div class="card" style="margin-bottom:16px">
    <h2>Daftar Perhitungan Selesai</h2>
    <?php if (!$selesai): ?>
        <p class="kosong">Belum ada perhitungan yang selesai.</p>
    <?php else: ?>
        <div class="tabel-wrap"><table>
            <tr><th>Kode</th><th>Tanggal</th><th class="angka">Bahan</th><th>Prioritas teratas</th>
                <th class="angka">CR</th><th>Dibuat oleh</th><th>Aksi</th></tr>
            <?php foreach ($selesai as $r): ?>
                <tr>
                    <td><?= e($r['kode_perhitungan']) ?></td>
                    <td><?= e($r['tanggal']) ?></td>
                    <td class="angka"><?= (int)$r['jml_bahan'] ?></td>
                    <td><?= e($r['teratas'] ?? '-') ?></td>
                    <td class="angka"><?= angka($r['cr'], 4) ?></td>
                    <td><?= e($r['pembuat'] ?? '-') ?></td>
                    <td><div class="aksi">
                        <a class="btn btn-kecil btn-garis" href="<?= e(url('topsis.php?langkah=ranking&id=' . (int)$r['id'])) ?>">Hasil</a>
                        <a class="btn btn-kecil btn-garis" href="<?= e(url('laporan.php?id=' . (int)$r['id'])) ?>">Laporan</a>
                    </div></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php endif; ?>
</div>

<?php if (count($selesai) >= 2): ?>
<div class="card">
    <h2>Bandingkan Dua Perhitungan</h2>
    <form method="get" class="form-sebaris">
        <?php foreach (['a' => 'Perhitungan awal (lama)', 'b' => 'Perhitungan pembanding (baru)'] as $nama => $label): ?>
            <div>
                <label for="<?= $nama ?>"><?= e($label) ?></label>
                <select id="<?= $nama ?>" name="<?= $nama ?>">
                    <option value="0">Pilih...</option>
                    <?php foreach ($selesai as $r): ?>
                        <option value="<?= (int)$r['id'] ?>" <?= ($nama === 'a' ? $a : $b) === (int)$r['id'] ? 'selected' : '' ?>>
                            <?= e($r['kode_perhitungan']) ?> (<?= e($r['tanggal']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
        <div style="flex:0 0 auto"><button class="btn" type="submit">Bandingkan</button></div>
    </form>

    <?php if ($pesanBanding): ?>
        <div class="alert alert-gagal" style="margin-top:14px"><?= e($pesanBanding) ?></div>
    <?php elseif ($banding !== null): ?>
        <div class="tabel-wrap" style="margin-top:14px"><table>
            <tr><th>Bahan baku</th><th class="angka"><?= e($idSelesai[$a]) ?><br><small>peringkat</small></th>
                <th class="angka"><?= e($idSelesai[$b]) ?><br><small>peringkat</small></th>
                <th>Perubahan</th><th class="angka">V lama</th><th class="angka">V baru</th></tr>
            <?php foreach ($banding as $r): ?>
                <tr>
                    <td><?= e($r['nama']) ?></td>
                    <td class="angka"><?= $r['rank_a'] ?? '-' ?></td>
                    <td class="angka"><?= $r['rank_b'] ?? '-' ?></td>
                    <td>
                        <?php if ($r['rank_a'] === null): ?><span class="sama">Baru dinilai</span>
                        <?php elseif ($r['rank_b'] === null): ?><span class="sama">Tidak dinilai lagi</span>
                        <?php elseif ($r['rank_a'] > $r['rank_b']): ?><span class="naik">&#9650; naik <?= $r['rank_a'] - $r['rank_b'] ?></span>
                        <?php elseif ($r['rank_a'] < $r['rank_b']): ?><span class="turun">&#9660; turun <?= $r['rank_b'] - $r['rank_a'] ?></span>
                        <?php else: ?><span class="sama">= tetap</span><?php endif; ?>
                    </td>
                    <td class="angka"><?= $r['v_a'] === null ? '-' : angka($r['v_a'], 4) ?></td>
                    <td class="angka"><?= $r['v_b'] === null ? '-' : angka($r['v_b'], 4) ?></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
        <p class="kosong">Naik berarti bahan itu menjadi lebih diprioritaskan dibanding perhitungan lama. Diurutkan menurut peringkat terbaru.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
