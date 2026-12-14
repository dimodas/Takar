<?php
/**
 * lib/detail.php
 * Memuat data satu perhitungan dan menghitung seluruh langkah beserta angka antaranya,
 * untuk halaman yang menampilkan proses AHP-TOPSIS langkah demi langkah.
 */
require_once __DIR__ . '/penilaian.php';
require_once __DIR__ . '/ahp.php';
require_once __DIR__ . '/topsis.php';

/** Kriteria aktif, pasangan perbandingan, dan data mentah bahan untuk satu perhitungan. */
function muat_data_perhitungan(PDO $db, int $id): array
{
    $krit = $db->query(
        'SELECT id, kode_kriteria, nama_kriteria, atribut FROM kriteria WHERE status_aktif = 1 ORDER BY urutan'
    )->fetchAll();
    $posisi = [];
    foreach ($krit as $p => $k) {
        $posisi[(int)$k['id']] = $p;
    }

    $st = $db->prepare(
        'SELECT kriteria_i_id, kriteria_j_id, nilai_perbandingan FROM perbandingan_ahp WHERE perhitungan_id = :id'
    );
    $st->execute([':id' => $id]);
    $pasangan = [];
    foreach ($st->fetchAll() as $r) {
        $i = $posisi[(int)$r['kriteria_i_id']] ?? null;
        $j = $posisi[(int)$r['kriteria_j_id']] ?? null;
        if ($i !== null && $j !== null) {
            $pasangan[] = [$i, $j, $r['nilai_perbandingan']];
        }
    }

    $st = $db->prepare(
        'SELECT d.*, b.nama_bahan, b.kode_bahan, b.satuan
         FROM data_penilaian d JOIN bahan_baku b ON b.id = d.bahan_baku_id
         WHERE d.perhitungan_id = :id ORDER BY b.kode_bahan'
    );
    $st->execute([':id' => $id]);

    return ['krit' => $krit, 'pasangan' => $pasangan, 'bahan' => $st->fetchAll()];
}

/** Hanya bagian AHP (cukup untuk halaman bobot dan konsistensi). */
function hitung_ahp_detail(array $data): array
{
    $matriks = ahp_bangun_matriks($data['pasangan'], count($data['krit']));
    return ['matriks' => $matriks, 'ahp' => ahp_hitung($matriks)];
}

/** AHP + nilai C1-C5 + TOPSIS lengkap dengan angka antara. */
function hitung_detail(array $data): array
{
    $hasil = hitung_ahp_detail($data);
    if (count($data['bahan']) < 2) {
        throw new InvalidArgumentException('Minimal 2 bahan baku harus dinilai.');
    }
    $nilaiC = $X = [];
    foreach ($data['bahan'] as $i => $d) {
        $nilaiC[$i] = hitung_kriteria($d);
        $X[$i] = array_map(fn($k) => $nilaiC[$i][$k['kode_kriteria']], $data['krit']);
    }
    $hasil['nilaiC'] = $nilaiC;
    $hasil['X'] = $X;
    $hasil['topsis'] = topsis_hitung($X, $hasil['ahp']['bobot'], array_column($data['krit'], 'atribut'));
    return $hasil;
}

/** Hasil TOPSIS yang tersimpan di database: bahan_baku_id => ['v' => ..., 'ranking' => ...] */
function muat_hasil_tersimpan(PDO $db, int $id): array
{
    $st = $db->prepare('SELECT bahan_baku_id, nilai_preferensi, ranking FROM hasil_topsis WHERE perhitungan_id = :id');
    $st->execute([':id' => $id]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int)$r['bahan_baku_id']] = ['v' => (float)$r['nilai_preferensi'], 'ranking' => (int)$r['ranking']];
    }
    return $out;
}

/** Apakah hitung ulang sama dengan yang tersimpan? (toleransi karena penyimpanan dibulatkan) */
function cocok_dengan_tersimpan(array $data, array $detail, array $tersimpan): bool
{
    if (count($tersimpan) !== count($data['bahan'])) {
        return false;
    }
    foreach ($data['bahan'] as $i => $d) {
        $t = $tersimpan[(int)$d['bahan_baku_id']] ?? null;
        if (!$t || abs($t['v'] - $detail['topsis']['v'][$i]) > 1e-4 || $t['ranking'] !== $detail['topsis']['ranking'][$i]) {
            return false;
        }
    }
    return true;
}
