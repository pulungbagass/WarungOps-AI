/**
 * WarungOps SPA Navigator — router PJAX ringan (tanpa dependensi) yang kompatibel dengan Alpine.js.
 *
 *  • Mencegat klik <a> internal & submit <form> (GET/POST) lalu mengambil halaman via fetch().
 *  • Hanya mengganti region [data-spa-region] (navbar, drawer mobile, <main>) — elemen di luar region
 *    (mis. #persistent-ai-copilot) TIDAK disentuh sehingga state chat tetap utuh.
 *  • Menjalankan ulang <script> halaman (urutan: script dulu, baru DOM) agar komponen Alpine/Chart.js
 *    ter-inisialisasi ulang bersih; mengirim event `warungops:navigated`.
 *  • Fallback otomatis ke navigasi biasa bila respons bukan halaman aplikasi (login, error, peran berubah).
 */

import { notify, skeletonFor, consumeFlash } from './ui-kit';

const MAIN_SELECTOR = '#spa-main-content';
const SKIP_PATTERNS = [/\/logout(\/|$|\?)/, /\/login(\/|$|\?)/, /\/register(\/|$|\?)/, /\/export\//, /\/receipt(\/|$|\?)/, /\/print(\/|$|\?)/];

const state = {
    controller: null,
    progressTimer: null,
    busy: false,
};

/* ------------------------------------------------------------------ progress bar */
function progressEl() {
    let el = document.getElementById('spa-progress');
    if (!el) {
        el = document.createElement('div');
        el.id = 'spa-progress';
        el.setAttribute('role', 'progressbar');
        el.setAttribute('aria-hidden', 'true');
        document.body.appendChild(el);
    }
    return el;
}

function progressStart() {
    const el = progressEl();
    clearInterval(state.progressTimer);
    el.style.transition = 'none';
    el.style.opacity = '1';
    el.style.width = '0%';
    // force reflow agar transisi berikutnya berjalan
    void el.offsetWidth;
    el.style.transition = 'width 300ms ease-out, opacity 250ms ease';
    el.style.width = '18%';
    let current = 18;
    state.progressTimer = setInterval(() => {
        current += (90 - current) * 0.12;
        el.style.width = current.toFixed(1) + '%';
    }, 220);
}

function progressDone() {
    const el = progressEl();
    clearInterval(state.progressTimer);
    el.style.width = '100%';
    setTimeout(() => {
        el.style.opacity = '0';
        setTimeout(() => { el.style.width = '0%'; }, 260);
    }, 180);
}

/* ------------------------------------------------------------------ toast (delegasi ke UI Kit) */
function toast(message, isError = true) {
    notify(isError ? 'error' : 'success', message);
}

/* ------------------------------------------------------------------ helpers */
function sameOrigin(url) {
    return url.origin === location.origin;
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function metaValue(doc, name) {
    return doc.querySelector(`meta[name="${name}"]`)?.content || '';
}

function isSkippable(url) {
    return SKIP_PATTERNS.some((re) => re.test(url.pathname));
}

function setBusy(on) {
    state.busy = on;
    document.documentElement.classList.toggle('spa-busy', on);
}

function hardNavigate(url) {
    window.location.assign(url);
}

/* ------------------------------------------------------------------ script handling */
function extractScripts(root) {
    const scripts = [];
    root.querySelectorAll('script').forEach((s) => {
        const type = (s.getAttribute('type') || '').toLowerCase();
        if (type && !['text/javascript', 'module', 'application/javascript'].includes(type)) return; // mis. JSON data
        scripts.push({ src: s.getAttribute('src'), text: s.textContent, type });
        s.remove();
    });
    return scripts;
}

function runScripts(scripts) {
    scripts.forEach((s) => {
        if (s.src) {
            if (document.querySelector(`script[src="${s.src}"]`)) return; // pustaka sudah termuat
            const el = document.createElement('script');
            el.src = s.src;
            el.async = false;
            document.head.appendChild(el);
            return;
        }
        const el = document.createElement('script');
        if (s.type) el.type = s.type;
        el.textContent = s.text;
        document.head.appendChild(el); // eksekusi sinkron
        el.remove();
    });
}

/* ------------------------------------------------------------------ skeleton & status navigasi */
function showSkeleton(url) {
    const main = document.querySelector(MAIN_SELECTOR);
    if (!main) return;
    window.dispatchEvent(new CustomEvent('warungops:before-swap'));
    main.innerHTML = skeletonFor(url.pathname);
    main.classList.remove('page-enter');
    void main.offsetWidth;
    main.classList.add('page-enter');
    main.removeAttribute('data-booth-id');
    window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
    highlightNav(url);
}

/** Tandai tautan navigasi aktif secara optimistis berdasarkan URL tujuan. */
function highlightNav(url) {
    document.querySelectorAll('#spa-navbar a[data-nav-link]').forEach((a) => {
        const target = new URL(a.href, location.href);
        const on = target.pathname === url.pathname && target.search === url.search;
        if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
        a.classList.toggle('is-nav-active', on);
    });
}

/** Sinkronkan navbar tanpa mengganti DOM-nya (tanpa kedip). Mengembalikan false bila struktur berbeda. */
function syncNavbar(region, incoming) {
    if (region.dataset.navSig !== incoming.dataset.navSig) return false;
    const mine = region.querySelectorAll('a[data-nav-link]');
    const next = incoming.querySelectorAll('a[data-nav-link]');
    if (mine.length !== next.length) return false;
    mine.forEach((a, i) => {
        const n = next[i];
        if (a.getAttribute('href') !== n.getAttribute('href')) a.setAttribute('href', n.getAttribute('href'));
        if (a.className !== n.className) a.className = n.className;
        const cur = n.getAttribute('aria-current');
        if (cur) a.setAttribute('aria-current', cur); else a.removeAttribute('aria-current');
    });
    // Aksi header khusus halaman (mis. tombol Ganti Kasir) — hanya bagian ini yang diganti.
    const myActions = region.querySelector('#spa-header-actions');
    const nextActions = incoming.querySelector('#spa-header-actions');
    if (myActions && nextActions && myActions.innerHTML !== nextActions.innerHTML) myActions.innerHTML = nextActions.innerHTML;
    return true;
}

/* ------------------------------------------------------------------ core: visit */
async function visit(input, options = {}) {
    const url = new URL(input, location.href);
    const method = (options.method || 'GET').toUpperCase();

    if (!sameOrigin(url)) return hardNavigate(url.href);

    if (state.controller) state.controller.abort();
    const controller = new AbortController();
    state.controller = controller;

    progressStart();
    setBusy(true);
    const crossPage = method === 'GET' && options.skeleton !== false && url.pathname !== location.pathname;
    window.dispatchEvent(new CustomEvent('warungops:navigating', { detail: { url: url.href, method } }));

    // Tampilkan kerangka halaman tujuan SEGERA (shell tetap statis) selagi data diambil.
    if (crossPage) showSkeleton(url);

    const headers = {
        Accept: 'text/html,application/xhtml+xml',
        'X-Requested-With': 'XMLHttpRequest',
        'X-WarungOps-SPA': '1',
    };
    if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrfToken();

    let response;
    try {
        response = await fetch(url.href, {
            method,
            headers,
            body: method === 'GET' ? undefined : options.body,
            credentials: 'same-origin',
            redirect: 'follow',
            signal: controller.signal,
        });
    } catch (error) {
        if (error.name === 'AbortError') return; // digantikan navigasi yang lebih baru
        progressDone();
        setBusy(false);
        if (method === 'GET') return hardNavigate(url.href);
        toast('Koneksi terputus. Periksa jaringan lalu coba lagi.');
        options.onError?.();
        return;
    }

    if (state.controller !== controller || controller.signal.aborted) return;

    const finalUrl = new URL(response.url || url.href, location.href);
    const contentType = response.headers.get('content-type') || '';

    // Sesi habis / diarahkan ke halaman login / bukan HTML → biarkan browser menangani.
    if (!contentType.includes('text/html') || isSkippable(finalUrl)) {
        progressDone();
        setBusy(false);
        if (method === 'GET' || response.redirected) return hardNavigate(finalUrl.href);
        toast('Respons server tidak dikenali.');
        options.onError?.();
        return;
    }

    if (response.status === 419) {
        progressDone();
        setBusy(false);
        toast('Sesi halaman kedaluwarsa. Memuat ulang…');
        return setTimeout(() => window.location.reload(), 700);
    }

    if (!response.ok) {
        progressDone();
        setBusy(false);
        if (method === 'GET') return hardNavigate(finalUrl.href);
        toast(response.status >= 500 ? 'Terjadi kesalahan pada server. Coba lagi.' : 'Permintaan tidak dapat diproses.');
        options.onError?.();
        return;
    }

    const html = await response.text();
    if (state.controller !== controller || controller.signal.aborted) return;
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const newMain = doc.querySelector(MAIN_SELECTOR);

    if (!newMain) {
        // Halaman error / layout lain → tampilkan lewat navigasi biasa (GET), atau beri tahu (POST).
        progressDone();
        setBusy(false);
        if (method === 'GET' || response.redirected) return hardNavigate(finalUrl.href);
        toast(response.status >= 500 ? 'Terjadi kesalahan pada server. Coba lagi.' : 'Permintaan tidak dapat diproses.');
        options.onError?.();
        return;
    }

    // Peran / pengguna berubah (mis. ganti kasir via PIN) → muat penuh agar shell (Copilot, navbar) konsisten.
    if (
        metaValue(doc, 'wo-user') !== metaValue(document, 'wo-user') ||
        metaValue(doc, 'wo-role') !== metaValue(document, 'wo-role')
    ) {
        return hardNavigate(finalUrl.href);
    }

    swap(doc, newMain, finalUrl, { method, push: options.push !== false, replace: options.replace, scrollY: options.scrollY, status: response.status });

    progressDone();
    setBusy(false);
}

function swap(doc, newMain, finalUrl, opts) {
    const ui = window.Alpine?.store?.('ui');
    if (ui) ui.navOpen = false;
    document.body.classList.remove('overflow-hidden');

    // 1) siapkan script halaman baru (diambil dari <main> baru) — dijalankan SEBELUM DOM masuk
    const scripts = extractScripts(newMain);

    // 2) metadata dokumen
    document.title = doc.title || document.title;
    const csrf = metaValue(doc, 'csrf-token');
    if (csrf) document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', csrf);
    document.body.dataset.page = newMain.dataset.page || 'default';

    // 3) history
    const urlChanged = finalUrl.href !== location.href;
    if (opts.push) {
        if (urlChanged && !opts.replace) {
            history.replaceState({ ...(history.state || {}), scrollY: window.scrollY }, '');
            history.pushState({ spa: true, scrollY: 0 }, '', finalUrl.href);
        } else {
            history.replaceState({ spa: true, scrollY: 0 }, '', finalUrl.href);
        }
    }

    // 4) jalankan script halaman → definisikan fungsi komponen Alpine
    runScripts(scripts);

    // 5) ganti HANYA konten utama; navbar disinkronkan (status aktif) tanpa diganti, drawer diperbarui saat tertutup
    document.querySelectorAll('[data-spa-region]').forEach((region) => {
        const incoming = doc.getElementById(region.id);
        if (!incoming) return;
        if (region.id === 'spa-main-content') {
            window.dispatchEvent(new CustomEvent('warungops:before-swap'));
            Array.from(region.attributes).forEach((a) => { if (a.name.startsWith('data-') && a.name !== 'data-spa-region') region.removeAttribute(a.name); });
            Array.from(incoming.attributes).forEach((a) => { if (a.name.startsWith('data-')) region.setAttribute(a.name, a.value); });
            region.innerHTML = newMain.innerHTML;
            region.classList.remove('page-enter');
            void region.offsetWidth;
            region.classList.add('page-enter');
            // Munculkan section satu per satu (hidrasi bertahap)
            region.querySelectorAll('[data-section]').forEach((sec, i) => {
                sec.classList.add('section-reveal');
                sec.style.animationDelay = Math.min(i, 8) * 55 + 'ms';
            });
        } else if (region.id === 'spa-navbar') {
            if (!syncNavbar(region, incoming)) region.innerHTML = incoming.innerHTML;
            region.dataset.navSig = incoming.dataset.navSig || '';
        } else {
            region.innerHTML = incoming.innerHTML;
        }
    });

    // 6) scroll
    window.scrollTo({ top: opts.scrollY ?? 0, left: 0, behavior: 'instant' });

    // 7) beri tahu komponen halaman & shell
    document.dispatchEvent(new CustomEvent('warungops:navigated', {
        detail: { url: finalUrl.href, path: finalUrl.pathname, page: document.body.dataset.page, method: opts.method },
    }));
    consumeFlash(document.querySelector(MAIN_SELECTOR) || document);
}

/* ------------------------------------------------------------------ event delegation */
function onClick(event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const a = event.target.closest?.('a[href]');
    if (!a) return;
    if (a.hasAttribute('download') || a.hasAttribute('data-no-spa') || a.closest('[data-no-spa]')) return;
    if (a.target && a.target !== '_self') return;
    if ((a.getAttribute('rel') || '').includes('external')) return;
    if (/^(mailto:|tel:|javascript:)/i.test(a.getAttribute('href'))) return;

    const url = new URL(a.href, location.href);
    if (!sameOrigin(url) || isSkippable(url)) return;
    // tautan anchor di halaman yang sama → biarkan browser
    if (url.pathname === location.pathname && url.search === location.search && url.hash) return;

    event.preventDefault();
    if (url.href === location.href) return visit(url.href, { push: true, replace: true }); // klik ke halaman aktif = refresh
    visit(url.href);
}

function setLoading(button, on) {
    if (!button) return;
    if (on) {
        button.dataset.loading = 'true';
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
    } else {
        delete button.dataset.loading;
        button.removeAttribute('aria-busy');
        button.disabled = false;
    }
}

function onSubmit(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

    const submitter = event.submitter || form.querySelector('[type="submit"]');
    const method = (submitter?.getAttribute('formmethod') || form.getAttribute('method') || 'GET').toUpperCase();
    const action = new URL(submitter?.getAttribute('formaction') || form.getAttribute('action') || location.href, location.href);

    // Cegah double-submit untuk semua form
    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    const spaEligible =
        document.body.dataset.spa === '1' &&
        !form.hasAttribute('data-no-spa') && !form.closest('[data-no-spa]') &&
        (!form.target || form.target === '_self') &&
        sameOrigin(action) && !isSkippable(action);

    if (!spaEligible) {
        // navigasi biasa — tetap tampilkan spinner & kunci tombol
        form.dataset.submitting = 'true';
        setTimeout(() => setLoading(submitter, true), 0);
        return;
    }

    event.preventDefault();

    let formData;
    try {
        formData = submitter ? new FormData(form, submitter) : new FormData(form);
    } catch (e) {
        formData = new FormData(form);
        if (submitter?.name) formData.append(submitter.name, submitter.value);
    }

    form.dataset.submitting = 'true';
    setLoading(submitter, true);
    const release = () => { delete form.dataset.submitting; setLoading(submitter, false); };

    if (method === 'GET') {
        const params = new URLSearchParams();
        formData.forEach((value, key) => { if (typeof value === 'string' && value !== '') params.append(key, value); });
        action.search = params.toString();
        visit(action.href, { onError: release }).finally(release);
        return;
    }

    visit(action.href, { method: 'POST', body: formData, onError: release }).finally(release);
}

function onPopState(event) {
    if (!document.querySelector(MAIN_SELECTOR) || document.body.dataset.spa !== '1') return;
    visit(location.href, { push: false, scrollY: event.state?.scrollY ?? 0 });
}

/* ------------------------------------------------------------------ public API */
export function startSpaNavigator() {
    if (window.__woSpaStarted) return;
    window.__woSpaStarted = true;

    if (document.body.dataset.spa !== '1') return; // halaman tamu (login/register): navigasi biasa
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';

    history.replaceState({ spa: true, scrollY: window.scrollY }, '');
    document.addEventListener('click', onClick);
    document.addEventListener('submit', onSubmit);
    window.addEventListener('popstate', onPopState);
    window.addEventListener('pageshow', (e) => { if (e.persisted) setBusy(false); });

    window.WarungOps = Object.assign(window.WarungOps || {}, {
        visit: (url, opts) => visit(url, opts),
        /** Muat ulang halaman aktif tanpa full reload (mengambil data terbaru dari server). */
        refresh: () => visit(location.href, { push: true, replace: true, scrollY: window.scrollY }),
    });
}
