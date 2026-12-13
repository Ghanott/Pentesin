const THEME_STORAGE_KEY = 'pentesin-theme';
const SIDEBAR_STORAGE_KEY = 'pentesin-sidebar-collapsed';

function currentTheme() {
    return document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
}

function syncThemeControls(theme) {
    const isLight = theme === 'light';
    for (const btn of document.querySelectorAll('[data-theme-toggle]')) {
        btn.setAttribute('aria-pressed', String(isLight));
        const label = btn.querySelector('[data-theme-label]');
        if (label) {
            label.textContent = isLight ? 'Gelap' : 'Terang';
        }
    }
}

export function applyTheme(theme, persist = true) {
    const normalized = theme === 'light' ? 'light' : 'dark';
    document.documentElement.dataset.theme = normalized;
    if (persist) {
        try {
            localStorage.setItem(THEME_STORAGE_KEY, normalized);
        } catch (_) {
            // Storage may be unavailable in restricted contexts.
        }
    }
    syncThemeControls(normalized);
    window.dispatchEvent(new CustomEvent('pentesin:theme-change', { detail: { theme: normalized } }));
}

function toggleTheme() {
    applyTheme(currentTheme() === 'light' ? 'dark' : 'light');
}

// Initialize theme toggle buttons
syncThemeControls(currentTheme());
for (const btn of document.querySelectorAll('[data-theme-toggle]')) {
    btn.addEventListener('click', toggleTheme);
}

// Desktop sidebar collapse + Mobile slide-over drawer
const sidebar = document.getElementById('app-sidebar');
const collapseBtn = document.getElementById('sidebar-collapse-btn');
const mobileMenuBtn = document.getElementById('mobile-menu-btn');
const sidebarCloseBtn = document.getElementById('sidebar-close-btn');
const navBackdrop = document.getElementById('nav-backdrop');

if (collapseBtn) {
    const syncCollapseAttr = () => {
        const collapsed = document.documentElement.classList.contains('sidebar-collapsed');
        collapseBtn.setAttribute('aria-expanded', String(!collapsed));
        collapseBtn.title = collapsed ? 'Bentangkan sidebar' : 'Ciutkan sidebar';
    };
    syncCollapseAttr();
    collapseBtn.addEventListener('click', () => {
        const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
        try {
            localStorage.setItem(SIDEBAR_STORAGE_KEY, collapsed ? '1' : '0');
        } catch (_) {}
        syncCollapseAttr();
    });
}

if (sidebar && mobileMenuBtn) {
    const closeDrawer = (restoreFocus = true) => {
        sidebar.classList.remove('is-mobile-open');
        navBackdrop?.classList.remove('is-open');
        mobileMenuBtn.setAttribute('aria-expanded', 'false');
        if (restoreFocus) mobileMenuBtn.focus();
    };

    const openDrawer = () => {
        sidebar.classList.add('is-mobile-open');
        navBackdrop?.classList.add('is-open');
        mobileMenuBtn.setAttribute('aria-expanded', 'true');
        sidebarCloseBtn?.focus();
    };

    mobileMenuBtn.addEventListener('click', () => {
        if (sidebar.classList.contains('is-mobile-open')) closeDrawer();
        else openDrawer();
    });
    sidebarCloseBtn?.addEventListener('click', () => closeDrawer());
    navBackdrop?.addEventListener('click', () => closeDrawer());
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('is-mobile-open')) {
            closeDrawer();
        }
    });
}

// Global Command Palette (Ctrl+K / Cmd+K)
const palette = document.getElementById('command-palette');
const paletteTrigger = document.getElementById('cmd-trigger');
const paletteInput = document.getElementById('cmd-palette-input');
const paletteList = document.getElementById('cmd-palette-list');
const paletteEmpty = document.getElementById('cmd-palette-empty');

if (palette && paletteInput && paletteList) {
    const items = [...paletteList.querySelectorAll('.cmd-palette-item')];
    let selectedIndex = 0;

    const visibleItems = () => items.filter((item) => !item.hidden);

    const highlightSelected = () => {
        const visible = visibleItems();
        items.forEach((el) => el.classList.remove('is-selected'));
        if (!visible.length) return;
        selectedIndex = Math.max(0, Math.min(selectedIndex, visible.length - 1));
        visible[selectedIndex].classList.add('is-selected');
    };

    const filterPalette = () => {
        const query = paletteInput.value.trim().toLowerCase();
        let matchCount = 0;
        for (const item of items) {
            const haystack = `${item.textContent} ${item.dataset.keywords ?? ''}`.toLowerCase();
            const matches = !query || haystack.includes(query);
            item.hidden = !matches;
            if (matches) matchCount++;
        }
        if (paletteEmpty) paletteEmpty.hidden = matchCount > 0;
        selectedIndex = 0;
        highlightSelected();
    };

    const runPaletteItem = (item) => {
        if (!item) return;
        palette.close();
        if (item.dataset.cmdHref) {
            window.location.assign(item.dataset.cmdHref);
        } else if (item.dataset.cmdAction === 'toggle-theme') {
            toggleTheme();
        }
    };

    const openPalette = () => {
        paletteInput.value = '';
        filterPalette();
        if (!palette.open) palette.showModal();
        paletteInput.focus();
    };

    paletteTrigger?.addEventListener('click', openPalette);
    paletteInput.addEventListener('input', filterPalette);

    paletteInput.addEventListener('keydown', (event) => {
        const visible = visibleItems();
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (visible.length) {
                selectedIndex = (selectedIndex + 1) % visible.length;
                highlightSelected();
            }
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (visible.length) {
                selectedIndex = (selectedIndex - 1 + visible.length) % visible.length;
                highlightSelected();
            }
        } else if (event.key === 'Enter') {
            event.preventDefault();
            runPaletteItem(visible[selectedIndex]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            palette.close();
        }
    });

    for (const item of items) {
        item.addEventListener('click', () => runPaletteItem(item));
    }

    palette.addEventListener('click', (event) => {
        if (event.target === palette) {
            const rect = palette.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
                palette.close();
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            if (palette.open) palette.close();
            else openPalette();
        }
    });
}

