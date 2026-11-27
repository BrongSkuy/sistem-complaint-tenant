document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile sidebar drawer
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggle');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('open');
    }

    if (toggleBtn && sidebar && backdrop) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            backdrop.classList.toggle('open');
        });
        backdrop.addEventListener('click', closeSidebar);
    }

    // 2. Quick-fill demo accounts on login page
    document.querySelectorAll('[data-demo-email]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const emailInput = document.getElementById('loginIdentifier');
            const passInput = document.getElementById('loginPassword');
            if (emailInput) emailInput.value = btn.getAttribute('data-demo-email') || '';
            if (passInput) passInput.value = btn.getAttribute('data-demo-pass') || '';
            if (emailInput) emailInput.focus();
        });
    });

    // 3. RBAC Matrix: Select-all per module & live counter
    function updateRbacCounter() {
        const counter = document.getElementById('rbacSelectedCount');
        if (!counter) return;
        const checked = document.querySelectorAll('.rbac-perm-cb:checked').length;
        const total = document.querySelectorAll('.rbac-perm-cb').length;
        counter.textContent = checked + ' / ' + total + ' izin aktif';
    }

    document.querySelectorAll('.rbac-module-toggle').forEach(function (masterCb) {
        masterCb.addEventListener('change', function () {
            const mod = masterCb.getAttribute('data-module');
            document.querySelectorAll('.rbac-perm-cb[data-module="' + mod + '"]').forEach(function (cb) {
                cb.checked = masterCb.checked;
            });
            updateRbacCounter();
        });
    });

    document.querySelectorAll('.rbac-perm-cb').forEach(function (cb) {
        cb.addEventListener('change', function () {
            const mod = cb.getAttribute('data-module');
            const group = document.querySelectorAll('.rbac-perm-cb[data-module="' + mod + '"]');
            const allChecked = Array.from(group).every(function (el) { return el.checked; });
            const master = document.querySelector('.rbac-module-toggle[data-module="' + mod + '"]');
            if (master) master.checked = allChecked;
            updateRbacCounter();
        });
    });

    const btnCheckAll = document.getElementById('rbacCheckAll');
    const btnUncheckAll = document.getElementById('rbacUncheckAll');
    if (btnCheckAll) {
        btnCheckAll.addEventListener('click', function () {
            document.querySelectorAll('.rbac-perm-cb, .rbac-module-toggle').forEach(function (el) { el.checked = true; });
            updateRbacCounter();
        });
    }
    if (btnUncheckAll) {
        btnUncheckAll.addEventListener('click', function () {
            document.querySelectorAll('.rbac-perm-cb, .rbac-module-toggle').forEach(function (el) { el.checked = false; });
            updateRbacCounter();
        });
    }
    updateRbacCounter();

    // 4. Safari fallback for native <dialog closedby="any">
    if (typeof HTMLDialogElement !== 'undefined' && !('closedBy' in HTMLDialogElement.prototype)) {
        const isOutside = function (e, dialog) {
            const r = dialog.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        document.querySelectorAll('dialog[closedby="any"]').forEach(function (dialog) {
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', function (e) {
                pressedOutside = isOutside(e, dialog);
            });
            dialog.addEventListener('pointerup', function (e) {
                if (pressedOutside && isOutside(e, dialog)) {
                    dialog.close();
                }
            });
        });
    }

    // 5. Native <dialog> confirmation modal for destructive forms (data-confirm)
    const confirmDialog = document.getElementById('confirmDialog');
    const confirmMessage = document.getElementById('confirmDialogMessage');
    const confirmActionBtn = document.getElementById('confirmDialogAction');
    let pendingForm = null;

    if (confirmDialog && typeof confirmDialog.showModal === 'function') {
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.confirmed === 'true') {
                    return;
                }
                e.preventDefault();
                pendingForm = form;
                if (confirmMessage) {
                    confirmMessage.textContent = form.getAttribute('data-confirm') || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
                }
                if (confirmActionBtn) {
                    confirmActionBtn.textContent = form.getAttribute('data-confirm-label') || 'Ya, Hapus';
                }
                confirmDialog.showModal();
            });
        });

        confirmDialog.addEventListener('close', function () {
            const chosen = confirmDialog.returnValue;
            confirmDialog.returnValue = '';
            if (chosen === 'confirm' && pendingForm) {
                const targetForm = pendingForm;
                pendingForm = null;
                targetForm.dataset.confirmed = 'true';
                targetForm.submit();
            } else {
                pendingForm = null;
            }
        });
    }

    // 6. Native <dialog> image lightbox for evidence photos
    const lightbox = document.getElementById('imgLightbox');
    const lightboxImg = document.getElementById('imgLightboxTarget');
    if (lightbox && lightboxImg && typeof lightbox.showModal === 'function') {
        document.querySelectorAll('[data-lightbox]').forEach(function (img) {
            img.addEventListener('click', function () {
                lightboxImg.src = img.src;
                lightboxImg.alt = img.alt || 'Foto bukti keluhan';
                lightbox.showModal();
            });
        });
        lightbox.addEventListener('close', function () {
            lightbox.returnValue = '';
            lightboxImg.removeAttribute('src');
        });
    }

    // 7. Styled file upload dropzone with live thumbnail preview
    document.querySelectorAll('.file-dropzone').forEach(function (zone) {
        const input = zone.querySelector('input[type="file"]');
        const titleEl = zone.querySelector('.file-dropzone-title');
        const subEl = zone.querySelector('.file-dropzone-sub');
        const previewEl = zone.querySelector('.file-dropzone-preview');
        if (!input) return;

        const defaultTitle = titleEl ? titleEl.textContent : '';
        const defaultSub = subEl ? subEl.textContent : '';

        input.addEventListener('change', function () {
            const file = input.files && input.files[0];
            if (!file) {
                if (titleEl) titleEl.textContent = defaultTitle;
                if (subEl) subEl.textContent = defaultSub;
                if (previewEl) {
                    previewEl.removeAttribute('src');
                    previewEl.classList.remove('has-preview');
                }
                return;
            }
            const kb = Math.max(1, Math.round(file.size / 1024));
            if (titleEl) titleEl.textContent = file.name;
            if (subEl) subEl.textContent = kb + ' KB · Siap diunggah';

            if (previewEl && file.type && file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function (ev) {
                    previewEl.src = String(ev.target && ev.target.result || '');
                    previewEl.classList.add('has-preview');
                };
                reader.readAsDataURL(file);
            } else if (previewEl) {
                previewEl.classList.remove('has-preview');
            }
        });

        ['dragenter', 'dragover'].forEach(function (evtName) {
            zone.addEventListener(evtName, function () { zone.classList.add('is-dragover'); });
        });
        ['dragleave', 'drop'].forEach(function (evtName) {
            zone.addEventListener(evtName, function () { zone.classList.remove('is-dragover'); });
        });
    });

    // 8. Flash alert dismiss
    document.querySelectorAll('.alert-close').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const parent = btn.closest('.alert');
            if (parent) parent.remove();
        });
    });
});
