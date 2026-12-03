/**
 * SIDATEX Shared UI Controllers:
 * - Responsive sidebar drawer (mobile) & persistent collapse (desktop)
 * - Topbar user profile dropdown
 * - Native <dialog> light-dismiss fallback & helper API
 * - Non-blocking accessible toast notifications
 * - :user-invalid + aria-invalid synchronization
 */
const onReady = (fn) => {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
};

onReady(() => {
    // 1. Sidebar Drawer (<= 1024px) & Collapse Rail (> 1024px)
    const pageShell = document.getElementById('pageShell');
    const menuToggle = document.getElementById('menuToggle');
    const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');

    if (pageShell && menuToggle) {
        const mobileQuery = window.matchMedia('(max-width: 1024px)');
        const STORAGE_KEY = 'sidatex_sidebar_collapsed';

        const setExpandedState = (isExpanded) => {
            menuToggle.setAttribute('aria-expanded', String(isExpanded));
            menuToggle.setAttribute(
                'aria-label',
                isExpanded ? 'Tutup menu navigasi' : 'Buka menu navigasi',
            );
        };

        const syncInitialSidebar = () => {
            if (mobileQuery.matches) {
                pageShell.classList.remove('sidebar-open', 'sidebar-collapsed');
                setExpandedState(false);
            } else {
                pageShell.classList.remove('sidebar-open');
                const savedCollapsed = localStorage.getItem(STORAGE_KEY) === '1';
                pageShell.classList.toggle('sidebar-collapsed', savedCollapsed);
                setExpandedState(!savedCollapsed);
            }
        };

        const closeMobileSidebar = () => {
            pageShell.classList.remove('sidebar-open');
            setExpandedState(false);
        };

        syncInitialSidebar();

        menuToggle.addEventListener('click', () => {
            if (mobileQuery.matches) {
                const isOpen = pageShell.classList.toggle('sidebar-open');
                setExpandedState(isOpen);
                return;
            }
            const isCollapsed = pageShell.classList.toggle('sidebar-collapsed');
            localStorage.setItem(STORAGE_KEY, isCollapsed ? '1' : '0');
            setExpandedState(!isCollapsed);
        });

        sidebarCloseBtn?.addEventListener('click', () => {
            closeMobileSidebar();
            menuToggle.focus();
        });

        sidebarBackdrop?.addEventListener('click', closeMobileSidebar);

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && pageShell.classList.contains('sidebar-open')) {
                closeMobileSidebar();
                menuToggle.focus();
            }
        });

        mobileQuery.addEventListener('change', syncInitialSidebar);
    }

    // 2. Topbar User Profile Dropdown
    const profileBtn = document.getElementById('userProfileBtn');
    const dropdownMenu = document.getElementById('userDropdownMenu');

    if (profileBtn && dropdownMenu) {
        const closeDropdown = () => {
            dropdownMenu.classList.remove('show');
            profileBtn.setAttribute('aria-expanded', 'false');
        };

        profileBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isExpanded = profileBtn.getAttribute('aria-expanded') === 'true';
            profileBtn.setAttribute('aria-expanded', String(!isExpanded));
            dropdownMenu.classList.toggle('show', !isExpanded);
        });

        document.addEventListener('click', (e) => {
            if (!profileBtn.contains(e.target) && !dropdownMenu.contains(e.target)) {
                closeDropdown();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && dropdownMenu.classList.contains('show')) {
                closeDropdown();
                profileBtn.focus();
            }
        });
    }

    // 3. Light-dismiss fallback for <dialog closedby="any"> where unsupported (Safari/older browsers)
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (e, dialog) => {
            const r = dialog.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        document.querySelectorAll('dialog[closedby="any"]').forEach((dialog) => {
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', (e) => {
                pressedOutside = outside(e, dialog);
            });
            dialog.addEventListener('pointerup', (e) => {
                if (pressedOutside && outside(e, dialog)) {
                    dialog.close('backdrop');
                }
                pressedOutside = false;
            });
        });
    }

    // 4. Sync aria-invalid with :user-invalid for forms opting in via [data-sdx-validate]
    const validatedForms = document.querySelectorAll('form[data-sdx-validate]');
    if (validatedForms.length > 0) {
        const flagged = new WeakSet();
        const linkError = (el, shown) => {
            const errorId = el.dataset.error;
            if (!errorId) return;
            const ids = (el.getAttribute('aria-describedby') || '')
                .split(/\s+/)
                .filter((id) => id && id !== errorId);
            if (shown) ids.push(errorId);
            if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
            else el.removeAttribute('aria-describedby');
        };
        const syncAria = (el) => {
            if (!el.matches?.('input, select, textarea')) return;
            const supportsUserInvalid = CSS.supports('selector(:user-invalid)');
            const isInvalid = supportsUserInvalid ? el.matches(':user-invalid') : !el.validity.valid;
            if (isInvalid) {
                el.classList.add('sdx-user-invalid');
                el.setAttribute('aria-invalid', 'true');
                linkError(el, true);
                flagged.add(el);
            } else if (flagged.has(el) || el.getAttribute('aria-invalid') !== 'true') {
                el.classList.remove('sdx-user-invalid');
                el.setAttribute('aria-invalid', 'false');
                linkError(el, false);
                flagged.delete(el);
            }
        };

        validatedForms.forEach((form) => {
            form.querySelectorAll('input, select, textarea').forEach((el) => {
                if (!el.hasAttribute('aria-invalid')) {
                    el.setAttribute('aria-invalid', 'false');
                }
            });
            form.addEventListener('blur', (e) => syncAria(e.target), true);
            form.addEventListener('input', (e) => {
                if (e.target.getAttribute('aria-invalid') === 'true') {
                    syncAria(e.target);
                }
            });
            form.addEventListener('invalid', (e) => syncAria(e.target), true);
        });
    }
});

