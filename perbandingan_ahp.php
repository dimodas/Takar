<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/ahp.php';

/* ---------- Fungsi bantu khusus halaman ini ---------- */

// Kode pilihan di form: i = kriteria kiri lebih penting, j = kriteria kanan lebih penting, s1 = sama
function nilai_dari_pilihan(string $kode): ?float
{
    if ($kode === 's1') return 1.0;
    if (preg_match('/^([ij])([2-9])$/', $kode, $m)) {
        return $m[1] === 'i' ? (float)$m[2] : 1 / (float)$m[2];
    }
    return null;
}

function pilihan_dari_nilai(float $v): string
{
    if (abs($v - 1) < 0.01) return 's1';
    if ($v > 1) return 'i' . min(9, max(2, (int)round($v)));
    return 'j' . min(9, max(2, (int)round(1 / $v)));
}

/* ---------- Perhitungan yang dikerjakan ---------- */
$id = (int)($_GET['id'] ?? perhitungan_aktif_id());
$st = db()->prepare('SELECT * FROM perhitungan WHERE id = :id');
$st->execute([':id' => $id]);
$hitung = $st->fetch();
if (!$hitung) {
    flash_set('gagal', 'Pilih atau buat perhitungan terlebih dahulu.');
    redirect('perhitungan.php');
}
set_perhitungan_aktif($id);
$sudahSelesai = $hitung['status'] === 'selesai';
$bisaUbah = !$sudahSelesai && adalah_owner();   // perbandingan = preferensi owner

$krit = db()->query(
    'SELECT id, kode_kriteria, nama_kriteria FROM kriteria WHERE status_aktif = 1 ORDER BY urutan'
)->fetchAll();
$n = count($krit);
$posisi = [];
foreach ($krit as $p => $k) {
    $posisi[(int)$k['id']] = $p;
}
if ($n < 2) {
    flash_set('gagal', 'Minimal 2 kriteria aktif diperlukan.');
    redirect('perhitungan.php');
}

// Semua pasangan (kiri, kanan) dengan kiri lebih dulu dalam urutan kriteria
$daftarPasangan = [];
for ($a = 0; $a < $n; $a++) {
    for ($b = $a + 1; $b < $n; $b++) {
        $daftarPasangan[] = [$a, $b];
    }
}

/* ---------- Simpan ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kembali = 'perbandingan_ahp.php?id=' . $id;

    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect($kembali);
    }
    if (!adalah_owner()) {
        flash_set('gagal', 'Hanya owner yang dapat mengisi perbandingan kriteria.');
        redirect($kembali);
    }
    if ($sudahSelesai) {
        flash_set('gagal', 'Perhitungan ini sudah selesai dan tidak dapat diubah. Buat perhitungan baru.');
        redirect($kembali);
    }

    // Baca & validasi semua pilihan
    $baru = [];
    foreach ($daftarPasangan as [$a, $b]) {
        $nama  = 'p_' . $krit[$a]['id'] . '_' . $krit[$b]['id'];
        $nilai = nilai_dari_pilihan((string)($_POST[$nama] ?? ''));
        if ($nilai === null) {
            flash_set('gagal', 'Ada pilihan perbandingan yang tidak valid. Muat ulang halaman lalu coba lagi.');
            redirect($kembali);
        }
        $baru[] = [$a, $b, round($nilai, 4)];     // dibulatkan sama seperti yang disimpan database
    }

    $db = db();
    $db->beginTransaction();
    try {
        $ahp = ahp_hitung(ahp_bangun_matriks($baru, $n));

        $db->prepare('DELETE FROM perbandingan_ahp WHERE perhitungan_id = :id')->execute([':id' => $id]);
        $db->prepare('DELETE FROM bobot_ahp WHERE perhitungan_id = :id')->execute([':id' => $id]);

        $ins = $db->prepare(
            'INSERT INTO perbandingan_ahp (perhitungan_id, kriteria_i_id, kriteria_j_id, nilai_perbandingan)
             VALUES (:p, :i, :j, :v)'
        );
        foreach ($baru as [$a, $b, $v]) {
            $ins->execute([':p' => $id, ':i' => $krit[$a]['id'], ':j' => $krit[$b]['id'], ':v' => $v]);
        }

        // Bobot hanya disimpan bila konsisten
        if ($ahp['konsisten']) {
            $insB = $db->prepare('INSERT INTO bobot_ahp (perhitungan_id, kriteria_id, bobot) VALUES (:p, :k, :b)');
            foreach ($krit as $pos => $k) {
                $insB->execute([':p' => $id, ':k' => $k['id'], ':b' => round($ahp['bobot'][$pos], 6)]);
            }
        }

        $db->prepare('UPDATE perhitungan SET lambda_max = :lm, ci = :ci, cr = :cr, status = :s WHERE id = :id')
           ->execute([
               ':lm' => round($ahp['lambda_max'], 6), ':ci' => round($ahp['ci'], 6),
               ':cr' => round($ahp['cr'], 6), ':id' => $id,
               ':s'  => $ahp['konsisten'] ? 'ahp_selesai' : 'draft',
           ]);
        $db->commit();

        if ($ahp['konsisten']) {
            flash_set('ok', 'Tersimpan. CR = ' . angka($ahp['cr'], 4) . ' (konsisten), bobot kriteria sudah dihitung.');
        } else {
            flash_set('gagal', 'Tersimpan, tetapi CR = ' . angka($ahp['cr'], 4)
                . ' melebihi 0,1 sehingga belum konsisten. Tinjau kembali pilihan Anda.');
        }
    } catch (Throwable $ex) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Simpan perbandingan AHP gagal: ' . $ex->getMessage());
        flash_set('gagal', 'Terjadi kesalahan saat menyimpan. Coba lagi.');
    }
    redirect($kembali);
}

/* ---------- Data tersimpan untuk ditampilkan ---------- */
$st = db()->prepare(
    'SELECT kriteria_i_id, kriteria_j_id, nilai_perbandingan FROM perbandingan_ahp WHERE perhitungan_id = :id'
);
$st->execute([':id' => $id]);
$tersimpan = [];          // "posKiri-posKanan" => nilai (kiri dibanding kanan)
$pasanganAhp = [];
foreach ($st->fetchAll() as $r) {
    $i = $posisi[(int)$r['kriteria_i_id']] ?? null;
    $j = $posisi[(int)$r['kriteria_j_id']] ?? null;
    if ($i === null || $j === null) continue;
    $v = (float)$r['nilai_perbandingan'];
    $tersimpan[min($i, $j) . '-' . max($i, $j)] = $i < $j ? $v : 1 / $v;
    $pasanganAhp[] = [$i, $j, $v];
}

