import Alpine from 'alpinejs';
import { registerStores } from './copilot-store';
import { startSpaNavigator } from './spa-navigator';
import { registerUi, notify, askConfirm, copyText, consumeFlash, startConfirmGuard } from './ui-kit';
import { registerUiPolish, initScrollReveal } from './ui-polish';

window.Alpine = Alpine;

// Centralized Chart.js lifecycle registry. It is safe when Chart.js is loaded lazily
// by a page component and when the SPA replaces the current view.
const chartEntries = new Map();
window.warungOpsCharts = {
    register(canvas, chart) {
        if (!canvas || !chart) return chart;
        chartEntries.set(canvas, chart);
        return chart;
    },
    destroy(canvas) {
        const stored = canvas ? chartEntries.get(canvas) : null;
        try { stored?.destroy(); } catch (error) { console.warn('[WarungOps] Chart cleanup:', error); }
        if (canvas) chartEntries.delete(canvas);
        if (canvas && window.Chart) {
            try { window.Chart.getChart(canvas)?.destroy(); } catch (error) { console.warn('[WarungOps] Canvas cleanup:', error); }
        }
    },
    destroyAll() {
        for (const [canvas] of chartEntries) this.destroy(canvas);
        if (window.Chart) {
            document.querySelectorAll('canvas').forEach((canvas) => {
                try { window.Chart.getChart(canvas)?.destroy(); } catch (error) { console.warn('[WarungOps] Chart cleanup:', error); }
            });
        }
    },
};
window.addEventListener('warungops:navigating', () => window.warungOpsCharts.destroyAll());
window.addEventListener('beforeunload', () => window.warungOpsCharts.destroyAll());

registerStores(Alpine);
registerUi(Alpine);
registerUiPolish(Alpine);
startConfirmGuard();

// API global ringkas untuk semua halaman (toast, konfirmasi, salin)
window.WarungOps = Object.assign(window.WarungOps || {}, {
    toast: (message, type = 'info', options) => notify(type, message, options),
    confirm: (options) => askConfirm(options),
    copy: (text, message) => copyText(text, message),
});

Alpine.start();
consumeFlash(document);
initScrollReveal();
document.addEventListener('warungops:navigated', () => initScrollReveal());

// Router SPA dimulai setelah Alpine siap agar $store & komponen tersedia saat navigasi pertama.
startSpaNavigator();