// 5. Global Toast Notification & Native Dialog Helper API
window.SidatexUI = {
    toast(message, type = 'info', duration = 4200) {
        let region = document.getElementById('sdxToastRegion');
        if (!region) {
            region = document.createElement('div');
            region.id = 'sdxToastRegion';
            region.className = 'sdx-toast-region';
            region.setAttribute('aria-live', 'polite');
            region.setAttribute('aria-atomic', 'false');
            document.body.appendChild(region);
        }

        const toneMap = {
            success: { cls: 'is-success', label: 'Berhasil' },
            error: { cls: 'is-error', label: 'Kesalahan' },
            warning: { cls: 'is-warning', label: 'Peringatan' },
            info: { cls: 'is-info', label: 'Informasi' },
        };
        const cfg = toneMap[type] || toneMap.info;

        const toastEl = document.createElement('div');
        toastEl.className = `sdx-toast ${cfg.cls}`;
        toastEl.setAttribute('role', type === 'error' ? 'alert' : 'status');

        const textWrap = document.createElement('div');
        textWrap.className = 'sdx-toast-content';
        const titleEl = document.createElement('strong');
        titleEl.textContent = cfg.label;
        const msgEl = document.createElement('span');
        msgEl.textContent = message;
        textWrap.appendChild(titleEl);
        textWrap.appendChild(msgEl);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'sdx-toast-close';
        closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
        closeBtn.textContent = '×';
        closeBtn.addEventListener('click', () => toastEl.remove());

        toastEl.appendChild(textWrap);
        toastEl.appendChild(closeBtn);
        region.appendChild(toastEl);

        if (duration > 0) {
            setTimeout(() => {
                toastEl.classList.add('is-leaving');
                setTimeout(() => toastEl.remove(), 220);
            }, duration);
        }
    },

    openDialog(dialogOrId) {
        const dialog = typeof dialogOrId === 'string' ? document.getElementById(dialogOrId) : dialogOrId;
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
            dialog.showModal();
        }
    },

    closeDialog(dialogOrId, returnValue = '') {
        const dialog = typeof dialogOrId === 'string' ? document.getElementById(dialogOrId) : dialogOrId;
        if (dialog && dialog.open) {
            dialog.close(returnValue);
            dialog.returnValue = '';
        }
    },

    getSortIconSvg(dir = 'none') {
        if (dir === 'ascending' || dir === 'asc') {
            return '<svg class="sdx-sort-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg>';
        }
        if (dir === 'descending' || dir === 'desc') {
            return '<svg class="sdx-sort-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="m19 12-7 7-7-7"/></svg>';
        }
        return '<svg class="sdx-sort-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/></svg>';
    },

    syncSortHeaderIcons(container) {
        if (!container) return;
        container.querySelectorAll('th[data-sdx-sort], th[data-sdx-server-sort]').forEach((th) => {
            th.classList.add('sdx-sort-th');
            if (!th.hasAttribute('tabindex') && !th.querySelector('a')) {
                th.setAttribute('tabindex', '0');
            }
            const activeDir = th.getAttribute('data-sdx-sort-active') || th.getAttribute('aria-sort') || 'none';
            const ariaSort = activeDir === 'asc' || activeDir === 'ascending'
                ? 'ascending'
                : (activeDir === 'desc' || activeDir === 'descending' ? 'descending' : 'none');
            th.setAttribute('aria-sort', ariaSort);

            let trigger = th.querySelector('.sdx-sort-trigger');
            if (!trigger) {
                const link = th.querySelector('a');
                if (link) {
                    link.classList.add('sdx-sort-trigger');
                    trigger = link;
                } else {
                    trigger = document.createElement('span');
                    trigger.className = 'sdx-sort-trigger';
                    while (th.firstChild) {
                        trigger.appendChild(th.firstChild);
                    }
                    th.appendChild(trigger);
                }
            }

            const existingIcon = trigger.querySelector('.sdx-sort-icon');
            if (existingIcon) existingIcon.remove();
            trigger.insertAdjacentHTML('beforeend', this.getSortIconSvg(ariaSort));
        });
    },

    parseSortableValue(cell, type = 'text') {
        if (!cell) return null;
        const explicit = cell.getAttribute('data-sort-value');
        const raw = (explicit !== null ? explicit : cell.innerText || cell.textContent || '').trim();
        if (raw === '' || raw === '—' || raw === '-') return null;

        if (type === 'number') {
            if (explicit !== null && explicit !== '' && !Number.isNaN(Number(explicit))) {
                return Number(explicit);
            }
            const cleaned = raw.replace(/[^0-9,-]/g, '').replace(',', '.');
            const parsed = parseFloat(cleaned);
            return Number.isFinite(parsed) ? parsed : null;
        }
        return raw;
    },

    sortClientTable(tableOrId, colIdx, type = 'text', explicitDir = null) {
        const table = typeof tableOrId === 'string' ? document.getElementById(tableOrId) : tableOrId;
        if (!table) return;
        const tbody = table.querySelector('tbody');
        if (!tbody) return;

        const prevCol = table.dataset.sortCol !== undefined ? Number(table.dataset.sortCol) : -1;
        const prevDir = table.dataset.sortDir || 'none';
        let nextDir = explicitDir;
        if (!nextDir) {
            if (prevCol === colIdx) {
                nextDir = prevDir === 'asc' ? 'desc' : 'asc';
            } else {
                nextDir = type === 'number' ? 'desc' : 'asc';
            }
        }

        const rows = Array.from(tbody.querySelectorAll('tr')).filter((tr) => {
            const firstTd = tr.querySelector('td');
            return !(tr.children.length === 1 && firstTd && firstTd.colSpan > 1);
        });

        if (rows.length > 0) {
            rows.sort((a, b) => {
                const aVal = this.parseSortableValue(a.children[colIdx], type);
                const bVal = this.parseSortableValue(b.children[colIdx], type);
                if (aVal === null && bVal === null) return 0;
                if (aVal === null) return 1;
                if (bVal === null) return -1;

                let cmp = 0;
                if (type === 'number') {
                    cmp = aVal - bVal;
                } else {
                    cmp = String(aVal).localeCompare(String(bVal), 'id', { numeric: true, sensitivity: 'base' });
                }
                return nextDir === 'asc' ? cmp : -cmp;
            });

            rows.forEach((r) => tbody.appendChild(r));
        }

        table.dataset.sortCol = String(colIdx);
        table.dataset.sortDir = nextDir;
        table.dataset.sortType = type;

        const headers = table.querySelectorAll('thead th');
        headers.forEach((th, idx) => {
            if (!th.hasAttribute('data-sdx-sort')) return;
            const state = idx === colIdx ? (nextDir === 'asc' ? 'ascending' : 'descending') : 'none';
            th.setAttribute('aria-sort', state);
        });
        this.syncSortHeaderIcons(table);
    },

    reapplyClientSort(tableOrId) {
        const table = typeof tableOrId === 'string' ? document.getElementById(tableOrId) : tableOrId;
        if (!table || table.dataset.sortCol === undefined || !table.dataset.sortDir) return;
        this.sortClientTable(table, Number(table.dataset.sortCol), table.dataset.sortType || 'text', table.dataset.sortDir);
    },

    async downloadFile(url, buttonEl = null, options = {}) {
        if (!url) return false;
        if (buttonEl && buttonEl.dataset.sdxExportBusy === '1') return false;

        const savedNodes = buttonEl ? Array.from(buttonEl.childNodes).map((n) => n.cloneNode(true)) : null;
        if (buttonEl) {
            buttonEl.dataset.sdxExportBusy = '1';
            buttonEl.disabled = true;
            buttonEl.setAttribute('aria-busy', 'true');
            const spinnerSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            spinnerSvg.setAttribute('width', '14');
            spinnerSvg.setAttribute('height', '14');
            spinnerSvg.setAttribute('viewBox', '0 0 24 24');
            spinnerSvg.setAttribute('fill', 'none');
            spinnerSvg.setAttribute('stroke', 'currentColor');
            spinnerSvg.setAttribute('stroke-width', '2.5');
            spinnerSvg.setAttribute('class', 'sdx-spin');
            const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            circle.setAttribute('cx', '12');
            circle.setAttribute('cy', '12');
            circle.setAttribute('r', '9');
            circle.setAttribute('stroke-opacity', '0.28');
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M21 12a9 9 0 0 0-9-9');
            spinnerSvg.appendChild(circle);
            spinnerSvg.appendChild(path);

            const txt = document.createElement('span');
            txt.textContent = options.loadingText || 'Memproses...';
            buttonEl.replaceChildren(spinnerSvg, txt);
        }

        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                let errMsg = `Gagal mengunduh berkas (HTTP ${response.status}).`;
                const ct = (response.headers.get('content-type') || '').toLowerCase();
                if (ct.includes('application/json')) {
                    const j = await response.json().catch(() => null);
                    if (j && j.message) errMsg = j.message;
                } else if (response.status === 403) {
                    errMsg = 'Akses ditolak. Anda tidak memiliki kewenangan mengekspor data ini.';
                }
                throw new Error(errMsg);
            }

            const ct = (response.headers.get('content-type') || '').toLowerCase();
            if (ct.includes('text/html') || ct.includes('application/json')) {
                const payload = ct.includes('application/json') ? await response.json().catch(() => null) : null;
                throw new Error((payload && payload.message) ? payload.message : 'Respons server bukan berkas unduhan yang valid.');
            }

            const blob = await response.blob();
            let filename = options.fallbackFilename || 'SIDATEX_Ekspor';
            const disp = response.headers.get('content-disposition') || '';
            const utf8Match = disp.match(/filename\*=UTF-8''([^;\n]+)/i);
            const plainMatch = disp.match(/filename="?([^";\n]+)"?/i);
            if (utf8Match && utf8Match[1]) {
                filename = decodeURIComponent(utf8Match[1].trim());
            } else if (plainMatch && plainMatch[1]) {
                filename = plainMatch[1].trim();
            }

            const blobUrl = window.URL.createObjectURL(blob);
            const anchor = document.createElement('a');
            anchor.href = blobUrl;
            anchor.download = filename;
            document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            setTimeout(() => window.URL.revokeObjectURL(blobUrl), 1500);

            this.toast(options.successMessage || `Berkas "${filename}" berhasil diunduh.`, 'success');
            return true;
        } catch (err) {
            this.toast(err && err.message ? err.message : 'Gagal mengekspor data.', 'error');
            return false;
        } finally {
            if (buttonEl && savedNodes) {
                buttonEl.replaceChildren(...savedNodes);
                buttonEl.disabled = false;
                buttonEl.removeAttribute('aria-busy');
                delete buttonEl.dataset.sdxExportBusy;
            }
        }
    },
};

onReady(() => {
    window.SidatexUI.syncSortHeaderIcons(document);

    document.addEventListener('click', (e) => {
        const th = e.target.closest?.('th[data-sdx-sort]');
        if (!th) return;
        const table = th.closest('table');
        if (!table) return;
        const colIdx = th.cellIndex;
        const sortType = th.getAttribute('data-sdx-sort') || 'text';
        window.SidatexUI.sortClientTable(table, colIdx, sortType);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const th = e.target.closest?.('th[data-sdx-sort]');
        if (!th || e.target !== th) return;
        e.preventDefault();
        const table = th.closest('table');
        if (!table) return;
        const colIdx = th.cellIndex;
        const sortType = th.getAttribute('data-sdx-sort') || 'text';
        window.SidatexUI.sortClientTable(table, colIdx, sortType);
    });
});