$hasilAhp = $matriks = null;
$pesanHasil = '';
if (count($pasanganAhp) === count($daftarPasangan)) {
    try {
        $matriks  = ahp_bangun_matriks($pasanganAhp, $n);
        $hasilAhp = ahp_hitung($matriks);
    } catch (InvalidArgumentException $ex) {
        $pesanHasil = $ex->getMessage();
    }
} else {
    $pesanHasil = 'Belum ada perbandingan tersimpan (' . count($pasanganAhp) . ' dari ' . count($daftarPasangan) . ' pasangan).';
}

$judul_halaman = 'Perbandingan Kriteria (AHP)';
$menu_aktif    = 'ahp_banding';
require __DIR__ . '/includes/header.php';

$teksSkala = [9 => 'mutlak lebih penting', 8 => 'nilai tengah', 7 => 'sangat lebih penting', 6 => 'nilai tengah',
              5 => 'lebih penting', 4 => 'nilai tengah', 3 => 'sedikit lebih penting', 2 => 'nilai tengah'];
?>

<div class="grid grid-2" style="align-items:start">
<div class="card">
    <h2>Penilaian Perbandingan Berpasangan</h2>

    <div class="catatan">
        Untuk setiap pasangan, pilih kriteria mana yang <strong>lebih penting bagi usaha Anda</strong> dan seberapa jauh.
        Tidak perlu menyebut bobot dalam angka, sistem yang menghitungnya.
    </div>

    <?php if (!adalah_owner() && !$sudahSelesai): ?>
        <div class="alert alert-gagal">Perbandingan kriteria adalah penilaian preferensi owner, jadi di sini hanya dapat dilihat.</div>
    <?php elseif ($sudahSelesai): ?>
        <div class="alert alert-gagal">Perhitungan <?= e($hitung['kode_perhitungan']) ?> sudah selesai sehingga hanya bisa dilihat.
            Buat perhitungan baru (bisa menyalin perbandingan ini) bila ingin mengubahnya.</div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <?php foreach ($daftarPasangan as [$a, $b]): ?>
            <?php
                $ka = $krit[$a]; $kb = $krit[$b];
                $nama = 'p_' . $ka['id'] . '_' . $kb['id'];
                $dipilih = isset($tersimpan[$a . '-' . $b]) ? pilihan_dari_nilai($tersimpan[$a . '-' . $b]) : 's1';
            ?>
            <div class="pasangan">
                <div class="judul"><?= e($ka['kode_kriteria']) ?> <small><?= e($ka['nama_kriteria']) ?></small>
                    &nbsp;vs&nbsp; <?= e($kb['kode_kriteria']) ?> <small><?= e($kb['nama_kriteria']) ?></small></div>
                <select name="<?= e($nama) ?>" aria-label="<?= e($ka['kode_kriteria'] . ' dibanding ' . $kb['kode_kriteria']) ?>" <?= $bisaUbah ? '' : 'disabled' ?>>
                    <?php for ($k = 9; $k >= 2; $k--): ?>
                        <option value="i<?= $k ?>" <?= $dipilih === "i$k" ? 'selected' : '' ?>><?= e($ka['kode_kriteria']) ?> <?= e($teksSkala[$k]) ?> (<?= $k ?>)</option>
                    <?php endfor; ?>
                    <option value="s1" <?= $dipilih === 's1' ? 'selected' : '' ?>>Sama penting (1)</option>
                    <?php for ($k = 2; $k <= 9; $k++): ?>
                        <option value="j<?= $k ?>" <?= $dipilih === "j$k" ? 'selected' : '' ?>><?= e($kb['kode_kriteria']) ?> <?= e($teksSkala[$k]) ?> (<?= $k ?>)</option>
                    <?php endfor; ?>
                </select>
            </div>
        <?php endforeach; ?>

        <?php if ($bisaUbah): ?>
            <div class="form-aksi">
                <button class="btn" type="submit">Simpan &amp; Hitung Bobot</button>
                <a class="btn btn-garis" href="<?= url('perhitungan.php') ?>">Kembali</a>
            </div>
        <?php endif; ?>
    </form>
