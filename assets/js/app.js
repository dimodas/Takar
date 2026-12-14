// Menu geser untuk layar kecil (HP)
(function () {
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('overlay');
    var tombol  = document.getElementById('menuToggle');
    if (!sidebar || !tombol) return;

    function toggle(buka) {
        sidebar.classList.toggle('terbuka', buka);
        overlay.classList.toggle('tampil', buka);
    }
    tombol.addEventListener('click', function () {
        toggle(!sidebar.classList.contains('terbuka'));
    });
    overlay.addEventListener('click', function () { toggle(false); });
})();

// Tombol cetak / simpan PDF (memakai dialog cetak browser)
document.addEventListener('click', function (e) {
    var tombol = e.target.closest('[data-cetak]');
    if (tombol) { e.preventDefault(); window.print(); }
});
