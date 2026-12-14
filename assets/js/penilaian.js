// Pratinjau nilai C1-C5 saat owner mengetik. Hanya tampilan:
// server menghitung ulang semuanya saat data disimpan.
(function () {
    var form = document.getElementById('form-penilaian');
    var dataEl = document.getElementById('data-bahan');
    if (!form || !dataEl) return;

    var bahan = JSON.parse(dataEl.textContent);
    var pilih = document.getElementById('bahan_baku_id');
    var LABEL_PENTING = {
        5: 'Sangat penting', 4: 'Penting', 3: 'Cukup penting',
        2: 'Kurang penting', 1: 'Tidak penting'
    };

    // Ganti bahan = muat ulang halaman, supaya nilai tersimpan / bawaan terisi dari server
    pilih.addEventListener('change', function () {
        window.location.href = pilih.getAttribute('data-url') + '?bahan=' + encodeURIComponent(pilih.value);
    });

    function angka(teks) {
        teks = String(teks || '').trim().replace(',', '.');
        return teks === '' ? NaN : Number(teks);
    }
    function fmt(x, desimal) {
        return isFinite(x)
            ? x.toLocaleString('id-ID', { minimumFractionDigits: desimal, maximumFractionDigits: desimal })
            : '-';
    }
    function set(id, teks) {
        var el = document.getElementById(id);
        if (el) el.textContent = teks;
    }
    function val(nama) {
        return angka(form.elements[nama].value);
    }

    function perbarui() {
        var b = bahan[pilih.value] || { satuan: '' };
        var stok = val('stok_tersedia'), smin = val('stok_minimum'), pakai = val('pemakaian_harian');
        var harga = val('harga_satuan'), rencana = val('rencana_pembelian');
        var dipilih = form.querySelector('input[name="kepentingan"]:checked');
        var penting = dipilih ? Number(dipilih.value) : NaN;

        var c1 = (smin > 0) ? stok / smin * 100 : NaN;
        var c3 = (pakai > 0) ? stok / pakai : NaN;
        var c4 = harga * rencana;

        set('pv-stok', isFinite(stok) ? fmt(stok, 2) + ' ' + b.satuan : '-');
        set('pv-smin', isFinite(smin) ? fmt(smin, 2) + ' ' + b.satuan : '-');
        set('pv-pakai', isFinite(pakai) ? fmt(pakai, 2) + ' ' + b.satuan + '/hari' : '-');
        set('pv-tahan', isFinite(c3) ? fmt(c3, 2) + ' hari' : '-');
        set('pv-penting', isFinite(penting) ? penting + ' - ' + LABEL_PENTING[penting] : '-');

        var status = document.getElementById('pv-status');
        if (isFinite(stok) && smin > 0) {
            var bawah = stok < smin;
            status.textContent = bawah ? 'Di bawah stok minimum' : 'Di atas / sama dengan stok minimum';
            status.className = 'lencana ' + (bawah ? 'gagal' : 'ok');
        } else {
            status.textContent = 'Menunggu data';
            status.className = 'lencana off';
        }

        set('nilai-C1', isFinite(c1) ? fmt(c1, 1) : '-');
        set('nilai-C2', isFinite(pakai) && pakai > 0 ? fmt(pakai, 2) : '-');
        set('nilai-C3', isFinite(c3) ? fmt(c3, 2) : '-');
        set('nilai-C4', isFinite(c4) ? fmt(c4, 0) : '-');
        set('nilai-C5', isFinite(penting) ? String(penting) : '-');
    }

    form.addEventListener('input', perbarui);
    form.addEventListener('change', perbarui);
    perbarui();
})();