</div>

<div>
    <div class="card" style="margin-bottom:16px">
        <h2>Bobot &amp; Uji Konsistensi</h2>
        <?php if (!$hasilAhp): ?>
            <p class="kosong"><?= e($pesanHasil) ?> Isi lalu simpan untuk melihat bobot.</p>
        <?php else: $maks = max($hasilAhp['bobot']); ?>
            <?php foreach ($krit as $pos => $k): ?>
                <div class="batang-baris">
                    <div class="nama"><?= e($k['kode_kriteria']) ?> &middot; <?= e($k['nama_kriteria']) ?></div>
                    <div class="batang"><span style="width: <?= round($hasilAhp['bobot'][$pos] / $maks * 100) ?>%"></span></div>
                    <div class="persen"><?= angka($hasilAhp['bobot'][$pos] * 100, 1) ?>%</div>
                </div>
            <?php endforeach; ?>

            <div class="stat-kecil">
                <div><span>&lambda; maks</span><strong><?= angka($hasilAhp['lambda_max'], 4) ?></strong></div>
                <div><span>CI</span><strong><?= angka($hasilAhp['ci'], 4) ?></strong></div>
                <div><span>RI (n=<?= $n ?>)</span><strong><?= angka($hasilAhp['ri'], 2) ?></strong></div>
                <div><span>CR</span><strong><?= angka($hasilAhp['cr'], 4) ?></strong></div>
            </div>
            <span class="lencana <?= $hasilAhp['konsisten'] ? 'ok' : 'gagal' ?>">
                <?= $hasilAhp['konsisten'] ? 'Konsisten (CR ≤ 0,10)' : 'Tidak konsisten (CR > 0,10)' ?>
            </span>
            <?php if (!$hasilAhp['konsisten']): ?>
                <p class="kosong">Penilaian Anda saling bertentangan, misalnya A lebih penting dari B, B dari C, tetapi C dari A.
                   Ubah beberapa pilihan lalu simpan lagi. Bobot belum dipakai sebelum konsisten.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if ($matriks): ?>
    <div class="card" style="margin-bottom:16px">
        <h2>Matriks Perbandingan</h2>
        <div class="tabel-wrap">
            <table>
                <tr><th></th><?php foreach ($krit as $k): ?><th class="tengah"><?= e($k['kode_kriteria']) ?></th><?php endforeach; ?></tr>
                <?php foreach ($krit as $i => $k): ?>
                    <tr><th><?= e($k['kode_kriteria']) ?></th>
                        <?php for ($j = 0; $j < $n; $j++): ?><td class="tengah"><?= angka($matriks[$i][$j], 3) ?></td><?php endfor; ?></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <p class="kosong">Sel di bawah diagonal otomatis berupa kebalikan (1/nilai) dari sel di atasnya.</p>
    </div>
    <?php endif; ?>

    <div class="card">
        <h2>Skala Penilaian</h2>
        <div class="tabel-wrap">
            <table>
                <tr><th class="tengah">Nilai</th><th>Arti</th></tr>
                <tr><td class="tengah">1</td><td>Sama penting</td></tr>
                <tr><td class="tengah">3</td><td>Sedikit lebih penting</td></tr>
                <tr><td class="tengah">5</td><td>Lebih penting</td></tr>
                <tr><td class="tengah">7</td><td>Sangat lebih penting</td></tr>
                <tr><td class="tengah">9</td><td>Mutlak lebih penting</td></tr>
                <tr><td class="tengah">2, 4, 6, 8</td><td>Nilai tengah di antara dua tingkat</td></tr>
            </table>
        </div>
    </div>
</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
