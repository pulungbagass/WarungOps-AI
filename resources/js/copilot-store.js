/**
 * Alpine store global untuk Copilot AI & UI shell.
 * Berada di luar region SPA sehingga percakapan tetap utuh saat berpindah halaman,
 * dan disinkronkan ke sessionStorage agar aman terhadap refresh / navigasi penuh.
 */
const MAX_STORED_MESSAGES = 40;

function userKey() {
    const id = document.querySelector('meta[name="wo-user"]')?.content || 'guest';
    return `wo-copilot:${id}`;
}

export function registerStores(Alpine) {
    let collapsed = false;
    try {
        collapsed = localStorage.getItem('wo-sidebar-collapsed') === '1';
    } catch (e) { /* abaikan */ }

    Alpine.store('ui', {
        navOpen: false,
        sidebarCollapsed: collapsed,
        groups: {
            operasional: true,
            master: true,
        },

        toggleSidebar() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            try {
                localStorage.setItem('wo-sidebar-collapsed', this.sidebarCollapsed ? '1' : '0');
            } catch (e) { /* abaikan */ }
        },

        toggleGroup(name) {
            if (this.sidebarCollapsed && window.innerWidth >= 1024) {
                this.sidebarCollapsed = false;
                this.groups[name] = true;
                try { localStorage.setItem('wo-sidebar-collapsed', '0'); } catch (e) { /* abaikan */ }
                return;
            }
            this.groups[name] = !this.groups[name];
        },
    });

    Alpine.store('aiCopilot', {
        isOpen: false,
        messages: [],
        selectedBoothId: '',
        boothPinned: false,
        input: '',
        loading: false,
        starters: [
            'Berapa laba bersih & omzet hari ini?',
            'Stok bahan apa yang kritis di gudang & booth?',
            'Menu apa yang paling laris minggu ini?',
            'Rincian biaya operasional 7 hari terakhir?',
        ],

        init() {
            try {
                const raw = sessionStorage.getItem(userKey());
                if (raw) {
                    const saved = JSON.parse(raw);
                    this.isOpen = !!saved.isOpen;
                    this.messages = Array.isArray(saved.messages) ? saved.messages.slice(-MAX_STORED_MESSAGES) : [];
                    this.selectedBoothId = saved.selectedBoothId ?? '';
                    this.boothPinned = !!saved.boothPinned;
                }
            } catch (e) { /* storage tidak tersedia / rusak → mulai bersih */ }

            // Ikuti konteks booth halaman aktif selama owner belum memilih manual
            document.addEventListener('warungops:navigated', () => this.syncPageBooth());
            this.syncPageBooth();
        },

        persist() {
            try {
                sessionStorage.setItem(userKey(), JSON.stringify({
                    isOpen: this.isOpen,
                    messages: this.messages.slice(-MAX_STORED_MESSAGES),
                    selectedBoothId: this.selectedBoothId,
                    boothPinned: this.boothPinned,
                }));
            } catch (e) { /* abaikan */ }
        },

        syncPageBooth() {
            if (this.boothPinned) return;
            const pageBooth = document.getElementById('spa-main-content')?.dataset.boothId || '';
            if (pageBooth !== this.selectedBoothId) {
                this.selectedBoothId = pageBooth;
                this.persist();
            }
        },

        open() { this.isOpen = true; this.persist(); },
        close() { this.isOpen = false; this.persist(); },
        toggle() { this.isOpen = !this.isOpen; this.persist(); },
        pickBooth(id) { this.selectedBoothId = id; this.boothPinned = true; this.persist(); },
        reset() { this.messages = []; this.input = ''; this.persist(); },

        async ask(text) {
            const q = (text ?? this.input ?? '').trim();
            if (!q || this.loading) return;

            const root = document.getElementById('persistent-ai-copilot');
            const url = root?.dataset.chatUrl;
            if (!url) return;

            const history = this.messages.filter((m) => !m.error).slice(-6).map((m) => ({ role: m.role, content: m.content }));
            this.messages.push({ role: 'user', content: q });
            this.input = '';
            this.loading = true;
            this.persist();
            this.scrollSoon();

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ message: q, history, booth_id: this.selectedBoothId || null }),
                });
                if (res.status === 429) throw new Error('Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.');
                const contentType = res.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    throw new Error('Server mengembalikan respons yang tidak valid. Silakan muat ulang halaman.');
                }
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Permintaan gagal diproses.');
                this.messages.push({ role: 'assistant', content: data.reply || 'Maaf, asisten belum memberikan jawaban.', html: data.html, error: !!data.used_fallback });
            } catch (e) {
                this.messages.push({ role: 'assistant', content: e.message, html: this.escape(e.message), error: true });
            } finally {
                this.loading = false;
                this.persist();
                this.scrollSoon();
            }
        },

        escape(s) {
            const d = document.createElement('div');
            d.textContent = s;
            return '<p>' + d.innerHTML + '</p>';
        },

        scrollSoon() {
            setTimeout(() => {
                const el = document.getElementById('copilot-scroller');
                if (el) el.scrollTop = el.scrollHeight;
            }, 30);
        },
    });
}
