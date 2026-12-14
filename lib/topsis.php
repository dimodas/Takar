<?php
/**
 * lib/topsis.php - perangkingan alternatif dengan TOPSIS.
 * Fungsi murni: tidak menyentuh database.
 */

/**
 * @param array $X        matriks keputusan [alternatif][kriteria] (angka)
 * @param array $bobot    bobot tiap kriteria (hasil AHP), urutan sama dengan kolom X
 * @param array $atribut  'benefit' atau 'cost' tiap kriteria, urutan sama dengan kolom X
 * @return array          pembagi, R, Y, a_plus, a_min, d_plus, d_min, v (preferensi), ranking (1 = terbaik)
 * @throws InvalidArgumentException bila ukuran data tidak cocok atau atribut tidak dikenal
 */
function topsis_hitung(array $X, array $bobot, array $atribut): array
{
    $m = count($X);                       // jumlah alternatif
    $n = count($bobot);                   // jumlah kriteria
    if ($m < 1 || $n < 1) {
        throw new InvalidArgumentException('Data TOPSIS kosong.');
    }
    if (count($atribut) !== $n) {
        throw new InvalidArgumentException('Jumlah atribut tidak sama dengan jumlah bobot.');
    }
    foreach ($X as $baris) {
        if (count($baris) !== $n) {
            throw new InvalidArgumentException('Setiap alternatif harus punya nilai untuk semua kriteria.');
        }
    }

    $benefit = [];
    foreach ($atribut as $a) {
        $a = strtolower((string)$a);
        if ($a !== 'benefit' && $a !== 'cost') {
            throw new InvalidArgumentException("Atribut harus 'benefit' atau 'cost'.");
        }
        $benefit[] = ($a === 'benefit');
    }

    // 1) normalisasi vektor: r = x / akar(jumlah x kuadrat per kolom)
    $R = [];
    $pembagi = array_fill(0, $n, 0.0);
    for ($j = 0; $j < $n; $j++) {
        $jumlah = 0.0;
        for ($i = 0; $i < $m; $i++) {
            $jumlah += $X[$i][$j] ** 2;
        }
        $pembagi[$j] = sqrt($jumlah);
    }
    for ($i = 0; $i < $m; $i++) {
        for ($j = 0; $j < $n; $j++) {
            // kolom yang semuanya 0 tidak punya pembeda, nilainya 0
            $R[$i][$j] = $pembagi[$j] > 0 ? $X[$i][$j] / $pembagi[$j] : 0.0;
        }
    }

    // 2) normalisasi terbobot: y = r x bobot
    $Y = [];
    for ($i = 0; $i < $m; $i++) {
        for ($j = 0; $j < $n; $j++) {
            $Y[$i][$j] = $R[$i][$j] * $bobot[$j];
        }
    }

    // 3) solusi ideal: benefit -> A+ = maksimum, cost -> A+ = minimum (A- kebalikannya)
    $aPlus = $aMin = [];
    for ($j = 0; $j < $n; $j++) {
        $kolom = array_column($Y, $j);
        $aPlus[$j] = $benefit[$j] ? max($kolom) : min($kolom);
        $aMin[$j]  = $benefit[$j] ? min($kolom) : max($kolom);
    }

    // 4) jarak Euclidean ke A+ dan A-, lalu 5) nilai preferensi V = D- / (D+ + D-)
    $dPlus = $dMin = $V = [];
    for ($i = 0; $i < $m; $i++) {
        $sp = $sm = 0.0;
        for ($j = 0; $j < $n; $j++) {
            $sp += ($Y[$i][$j] - $aPlus[$j]) ** 2;
            $sm += ($Y[$i][$j] - $aMin[$j]) ** 2;
        }
        $dPlus[$i] = sqrt($sp);
        $dMin[$i]  = sqrt($sm);
        $total = $dPlus[$i] + $dMin[$i];
        // total 0 hanya bila semua alternatif identik; beri nilai netral 0
        $V[$i] = $total > 0 ? $dMin[$i] / $total : 0.0;
    }

    // 6) ranking: V terbesar = peringkat 1; bila sama, urutan input yang lebih dulu
    $urut = range(0, $m - 1);
    usort($urut, fn($a, $b) => [$V[$b], $a] <=> [$V[$a], $b]);
    $ranking = [];
    foreach ($urut as $posisi => $indeks) {
        $ranking[$indeks] = $posisi + 1;
    }
    ksort($ranking);   // urutkan menurut indeks alternatif, sama dengan urutan baris X

    return [
        'pembagi' => $pembagi, 'R' => $R, 'Y' => $Y, 'a_plus' => $aPlus, 'a_min' => $aMin,
        'd_plus' => $dPlus, 'd_min' => $dMin, 'v' => $V, 'ranking' => $ranking,
    ];
}
