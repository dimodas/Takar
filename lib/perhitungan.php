<?php
/**
 * lib/perhitungan.php
 * Menjalankan satu perhitungan penuh dari data mentah di database, lalu menyimpan hasilnya.
 * Semua penulisan dibungkus transaksi: berhasil semua atau tidak ada yang berubah.
 */
require_once __DIR__ . '/penilaian.php';
require_once __DIR__ . '/ahp.php';
require_once __DIR__ . '/topsis.php';
require_once __DIR__ . '/detail.php';

/**
 * Menghitung AHP dari perbandingan yang sudah tersimpan. Bila lengkap dan konsisten, bobot dan ukuran
 * konsistensi disimpan dan status menjadi 'ahp_selesai'. Dipakai saat perbandingan disalin dari perhitungan lain,
 * supaya perhitungan baru tidak macet menunggu owner menyimpan ulang form yang isinya sama.
 * Panggil di dalam transaksi milik pemanggil. @return true bila bobot berhasil disiapkan.
 */
function hitung_dan_simpan_ahp(PDO $db, int $perhitunganId): bool
{
    $data = muat_data_perhitungan($db, $perhitunganId);
    try {
        $ahp = hitung_ahp_detail($data)['ahp'];
    } catch (InvalidArgumentException $ex) {
        return false;                                    // belum lengkap: biarkan draf
    }
    $db->prepare('DELETE FROM bobot_ahp WHERE perhitungan_id = :id')->execute([':id' => $perhitunganId]);
    if ($ahp['konsisten']) {
        $ins = $db->prepare('INSERT INTO bobot_ahp (perhitungan_id, kriteria_id, bobot) VALUES (:p, :k, :b)');
        foreach ($data['krit'] as $pos => $k) {
            $ins->execute([':p' => $perhitunganId, ':k' => $k['id'], ':b' => round($ahp['bobot'][$pos], 6)]);
        }
    }
    $db->prepare('UPDATE perhitungan SET lambda_max = :lm, ci = :ci, cr = :cr, status = :s WHERE id = :id')->execute([
        ':lm' => round($ahp['lambda_max'], 6), ':ci' => round($ahp['ci'], 6), ':cr' => round($ahp['cr'], 6),
        ':s' => $ahp['konsisten'] ? 'ahp_selesai' : 'draft', ':id' => $perhitunganId,
    ]);
    return $ahp['konsisten'];
}

/**
 * @return array ['berhasil' => bool, 'pesan' => string, 'cr' => ?float, 'ranking' => array]
 *   - berhasil = false dengan pesan jelas bila data belum layak (bukan error program)
 *   - error tak terduga (misalnya database mati) dilempar sebagai exception
 */
