<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/penilaian.php';
require_once __DIR__ . '/lib/perhitungan.php';

/* ---------- Perhitungan aktif ---------- */
$id = perhitungan_aktif_id();
$st = db()->prepare('SELECT * FROM perhitungan WHERE id = :id');
$st->execute([':id' => $id]);
$hitung = $st->fetch();
if (!$hitung) {
    flash_set('gagal', 'Pilih atau buat perhitungan terlebih dahulu.');
    redirect('perhitungan.php');
}
$bisaUbah = $hitung['status'] !== 'selesai';

/* ---------- Data pendukung ---------- */
$bahanAktif = db()->query(
    'SELECT id, kode_bahan, nama_bahan, kategori, satuan, stok_minimum
     FROM bahan_baku WHERE status_aktif = 1 ORDER BY kode_bahan'
)->fetchAll();
$bahanById = [];
foreach ($bahanAktif as $b) {
    $bahanById[(int)$b['id']] = $b;
}

$st = db()->prepare(
    'SELECT d.*, b.kode_bahan, b.nama_bahan, b.satuan
     FROM data_penilaian d JOIN bahan_baku b ON b.id = d.bahan_baku_id
     WHERE d.perhitungan_id = :id ORDER BY b.kode_bahan'
);
$st->execute([':id' => $id]);
$dinilai = [];                                   // bahan_baku_id => baris
foreach ($st->fetchAll() as $r) {
    $dinilai[(int)$r['bahan_baku_id']] = $r;
}

$krit = db()->query(
    'SELECT kode_kriteria, nama_kriteria, atribut, satuan_ukur FROM kriteria
     WHERE status_aktif = 1 ORDER BY urutan'
)->fetchAll();

$kolomAngka = [
    'stok_tersedia'     => ['Stok tersedia', false],
    'stok_minimum'      => ['Stok minimum', true],
    'pemakaian_harian'  => ['Pemakaian harian', true],
    'harga_satuan'      => ['Harga satuan', false],
    'rencana_pembelian' => ['Rencana pembelian', false],
];
$labelPenting = [5 => 'Sangat penting', 4 => 'Penting', 3 => 'Cukup penting', 2 => 'Kurang penting', 1 => 'Tidak penting'];

$error = [];
$form  = ['bahan_baku_id' => '', 'stok_tersedia' => '', 'stok_minimum' => '', 'pemakaian_harian' => '',
          'harga_satuan' => '', 'rencana_pembelian' => '', 'kepentingan' => ''];

