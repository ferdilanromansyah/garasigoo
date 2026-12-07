document.addEventListener('DOMContentLoaded', function() {
    // Mobile Navbar Toggle
    const navbarToggler = document.getElementById('navbarToggler');
    const navbarMenu = document.getElementById('navbarMenu');
    
    if (navbarToggler && navbarMenu) {
        navbarToggler.addEventListener('click', function() {
            navbarMenu.classList.toggle('active');
            const iconMenu = this.querySelector('.icon-menu');
            const iconClose = this.querySelector('.icon-close');
            if (navbarMenu.classList.contains('active')) {
                if (iconMenu) iconMenu.style.display = 'none';
                if (iconClose) iconClose.style.display = 'block';
            } else {
                if (iconMenu) iconMenu.style.display = 'block';
                if (iconClose) iconClose.style.display = 'none';
            }
        });
    }

    // User Dropdown Menu
    const userMenuBtn = document.getElementById('userMenuBtn');
    const userMenuDropdown = document.getElementById('userMenuDropdown');
    
    if (userMenuBtn && userMenuDropdown) {
        userMenuBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            userMenuDropdown.classList.toggle('show');
        });
    }

    // Nav Dropdown (e.g. Simulasi)
    const navDropdownBtns = document.querySelectorAll('.nav-dropdown-btn');
    navDropdownBtns.forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const parent = this.closest('.nav-dropdown');
            const menu = parent ? parent.querySelector('.nav-dropdown-menu') : null;
            if (menu) {
                const isShown = menu.classList.contains('show');
                // Close other nav dropdowns
                document.querySelectorAll('.nav-dropdown-menu').forEach(m => m.classList.remove('show'));
                document.querySelectorAll('.nav-dropdown').forEach(d => d.classList.remove('show'));
                if (!isShown) {
                    menu.classList.add('show');
                    parent.classList.add('show');
                }
            }
        });
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.nav-dropdown')) {
            document.querySelectorAll('.nav-dropdown-menu').forEach(m => m.classList.remove('show'));
            document.querySelectorAll('.nav-dropdown').forEach(d => d.classList.remove('show'));
        }
    });

    // Alert auto-dismiss
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            alert.style.transition = 'opacity 0.3s ease';
            alert.style.opacity = '0';
            setTimeout(function() { alert.remove(); }, 300);
        }, 5000);
    });

    // Dashboard Sidebar Toggle (Desktop Collapse & Mobile Drawer)
    const sidebarToggle = document.getElementById('dashboardSidebarToggle');
    const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
    const sidebar = document.getElementById('dashboardSidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    // Restore desktop collapsed state from localStorage
    if (window.innerWidth >= 1024) {
        try {
            const savedCollapsed = localStorage.getItem('garasigo_sidebar_collapsed');
            if (savedCollapsed === '1') {
                document.body.classList.add('sidebar-collapsed');
            }
        } catch (err) {}
    }

    function toggleSidebar() {
        if (window.innerWidth >= 1024) {
            // Desktop Mode: collapse or expand sidebar
            const isNowCollapsed = document.body.classList.toggle('sidebar-collapsed');
            try {
                localStorage.setItem('garasigo_sidebar_collapsed', isNowCollapsed ? '1' : '0');
            } catch (err) {}
        } else {
            // Mobile/Tablet Mode: toggle drawer overlay
            if (sidebar && sidebar.classList.contains('active')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        }
    }

    function openSidebar() {
        if (window.innerWidth < 1024) {
            if (sidebar) sidebar.classList.add('active');
            if (sidebarOverlay) sidebarOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        } else {
            document.body.classList.remove('sidebar-collapsed');
            try {
                localStorage.setItem('garasigo_sidebar_collapsed', '0');
            } catch (err) {}
        }
    }

    function closeSidebar() {
        if (window.innerWidth < 1024) {
            if (sidebar) sidebar.classList.remove('active');
            if (sidebarOverlay) sidebarOverlay.classList.remove('active');
            document.body.style.overflow = '';
        } else {
            document.body.classList.add('sidebar-collapsed');
            try {
                localStorage.setItem('garasigo_sidebar_collapsed', '1');
            } catch (err) {}
        }
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            toggleSidebar();
        });
    }
    if (sidebarCloseBtn) {
        sidebarCloseBtn.addEventListener('click', function(e) {
            e.preventDefault();
            closeSidebar();
        });
    }
    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', function(e) {
            e.preventDefault();
            closeSidebar();
        });
    }

    // ESC key to close modals and sidebar
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeSidebar();
            // Close any open modals
            document.querySelectorAll('.modal-overlay.active').forEach(function(m) {
                m.classList.remove('active');
            });
            // Close navbar menu
            if (navbarMenu) navbarMenu.classList.remove('active');
            // Close dropdowns
            document.querySelectorAll('.dropdown-menu.show').forEach(function(d) {
                d.classList.remove('show');
            });
        }
    });

    // Prevent double form submission
    document.querySelectorAll('form').forEach(function(form) {
        form.addEventListener('submit', function(event) {
            if (event.defaultPrevented) {
                return;
            }
            if (this.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }
            var submitBtns = this.querySelectorAll('button[type="submit"], input[type="submit"]');
            if (submitBtns.length > 0) {
                this.dataset.submitting = 'true';
                var self = this;

                // Defer disabling so the browser still submits the clicked submitter's name/value
                setTimeout(function() {
                    submitBtns.forEach(function(btn) {
                        btn.disabled = true;
                        btn.style.opacity = '0.7';
                    });
                }, 0);

                // Re-enable after 5s in case of error
                setTimeout(function() {
                    self.dataset.submitting = 'false';
                    submitBtns.forEach(function(btn) {
                        btn.disabled = false;
                        btn.style.opacity = '';
                    });
                }, 5000);
            }
        });
    });

    // Smooth Scroll for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
        anchor.addEventListener('click', function(e) {
            var targetId = this.getAttribute('href');
            if (targetId !== '#' && targetId.length > 1) {
                var targetElement = document.querySelector(targetId);
                if (targetElement) {
                    e.preventDefault();
                    targetElement.scrollIntoView({ behavior: 'smooth' });
                }
            }
        });
    });
});

