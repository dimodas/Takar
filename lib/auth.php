<?php
/**
 * lib/auth.php - sesi, login, dan hak akses.
 * Prinsip: semua halaman WAJIB login kecuali yang menandai dirinya publik
 * (define('HALAMAN_PUBLIK', true) sebelum memuat init.php). Jadi halaman baru aman secara bawaan.
 */

const SESI_IDLE_DETIK     = 7200;   // keluar otomatis bila 2 jam tidak aktif
const LOGIN_MAKS_PER_USER = 5;      // gagal per username dalam jendela waktu
const LOGIN_MAKS_PER_IP   = 20;     // gagal per alamat IP dalam jendela waktu
const LOGIN_JENDELA_MENIT = 15;
// Hash acak yang tidak cocok dengan kata sandi apa pun: dipakai agar waktu proses sama
// baik username ada maupun tidak, sehingga username yang valid tidak bisa ditebak dari waktu respons.
const HASH_PALSU = '$2y$10$1n8QBnd5zYiBvHUEvNO.qexwstiyG1ig92CN53uVAnWWTYOrOQE6S';

function mulai_sesi(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');       // id sesi buatan penyerang ditolak
    ini_set('session.use_only_cookies', '1');
    session_name('SPK_RESTOK');                    // nama khusus agar tidak bentrok dengan proyek lain di localhost
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_url() === '' ? '/' : base_url(),
        'secure'   => $https,
        'httponly' => true,                        // tidak bisa dibaca JavaScript
        'samesite' => 'Lax',                       // tidak dikirim pada permintaan lintas situs
    ]);
    session_start();
}

function sesi_hancurkan(): void
{
    $_SESSION = [];
    session_destroy();
}

/** Data pengguna yang sedang masuk (dari sesi), atau null. */
function pengguna_login(): ?array
{
    return isset($_SESSION['uid'], $_SESSION['user']) ? $_SESSION['user'] : null;
}

function pengguna_saat_ini(): int
{
    return (int)($_SESSION['uid'] ?? 0);
}

function adalah_owner(): bool
{
    return (pengguna_login()['role'] ?? '') === 'owner';
}

/** Halaman khusus owner: staf dialihkan ke Dashboard. */
function wajib_owner(): void
{
    if (!adalah_owner()) {
        flash_set('gagal', 'Halaman ini hanya dapat diakses oleh owner.');
        redirect('dashboard.php');
    }
}

/**
 * Dipanggil otomatis oleh init.php. Memastikan pengguna sudah masuk, masih terdaftar,
 * kata sandinya belum diganti dari tempat lain, dan sesinya belum kedaluwarsa.
 */
function wajib_login(): void
{
    if (isset($_SESSION['uid'])) {
        if (time() - (int)($_SESSION['terakhir_aktif'] ?? 0) > SESI_IDLE_DETIK) {
            sesi_hancurkan();
            mulai_sesi();
            flash_set('gagal', 'Sesi berakhir karena lama tidak aktif. Silakan masuk kembali.');
            redirect('login.php');
        }

        // Peran dan keberadaan akun selalu dibaca ulang dari database (bukan dipercaya dari sesi)
        $st = db()->prepare('SELECT id, nama, username, role, password FROM users WHERE id = :id');
        $st->execute([':id' => (int)$_SESSION['uid']]);
        $u = $st->fetch();
        if (!$u || !hash_equals((string)($_SESSION['stamp'] ?? ''), hash('sha256', $u['password']))) {
            // akun dihapus, atau kata sandi diganti dari perangkat lain
            sesi_hancurkan();
            mulai_sesi();
            flash_set('gagal', 'Silakan masuk kembali.');
            redirect('login.php');
        }
        $_SESSION['user'] = ['id' => (int)$u['id'], 'nama' => $u['nama'], 'username' => $u['username'], 'role' => $u['role']];
        $_SESSION['terakhir_aktif'] = time();
        return;
    }

    // Belum masuk: ingat halaman yang dituju (hanya GET, hanya nama file kita sendiri)
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $tujuan = basename($_SERVER['SCRIPT_NAME']);
        if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
            $tujuan .= '?' . $_SERVER['QUERY_STRING'];
        }
        if (preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $tujuan)) {
            $_SESSION['tujuan'] = $tujuan;
        }
    }
    redirect('login.php');
}

