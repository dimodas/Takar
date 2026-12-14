<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/perhitungan.php';

// Kode otomatis: P-TANGGAL-NOMOR, mis. P-20261206-001 (nomor = terbesar hari itu + 1)
function kode_perhitungan_baru(PDO $db, string $tanggal): string
{
    $awalan = 'P-' . str_replace('-', '', $tanggal) . '-';
    $st = $db->prepare(
        'SELECT MAX(CAST(SUBSTRING(kode_perhitungan, :panjang) AS UNSIGNED))
         FROM perhitungan WHERE kode_perhitungan LIKE :pola'
    );
    $st->execute([':panjang' => strlen($awalan) + 1, ':pola' => $awalan . '%']);
    return $awalan . str_pad((string)((int)$st->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
}

$error = [];
$form  = ['tanggal' => date('Y-m-d'), 'catatan' => '', 'salin_dari' => '0'];

// ---- Proses aksi (sebelum ada output HTML) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect('perhitungan.php');
    }
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'buat') {
        $form['tanggal']    = trim((string)($_POST['tanggal'] ?? ''));
        $form['catatan']    = trim((string)($_POST['catatan'] ?? ''));
        $form['salin_dari'] = (string)(int)($_POST['salin_dari'] ?? 0);

        $dt = DateTime::createFromFormat('Y-m-d', $form['tanggal']);
        if (!$dt || $dt->format('Y-m-d') !== $form['tanggal']) {
            $error['tanggal'] = 'Tanggal tidak valid.';
        }
        if (panjang($form['catatan']) > 500) {
            $error['catatan'] = 'Catatan maksimal 500 karakter.';
        }

        if (!$error) {
            $db = db();
            $db->beginTransaction();
            try {
                $baruId = 0;
                for ($coba = 0; $coba < 3 && !$baruId; $coba++) {
                    try {
                        $st = $db->prepare(
                            'INSERT INTO perhitungan (kode_perhitungan, tanggal, dibuat_oleh, catatan)
                             VALUES (:kode, :tgl, :user, :cat)'
                        );
                        $st->execute([
                            ':kode' => kode_perhitungan_baru($db, $form['tanggal']),
                            ':tgl'  => $form['tanggal'],
                            ':user' => pengguna_saat_ini(),
                            ':cat'  => $form['catatan'] === '' ? null : $form['catatan'],
                        ]);
                        $baruId = (int)$db->lastInsertId();
                    } catch (PDOException $ex) {
                        if ($ex->getCode() !== '23000' || $coba === 2) throw $ex;   // kode bentrok: coba lagi
                    }
                }

                $disalin = 0;
                $ahpSiap = false;
                $sumber  = (int)$form['salin_dari'];
                if ($sumber > 0) {
                    $st = $db->prepare(
                        'INSERT INTO perbandingan_ahp (perhitungan_id, kriteria_i_id, kriteria_j_id, nilai_perbandingan)
                         SELECT :baru, kriteria_i_id, kriteria_j_id, nilai_perbandingan
                         FROM perbandingan_ahp WHERE perhitungan_id = :lama'
                    );
                    $st->execute([':baru' => $baruId, ':lama' => $sumber]);
                    $disalin = $st->rowCount();
                    if ($disalin > 0) {
                        $ahpSiap = hitung_dan_simpan_ahp($db, $baruId);
                    }
                }
                $db->commit();

                set_perhitungan_aktif($baruId);
                flash_set('ok', 'Perhitungan baru dibuat'
                    . ($disalin
                        ? " dengan $disalin perbandingan kriteria disalin"
                          . ($ahpSiap ? ', bobot kriteria sudah dihitung (konsisten). Lanjutkan ke penilaian alternatif.'
                                      : '. Periksa lalu simpan untuk menghitung konsistensinya.')
                        : '. Isi perbandingan kriteria di bawah ini.'));
                redirect($ahpSiap ? 'penilaian.php' : 'perbandingan_ahp.php');
            } catch (PDOException $ex) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('Buat perhitungan gagal: ' . $ex->getMessage());
                $error['umum'] = 'Terjadi kesalahan saat membuat perhitungan. Coba lagi.';
            }
        }
    }

    if ($aksi === 'pilih') {
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT kode_perhitungan FROM perhitungan WHERE id = :id');
        $st->execute([':id' => $id]);
        if ($kode = $st->fetchColumn()) {
            set_perhitungan_aktif($id);
            flash_set('ok', "Perhitungan $kode dipilih sebagai perhitungan aktif.");
        } else {
            flash_set('gagal', 'Perhitungan tidak ditemukan.');
        }
        redirect('perhitungan.php');
    }

    if ($aksi === 'hapus') {
        if (!adalah_owner()) {
            flash_set('gagal', 'Hanya owner yang dapat menghapus perhitungan.');
            redirect('perhitungan.php');
        }
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare("DELETE FROM perhitungan WHERE id = :id AND status <> 'selesai'");
        $st->execute([':id' => $id]);
        if ($st->rowCount() > 0) {
            if (perhitungan_aktif_id() === $id) unset($_SESSION['perhitungan_id']);
            flash_set('ok', 'Perhitungan draf dihapus.');
        } else {
            flash_set('gagal', 'Perhitungan yang sudah selesai tidak dapat dihapus (disimpan sebagai riwayat).');
        }
        redirect('perhitungan.php');
    }
}

