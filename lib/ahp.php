<?php
/**
 * lib/ahp.php - perhitungan bobot kriteria (AHP) dan uji konsistensi.
 * Fungsi murni: tidak menyentuh database.
 */

// Indeks Random (RI) Saaty untuk ukuran matriks n = 1..10
const AHP_RI = [1 => 0.0, 2 => 0.0, 3 => 0.58, 4 => 0.90, 5 => 1.12,
                6 => 1.24, 7 => 1.32, 8 => 1.41, 9 => 1.45, 10 => 1.49];

// Batas konsistensi: CR harus <= 0,1
const AHP_BATAS_CR = 0.1;

/**
 * Membuat matriks n x n dari pasangan yang diisi owner (segitiga atas).
 * Sel kebalikannya diisi otomatis (1/nilai), diagonal = 1.
 *
 * @param array $pasangan  daftar [i, j, nilai]; i dan j berupa indeks 0..n-1
 * @throws InvalidArgumentException bila pasangan tidak lengkap, ganda, atau tidak valid
 */
function ahp_bangun_matriks(array $pasangan, int $n): array
{
    if ($n < 2 || $n > 10) {
        throw new InvalidArgumentException('Jumlah kriteria harus 2 sampai 10.');
    }

    $m = array_fill(0, $n, array_fill(0, $n, 1.0));
    $sudah = [];

    foreach ($pasangan as [$i, $j, $nilai]) {
        $i = (int)$i;
        $j = (int)$j;
        $nilai = (float)$nilai;

        if ($i < 0 || $j < 0 || $i >= $n || $j >= $n || $i === $j) {
            throw new InvalidArgumentException('Pasangan kriteria tidak valid.');
        }
        if ($nilai <= 0) {
            throw new InvalidArgumentException('Nilai perbandingan harus lebih dari 0.');
        }

        $kunci = min($i, $j) . '-' . max($i, $j);
        if (isset($sudah[$kunci])) {
            throw new InvalidArgumentException('Ada pasangan kriteria yang diisi dua kali.');
        }
        $sudah[$kunci] = true;

        $m[$i][$j] = $nilai;
        $m[$j][$i] = 1 / $nilai;
    }

    $perlu = $n * ($n - 1) / 2;
    if (count($sudah) !== $perlu) {
        throw new InvalidArgumentException(
            'Perbandingan belum lengkap: terisi ' . count($sudah) . ' dari ' . $perlu . ' pasangan.'
        );
    }
    return $m;
}

/**
 * Menghitung bobot, lambda maks, CI, dan CR dari matriks perbandingan.
 *
 * @return array ['bobot' => [...], 'lambda_max', 'ci', 'ri', 'cr', 'konsisten' => bool,
 *                'jumlah_kolom', 'normalisasi', 'aw', 'lambda_baris' (angka antara)]
 */
function ahp_hitung(array $m): array
{
    $n = count($m);

    // 1) jumlah tiap kolom
    $jumlahKolom = array_fill(0, $n, 0.0);
    for ($i = 0; $i < $n; $i++) {
        for ($j = 0; $j < $n; $j++) {
            $jumlahKolom[$j] += $m[$i][$j];
        }
    }

    // 2) normalisasi per kolom, lalu rata-rata tiap baris = bobot (vektor prioritas)
    $norm  = [];
    $bobot = array_fill(0, $n, 0.0);
    for ($i = 0; $i < $n; $i++) {
        $total = 0.0;
        for ($j = 0; $j < $n; $j++) {
            $norm[$i][$j] = $m[$i][$j] / $jumlahKolom[$j];
            $total += $norm[$i][$j];
        }
        $bobot[$i] = $total / $n;
    }

    // 3) lambda maks: rata-rata dari (A x bobot)_i / bobot_i
    $aw = $lambdaBaris = [];
    $lambda = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $ab = 0.0;
        for ($j = 0; $j < $n; $j++) {
            $ab += $m[$i][$j] * $bobot[$j];
        }
        $aw[$i] = $ab;
        $lambdaBaris[$i] = $ab / $bobot[$i];
        $lambda += $lambdaBaris[$i];
    }
    $lambdaMax = $lambda / $n;

    // 4) CI dan CR (matriks yang konsisten sempurna dapat menghasilkan CI -1e-16, jadi dijepit ke 0)
    $ci = max(0.0, ($lambdaMax - $n) / ($n - 1));
    $ri = AHP_RI[$n];
    $cr = $ri > 0 ? $ci / $ri : 0.0;

    return [
        'bobot'      => $bobot,
        // angka antara, untuk ditampilkan langkah demi langkah
        'jumlah_kolom'  => $jumlahKolom,
        'normalisasi'   => $norm,
        'aw'            => $aw,
        'lambda_baris'  => $lambdaBaris,
        'lambda_max' => $lambdaMax,
        'ci'         => $ci,
        'ri'         => $ri,
        'cr'         => $cr,
        'konsisten'  => $cr <= AHP_BATAS_CR,
    ];
}
