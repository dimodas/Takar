<?php
require __DIR__ . '/includes/init.php';
require_once __DIR__ . '/lib/detail.php';

// Sel teks dari pengguna yang diawali = + - @ dapat dibaca Excel sebagai rumus (CSV injection)
function csv_aman($teks): string
{
    $teks = (string)$teks;
    return ($teks !== '' && strpbrk($teks[0], "=+-@\t\r") !== false) ? "'" . $teks : $teks;
}
// Angka gaya Indonesia tanpa pemisah ribuan: 1234,5678 (cocok untuk Excel berlokal Indonesia)
function csv_angka($v, int $desimal): string
{
    return number_format((float)$v, $desimal, ',', '');
}

$id = (int)($_GET['id'] ?? perhitungan_aktif_id());
$st = db()->prepare('SELECT p.*, u.nama AS pembuat FROM perhitungan p LEFT JOIN users u ON u.id = p.dibuat_oleh WHERE p.id = :id');
$st->execute([':id' => $id]);
$hitung = $st->fetch();
if (!$hitung || $hitung['status'] !== 'selesai') {
    flash_set('gagal', 'Laporan hanya tersedia untuk perhitungan yang sudah selesai.');
    redirect('riwayat.php');
}

$data = muat_data_perhitungan(db(), $id);
try {
    $d = hitung_detail($data);
} catch (InvalidArgumentException $ex) {
    flash_set('gagal', $ex->getMessage());
    redirect('riwayat.php');
}
$krit = $data['krit']; $bahan = $data['bahan']; $t = $d['topsis']; $ahp = $d['ahp'];
$urut = range(0, count($bahan) - 1);
usort($urut, fn($a, $b) => $t['ranking'][$a] <=> $t['ranking'][$b]);

$namaFile = 'laporan-' . preg_replace('/[^A-Za-z0-9_-]/', '', $hitung['kode_perhitungan']) . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');
header('X-Content-Type-Options: nosniff');

$o = fopen('php://output', 'w');
fwrite($o, "\xEF\xBB\xBF");                                     // BOM agar Excel membaca UTF-8
$baris = function (array $r) use ($o) { fputcsv($o, $r, ';', '"', ''); };

$baris(['Laporan SPK Prioritas Restok Bahan Baku - ' . NAMA_USAHA]);
$baris(['Kode perhitungan', csv_aman($hitung['kode_perhitungan'])]);
$baris(['Tanggal penilaian', $hitung['tanggal']]);
$baris(['Dibuat oleh', csv_aman($hitung['pembuat'] ?? '')]);
$baris(['Consistency Ratio', csv_angka($ahp['cr'], 4)]);
$baris([]);
$baris(['BOBOT KRITERIA']);
$baris(['Kode', 'Kriteria', 'Atribut', 'Bobot']);
foreach ($krit as $j => $k) {
    $baris([$k['kode_kriteria'], csv_aman($k['nama_kriteria']), $k['atribut'], csv_angka($ahp['bobot'][$j], 4)]);
}
$baris([]);
$baris(['HASIL PERANGKINGAN']);
$baris(['Rank', 'Bahan baku', 'Satuan', 'Nilai preferensi', 'Stok tersedia', 'Stok minimum', 'Ketahanan stok (hari)', 'Keterangan']);
foreach ($urut as $i) {
    $b = $bahan[$i];
    $baris([$t['ranking'][$i], csv_aman($b['nama_bahan']), csv_aman($b['satuan']), csv_angka($t['v'][$i], 4),
            csv_angka($b['stok_tersedia'], 2), csv_angka($b['stok_minimum'], 2), csv_angka($d['nilaiC'][$i]['C3'], 2),
            (float)$b['stok_tersedia'] < (float)$b['stok_minimum'] ? 'Di bawah stok minimum' : '']);
}
$baris([]);
$baris(['MATRIKS KEPUTUSAN']);
$baris(array_merge(['Bahan baku'], array_column($krit, 'kode_kriteria')));
foreach ($bahan as $i => $b) {
    $baris(array_merge([csv_aman($b['nama_bahan'])], array_map(fn($v) => csv_angka($v, 2), $d['X'][$i])));
}
fclose($o);
