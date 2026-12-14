    </main>
</div>
<script src="<?= url('assets/js/app.js') ?>"></script>
<?php foreach (($skrip_halaman ?? []) as $skrip): ?>
<script src="<?= url($skrip) ?>"></script>
<?php endforeach; ?>
</body>
</html>
