import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

// Diagonal hatched pattern matching Finexy / SPINDO reference chart
window.createSpindoHatchedPattern = function (ctx, primary = '#ED1B24', stripe = '#FCA5A5') {
    const pCanvas = document.createElement('canvas');
    pCanvas.width = 10;
    pCanvas.height = 10;
    const pctx = pCanvas.getContext('2d');
    pctx.fillStyle = primary;
    pctx.fillRect(0, 0, 10, 10);
    pctx.strokeStyle = stripe;
    pctx.globalAlpha = 0.5;
    pctx.lineWidth = 2.2;
    pctx.beginPath();
    pctx.moveTo(-2, 10);
    pctx.lineTo(10, -2);
    pctx.moveTo(0, 12);
    pctx.lineTo(12, 0);
    pctx.stroke();
    return ctx.createPattern(pCanvas, 'repeat');
};

// Reusable client-side DataTable engine
window.spindoTable = function (config = {}) {
    const initialFilters = {};
    if (config.filters && typeof config.filters === 'object') {
        Object.keys(config.filters).forEach((k) => {
            initialFilters[k] = config.filters[k] != null ? String(config.filters[k]) : '';
        });
    }

    return {
        rows: Array.isArray(config.rows) ? config.rows : [],
        searchKeys: Array.isArray(config.searchKeys) ? config.searchKeys : [],
        q: config.initialSearch || '',
        filters: initialFilters,
        perPage: String(config.defaultPerPage || 15),
        page: 1,
        sortKey: config.defaultSort || null,
        sortDir: config.defaultDir === 'desc' ? 'desc' : 'asc',

        init() {
            this.$watch('q', () => { this.page = 1; });
        },

        get filtered() {
            const needle = (this.q || '').trim().toLowerCase();
            let list = this.rows.filter((row) => {
                for (const [fk, fv] of Object.entries(this.filters)) {
                    if (fv !== '' && fv !== null && fv !== undefined) {
                        const rv = row[fk];
                        if (rv === null || rv === undefined || String(rv).toLowerCase() !== String(fv).toLowerCase()) {
                            return false;
                        }
                    }
                }
                if (!needle) return true;
                const keys = this.searchKeys.length ? this.searchKeys : Object.keys(row);
                return keys.some((k) => {
                    const v = row[k];
                    return v !== null && v !== undefined && String(v).toLowerCase().includes(needle);
                });
            });

            if (this.sortKey) {
                const key = this.sortKey;
                const dir = this.sortDir === 'desc' ? -1 : 1;
                list = [...list].sort((a, b) => {
                    const av = a[key];
                    const bv = b[key];
                    if (av === bv) return 0;
                    if (av === null || av === undefined || av === '') return 1;
                    if (bv === null || bv === undefined || bv === '') return -1;
                    const an = Number(av);
                    const bn = Number(bv);
                    if (!Number.isNaN(an) && !Number.isNaN(bn) && av !== '' && bv !== '') {
                        return (an - bn) * dir;
                    }
                    return String(av).localeCompare(String(bv), 'id', { numeric: true }) * dir;
                });
            }
            return list;
        },

        get total() { return this.rows.length; },
        get filteredCount() { return this.filtered.length; },
        get totalPages() {
            if (this.perPage === 'all') return 1;
            const size = Math.max(1, Number(this.perPage) || 15);
            return Math.max(1, Math.ceil(this.filteredCount / size));
        },
        get safePage() { return Math.min(Math.max(1, this.page), this.totalPages); },
        get pageItems() {
            if (this.perPage === 'all') return this.filtered;
            const size = Math.max(1, Number(this.perPage) || 15);
            const start = (this.safePage - 1) * size;
            return this.filtered.slice(start, start + size);
        },
        get startIndex() {
            if (this.filteredCount === 0) return 0;
            if (this.perPage === 'all') return 1;
            return (this.safePage - 1) * (Number(this.perPage) || 15) + 1;
        },
        get endIndex() {
            if (this.filteredCount === 0) return 0;
            if (this.perPage === 'all') return this.filteredCount;
            return Math.min(this.filteredCount, this.safePage * (Number(this.perPage) || 15));
        },
        get pageNumbers() {
            const total = this.totalPages;
            const current = this.safePage;
            if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
            const pages = [1];
            if (current > 3) pages.push('...');
            for (let i = Math.max(2, current - 1); i <= Math.min(total - 1, current + 1); i++) pages.push(i);
            if (current < total - 2) pages.push('...');
            pages.push(total);
            return pages;
        },

        setFilter(key, val) {
            this.filters[key] = val == null ? '' : String(val);
            this.page = 1;
        },
        toggleSort(key) {
            if (this.sortKey === key) {
                this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                this.sortKey = key;
                this.sortDir = 'asc';
            }
        },
        sortIcon(key) {
            if (this.sortKey !== key) return '↕';
            return this.sortDir === 'asc' ? '↑' : '↓';
        },
        prevPage() { if (this.safePage > 1) this.page = this.safePage - 1; },
        nextPage() { if (this.safePage < this.totalPages) this.page = this.safePage + 1; },
        goTo(p) { if (typeof p === 'number' && p >= 1 && p <= this.totalPages) this.page = p; },
        resetFilters() {
            this.q = '';
            Object.keys(this.filters).forEach((k) => { this.filters[k] = ''; });
            this.page = 1;
        },
    };
};

