<?php
/**
 * lib/penilaian.php
 * Mengubah data mentah satu bahan baku menjadi nilai kriteria C1-C5.
 * Fungsi murni: tidak menyentuh database, hanya menghitung.
 */

/**
 * @param array $d  kunci: stok_tersedia, stok_minimum, pemakaian_harian,
 *                  harga_satuan, rencana_pembelian, kepentingan
 * @return array    ['C1' => ..., 'C2' => ..., 'C3' => ..., 'C4' => ..., 'C5' => ...]
 * @throws InvalidArgumentException bila data tidak layak dihitung
 */
function hitung_kriteria(array $d): array
{
    $stok    = (float)($d['stok_tersedia'] ?? -1);
    $stokMin = (float)($d['stok_minimum'] ?? 0);
    $pakai   = (float)($d['pemakaian_harian'] ?? 0);
    $harga   = (float)($d['harga_satuan'] ?? -1);
    $rencana = (float)($d['rencana_pembelian'] ?? -1);
    $penting = (int)($d['kepentingan'] ?? 0);

    // stok minimum dan pemakaian menjadi pembagi, jadi tidak boleh nol
    if ($stokMin <= 0)  throw new InvalidArgumentException('Stok minimum harus lebih dari 0.');
    if ($pakai <= 0)    throw new InvalidArgumentException('Pemakaian harian harus lebih dari 0.');
    if ($stok < 0)      throw new InvalidArgumentException('Stok tersedia tidak boleh negatif.');
    if ($harga < 0)     throw new InvalidArgumentException('Harga satuan tidak boleh negatif.');
    if ($rencana < 0)   throw new InvalidArgumentException('Rencana pembelian tidak boleh negatif.');
    if ($penting < 1 || $penting > 5) {
        throw new InvalidArgumentException('Kepentingan operasional harus 1 sampai 5.');
    }

    return [
        'C1' => $stok / $stokMin * 100,   // ketersediaan stok (%)
        'C2' => $pakai,                   // tingkat pemakaian per hari
        'C3' => $stok / $pakai,           // ketahanan stok (hari)
        'C4' => $harga * $rencana,        // biaya pengadaan (Rp)
        'C5' => (float)$penting,          // kepentingan operasional (1-5)
    ];
}
