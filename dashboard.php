<?php
$judul_halaman = 'Dashboard | Restok UMKM';
$menu_aktif    = 'dashboard';
require __DIR__ . '/includes/header.php';

// Peringatan bila masih memakai kata sandi bawaan (diperiksa sekali per sesi)
if (!isset($_SESSION['pw_bawaan'])) {
    $st = db()->prepare('SELECT password FROM users WHERE id = :id');
    $st->execute([':id' => pengguna_saat_ini()]);
    $h = (string)$st->fetchColumn();
    $_SESSION['pw_bawaan'] = password_verify('owner123', $h) || password_verify('staff123', $h);
}
if ($_SESSION['pw_bawaan']): ?>
    <div class="alert alert-gagal">Anda masih memakai kata sandi bawaan. Segera
        <a href="<?= url('ganti_password.php') ?>">ganti kata sandi</a>.</div>
<?php endif;

// ---- Ambil data ----
$jml_kriteria = (int)db()->query('SELECT COUNT(*) FROM kriteria WHERE status_aktif = 1')->fetchColumn();
$jml_bahan    = (int)db()->query('SELECT COUNT(*) FROM bahan_baku WHERE status_aktif = 1')->fetchColumn();

// Perhitungan yang ditampilkan: yang aktif bila sudah selesai, selain itu yang selesai terbaru
$hitung = false;
if ($aktifId = perhitungan_aktif_id()) {
    $st = db()->prepare("SELECT id, kode_perhitungan, tanggal, cr FROM perhitungan WHERE id = :id AND status = 'selesai'");
    $st->execute([':id' => $aktifId]);
    $hitung = $st->fetch();
}
if (!$hitung) {
    $hitung = db()->query(
        "SELECT id, kode_perhitungan, tanggal, cr FROM perhitungan
         WHERE status = 'selesai' ORDER BY tanggal DESC, id DESC LIMIT 1"
    )->fetch();
}

$bobot = $ranking = [];
if ($hitung) {
    $s = db()->prepare(
        'SELECT k.kode_kriteria, k.nama_kriteria, w.bobot
         FROM bobot_ahp w JOIN kriteria k ON k.id = w.kriteria_id
         WHERE w.perhitungan_id = :id ORDER BY k.urutan'
    );
    $s->execute([':id' => $hitung['id']]);
    $bobot = $s->fetchAll();

    $s = db()->prepare(
        'SELECT h.ranking, b.nama_bahan, b.satuan, h.nilai_preferensi
         FROM hasil_topsis h JOIN bahan_baku b ON b.id = h.bahan_baku_id
         WHERE h.perhitungan_id = :id ORDER BY h.ranking'
    );
    $s->execute([':id' => $hitung['id']]);
    $ranking = $s->fetchAll();
}
$bobot_maks = $bobot ? max(array_column($bobot, 'bobot')) : 1;
?>

<div class="grid grid-3">
    <div class="card stat">
        <div class="label">Jumlah Kriteria</div>
        <div class="nilai"><?= $jml_kriteria ?></div>
    </div>
    <div class="card stat">
        <div class="label">Jumlah Alternatif</div>
        <div class="nilai"><?= $jml_bahan ?></div>
    </div>
    <div class="card stat">
        <div class="label">Consistency Ratio</div>
        <?php if ($hitung): $konsisten = (float)$hitung['cr'] <= 0.1; ?>
            <div class="nilai"><?= angka($hitung['cr'], 4) ?></div>
            <div class="ket">
                <span class="lencana <?= $konsisten ? 'ok' : 'gagal' ?>">
                    <?= $konsisten ? 'Konsisten (CR ≤ 0,10)' : 'Tidak konsisten (CR > 0,10)' ?>
                </span>
            </div>
        <?php else: ?>
            <div class="nilai">-</div>
            <div class="ket">Belum ada perhitungan</div>
        <?php endif; ?>
    </div>
</div>

<?php if (!$hitung): ?>
    <div class="card"><p class="kosong">Belum ada perhitungan yang selesai.</p></div>
<?php else: ?>
    <div class="grid grid-2">
        <div class="card">
            <h2>Bobot Prioritas Kriteria (AHP)</h2>
            <?php foreach ($bobot as $b): ?>
                <div class="batang-baris">
                    <div class="nama"><?= e($b['kode_kriteria']) ?> &middot; <?= e($b['nama_kriteria']) ?></div>
                    <div class="batang"><span style="width: <?= round($b['bobot'] / $bobot_maks * 100) ?>%"></span></div>
                    <div class="persen"><?= angka($b['bobot'] * 100, 1) ?>%</div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <h2>Hasil Perangkingan TOPSIS</h2>
            <div class="tabel-wrap">
                <table>
                    <tr><th>Rank</th><th>Bahan baku</th><th class="angka">Nilai preferensi</th></tr>
                    <?php foreach ($ranking as $r): ?>
                        <tr>
                            <td><?= (int)$r['ranking'] ?></td>
                            <td><?= e($r['nama_bahan']) ?> <small>(<?= e($r['satuan']) ?>)</small></td>
                            <td class="angka"><?= angka($r['nilai_preferensi'], 4) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <p class="kosong">Perhitungan <?= e($hitung['kode_perhitungan']) ?> &middot; <?= e($hitung['tanggal']) ?>.
               Ini ranking prioritas, bukan jumlah beli optimal.</p>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
