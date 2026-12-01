<?php
declare(strict_types=1);
$footerDriver = Database::getInstance()->driverName();
?>
        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <strong><?= e(appConfig('name')) ?></strong> &middot; <?= e(appConfig('property_name')) ?></span>
            <span class="footer-engine">
                <span class="dot"></span>
                <?= $footerDriver === 'turso' ? 'Turso Cloud' : 'MySQL Local' ?> &middot; UAS Pemrograman Web II (231011402539)
            </span>
        </footer>
    </div>
</div>

<!-- Native Confirmation Modal (<dialog> — modern-web-guidance) -->
<dialog class="confirm-dialog" id="confirmDialog" closedby="any" aria-labelledby="confirmDialogTitle">
    <div class="dialog-inner">
        <div class="dialog-icon-danger" id="confirmDialogIcon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
        </div>
        <h1 class="dialog-title" id="confirmDialogTitle">Konfirmasi Tindakan</h1>
        <p class="dialog-desc" id="confirmDialogMessage">Apakah Anda yakin ingin menghapus data ini?</p>
        <form method="dialog" class="dialog-actions">
            <button type="submit" value="cancel" class="btn btn-outline btn-sm" autofocus>Batal</button>
            <button type="submit" value="confirm" class="btn btn-danger btn-sm" id="confirmDialogAction">Ya, Hapus</button>
        </form>
    </div>
</dialog>

<!-- Native Lightbox Dialog for Evidence Photos -->
<dialog class="lightbox-dialog" id="imgLightbox" closedby="any" aria-label="Pratinjau foto bukti keluhan">
    <form method="dialog">
        <button type="submit" class="lightbox-close-btn" autofocus>Tutup (Esc)</button>
    </form>
    <img id="imgLightboxTarget" alt="Foto bukti keluhan">
</dialog>

<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
