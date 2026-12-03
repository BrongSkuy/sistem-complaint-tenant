document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile sidebar drawer + aria-expanded + Escape dismiss
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggle');

    function setSidebarOpen(open) {
        if (sidebar) sidebar.classList.toggle('open', open);
        if (backdrop) backdrop.classList.toggle('open', open);
        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (toggleBtn && sidebar && backdrop) {
        toggleBtn.addEventListener('click', function () {
            setSidebarOpen(!sidebar.classList.contains('open'));
        });
        backdrop.addEventListener('click', function () { setSidebarOpen(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                setSidebarOpen(false);
                toggleBtn.focus();
            }
        });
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

    // 3. RBAC Matrix: Select-all per module (menghormati izin dikunci) & live counter
    function updateRbacCounter() {
        const counter = document.getElementById('rbacSelectedCount');
        if (!counter) return;
        const checked = document.querySelectorAll('.rbac-perm-cb:checked').length;
        const total = document.querySelectorAll('.rbac-perm-cb').length;
        counter.textContent = checked + ' / ' + total + ' izin aktif';
    }

    function syncModuleToggle(mod) {
        const group = document.querySelectorAll('.rbac-perm-cb[data-module="' + mod + '"]');
        const allChecked = Array.from(group).every(function (el) { return el.checked; });
        const master = document.querySelector('.rbac-module-toggle[data-module="' + mod + '"]');
        if (master) master.checked = allChecked;
    }

    document.querySelectorAll('.rbac-module-toggle').forEach(function (masterCb) {
        masterCb.addEventListener('change', function () {
            const mod = masterCb.getAttribute('data-module');
            document.querySelectorAll('.rbac-perm-cb[data-module="' + mod + '"]').forEach(function (cb) {
                if (cb.disabled || cb.dataset.locked === '1') {
                    cb.checked = true;
                    return;
                }
                cb.checked = masterCb.checked;
            });
            syncModuleToggle(mod);
            updateRbacCounter();
        });
    });

    document.querySelectorAll('.rbac-perm-cb').forEach(function (cb) {
        cb.addEventListener('change', function () {
            syncModuleToggle(cb.getAttribute('data-module'));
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
            document.querySelectorAll('.rbac-perm-cb').forEach(function (cb) {
                if (cb.disabled || cb.dataset.locked === '1') {
                    cb.checked = true;
                } else {
                    cb.checked = false;
                }
            });
            document.querySelectorAll('.rbac-module-toggle').forEach(function (master) {
                syncModuleToggle(master.getAttribute('data-module'));
            });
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

    // 5. Native <dialog> confirmation modal for destructive / warning forms (data-confirm)
    const confirmDialog = document.getElementById('confirmDialog');
    const confirmTitle = document.getElementById('confirmDialogTitle');
    const confirmMessage = document.getElementById('confirmDialogMessage');
    const confirmActionBtn = document.getElementById('confirmDialogAction');
    const confirmIcon = document.getElementById('confirmDialogIcon');
    const iconTrashSvg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>';
    const iconWarnSvg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
    let pendingForm = null;

    function lockFormSubmission(form) {
        form.dataset.submitting = 'true';
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
        });
    }

    if (confirmDialog && typeof confirmDialog.showModal === 'function') {
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.confirmed === 'true') {
                    return;
                }
                e.preventDefault();
                pendingForm = form;
                const variant = form.getAttribute('data-confirm-variant') || 'danger';
                if (confirmTitle) {
                    confirmTitle.textContent = form.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan';
                }
                if (confirmMessage) {
                    confirmMessage.textContent = form.getAttribute('data-confirm') || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
                }
                if (confirmActionBtn) {
                    confirmActionBtn.textContent = form.getAttribute('data-confirm-label') || 'Ya, Hapus';
                }
                if (confirmIcon) {
                    confirmIcon.className = variant === 'warning' ? 'dialog-icon-warning' : 'dialog-icon-danger';
                    confirmIcon.innerHTML = variant === 'warning' ? iconWarnSvg : iconTrashSvg;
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
                lockFormSubmission(targetForm);
                targetForm.submit();
            } else {
                pendingForm = null;
            }
        });
    }

    // 6. Global double-submit guard on POST forms (prevents duplicate comments / ticket races on cloud latency)
    document.querySelectorAll('form[method="post"], form[method="POST"]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            if (form.dataset.submitting === 'true') {
                e.preventDefault();
                return;
            }
            lockFormSubmission(form);
        });
    });

    // 7. Native <dialog> image lightbox for evidence photos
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

    // 8. Styled file upload dropzone with client-side size/MIME validation, drag-drop & clear button
    const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
    const MAX_BYTES = 2 * 1024 * 1024;

    document.querySelectorAll('.file-dropzone').forEach(function (zone) {
        const input = zone.querySelector('input[type="file"]');
        const titleEl = zone.querySelector('.file-dropzone-title');
        const subEl = zone.querySelector('.file-dropzone-sub');
        const previewEl = zone.querySelector('.file-dropzone-preview');
        const clearBtn = zone.querySelector('.file-dropzone-clear');
        if (!input) return;

        const defaultTitle = titleEl ? titleEl.textContent : '';
        const defaultSub = subEl ? subEl.textContent : '';

        function resetZone(errorText) {
            zone.classList.toggle('is-invalid', Boolean(errorText));
            if (titleEl) titleEl.textContent = errorText ? 'File ditolak' : defaultTitle;
            if (subEl) subEl.textContent = errorText || defaultSub;
            if (previewEl) {
                previewEl.removeAttribute('src');
                previewEl.classList.remove('has-preview');
            }
            if (clearBtn) clearBtn.hidden = true;
        }

        input.addEventListener('change', function () {
            const file = input.files && input.files[0];
            if (!file) {
                resetZone('');
                return;
            }
            if (file.type && ALLOWED_MIMES.indexOf(file.type) === -1) {
                input.value = '';
                resetZone('Format tidak didukung (' + file.type + '). Gunakan JPG, PNG, atau WEBP.');
                return;
            }
            if (file.size > MAX_BYTES) {
                const mb = (file.size / (1024 * 1024)).toFixed(2);
                input.value = '';
                resetZone('Ukuran file ' + mb + ' MB melebihi batas maksimal 2 MB.');
                return;
            }

            zone.classList.remove('is-invalid');
            const kb = Math.max(1, Math.round(file.size / 1024));
            if (titleEl) titleEl.textContent = file.name;
            if (subEl) subEl.textContent = kb + ' KB · Siap diunggah';
            if (clearBtn) clearBtn.hidden = false;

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

        if (clearBtn) {
            clearBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                input.value = '';
                resetZone('');
            });
        }

        ['dragenter', 'dragover'].forEach(function (evtName) {
            zone.addEventListener(evtName, function (e) {
                e.preventDefault();
                zone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (evtName) {
            zone.addEventListener(evtName, function (e) {
                e.preventDefault();
                zone.classList.remove('is-dragover');
            });
        });
        zone.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                input.files = e.dataTransfer.files;
                input.dispatchEvent(new Event('change'));
            }
        });
    });

    // 9. Show/hide password toggle (ikon mata)
    const eyeOpenSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    const eyeOffSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/></svg>';

    document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-password-toggle');
            const input = targetId ? document.getElementById(targetId) : btn.parentElement && btn.parentElement.querySelector('input');
            if (!input) return;
            const showing = input.type === 'password';
            input.type = showing ? 'text' : 'password';
            btn.setAttribute('aria-pressed', showing ? 'true' : 'false');
            btn.setAttribute('aria-label', showing ? 'Sembunyikan password' : 'Tampilkan password');
            btn.setAttribute('title', showing ? 'Sembunyikan password' : 'Tampilkan password');
            btn.innerHTML = showing ? eyeOffSvg : eyeOpenSvg;
        });
    });

    // 10. Unobtrusive print buttons (no inline onclick)
    document.querySelectorAll('[data-print]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            window.print();
        });
    });

    // 10. Flash alert dismiss
    document.querySelectorAll('.alert-close').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const parent = btn.closest('.alert');
            if (parent) parent.remove();
        });
    });
});