// ========================================================
// CUSTOM DIALOG SYSTEM (REPLACES BROWSER 'localhost:8000 says')
// ========================================================
(function() {
    let activeDialog = null;

    function ensureDialogDOM() {
        let overlay = document.getElementById('garasigoCustomDialog');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'garasigoCustomDialog';
            overlay.className = 'custom-dialog-overlay';
            overlay.innerHTML = `
                <div class="custom-dialog-card" role="dialog" aria-modal="true">
                    <div class="custom-dialog-icon-wrapper info" id="customDialogIcon"></div>
                    <h3 class="custom-dialog-title" id="customDialogTitle">Pemberitahuan</h3>
                    <div class="custom-dialog-message" id="customDialogMessage"></div>
                    <div class="custom-dialog-actions" id="customDialogActions"></div>
                </div>
            `;
            document.body.appendChild(overlay);

            overlay.addEventListener('click', function(e) {
                if (e.target === overlay) {
                    if (activeDialog && typeof activeDialog.onCancel === 'function') {
                        activeDialog.onCancel();
                    }
                    closeDialog();
                }
            });
        }
        return overlay;
    }

    function closeDialog() {
        const overlay = document.getElementById('garasigoCustomDialog');
        if (overlay) {
            overlay.classList.remove('active');
        }
        activeDialog = null;
    }

    const icons = {
        info: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        success: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        warning: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        danger: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>'
    };

    window.showCustomAlert = function(opts) {
        const overlay = ensureDialogDOM();
        const options = typeof opts === 'string' ? { message: opts } : (opts || {});
        const title = options.title || 'Pemberitahuan GarasiGo';
        const message = options.message || '';
        const type = options.type || 'info';
        const confirmText = options.confirmText || 'OK, Mengerti';

        const iconEl = document.getElementById('customDialogIcon');
        const titleEl = document.getElementById('customDialogTitle');
        const msgEl = document.getElementById('customDialogMessage');
        const actionsEl = document.getElementById('customDialogActions');

        iconEl.className = 'custom-dialog-icon-wrapper ' + type;
        iconEl.innerHTML = icons[type] || icons.info;
        titleEl.textContent = title;
        msgEl.textContent = message;

        actionsEl.innerHTML = `
            <button type="button" class="custom-dialog-btn btn-confirm-primary" id="customDialogOkBtn">
                ${confirmText}
            </button>
        `;

        document.getElementById('customDialogOkBtn').onclick = function() {
            closeDialog();
            if (typeof options.onConfirm === 'function') {
                options.onConfirm();
            }
        };

        activeDialog = options;
        overlay.classList.add('active');
        setTimeout(function() {
            const btn = document.getElementById('customDialogOkBtn');
            if (btn) btn.focus();
        }, 50);
    };

    window.showCustomConfirm = function(opts) {
        return new Promise(function(resolve) {
            const overlay = ensureDialogDOM();
            const options = typeof opts === 'string' ? { message: opts } : (opts || {});
            const title = options.title || 'Konfirmasi';
            const message = options.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
            const type = options.type || 'primary';
            const confirmText = options.confirmText || (type === 'danger' ? 'Ya, Hapus' : 'Ya, Lanjutkan');
            const cancelText = options.cancelText || 'Batal';

            const iconEl = document.getElementById('customDialogIcon');
            const titleEl = document.getElementById('customDialogTitle');
            const msgEl = document.getElementById('customDialogMessage');
            const actionsEl = document.getElementById('customDialogActions');

            iconEl.className = 'custom-dialog-icon-wrapper ' + type;
            iconEl.innerHTML = icons[type] || icons.info;
            titleEl.textContent = title;
            msgEl.textContent = message;

            const confirmBtnClass = type === 'danger' ? 'btn-confirm-danger' : 'btn-confirm-primary';
            actionsEl.innerHTML = `
                <button type="button" class="custom-dialog-btn btn-cancel" id="customDialogCancelBtn">
                    ${cancelText}
                </button>
                <button type="button" class="custom-dialog-btn ${confirmBtnClass}" id="customDialogConfirmBtn">
                    ${confirmText}
                </button>
            `;

            document.getElementById('customDialogCancelBtn').onclick = function() {
                closeDialog();
                if (typeof options.onCancel === 'function') {
                    options.onCancel();
                }
                resolve(false);
            };

            document.getElementById('customDialogConfirmBtn').onclick = function() {
                closeDialog();
                if (typeof options.onConfirm === 'function') {
                    options.onConfirm();
                }
                resolve(true);
            };

            activeDialog = {
                onCancel: function() {
                    resolve(false);
                }
            };

            overlay.classList.add('active');
            setTimeout(function() {
                const btn = document.getElementById('customDialogConfirmBtn');
                if (btn) btn.focus();
            }, 50);
        });
    };

    // Override browser's native window.alert globally
    window.alert = function(msg) {
        window.showCustomAlert({
            title: 'Pemberitahuan GarasiGo',
            message: String(msg),
            type: 'info'
        });
    };

    // Auto-intercept forms with data-confirm or onsubmit="return confirm(...)"
    document.addEventListener('submit', function(e) {
        const form = e.target;
        if (!form || form.dataset.customConfirmed === 'true') {
            return;
        }

        let confirmMsg = form.dataset.confirm;
        const onsubmitAttr = form.getAttribute('onsubmit') || '';
        const matchConfirm = onsubmitAttr.match(/confirm\(['"]([^'"]+)['"]\)/);

        if (!confirmMsg && matchConfirm) {
            confirmMsg = matchConfirm[1];
            form.removeAttribute('onsubmit'); // prevent native browser dialog
        }

        if (confirmMsg) {
            e.preventDefault();
            e.stopImmediatePropagation();

            const isDelete = form.action.includes('delete') || confirmMsg.toLowerCase().includes('hapus');
            window.showCustomConfirm({
                title: isDelete ? 'Konfirmasi Penghapusan' : 'Konfirmasi Tindakan',
                message: confirmMsg,
                type: isDelete ? 'danger' : 'primary',
                confirmText: isDelete ? 'Ya, Hapus' : 'Ya, Lanjutkan',
                cancelText: 'Batal',
                onConfirm: function() {
                    form.dataset.customConfirmed = 'true';
                    form.submit();
                }
            });
        }
    }, true);
})();
