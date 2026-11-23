document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile sidebar toggle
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

    // 4. Image lightbox for evidence photos
    const lightbox = document.getElementById('imgLightbox');
    const lightboxImg = document.getElementById('imgLightboxTarget');
    if (lightbox && lightboxImg) {
        document.querySelectorAll('[data-lightbox]').forEach(function (img) {
            img.addEventListener('click', function () {
                lightboxImg.src = img.src;
                lightbox.classList.add('open');
            });
        });
        lightbox.addEventListener('click', function () {
            lightbox.classList.remove('open');
        });
    }

    // 5. Flash alert dismiss
    document.querySelectorAll('.alert-close').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const parent = btn.closest('.alert');
            if (parent) parent.remove();
        });
    });
});