/**
 * Memeriksa username dan kata sandi.
 * @return array ['ok' => bool, 'pesan' => string]
 */
function proses_login(string $username, string $password): array
{
    $username = substr(strtolower(trim($username)), 0, 50);
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);   // bukan X-Forwarded-For: bisa dipalsukan

    if ($username === '' || $password === '' || strlen($password) > 200) {
        return ['ok' => false, 'pesan' => 'Username dan kata sandi wajib diisi.'];
    }

    try {
        db()->exec('DELETE FROM percobaan_login WHERE waktu < (NOW() - INTERVAL 1 DAY)');

        $jendela = 'waktu > (NOW() - INTERVAL ' . (int)LOGIN_JENDELA_MENIT . ' MINUTE)';
        $st = db()->prepare("SELECT COUNT(*) FROM percobaan_login WHERE username = :u AND $jendela");
        $st->execute([':u' => $username]);
        $perUser = (int)$st->fetchColumn();
        $st = db()->prepare("SELECT COUNT(*) FROM percobaan_login WHERE ip = :ip AND $jendela");
        $st->execute([':ip' => $ip]);
        $perIp = (int)$st->fetchColumn();
    } catch (PDOException $ex) {
        error_log('Tabel percobaan_login bermasalah: ' . $ex->getMessage());
        return ['ok' => false, 'pesan' => 'Tabel percobaan_login belum dibuat. Jalankan migrasi_login.sql pada database, lalu coba lagi.'];
    }

    if ($perUser >= LOGIN_MAKS_PER_USER || $perIp >= LOGIN_MAKS_PER_IP) {
        return ['ok' => false, 'pesan' => 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . LOGIN_JENDELA_MENIT . ' menit.'];
    }

    $st = db()->prepare('SELECT id, nama, username, role, password FROM users WHERE username = :u');
    $st->execute([':u' => $username]);
    $u = $st->fetch();

    $cocok = password_verify($password, $u['password'] ?? HASH_PALSU) && $u;
    if (!$cocok) {
        db()->prepare('INSERT INTO percobaan_login (username, ip) VALUES (:u, :ip)')->execute([':u' => $username, ':ip' => $ip]);
        return ['ok' => false, 'pesan' => 'Username atau kata sandi salah.'];   // sengaja tidak menyebut mana yang salah
    }

    // Berhasil
    db()->prepare('DELETE FROM percobaan_login WHERE username = :u')->execute([':u' => $username]);
    $hash = $u['password'];
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password = :p WHERE id = :id')->execute([':p' => $hash, ':id' => $u['id']]);
    }

    session_regenerate_id(true);                   // cegah session fixation
    $_SESSION['uid']  = (int)$u['id'];
    $_SESSION['user'] = ['id' => (int)$u['id'], 'nama' => $u['nama'], 'username' => $u['username'], 'role' => $u['role']];
    $_SESSION['stamp'] = hash('sha256', $hash);
    $_SESSION['terakhir_aktif'] = time();
    unset($_SESSION['csrf'], $_SESSION['pw_bawaan']);   // token CSRF baru untuk sesi baru
    return ['ok' => true, 'pesan' => ''];
}

/** Aturan kata sandi baru. Mengembalikan pesan kesalahan, atau null bila lolos. */
function periksa_kata_sandi_baru(string $baru, string $username = ''): ?string
{
    if (strlen($baru) < 8)   return 'Kata sandi minimal 8 karakter.';
    if (strlen($baru) > 72)  return 'Kata sandi maksimal 72 karakter.';
    if ($username !== '' && strcasecmp($baru, $username) === 0) return 'Kata sandi tidak boleh sama dengan username.';
    if (in_array(strtolower($baru), ['owner123', 'staff123', 'password', 'password1', '12345678', 'qwerty123'], true)) {
        return 'Kata sandi terlalu mudah ditebak. Pilih yang lain.';
    }
    return null;
}
