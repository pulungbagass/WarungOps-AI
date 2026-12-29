/**
 * WarungOps UI Polish:
 * - Light/Dark theme store (synced with localStorage & Chart.js event)
 * - Reusable animatedNumber Alpine component (easeOutCubic, tabular-nums, zero NaN)
 * - Lightweight IntersectionObserver reveal for [data-reveal] elements
 */

export function registerUiPolish(Alpine) {
    Alpine.store('theme', {
        mode: document.documentElement.classList.contains('dark') ? 'dark' : 'light',

        get isDark() {
            return this.mode === 'dark';
        },

        set(nextMode) {
            const mode = nextMode === 'dark' ? 'dark' : 'light';
            this.mode = mode;
            document.documentElement.classList.toggle('dark', mode === 'dark');
            try {
                localStorage.setItem('warungops_theme', mode);
            } catch (e) { /* abaikan */ }
            window.dispatchEvent(new CustomEvent('warungops:theme-changed', { detail: { theme: mode } }));
        },

        toggle() {
            this.set(this.isDark ? 'light' : 'dark');
        },
    });

    Alpine.data('animatedNumber', (target = 0, prefix = '', suffix = '', decimals = 0, duration = 550) => ({
        targetValue: Number(target) || 0,
        displayValue: Number(target) || 0,
        prefix,
        suffix,
        decimals,
        _raf: null,

        init() {
            const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            if (reduced || this.targetValue === 0) {
                this.displayValue = this.targetValue;
                return;
            }
            this.animateTo(this.targetValue, 0);
        },

        animateTo(to, from = this.displayValue) {
            cancelAnimationFrame(this._raf);
            const end = Number(to) || 0;
            const start = Number(from) || 0;
            const t0 = performance.now();

            const tick = (now) => {
                const progress = Math.min(1, (now - t0) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                this.displayValue = start + (end - start) * eased;

                if (progress < 1) {
                    this._raf = requestAnimationFrame(tick);
                } else {
                    this.displayValue = end;
                }
            };

            this._raf = requestAnimationFrame(tick);
        },

        get formatted() {
            const val = Number.isFinite(this.displayValue) ? this.displayValue : 0;
            const rounded = this.decimals > 0
                ? Number(val.toFixed(this.decimals))
                : Math.round(val);
            const absStr = Math.abs(rounded).toLocaleString('id-ID', {
                minimumFractionDigits: this.decimals,
                maximumFractionDigits: this.decimals,
            });
            const sign = rounded < 0 ? '−' : '';
            return `${sign}${this.prefix}${absStr}${this.suffix}`;
        },

        destroy() {
            cancelAnimationFrame(this._raf);
        },
    }));
}

let revealObserver = null;

export function initScrollReveal() {
    const items = document.querySelectorAll('[data-reveal]');
    if (!items.length) return;

    if (!('IntersectionObserver' in window) || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
        items.forEach((el) => el.classList.add('is-revealed'));
        return;
    }

    revealObserver?.disconnect();
    revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-revealed');
                revealObserver.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });

    items.forEach((el) => revealObserver.observe(el));
}