// Dark mode manager
window.toggleTheme = function () {
    const isDark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('spindo-ik-theme', isDark ? 'dark' : 'light');
    window.dispatchEvent(new CustomEvent('spindo-theme-changed', { detail: { isDark } }));
};

// Global Google Drive Evidence Preview Modal trigger
window.openEvidenceModal = function (url, fileId, title = 'Bukti Temuan Audit', note = '') {
    window.dispatchEvent(new CustomEvent('open-evidence', {
        detail: { url, fileId, title, note },
    }));
};

// Global IK PDF Preview Modal trigger (from Drive folder 16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR)
window.openIkPreviewModal = function (ikFile) {
    if (!ikFile || !ikFile.proxy_inline_url) return;
    window.dispatchEvent(new CustomEvent('open-ik-preview', {
        detail: { file: ikFile },
    }));
};

// Global 1-click direct Print IK via hidden same-origin PDF iframe
window.printIkDirect = function (ikFile, buttonEl = null) {
    if (!ikFile || !ikFile.proxy_inline_url) return;
    const frame = document.getElementById('globalIkPrintFrame');
    if (!frame) {
        window.openIkPreviewModal(ikFile);
        return;
    }

    const originalHtml = buttonEl ? buttonEl.innerHTML : null;
    if (buttonEl) {
        buttonEl.disabled = true;
        buttonEl.dataset.printing = '1';
        buttonEl.innerHTML = '<svg class="w-3 h-3 animate-spin" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-6.219-8.56"/></svg><span>Memuat...</span>';
    }

    const restoreBtn = () => {
        if (buttonEl && originalHtml !== null) {
            buttonEl.disabled = false;
            delete buttonEl.dataset.printing;
            buttonEl.innerHTML = originalHtml;
        }
    };

    const onLoad = () => {
        frame.removeEventListener('load', onLoad);
        setTimeout(() => {
            restoreBtn();
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                window.openIkPreviewModal(ikFile);
            }
        }, 450);
    };

    frame.addEventListener('load', onLoad);
    const sep = ikFile.proxy_inline_url.includes('?') ? '&' : '?';
    frame.src = ikFile.proxy_inline_url + sep + '_t=' + Date.now();

    setTimeout(() => {
        frame.removeEventListener('load', onLoad);
        restoreBtn();
    }, 15000);
};

if (localStorage.getItem('spindo-ik-theme') === 'dark') {
    document.documentElement.classList.add('dark');
}

Alpine.start();
