/**
 * WarungOps UI Kit — notifikasi (toast), dialog konfirmasi, salin ke clipboard, & kerangka skeleton.
 * Semua berada di luar region SPA sehingga tetap hidup saat berpindah halaman.
 */

const TOAST_DURATION = { success: 3800, info: 4200, warning: 5200, error: 6500 };
let toastSeq = 0;

export function registerUi(Alpine) {
    Alpine.store('toast', {
        items: [],

        push(type, message, options = {}) {
            const kind = ['success', 'warning', 'error', 'info'].includes(type) ? type : 'info';
            const text = String(message ?? '').trim();
            if (!text) return null;

            // Hindari toast ganda yang identik
            const dup = this.items.find((t) => t.message === text && t.type === kind);
            if (dup) { this.restart(dup); return dup.id; }

            const item = {
                id: ++toastSeq,
                type: kind,
                message: text,
                title: options.title || '',
                onClick: typeof options.onClick === 'function' ? options.onClick : null,
                timer: null,
            };
            this.items.push(item);
            if (this.items.length > 4) this.dismiss(this.items[0].id);
            this.restart(item, options.duration);
            return item.id;
        },

        restart(item, duration) {
            clearTimeout(item.timer);
            item.timer = setTimeout(() => this.dismiss(item.id), duration ?? TOAST_DURATION[item.type]);
        },

        pause(item) { clearTimeout(item.timer); },
        resume(item) { this.restart(item, 1800); },

        dismiss(id) {
            const idx = this.items.findIndex((t) => t.id === id);
            if (idx < 0) return;
            clearTimeout(this.items[idx].timer);
            this.items.splice(idx, 1);
        },
    });

    Alpine.store('confirm', {
        open: false,
        title: '',
        message: '',
        confirmLabel: 'Ya, Lanjutkan',
        cancelLabel: 'Batal',
        tone: 'danger',
        _resolve: null,

        ask(options = {}) {
            if (this._resolve) this._resolve(false);
            this.title = options.title || 'Konfirmasi tindakan';
            this.message = options.message || 'Apakah Anda yakin?';
            this.confirmLabel = options.confirmLabel || 'Ya, Lanjutkan';
            this.cancelLabel = options.cancelLabel || 'Batal';
            this.tone = options.tone || 'danger';
            this.open = true;
            return new Promise((resolve) => { this._resolve = resolve; });
        },

        answer(value) {
            this.open = false;
            const done = this._resolve;
            this._resolve = null;
            done?.(value);
        },
    });
}

/* ------------------------------------------------------------------ API publik */
export function notify(type, message, options) {
    return window.Alpine?.store('toast')?.push(type, message, options) ?? null;
}

export function askConfirm(options) {
    const store = window.Alpine?.store('confirm');
    if (!store) return Promise.resolve(window.confirm(options?.message || 'Lanjutkan?')); // cadangan terakhir
    return store.ask(options);
}

export async function copyText(text, successMessage = 'Berhasil disalin ke clipboard.') {
    const value = String(text ?? '');
    let ok = false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
            ok = true;
        }
    } catch (e) { ok = false; }

    if (!ok) {
        try {
            const ta = document.createElement('textarea');
            ta.value = value;
            ta.setAttribute('readonly', '');
            ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;pointer-events:none;';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, value.length);
            ok = document.execCommand('copy');
            ta.remove();
        } catch (e) { ok = false; }
    }

    notify(ok ? 'success' : 'error', ok ? successMessage : 'Gagal menyalin. Salin secara manual.');
    return ok;
}

/* ------------------------------------------------------------------ flash server → toast */
export function consumeFlash(root = document) {
    root.querySelectorAll('[data-flash]').forEach((el) => {
        const type = el.dataset.flash;
        const messages = (el.dataset.flashMessage || '').split('\n').map((s) => s.trim()).filter(Boolean);
        el.remove();
        if (type === 'error' && el.dataset.flashList === '1' && messages.length > 1) {
            notify('error', messages.slice(0, 3).join(' • ') + (messages.length > 3 ? ` (+${messages.length - 3} lainnya)` : ''), { title: 'Periksa kembali input Anda' });
            return;
        }
        messages.forEach((m) => notify(type, m));
    });
}