function jalankan_perhitungan(PDO $db, int $perhitunganId): array
{
    $db->beginTransaction();

    try {
        // Kunci baris perhitungan agar tidak ada dua proses menghitung bersamaan
        $st = $db->prepare('SELECT id FROM perhitungan WHERE id = :id FOR UPDATE');
        $st->execute([':id' => $perhitunganId]);
        if (!$st->fetch()) {
            throw new InvalidArgumentException('Perhitungan tidak ditemukan.');
        }

        // ---- 1. Baca data ----
        $krit = $db->query(
            'SELECT id, kode_kriteria, atribut FROM kriteria WHERE status_aktif = 1 ORDER BY urutan'
        )->fetchAll();
        $n = count($krit);
        $posisi = [];                                   // id kriteria -> posisi 0..n-1
        foreach ($krit as $p => $k) {
            $posisi[(int)$k['id']] = $p;
        }

        $st = $db->prepare(
            'SELECT kriteria_i_id, kriteria_j_id, nilai_perbandingan
             FROM perbandingan_ahp WHERE perhitungan_id = :id'
        );
        $st->execute([':id' => $perhitunganId]);
        $pasangan = [];
        foreach ($st->fetchAll() as $r) {
            $i = $posisi[(int)$r['kriteria_i_id']] ?? null;
            $j = $posisi[(int)$r['kriteria_j_id']] ?? null;
            if ($i === null || $j === null) {
                continue;                               // abaikan pasangan dari kriteria nonaktif
            }
            $pasangan[] = [$i, $j, $r['nilai_perbandingan']];
        }

        $st = $db->prepare(
            'SELECT d.*, b.nama_bahan FROM data_penilaian d
             JOIN bahan_baku b ON b.id = d.bahan_baku_id
             WHERE d.perhitungan_id = :id ORDER BY b.kode_bahan'
        );
        $st->execute([':id' => $perhitunganId]);
        $bahan = $st->fetchAll();
        if (count($bahan) < 2) {
            throw new InvalidArgumentException('Minimal 2 bahan baku harus dinilai sebelum dihitung.');
        }

        // ---- 2. Hitung AHP ----
        $ahp = ahp_hitung(ahp_bangun_matriks($pasangan, $n));

        // Hasil lama selalu dibersihkan, supaya hitung ulang tidak menggandakan data
        foreach (['bobot_ahp', 'penilaian_alternatif', 'hasil_topsis'] as $tabel) {
            $db->prepare("DELETE FROM $tabel WHERE perhitungan_id = :id")
               ->execute([':id' => $perhitunganId]);
        }

        $ukurAhp = [
            ':lm' => round($ahp['lambda_max'], 6), ':ci' => round($ahp['ci'], 6),
            ':cr' => round($ahp['cr'], 6), ':id' => $perhitunganId,
        ];

        // ---- 3. Bila tidak konsisten: simpan ukuran konsistensi saja, TOPSIS tidak dijalankan ----
        if (!$ahp['konsisten']) {
            $db->prepare("UPDATE perhitungan SET lambda_max = :lm, ci = :ci, cr = :cr,
                          status = 'draft' WHERE id = :id")->execute($ukurAhp);
            $db->commit();
            return [
                'berhasil' => false, 'cr' => $ahp['cr'], 'ranking' => [],
                'pesan' => 'Perbandingan kriteria tidak konsisten (CR = '
                         . number_format($ahp['cr'], 4, ',', '.')
                         . ', batas 0,1). Perbaiki penilaian perbandingan lalu hitung ulang.',
            ];
        }

        // ---- 4. Nilai C1-C5 dan TOPSIS ----
        $X = $nilaiC = [];
        foreach ($bahan as $i => $d) {
            $nilaiC[$i] = hitung_kriteria($d);
            $X[$i] = array_map(fn($k) => $nilaiC[$i][$k['kode_kriteria']], $krit);
        }
        $topsis = topsis_hitung($X, $ahp['bobot'], array_column($krit, 'atribut'));

        // ---- 5. Simpan ----
        $insBobot = $db->prepare(
            'INSERT INTO bobot_ahp (perhitungan_id, kriteria_id, bobot) VALUES (:p, :k, :b)'
        );
        foreach ($krit as $pos => $k) {
            $insBobot->execute([':p' => $perhitunganId, ':k' => $k['id'],
                                ':b' => round($ahp['bobot'][$pos], 6)]);
        }

        $insNilai = $db->prepare(
            'INSERT INTO penilaian_alternatif (perhitungan_id, bahan_baku_id, kriteria_id, nilai)
             VALUES (:p, :b, :k, :n)'
        );
        $insHasil = $db->prepare(
            'INSERT INTO hasil_topsis (perhitungan_id, bahan_baku_id, d_plus, d_minus, nilai_preferensi, ranking)
             VALUES (:p, :b, :dp, :dm, :v, :r)'
        );
        $ranking = [];
        foreach ($bahan as $i => $d) {
            foreach ($krit as $k) {
                $insNilai->execute([':p' => $perhitunganId, ':b' => $d['bahan_baku_id'],
                                    ':k' => $k['id'], ':n' => round($nilaiC[$i][$k['kode_kriteria']], 4)]);
            }
            $insHasil->execute([
                ':p' => $perhitunganId, ':b' => $d['bahan_baku_id'],
                ':dp' => round($topsis['d_plus'][$i], 6), ':dm' => round($topsis['d_min'][$i], 6),
                ':v' => round($topsis['v'][$i], 6), ':r' => $topsis['ranking'][$i],
            ]);
            $ranking[] = ['bahan' => $d['nama_bahan'], 'v' => $topsis['v'][$i], 'ranking' => $topsis['ranking'][$i]];
        }
        usort($ranking, fn($a, $b) => $a['ranking'] <=> $b['ranking']);

        $db->prepare("UPDATE perhitungan SET lambda_max = :lm, ci = :ci, cr = :cr,
                      status = 'selesai' WHERE id = :id")->execute($ukurAhp);

        $db->commit();
        return ['berhasil' => true, 'cr' => $ahp['cr'], 'ranking' => $ranking,
                'pesan' => 'Perhitungan selesai. Prioritas teratas: ' . $ranking[0]['bahan'] . '.'];

    } catch (InvalidArgumentException $ex) {
        // Data belum layak: batalkan, kembalikan pesan untuk pengguna
        if ($db->inTransaction()) $db->rollBack();
        return ['berhasil' => false, 'pesan' => $ex->getMessage(), 'cr' => null, 'ranking' => []];
    } catch (Throwable $ex) {
        // Kesalahan tak terduga: batalkan lalu teruskan agar tercatat
        if ($db->inTransaction()) $db->rollBack();
        throw $ex;
    }
}
