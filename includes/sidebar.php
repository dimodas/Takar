<?php
/**
 * includes/sidebar.php
 * 'file' => null berarti halamannya belum dibuat (tampil redup, tidak bisa diklik).
 * Saat halaman baru selesai, ganti null dengan nama filenya.
 */
/** @var string $menu_aktif  diisi oleh halaman pemanggil, diteruskan lewat header.php */
$menu_aktif = $menu_aktif ?? '';

$menu = [
    ['kunci' => 'dashboard', 'label' => 'Dashboard', 'file' => 'dashboard.php'],
    ['kunci' => 'perhitungan', 'label' => 'Perhitungan', 'file' => 'perhitungan.php'],
    ['grup' => 'Master Data'],
    ['kunci' => 'kriteria',  'label' => 'Kriteria',  'file' => 'kriteria.php'],
    ['kunci' => 'bahan',     'label' => 'Bahan Baku', 'file' => 'bahan_baku.php'],
    ['kunci' => 'penilaian', 'label' => 'Penilaian Alternatif', 'file' => 'penilaian.php'],
    ['grup' => 'AHP'],
    ['kunci' => 'ahp_banding', 'label' => 'Perbandingan Kriteria', 'file' => 'perbandingan_ahp.php'],
    ['kunci' => 'ahp_bobot',   'label' => 'Bobot Kriteria',        'file' => 'ahp_hasil.php?langkah=bobot'],
    ['kunci' => 'ahp_cr',      'label' => 'Uji Konsistensi',       'file' => 'ahp_hasil.php?langkah=konsistensi'],
    ['grup' => 'TOPSIS'],
    ['kunci' => 'tp_matriks', 'label' => 'Matriks Keputusan',          'file' => 'topsis.php?langkah=matriks'],
    ['kunci' => 'tp_norm',    'label' => 'Normalisasi & Pembobotan',   'file' => 'topsis.php?langkah=normalisasi'],
    ['kunci' => 'tp_ideal',   'label' => 'Solusi Ideal & Jarak',       'file' => 'topsis.php?langkah=ideal'],
    ['kunci' => 'tp_rank',    'label' => 'Hasil Perangkingan',         'file' => 'topsis.php?langkah=ranking'],
    ['grup' => 'Laporan'],
    ['kunci' => 'riwayat',  'label' => 'Riwayat Perhitungan', 'file' => 'riwayat.php'],
    ['kunci' => 'laporan',  'label' => 'Laporan SPK',         'file' => 'laporan.php'],
    ['grup' => 'Pengaturan'],
    ['kunci' => 'pengguna', 'label' => 'Kelola Pengguna',     'file' => 'pengguna.php', 'owner' => true],
    ['kunci' => 'ganti_password', 'label' => 'Ganti Kata Sandi', 'file' => 'ganti_password.php'],
];
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <span class="brand-ikon">&#9749;</span>
        <div>
            <strong> TAKAR </strong>
            <small><?= e(NAMA_USAHA) ?></small>
        </div>
    </div>

    <nav>
        <?php foreach ($menu as $m): ?>
            <?php if (!empty($m['owner']) && !adalah_owner()) continue; ?>
            <?php if (isset($m['grup'])): ?>
                <div class="menu-grup"><?= e($m['grup']) ?></div>
            <?php elseif ($m['file'] === null): ?>
                <span class="menu-item nonaktif" title="Belum tersedia"><?= e($m['label']) ?></span>
            <?php else: ?>
                <a class="menu-item<?= $menu_aktif === $m['kunci'] ? ' aktif' : '' ?>"
                   href="<?= url($m['file']) ?>"><?= e($m['label']) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <?php if ($pengguna = pengguna_login()): ?>
        <div class="user-box">
            <div class="user-nama"><?= e($pengguna['nama']) ?></div>
            <div class="user-role"><?= e(ucfirst($pengguna['role'])) ?> &middot; <?= e($pengguna['username']) ?></div>
            <form method="post" action="<?= e(url('logout.php')) ?>">
                <?= csrf_field() ?>
                <button class="btn-keluar" type="submit">Keluar</button>
            </form>
        </div>
    <?php endif; ?>
</aside>