/* ------------------------------------------------------------------ konfirmasi deklaratif: <form data-confirm="..."> */
export function startConfirmGuard() {
    if (window.__woConfirmGuard) return;
    window.__woConfirmGuard = true;

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const message = form.dataset.confirm;
        if (!message || form.dataset.confirmed === '1') return;

        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter || null;

        const ok = await askConfirm({
            title: form.dataset.confirmTitle || 'Konfirmasi',
            message,
            confirmLabel: form.dataset.confirmLabel || 'Ya, Lanjutkan',
            tone: form.dataset.confirmTone || 'danger',
        });
        if (!ok) return;

        form.dataset.confirmed = '1';
        try { submitter ? form.requestSubmit(submitter) : form.requestSubmit(); }
        finally { setTimeout(() => { delete form.dataset.confirmed; }, 50); }
    }, true);
}

/* ------------------------------------------------------------------ skeleton halaman */
const bar = (cls = '') => `<div class="sk rounded-lg ${cls}"></div>`;
const heading = () => `<div class="space-y-2">${bar('h-7 w-2/3 max-w-md')}${bar('h-3.5 w-full max-w-xl')}</div>`;
const statCards = (n = 4) => `<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">${Array.from({ length: n }, () => `<div class="rounded-2xl border border-slate-200 bg-white p-4 space-y-2.5">${bar('h-3 w-1/2')}${bar('h-6 w-3/4')}</div>`).join('')}</div>`;
const tableBlock = (rows = 7) => `<div class="rounded-2xl border border-slate-200 bg-white overflow-hidden"><div class="p-3 border-b border-slate-100 flex gap-2">${bar('h-10 flex-1')}${bar('h-10 w-28 hidden sm:block')}</div><div class="divide-y divide-slate-100">${Array.from({ length: rows }, () => `<div class="flex items-center gap-3 px-4 py-3.5">${bar('h-4 w-1/4')}${bar('h-4 w-1/6 hidden sm:block')}${bar('h-4 flex-1')}${bar('h-4 w-16')}</div>`).join('')}</div></div>`;
const cardGrid = (n = 6) => `<div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">${Array.from({ length: n }, () => `<div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">${bar('h-3 w-1/3')}${bar('h-5 w-2/3')}${bar('h-12 w-full')}${bar('h-3 w-full')}${bar('h-3 w-5/6')}</div>`).join('')}</div>`;

export function skeletonFor(pathname) {
    const p = pathname.replace(/\/+$/, '');
    let body;
    if (/\/owner\/dashboard$/.test(p)) {
        body = `${heading()}${statCards(4)}<div class="grid gap-4 lg:grid-cols-3"><div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white p-5 space-y-3">${bar('h-4 w-1/3')}${bar('h-56 w-full')}</div><div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">${bar('h-4 w-1/2')}${bar('h-3 w-full')}${bar('h-3 w-5/6')}${bar('h-3 w-4/6')}${bar('h-24 w-full')}</div></div>`;
    } else if (/\/pos$/.test(p)) {
        body = `<div class="flex gap-2">${bar('h-11 w-36')}${bar('h-11 w-40')}${bar('h-11 w-32')}</div><div class="grid gap-4 md:grid-cols-5 lg:grid-cols-12"><div class="md:col-span-3 lg:col-span-8 space-y-3">${bar('h-12 w-full')}<div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">${Array.from({ length: 6 }, () => `<div class="rounded-2xl border border-slate-200 bg-white p-3 space-y-2.5">${bar('h-3 w-1/3')}${bar('h-5 w-4/5')}${bar('h-4 w-1/2')}${bar('h-11 w-full')}</div>`).join('')}</div></div><div class="hidden md:block md:col-span-2 lg:col-span-4 rounded-2xl border border-slate-200 bg-white p-4 space-y-3">${bar('h-5 w-1/2')}${bar('h-16 w-full')}${bar('h-16 w-full')}${bar('h-12 w-full')}</div></div>`;
    } else if (/\/owner\/menus$/.test(p)) {
        body = `<div class="flex items-start justify-between gap-3">${heading()}${bar('h-11 w-32 shrink-0')}</div>${bar('h-12 w-full')}${cardGrid(6)}`;
    } else if (/\/owner\/notes$|\/expenses$|\/booths$/.test(p)) {
        body = `${heading()}${cardGrid(4)}`;
    } else {
        body = `<div class="flex items-start justify-between gap-3">${heading()}${bar('h-11 w-32 shrink-0')}</div>${tableBlock(8)}`;
    }
    return `<div class="space-y-5 sk-wrap" role="status" aria-live="polite" aria-label="Memuat halaman">${body}</div>`;
}