// Reusable password visibility toggle
for (const btn of document.querySelectorAll('[data-password-toggle]')) {
    btn.addEventListener('click', () => {
        const wrapper = btn.closest('.input-wrapper');
        const input = wrapper?.querySelector('input');
        if (!input) return;
        const showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        const showIcon = btn.querySelector('[data-eye-show]');
        const hideIcon = btn.querySelector('[data-eye-hide]');
        if (showIcon) showIcon.style.display = showing ? 'block' : 'none';
        if (hideIcon) hideIcon.style.display = showing ? 'none' : 'block';
        btn.setAttribute('aria-label', showing ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
    });
}

// Depth mode selector cards synced with <select id="mode">
const modeSelect = document.getElementById('mode');
const modeCards = document.querySelectorAll('[data-mode-card]');
if (modeSelect && modeCards.length) {
    const syncModeCards = () => {
        for (const card of modeCards) {
            const active = card.dataset.modeCard === modeSelect.value;
            card.classList.toggle('is-active', active);
            card.setAttribute('aria-pressed', String(active));
        }
    };
    syncModeCards();
    for (const card of modeCards) {
        card.addEventListener('click', () => {
            modeSelect.value = card.dataset.modeCard;
            syncModeCards();
        });
    }
    modeSelect.addEventListener('change', syncModeCards);
}

// Live client-side search & status filter on History page
const historySearch = document.getElementById('history-search');
const historyRows = [...document.querySelectorAll('#history-table-body tr[data-status]')];
const historyFilterBtns = [...document.querySelectorAll('[data-history-filter]')];
const historyEmptyFiltered = document.getElementById('history-empty-filtered');

if (historyRows.length) {
    let activeStatusFilter = 'all';

    const applyHistoryFilter = () => {
        const q = (historySearch?.value ?? '').trim().toLowerCase();
        let shown = 0;
        for (const row of historyRows) {
            const rowStatus = row.dataset.status ?? '';
            const statusOk = activeStatusFilter === 'all'
                || (activeStatusFilter === 'failed'
                    ? ['failed', 'interrupted', 'stopped'].includes(rowStatus)
                    : rowStatus === activeStatusFilter);
            const targetOk = !q || (row.dataset.target ?? '').toLowerCase().includes(q);
            const visible = statusOk && targetOk;
            row.hidden = !visible;
            if (visible) shown++;
        }
        if (historyEmptyFiltered) {
            historyEmptyFiltered.hidden = shown > 0;
        }
    };

    for (const btn of historyFilterBtns) {
        btn.addEventListener('click', () => {
            activeStatusFilter = btn.dataset.historyFilter || 'all';
            for (const b of historyFilterBtns) b.classList.toggle('is-active', b === btn);
            applyHistoryFilter();
        });
    }
    historySearch?.addEventListener('input', applyHistoryFilter);
}

// Confirmation forms
for (const form of document.querySelectorAll('form[data-confirm]')) {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
}

// Inline LLM profile connection testing
for (const form of document.querySelectorAll('form[data-model-test]')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector('[data-test-status]');
        if (button.disabled) return;
        button.disabled = true;
        button.textContent = 'Menguji…';
        status.textContent = 'Menguji…';
        delete status.dataset.state;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(20000),
            });
            if (!response.ok) {
                throw new Error(response.status === 401 || response.status === 419
                    ? 'Sesi berakhir. Muat ulang halaman.'
                    : 'Tidak dapat memulai tes koneksi.');
            }
            const result = await response.json();
            const latency = result.latency_ms ? ` (${result.latency_ms} ms)` : '';
            status.textContent = result.status === 'connected'
                ? `Terhubung${latency}`
                : `Gagal terhubung${result.error ? ': ' + result.error : ''}`;
            status.dataset.state = result.status;
        } catch (error) {
            status.textContent = `Gagal terhubung: ${error.message}`;
            status.dataset.state = 'failed';
        } finally {
            button.disabled = false;
            button.textContent = 'Tes koneksi';
        }
    });
}

const workspace = document.getElementById('scan-workspace');
if (workspace) {
    import('./agent-graph').then(({ startScanWorkspace }) => startScanWorkspace(workspace));
}
