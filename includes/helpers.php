<?php
/**
 * lib/helpers.php - fungsi kecil yang dipakai di banyak halaman
 */

// Escape teks sebelum ditampilkan (cegah XSS). Contoh pemakaian: echo e($teks)
function e($teks): string
{
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

// Alamat dasar proyek, otomatis mengikuti nama folder di htdocs.
// Contoh: /SPK-RESTOK-UMKM  (tanpa garis miring di akhir)
function base_url(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    return rtrim($dir, '/');
}

// Alamat halaman/aset. Contoh pemakaian: echo url('assets/css/style.css')
function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

// Format angka gaya Indonesia: 1.234,5678
function angka($nilai, int $desimal = 2): string
{
    return number_format((float)$nilai, $desimal, ',', '.');
}

/* ---------- Navigasi & pesan ---------- */

// Pindah halaman lalu hentikan skrip. Panggil sebelum ada output HTML.
function redirect(string $halaman): never
{
    header('Location: ' . url($halaman));
    exit;
}

// Pesan sekali tampil (flash). tipe: 'ok' atau 'gagal'
function flash_set(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function flash_ambil(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Keamanan form (CSRF) ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

// Letakkan di dalam setiap form POST
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

/* ---------- Angka dari/ke form ---------- */

// "10,5" -> 10.5 ; teks tidak valid -> null
function angka_dari_input(string $teks): ?float
{
    $teks = str_replace(',', '.', trim($teks));
    return is_numeric($teks) ? (float)$teks : null;
}

// "10.50" (dari database) -> "10,5" untuk ditampilkan di kolom input
function angka_ke_input($nilai): string
{
    $s = (string)$nilai;
    if (strpos($s, '.') !== false) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return str_replace('.', ',', $s);
}

// Panjang teks dalam karakter (aman untuk huruf non-ASCII, tidak wajib ekstensi mbstring)
function panjang(string $teks): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($teks, 'UTF-8')
        : (int)preg_match_all('/./us', $teks);
}

/* ---------- Perhitungan aktif (disimpan di session) ---------- */

function set_perhitungan_aktif(int $id): void
{
    $_SESSION['perhitungan_id'] = $id;
}

function perhitungan_aktif_id(): int
{
    return (int)($_SESSION['perhitungan_id'] ?? 0);
}

// Baris perhitungan yang sedang dikerjakan, atau null bila belum ada / sudah terhapus
function perhitungan_aktif(): ?array
{
    $id = perhitungan_aktif_id();
    if ($id <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT id, kode_perhitungan, tanggal, status, cr FROM perhitungan WHERE id = :id');
    $st->execute([':id' => $id]);
    $baris = $st->fetch();
    if (!$baris) {
        unset($_SESSION['perhitungan_id']);
        return null;
    }
    return $baris;
}

function label_status(string $status): string
{
    return ['draft' => 'Draf', 'ahp_selesai' => 'AHP selesai', 'selesai' => 'Selesai'][$status] ?? $status;
}

// Tombol langkah di atas halaman rinci. $daftar: kunci => label
function nav_langkah(array $daftar, string $aktif, string $file, int $id): string
{
    $html = '<nav class="pill-nav">';
    foreach ($daftar as $kunci => $label) {
        $href = url($file . '?langkah=' . $kunci . '&id=' . $id);
        $html .= '<a class="pill' . ($kunci === $aktif ? ' aktif' : '') . '" href="' . e($href) . '">' . e($label) . '</a>';
    }
    return $html . '</nav>';
}

// Nama usaha yang tampil di menu dan laporan
const NAMA_USAHA = 'Besok Libur';

// "2026-12-05" -> "5 Desember 2026"
function tanggal_id(string $ymd): string
{
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus',
              'September', 'Oktober', 'November', 'Desember'];
    $t = DateTime::createFromFormat('Y-m-d', substr($ymd, 0, 10));
    return $t ? $t->format('j') . ' ' . $bulan[(int)$t->format('n')] . ' ' . $t->format('Y') : $ymd;
}
