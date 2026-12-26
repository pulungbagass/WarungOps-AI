/**
 * Alpine stores global untuk UI shell, Copilot AI, Background AI Tasks, & Owner Alarm Pop-ups.
 * Berada di luar region SPA sehingga request fetch(), status progresif, hasil buffer,
 * dan animasi typewriter tetap utuh saat Owner berpindah halaman.
 */
const MAX_STORED_MESSAGES = 40;
const STATUS_LABELS = [
    'Mencari data...',
    'Merapikan & menghitung metrik...',
    'Menyusun ringkasan...',
];

function userKey() {
    const id = document.querySelector('meta[name="wo-user"]')?.content || 'guest';
    return `wo-copilot:${id}`;
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function isOwnerRole() {
    return document.querySelector('meta[name="wo-role"]')?.content === 'owner';
}

function currentPageKey() {
    return document.getElementById('spa-main-content')?.dataset.page || '';
}

/**
 * Typewriter aman-HTML: merender teks Markdown terkonversi secara bertahap (~12ms per 3 karakter)
 * tanpa memotong atau merusak tag HTML.
 */
function createHtmlTypewriter({ html, chunkSize = 3, intervalMs = 12, onUpdate, onDone }) {
    const source = String(html || '');
    const container = document.createElement('div');
    container.innerHTML = source;

    const nodes = [];
    const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
    let node;
    while ((node = walker.nextNode())) {
        if (node.nodeValue && node.nodeValue.length > 0) {
            nodes.push({ node, full: node.nodeValue });
            node.nodeValue = '';
        }
    }

    if (nodes.length === 0) {
        onUpdate(source);
        onDone?.();
        return { skip: () => {}, stop: () => {} };
    }

    let nodeIdx = 0;
    let charIdx = 0;
    let stopped = false;
    let timer = null;

    const step = () => {
        if (stopped) return;
        let remaining = chunkSize;

        while (remaining > 0 && nodeIdx < nodes.length) {
            const entry = nodes[nodeIdx];
            const take = Math.min(remaining, entry.full.length - charIdx);
            charIdx += take;
            entry.node.nodeValue = entry.full.slice(0, charIdx);
            remaining -= take;

            if (charIdx >= entry.full.length) {
                nodeIdx++;
                charIdx = 0;
            }
        }

        onUpdate(container.innerHTML);

        if (nodeIdx >= nodes.length) {
            stopped = true;
            onDone?.();
            return;
        }

        timer = setTimeout(step, intervalMs);
    };

    timer = setTimeout(step, intervalMs);

    return {
        skip() {
            if (stopped) return;
            stopped = true;
            clearTimeout(timer);
            for (const entry of nodes) entry.node.nodeValue = entry.full;
            onUpdate(source);
            onDone?.();
        },
        stop() {
            stopped = true;
            clearTimeout(timer);
        },
    };
}

function createTextTypewriter({ text, chunkSize = 3, intervalMs = 12, onUpdate, onDone }) {
    const source = String(text || '');
    if (!source) {
        onUpdate('');
        onDone?.();
        return { skip: () => {}, stop: () => {} };
    }

    let idx = 0;
    let stopped = false;
    let timer = null;

    const step = () => {
        if (stopped) return;
        idx = Math.min(source.length, idx + chunkSize);
        onUpdate(source.slice(0, idx));

        if (idx >= source.length) {
            stopped = true;
            onDone?.();
            return;
        }
        timer = setTimeout(step, intervalMs);
    };

    timer = setTimeout(step, intervalMs);

    return {
        skip() {
            if (stopped) return;
            stopped = true;
            clearTimeout(timer);
            onUpdate(source);
            onDone?.();
        },
        stop() {
            stopped = true;
            clearTimeout(timer);
        },
    };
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

    /* ------------------------------------------------------------------ Copilot AI (Persisten + Typewriter) */
    Alpine.store('aiCopilot', {
        isOpen: false,
        messages: [],
        selectedBoothId: '',
        boothPinned: false,
        input: '',
        loading: false,
        statusStage: 0,
        _statusTimer: null,
        _typewriter: null,
        typingMsgIndex: null,
        starters: [
            'Berapa laba bersih & omzet hari ini?',
            'Stok bahan apa yang kritis di gudang & booth?',
            'Menu apa yang paling laris minggu ini?',
            'Ingatkan besok jam 8 pagi order ayam ke Pak Hendra',
        ],

        get statusLabel() {
            return STATUS_LABELS[this.statusStage % STATUS_LABELS.length];
        },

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

            document.addEventListener('warungops:navigated', () => this.syncPageBooth());
            this.syncPageBooth();
        },

        persist() {
            try {
                const cleanMessages = this.messages.slice(-MAX_STORED_MESSAGES).map((m) => ({
                    role: m.role,
                    content: m.content,
                    html: m.fullHtml || m.html,
                    error: !!m.error,
                }));
                sessionStorage.setItem(userKey(), JSON.stringify({
                    isOpen: this.isOpen,
                    messages: cleanMessages,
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

        open() {
            this.isOpen = true;
            this.persist();
            this.scrollSoon();
        },
        close() { this.isOpen = false; this.persist(); },
        toggle() { this.isOpen ? this.close() : this.open(); },
        pickBooth(id) { this.selectedBoothId = id; this.boothPinned = true; this.persist(); },
        reset() {
            this._typewriter?.stop();
            this.typingMsgIndex = null;
            this.messages = [];
            this.input = '';
            this.persist();
        },

        skipTyping() {
            this._typewriter?.skip();
        },

        _startStatusCycle() {
            clearInterval(this._statusTimer);
            this.statusStage = 0;
            this._statusTimer = setInterval(() => {
                this.statusStage = (this.statusStage + 1) % STATUS_LABELS.length;
            }, 1200);
        },

        _stopStatusCycle() {
            clearInterval(this._statusTimer);
            this._statusTimer = null;
        },

        async ask(text) {
            const q = (text ?? this.input ?? '').trim();
            if (!q || this.loading) return;

            const root = document.getElementById('persistent-ai-copilot');
            const url = root?.dataset.chatUrl;
            if (!url) return;

            this._typewriter?.skip();

            const history = this.messages.filter((m) => !m.error).slice(-6).map((m) => ({ role: m.role, content: m.content }));
            this.messages.push({ role: 'user', content: q });
            this.input = '';
            this.loading = true;
            this._startStatusCycle();
            this.persist();
            this.scrollSoon();

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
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

                const fullHtml = data.html || this.escape(data.reply || 'Maaf, asisten belum memberikan jawaban.');
                const msgIndex = this.messages.push({
                    role: 'assistant',
                    content: data.reply || 'Maaf, asisten belum memberikan jawaban.',
                    html: '',
                    fullHtml,
                    error: !!data.used_fallback,
                }) - 1;

                this.loading = false;
                this._stopStatusCycle();
                this.typingMsgIndex = msgIndex;
                this.persist();

                this._typewriter = createHtmlTypewriter({
                    html: fullHtml,
                    chunkSize: 3,
                    intervalMs: 12,
                    onUpdate: (partialHtml) => {
                        if (this.messages[msgIndex]) {
                            this.messages[msgIndex].html = partialHtml;
                            this.scrollSoon();
                        }
                    },
                    onDone: () => {
                        this.typingMsgIndex = null;
                        this.persist();
                        this.scrollSoon();
                    },
                });

                if (!this.isOpen) {
                    Alpine.store('toast')?.push('info', 'Jawaban Asisten AI selesai! Klik untuk melihat.', {
                        duration: 7000,
                        onClick: () => this.open(),
                    });
                }
            } catch (e) {
                this.loading = false;
                this._stopStatusCycle();
                this.messages.push({ role: 'assistant', content: e.message, html: this.escape(e.message), error: true });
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

    /* ------------------------------------------------------------------ Background AI Tasks (Briefing & Stock Par) */
    Alpine.store('aiTasks', {
        briefing: {
            loading: false,
            statusStage: 0,
            _statusTimer: null,
            _tw: null,
            html: '',
            fullHtml: '',
            meta: '',
            typing: false,
            pendingRender: false,
            boothId: null,
        },

        par: {
            loading: false,
            statusStage: 0,
            _statusTimer: null,
            _timers: [],
            boothId: null,
            result: null,
            revealedCount: 0,
            reasonTexts: {},
            typingDone: false,
            pendingRender: false,
        },

        get briefingStatusLabel() {
            return STATUS_LABELS[this.briefing.statusStage % STATUS_LABELS.length];
        },

        get parStatusLabel() {
            return STATUS_LABELS[this.par.statusStage % STATUS_LABELS.length];
        },

        initBriefingFromServer(html, meta, boothId = null) {
            const b = this.briefing;
            if (b.loading) return;
            if (b.pendingRender && b.fullHtml) {
                b.pendingRender = false;
                this.playBriefingTypewriter();
                return;
            }
            if (!b.fullHtml || b.boothId !== boothId) {
                b._tw?.stop();
                b.typing = false;
                b.fullHtml = html || '';
                b.html = html || '';
                b.meta = meta || '';
                b.boothId = boothId;
            }
        },

        async startBriefing(url, boothId = null) {
            const b = this.briefing;
            if (b.loading) return;

            b._tw?.stop();
            b.typing = false;
            b.pendingRender = false;
            b.loading = true;
            b.boothId = boothId;
            b.statusStage = 0;
            clearInterval(b._statusTimer);
            b._statusTimer = setInterval(() => {
                b.statusStage = (b.statusStage + 1) % STATUS_LABELS.length;
            }, 1200);

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({ booth_id: boothId }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Gagal menyusun Daily Briefing.');

                b.fullHtml = data.html || '';
                b.meta = `Model: ${data.model_used} · Diperbarui pukul ${data.updated_at}`;
                b.loading = false;
                clearInterval(b._statusTimer);

                if (currentPageKey() === 'owner-dashboard') {
                    this.playBriefingTypewriter();
                } else {
                    b.pendingRender = true;
                    Alpine.store('toast')?.push('success', 'Daily Briefing selesai disusun! Klik untuk melihat.', {
                        duration: 8000,
                        onClick: () => window.WarungOps?.visit('/owner/dashboard'),
                    });
                }
            } catch (e) {
                b.loading = false;
                clearInterval(b._statusTimer);
                Alpine.store('toast')?.push('error', e.message || 'Gagal menyusun Daily Briefing.');
            }
        },

        playBriefingTypewriter() {
            const b = this.briefing;
            b._tw?.stop();
            if (!b.fullHtml) {
                b.html = '';
                b.typing = false;
                return;
            }
            b.html = '';
            b.typing = true;
            b._tw = createHtmlTypewriter({
                html: b.fullHtml,
                chunkSize: 3,
                intervalMs: 12,
                onUpdate: (partial) => { b.html = partial; },
                onDone: () => { b.typing = false; },
            });
        },

        skipBriefingTyping() {
            this.briefing._tw?.skip();
        },

        consumePendingParIfOnPage() {
            const p = this.par;
            if (p.pendingRender && p.result) {
                p.pendingRender = false;
                this.playParAnimation();
            }
        },

        async startPar(boothId) {
            const p = this.par;
            if (!boothId || p.loading) return;

            this._clearParTimers();
            p.loading = true;
            p.pendingRender = false;
            p.boothId = boothId;
            p.statusStage = 0;
            clearInterval(p._statusTimer);
            p._statusTimer = setInterval(() => {
                p.statusStage = (p.statusStage + 1) % STATUS_LABELS.length;
            }, 1200);

            try {
                const res = await fetch(`/owner/booths/${boothId}/ai-par-recommend`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Gagal menghitung rekomendasi Par Level.');

                p.result = data;
                p.loading = false;
                clearInterval(p._statusTimer);

                if (currentPageKey() === 'owner-par-levels') {
                    this.playParAnimation();
                } else {
                    p.pendingRender = true;
                    Alpine.store('toast')?.push('success', 'Rekomendasi Par Level AI selesai! Klik untuk melihat.', {
                        duration: 8000,
                        onClick: () => window.WarungOps?.visit('/owner/par-levels'),
                    });
                }
            } catch (e) {
                p.loading = false;
                clearInterval(p._statusTimer);
                Alpine.store('toast')?.push('error', e.message || 'Gagal menganalisis Par Level AI.');
            }
        },

        playParAnimation() {
            const p = this.par;
            this._clearParTimers();
            const recs = p.result?.recommendations || [];
            p.revealedCount = 0;
            p.reasonTexts = {};
            p.typingDone = recs.length === 0;

            recs.forEach((item, idx) => {
                const t = setTimeout(() => {
                    p.revealedCount = Math.max(p.revealedCount, idx + 1);
                    const tw = createTextTypewriter({
                        text: item.reason || '',
                        chunkSize: 3,
                        intervalMs: 12,
                        onUpdate: (partial) => {
                            p.reasonTexts = { ...p.reasonTexts, [item.booth_stock_id]: partial };
                        },
                        onDone: () => {
                            if (idx === recs.length - 1) p.typingDone = true;
                        },
                    });
                    p._timers.push(tw);
                }, idx * 120);
                p._timers.push(t);
            });
        },

        skipParAnimation() {
            const p = this.par;
            this._clearParTimers();
            const recs = p.result?.recommendations || [];
            p.revealedCount = recs.length;
            const map = {};
            for (const item of recs) map[item.booth_stock_id] = item.reason || '';
            p.reasonTexts = map;
            p.typingDone = true;
        },

        _clearParTimers() {
            for (const t of this.par._timers) {
                if (typeof t === 'number') clearTimeout(t);
                else t?.stop?.();
            }
            this.par._timers = [];
        },
    });

    /* ------------------------------------------------------------------ Owner-Only Stacked Floating Alarm Pop-ups */
    Alpine.store('alarms', {
        items: [],
        busyIds: {},
        _pollTimer: null,

        init() {
            if (!isOwnerRole()) return;
            this.fetchDue();
            clearInterval(this._pollTimer);
            this._pollTimer = setInterval(() => this.fetchDue(), 45000);
        },

        async fetchDue() {
            if (!isOwnerRole()) return;
            try {
                const res = await fetch('/owner/operational-notes/due-alarms', {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json().catch(() => ({}));
                if (Array.isArray(data.alarms)) {
                    this.items = data.alarms;
                }
            } catch (e) { /* abaikan error jaringan sementara */ }
        },

        async snooze(id) {
            if (this.busyIds[id]) return;
            this.busyIds = { ...this.busyIds, [id]: true };
            try {
                const res = await fetch(`/owner/operational-notes/${id}/snooze`, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                });
                if (res.ok) {
                    this.items = this.items.filter((a) => a.id !== id);
                    Alpine.store('toast')?.push('info', 'Pengingat ditunda 10 menit.');
                }
            } finally {
                const next = { ...this.busyIds };
                delete next[id];
                this.busyIds = next;
            }
        },

        async acknowledge(id) {
            if (this.busyIds[id]) return;
            this.busyIds = { ...this.busyIds, [id]: true };
            try {
                const res = await fetch(`/owner/operational-notes/${id}/acknowledge`, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                });
                if (res.ok) {
                    this.items = this.items.filter((a) => a.id !== id);
                    Alpine.store('toast')?.push('success', 'Catatan operasional ditandai selesai.');
                    if (currentPageKey() === 'owner-notes' && window.WarungOps?.visit) {
                        window.WarungOps.visit(window.location.href);
                    }
                }
            } finally {
                const next = { ...this.busyIds };
                delete next[id];
                this.busyIds = next;
            }
        },

        view(item) {
            if (!item?.url) return;
            if (window.WarungOps?.visit) {
                window.WarungOps.visit(item.url);
            } else {
                window.location.href = item.url;
            }
        },
    });
}
