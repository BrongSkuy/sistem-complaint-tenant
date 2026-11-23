        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <strong><?= e(appConfig('name')) ?></strong> — <?= e(appConfig('property_name')) ?></span>
            <span>UAS Pemrograman Web II &middot; Muhammad Faiz Rabbani (231011402539 &middot; 07TPLE001)</span>
        </footer>
    </div>
</div>

<div class="lightbox" id="imgLightbox" role="dialog" aria-label="Pratinjau foto">
    <img id="imgLightboxTarget" src="" alt="Foto bukti keluhan">
</div>

<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