/* ---------- Proses aksi ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect('penilaian.php');
    }
    if (!$bisaUbah) {
        flash_set('gagal', 'Perhitungan ini sudah selesai dan tidak dapat diubah. Buat perhitungan baru.');
        redirect('penilaian.php');
    }
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'hapus') {
        $bid = (int)($_POST['bahan_baku_id'] ?? 0);
        db()->prepare('DELETE FROM data_penilaian WHERE perhitungan_id = :p AND bahan_baku_id = :b')
            ->execute([':p' => $id, ':b' => $bid]);
        flash_set('ok', 'Penilaian dihapus.');
        redirect('penilaian.php');
    }

    if ($aksi === 'hitung') {
        if (!adalah_owner()) {
            flash_set('gagal', 'Hanya owner yang dapat menjalankan perhitungan.');
            redirect('penilaian.php');
        }
        $hasil = jalankan_perhitungan(db(), $id);
        flash_set($hasil['berhasil'] ? 'ok' : 'gagal', $hasil['pesan']);
        redirect($hasil['berhasil'] ? 'dashboard.php' : 'penilaian.php');
    }

    if ($aksi === 'simpan') {
        foreach ($form as $kolom => $_) {
            $form[$kolom] = trim((string)($_POST[$kolom] ?? ''));
        }
        $bid = (int)$form['bahan_baku_id'];
        if (!isset($bahanById[$bid])) {
            $error['bahan_baku_id'] = 'Pilih bahan baku yang valid.';
        }

        $nilai = [];
        foreach ($kolomAngka as $kolom => [$label, $harusPositif]) {
            $v = angka_dari_input($form[$kolom]);
            if ($v === null) {
                $error[$kolom] = "$label harus berupa angka (pakai koma untuk desimal).";
            } elseif ($harusPositif && $v <= 0) {
                $error[$kolom] = "$label harus lebih dari 0.";
            } elseif (!$harusPositif && $v < 0) {
                $error[$kolom] = "$label tidak boleh negatif.";
            } elseif ($v > 9999999999.99) {
                $error[$kolom] = "$label terlalu besar.";
            } else {
                $nilai[$kolom] = round($v, 2);
            }
        }
        if (!preg_match('/^[1-5]$/', $form['kepentingan'])) {
            $error['kepentingan'] = 'Pilih tingkat kepentingan operasional (1-5).';
        }

        if (!$error) {
            try {
                db()->prepare(
                    'INSERT INTO data_penilaian
                        (perhitungan_id, bahan_baku_id, stok_tersedia, stok_minimum, pemakaian_harian,
                         harga_satuan, rencana_pembelian, kepentingan)
                     VALUES (:p, :b, :stok, :smin, :pakai, :harga, :rencana, :penting)
                     ON DUPLICATE KEY UPDATE
                        stok_tersedia = VALUES(stok_tersedia), stok_minimum = VALUES(stok_minimum),
                        pemakaian_harian = VALUES(pemakaian_harian), harga_satuan = VALUES(harga_satuan),
                        rencana_pembelian = VALUES(rencana_pembelian), kepentingan = VALUES(kepentingan)'
                )->execute([
                    ':p' => $id, ':b' => $bid, ':stok' => $nilai['stok_tersedia'], ':smin' => $nilai['stok_minimum'],
                    ':pakai' => $nilai['pemakaian_harian'], ':harga' => $nilai['harga_satuan'],
                    ':rencana' => $nilai['rencana_pembelian'], ':penting' => (int)$form['kepentingan'],
                ]);

                // Arahkan ke bahan berikutnya yang belum dinilai agar pengisian beruntun
                $berikut = 0;
                foreach ($bahanAktif as $b) {
                    if ((int)$b['id'] !== $bid && !isset($dinilai[(int)$b['id']])) { $berikut = (int)$b['id']; break; }
                }
                flash_set('ok', 'Penilaian ' . $bahanById[$bid]['nama_bahan'] . ' disimpan.');
                redirect('penilaian.php' . ($berikut ? '?bahan=' . $berikut : ''));
            } catch (PDOException $ex) {
                error_log('Simpan penilaian gagal: ' . $ex->getMessage());
                $error['umum'] = 'Terjadi kesalahan saat menyimpan. Coba lagi.';
            }
        }
    }
}

/* ---------- Nilai awal form (bukan saat gagal validasi) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$error) {
    $pilih = (int)($_GET['bahan'] ?? 0);
    if (!isset($bahanById[$pilih])) {
        $pilih = 0;
        foreach ($bahanAktif as $b) {                       // bahan pertama yang belum dinilai
            if (!isset($dinilai[(int)$b['id']])) { $pilih = (int)$b['id']; break; }
        }
        if (!$pilih && $bahanAktif) $pilih = (int)$bahanAktif[0]['id'];
    }
    $form['bahan_baku_id'] = (string)$pilih;
    if ($pilih && isset($dinilai[$pilih])) {                // sudah dinilai: tampilkan nilai tersimpan
        $r = $dinilai[$pilih];
        foreach (array_keys($kolomAngka) as $kolom) $form[$kolom] = angka_ke_input($r[$kolom]);
        $form['kepentingan'] = (string)$r['kepentingan'];
    } elseif ($pilih) {                                     // belum: pakai stok minimum bawaan master
        $form['stok_minimum'] = angka_ke_input($bahanById[$pilih]['stok_minimum']);
    }
}
$bahanDipilih = $bahanById[(int)$form['bahan_baku_id']] ?? null;

$judul_halaman = 'Penilaian Alternatif';
$menu_aktif    = 'penilaian';
$skrip_halaman = ['assets/js/penilaian.js'];
require __DIR__ . '/includes/header.php';

$jmlDinilai = count($dinilai);
$siapAhp    = in_array($hitung['status'], ['ahp_selesai', 'selesai'], true);
$siapBahan  = $jmlDinilai >= 2;
$belum = array_filter($bahanAktif, fn($b) => !isset($dinilai[(int)$b['id']]));

// Data bahan untuk pratinjau JS (json_encode dengan flag aman agar tidak bisa menutup tag script)
$dataJs = [];
foreach ($bahanAktif as $b) {
    $dataJs[(int)$b['id']] = ['satuan' => $b['satuan']];
}
?>

<?php if (!$bisaUbah): ?>
    <div class="alert alert-gagal">Perhitungan <?= e($hitung['kode_perhitungan']) ?> sudah selesai sehingga penilaiannya hanya bisa dilihat.
        Buat perhitungan baru bila ingin menilai ulang.</div>
<?php endif; ?>

<script type="application/json" id="data-bahan"><?= json_encode($dataJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<div class="grid grid-2" style="align-items:start">

<!-- ================= KIRI: FORM ================= -->
<div class="card">
    <h2>Input Penilaian Alternatif</h2>
    <?php if (!$bahanAktif): ?>
        <p class="kosong">Belum ada bahan baku aktif. Tambahkan di Master Data &rsaquo; Bahan Baku.</p>
    <?php elseif ($bisaUbah): ?>
        <?php if (isset($error['umum'])): ?><div class="alert alert-gagal"><?= e($error['umum']) ?></div><?php endif; ?>
        <form method="post" id="form-penilaian" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">

            <div class="<?= isset($error['bahan_baku_id']) ? 'bidang-error' : '' ?>" style="margin-bottom:14px">
                <label for="bahan_baku_id">1. Bahan baku</label>
                <select id="bahan_baku_id" name="bahan_baku_id" data-url="<?= e(url('penilaian.php')) ?>">
                    <?php foreach ($bahanAktif as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= (string)$b['id'] === $form['bahan_baku_id'] ? 'selected' : '' ?>>
                            <?= e($b['kode_bahan']) ?> &middot; <?= e($b['nama_bahan']) ?> (<?= e($b['satuan']) ?>)<?= isset($dinilai[(int)$b['id']]) ? ' - sudah dinilai' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($error['bahan_baku_id'])): ?><div class="pesan-error"><?= e($error['bahan_baku_id']) ?></div><?php endif; ?>
            </div>

            <label>2. Data persediaan</label>
            <div class="form-grid" style="margin-bottom:14px">
                <?php foreach (['stok_tersedia' => 'Stok tersedia', 'stok_minimum' => 'Stok minimum', 'pemakaian_harian' => 'Pemakaian harian'] as $kolom => $label): ?>
                    <div class="<?= isset($error[$kolom]) ? 'bidang-error' : '' ?> <?= $kolom === 'pemakaian_harian' ? 'penuh' : '' ?>">
                        <label for="<?= $kolom ?>"><span class="bantuan"><?= e($label) ?> (<?= e($bahanDipilih['satuan'] ?? '') ?>)</span></label>
                        <input type="text" id="<?= $kolom ?>" name="<?= $kolom ?>" inputmode="decimal" value="<?= e($form[$kolom]) ?>">
                        <?php if (isset($error[$kolom])): ?><div class="pesan-error"><?= e($error[$kolom]) ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <label>3. Data pengadaan</label>
            <div class="form-grid" style="margin-bottom:14px">
                <?php foreach (['harga_satuan' => 'Harga per satuan (Rp)', 'rencana_pembelian' => 'Rencana pembelian'] as $kolom => $label): ?>
                    <div class="<?= isset($error[$kolom]) ? 'bidang-error' : '' ?>">
                        <label for="<?= $kolom ?>"><span class="bantuan"><?= e($label) ?></span></label>
                        <input type="text" id="<?= $kolom ?>" name="<?= $kolom ?>" inputmode="decimal" value="<?= e($form[$kolom]) ?>">
                        <?php if (isset($error[$kolom])): ?><div class="pesan-error"><?= e($error[$kolom]) ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="<?= isset($error['kepentingan']) ? 'bidang-error' : '' ?>">
                <label>4. Kepentingan operasional
                    <span class="bantuan">(seberapa besar dampak jika bahan ini habis?)</span></label>
                <div class="radio-skala">
                    <?php foreach ($labelPenting as $v => $teks): ?>
                        <label><input type="radio" name="kepentingan" value="<?= $v ?>" <?= $form['kepentingan'] === (string)$v ? 'checked' : '' ?>>
                            <?= $v ?> &ndash; <?= e($teks) ?></label>
                    <?php endforeach; ?>
                </div>
                <?php if (isset($error['kepentingan'])): ?><div class="pesan-error"><?= e($error['kepentingan']) ?></div><?php endif; ?>
            </div>

            <div class="form-aksi"><button class="btn" type="submit">Simpan Penilaian</button></div>
        </form>
    <?php endif; ?>
</div>

<!-- ================= KANAN: PREVIEW ================= -->
<div>
    <div class="card" style="margin-bottom:16px">
        <h2>Preview Penilaian</h2>
        <?php if ($bahanDipilih): ?>
            <div class="pv-identitas">
                <strong><?= e($bahanDipilih['nama_bahan']) ?></strong>
                <small><?= e($bahanDipilih['kode_bahan']) ?> &middot; <?= e($bahanDipilih['kategori']) ?> &middot; <?= e($bahanDipilih['satuan']) ?></small>
            </div>
            <div class="pv-baris"><span>Stok tersedia</span><span id="pv-stok">-</span></div>
            <div class="pv-baris"><span>Stok minimum</span><span id="pv-smin">-</span></div>
            <div class="pv-baris"><span>Pemakaian harian</span><span id="pv-pakai">-</span></div>
            <div class="pv-baris"><span>Ketahanan stok</span><span id="pv-tahan">-</span></div>
            <div class="pv-baris"><span>Kepentingan operasional</span><span id="pv-penting">-</span></div>
            <p><span id="pv-status" class="lencana off">Menunggu data</span></p>

            <div class="tabel-wrap">
                <table>
                    <tr><th>Kriteria</th><th class="angka">Nilai</th><th>Atribut</th></tr>
                    <?php foreach ($krit as $k): ?>
                        <tr>
                            <td><?= e($k['kode_kriteria']) ?> &middot; <?= e($k['nama_kriteria']) ?></td>
                            <td class="angka"><span id="nilai-<?= e($k['kode_kriteria']) ?>">-</span>
                                <small><?= e($k['satuan_ukur'] ?? '') ?></small></td>
                            <td><?= e(ucfirst($k['atribut'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <p class="kosong">Pratinjau hanya untuk memeriksa data sebelum disimpan. Ranking dihitung setelah semua bahan dinilai.</p>
        <?php else: ?>
            <p class="kosong">Pilih bahan baku untuk melihat preview.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Siap Dihitung?</h2>
        <div class="cek"><span class="lencana <?= $siapAhp ? 'ok' : 'gagal' ?>"><?= $siapAhp ? 'Siap' : 'Belum' ?></span>
            Bobot kriteria konsisten
            <?php if (!$siapAhp): ?>(<a href="<?= url('perbandingan_ahp.php') ?>">isi perbandingan kriteria</a>)<?php endif; ?></div>
        <div class="cek"><span class="lencana <?= $siapBahan ? 'ok' : 'gagal' ?>"><?= $siapBahan ? 'Siap' : 'Belum' ?></span>
            Minimal 2 bahan dinilai (<?= $jmlDinilai ?> dari <?= count($bahanAktif) ?> bahan aktif)</div>
        <?php if ($belum): ?>
            <p class="kosong">Belum dinilai: <?= e(implode(', ', array_column($belum, 'nama_bahan'))) ?>. Bahan yang tidak dinilai tidak ikut diranking.</p>
        <?php endif; ?>
        <?php if ($bisaUbah && !adalah_owner()): ?>
            <p class="kosong">Perhitungan dijalankan oleh owner. Beri tahu owner setelah semua bahan dinilai.</p>
        <?php elseif ($bisaUbah): ?>
            <form method="post" class="form-aksi">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hitung">
                <button class="btn" type="submit" <?= ($siapAhp && $siapBahan) ? '' : 'disabled' ?>>Hitung Prioritas Restok</button>
            </form>
        <?php endif; ?>
    </div>
</div>
</div>

<!-- ================= TABEL ALTERNATIF TERNILAI ================= -->
<div class="card" style="margin-top:16px">
    <h2>Alternatif yang Sudah Dinilai</h2>
    <?php if (!$dinilai): ?>
        <p class="kosong">Belum ada bahan yang dinilai pada perhitungan ini.</p>
    <?php else: ?>
        <div class="tabel-wrap">
            <table>
                <tr><th>Bahan</th><th class="angka">C1 (%)</th><th class="angka">C2</th><th class="angka">C3 (hari)</th>
                    <th class="angka">C4 (Rp)</th><th class="angka">C5</th><th>Aksi</th></tr>
                <?php foreach ($dinilai as $bid => $d): $c = hitung_kriteria($d); ?>
                    <tr>
                        <td><?= e($d['nama_bahan']) ?>
                            <?php if ((float)$d['stok_tersedia'] < (float)$d['stok_minimum']): ?>
                                <span class="lencana gagal">Di bawah minimum</span><?php endif; ?></td>
                        <td class="angka"><?= angka($c['C1'], 1) ?></td>
                        <td class="angka"><?= angka($c['C2'], 2) ?> <small><?= e($d['satuan']) ?>/hari</small></td>
                        <td class="angka"><?= angka($c['C3'], 2) ?></td>
                        <td class="angka"><?= angka($c['C4'], 0) ?></td>
                        <td class="angka"><?= (int)$c['C5'] ?></td>
                        <td>
                            <?php if ($bisaUbah): ?>
                                <div class="aksi">
                                    <a class="btn btn-kecil btn-garis" href="<?= url('penilaian.php?bahan=' . (int)$bid) ?>">Ubah</a>
                                    <form method="post" onsubmit="return confirm('Hapus penilaian bahan ini?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="bahan_baku_id" value="<?= (int)$bid ?>">
                                        <button class="btn btn-kecil btn-bahaya" type="submit">Hapus</button>
                                    </form>
                                </div>
                            <?php else: ?>-<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