$judul_halaman = 'Perhitungan';
$menu_aktif    = 'perhitungan';
require __DIR__ . '/includes/header.php';

$daftar = db()->query(
    'SELECT p.id, p.kode_perhitungan, p.tanggal, p.status, p.cr, u.nama AS pembuat,
            (SELECT COUNT(*) FROM data_penilaian d WHERE d.perhitungan_id = p.id) AS jml_bahan
     FROM perhitungan p LEFT JOIN users u ON u.id = p.dibuat_oleh
     ORDER BY p.id DESC'
)->fetchAll();
$aktifId = perhitungan_aktif_id();
?>

<div class="card" style="margin-bottom:16px">
    <h2>Buat Perhitungan Baru</h2>
    <?php if (isset($error['umum'])): ?><div class="alert alert-gagal"><?= e($error['umum']) ?></div><?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="buat">
        <div class="form-grid">
            <div class="<?= isset($error['tanggal']) ? 'bidang-error' : '' ?>">
                <label for="tanggal">Tanggal penilaian</label>
                <input type="date" id="tanggal" name="tanggal" value="<?= e($form['tanggal']) ?>">
                <?php if (isset($error['tanggal'])): ?><div class="pesan-error"><?= e($error['tanggal']) ?></div><?php endif; ?>
            </div>
            <div>
                <label for="salin_dari">Salin perbandingan kriteria dari
                    <span class="bantuan">(opsional)</span></label>
                <select id="salin_dari" name="salin_dari">
                    <option value="0">Mulai dari kosong</option>
                    <?php foreach ($daftar as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= $form['salin_dari'] === (string)$d['id'] ? 'selected' : '' ?>>
                            <?= e($d['kode_perhitungan']) ?> (<?= e($d['tanggal']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="penuh <?= isset($error['catatan']) ? 'bidang-error' : '' ?>">
                <label for="catatan">Catatan <span class="bantuan">(opsional)</span></label>
                <input type="text" id="catatan" name="catatan" maxlength="500" value="<?= e($form['catatan']) ?>"
                       placeholder="contoh: Pendataan akhir pekan">
                <?php if (isset($error['catatan'])): ?><div class="pesan-error"><?= e($error['catatan']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-aksi"><button class="btn" type="submit">Buat Perhitungan</button></div>
    </form>
    <p class="kosong">Bobot kriteria biasanya tetap selama preferensi owner tidak berubah, jadi menyalin
       perbandingan dari perhitungan sebelumnya menghemat pengisian ulang.</p>
</div>

<div class="card">
    <h2>Daftar Perhitungan</h2>
    <?php if (!$daftar): ?>
        <p class="kosong">Belum ada perhitungan.</p>
    <?php else: ?>
        <div class="tabel-wrap">
            <table>
                <tr><th>Kode</th><th>Tanggal</th><th>Status</th><th class="angka">CR</th>
                    <th class="angka">Bahan dinilai</th><th>Dibuat oleh</th><th>Aksi</th></tr>
                <?php foreach ($daftar as $d): ?>
                    <tr>
                        <td><?= e($d['kode_perhitungan']) ?>
                            <?php if ((int)$d['id'] === $aktifId): ?><span class="lencana ok">Aktif</span><?php endif; ?></td>
                        <td><?= e($d['tanggal']) ?></td>
                        <td><span class="lencana <?= $d['status'] === 'draft' ? 'off' : 'ok' ?>"><?= e(label_status($d['status'])) ?></span></td>
                        <td class="angka"><?= $d['cr'] === null ? '-' : angka($d['cr'], 4) ?></td>
                        <td class="angka"><?= (int)$d['jml_bahan'] ?></td>
                        <td><?= e($d['pembuat'] ?? '-') ?></td>
                        <td>
                            <div class="aksi">
                                <?php if ((int)$d['id'] !== $aktifId): ?>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="pilih">
                                        <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                        <button class="btn btn-kecil btn-garis" type="submit">Pilih</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($d['status'] !== 'selesai' && adalah_owner()): ?>
                                    <form method="post" onsubmit="return confirm('Hapus perhitungan draf ini beserta isinya?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                        <button class="btn btn-kecil btn-bahaya" type="submit">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <p class="kosong">Perhitungan berstatus Selesai tidak dapat diubah atau dihapus, supaya riwayat tetap utuh.
           Untuk mengubahnya, buat perhitungan baru.</p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
