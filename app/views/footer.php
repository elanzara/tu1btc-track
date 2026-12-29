    </div>
</main>

<div class="footer-bar"></div>
<footer class="footer">
    <div class="footer-inner">
        <img src="<?= e(asset('img/logo-footer.png')) ?>" alt="TU1BTC" class="footer-logo">
        <p>Todos los derechos reservados © <?= date('Y') ?> | <?= e(config('app.name')) ?></p>
    </div>
</footer>

<script src="<?= e(asset_v('js/app.js')) ?>"></script>
<script src="<?= e(asset_v('js/pwa.js')) ?>"></script>
<?php foreach ($extraJs ?? [] as $js): ?>
    <script src="<?= e($js) ?>"></script>
<?php endforeach; ?>
</body>
</html>
