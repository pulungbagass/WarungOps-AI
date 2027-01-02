# Dokumentasi Arsitektur AI — WarungOps AI

> Dokumen ini berfokus **100% pada arsitektur AI** di proyek **WarungOps AI** untuk kebutuhan presentasi langsung (*live presentation*) dan tanya-jawab teknis (*technical defense*). Setiap path file, nama class, method, rumus SQL, dan potongan kode diambil langsung dari codebase aktual.

---

## 1. Ringkasan Arsitektur AI & Daftar Tools/Stack

### Prinsip Utama: *"Deterministic Math First, AI for Intelligence"*

WarungOps AI tidak pernah membiarkan LLM menghitung omzet, HPP, laba bersih, atau stok secara mentah:

- **PHP & MariaDB (Deterministik):** Menghitung seluruh angka transaksi, HPP, laba bersih, biaya operasional, selisih stok opname, rata-rata pemakaian 21 hari, serta menegakkan isolasi tenant (`owner_id`).
- **Google Gemini via `laravel/ai` (Intelegensi):** Menangani *semantic search* (vektor 768 dimensi), *tool-calling* percakapan natural, perangkuman eksekutif (*daily briefing*), rekomendasi terstruktur *par level*, dan pembuatan catatan/pengingat operasional tanpa menulis SQL mentah.

### Tech Stack AI, Model & Fallback Chain

| Lapisan | Teknologi / Model | Detail Konfigurasi |
|---|---|---|
| **Framework & AI SDK** | Laravel 13 + `laravel/ai` (`Lab::Gemini`) | Konfigurasi utama di `config/ai.php` |
| **Model Teks (Default)** | `gemini-3-flash-preview` | Env: `GEMINI_TEXT_MODEL` (timeout agen: `45` detik) |
| **Model Embedding (Primary)** | `gemini-embedding-001` | Env: `GEMINI_EMBEDDING_MODEL`, dimensi: `768` |
| **Embedding Fallback Chain** | `gemini-embedding-001` → `gemini-embedding-2` → `text-embedding-004` → Zero Vector 768-dim | Timeout `12` detik per percobaan (`app/Services/EmbeddingService.php`) |
| **Embedding Cache** | Laravel Cache (`database` store) | `config/ai.php` (`caching.embeddings.cache = true`, `individually = true`) |
| **Vector Database** | MariaDB 13.1 Native `VECTOR(768)` + `MHNSW` | Index: `VECTOR INDEX ... (embedding) M=16 DISTANCE=cosine` |
| **Lexical Search** | MariaDB `FULLTEXT` (`BOOLEAN MODE`) + `LIKE` | Aktif pada `menus`, `ingredients`, dan `operational_notes` |
| **Frontend AI UX** | Blade, Tailwind CSS v4, Alpine.js | Widget persisten `data-turbo-permanent`, `Alpine.store('aiCopilot')`, `Alpine.store('aiTasks')`, `Alpine.store('alarms')` |

### Peta Folder & File AI (Exact Root Paths)

| Path File | Peran dalam Arsitektur AI |
|---|---|
| `config/ai.php` | Konfigurasi provider Gemini, model default teks & embedding (768-dim), serta cache embedding |
| `routes/web.php` | Routing endpoint AI & middleware (`auth`, `role:owner`, `throttle:10,1`) |
| `app/Ai/Agents/WarungOpsCopilotAgent.php` | Agen interaktif Copilot dengan 5 tools (4 read-only + 1 write aman) |
| `app/Ai/Agents/DailyBriefingAgent.php` | Agen pembuat ringkasan eksekutif profit & variansi harian |
| `app/Ai/Agents/StockParRecommenderAgent.php` | Agen rekomendasi *par level* stok dengan output JSON terstruktur (`HasStructuredOutput`) |
| `app/Ai/Tools/Concerns/ResolvesCopilotScope.php` | Trait bersama untuk isolasi `owner_id`, resolusi periode, resolusi booth, dan helper schema |
| `app/Ai/Tools/GetSalesAndProfitSummaryTool.php` | Read-only tool: omzet, HPP, biaya ops, selisih stok, laba bersih, hold/void |
| `app/Ai/Tools/GetStockLevelsTool.php` | Read-only tool: stok Gudang Utama & Booth dalam satuan tampilan, batas min & par |
| `app/Ai/Tools/GetTopMenusAndModifiersTool.php` | Read-only tool: menu terlaris, margin tertinggi, dan modifier Add-On/Less-On |
| `app/Ai/Tools/GetBoothExpensesTool.php` | Read-only tool: rincian biaya operasional non-bahan per kategori |
| `app/Ai/Tools/CreateOperationalNoteTool.php` | Safe write tool: membuat catatan operasional & pengingat (alarm) via `OperationalNoteService` |
| `app/Services/CopilotService.php` | Orkestrasi Copilot, prompt building (6 giliran riwayat + fokus booth + waktu WIB), Markdown rendering & fallback |
| `app/Services/GeminiAiService.php` | Orkestrasi `DailyBriefingAgent` (cache `ai_daily_briefings`) dan `StockParRecommenderAgent` + fallback deterministik |
| `app/Services/EmbeddingService.php` | Pembangkit vektor 768-dim dengan fallback chain model & sinkronisasi ke MariaDB |
| `app/Services/GlobalSemanticSearchService.php` | Hybrid search (`VECTOR(768)` + `FULLTEXT` + `LIKE`) dan fallback `keywordSearch()` non-MariaDB |
| `app/Services/OperationalNoteService.php` | Service layer untuk penyimpanan catatan/alarm operasional yang dipanggil `CreateOperationalNoteTool` |
| `app/Observers/EmbeddingObserver.php` | Eloquent observer otomatis pada event `saved` untuk sinkronisasi embedding |
| `app/Providers/AppServiceProvider.php` | Registrasi `EmbeddingObserver` pada `Ingredient`, `Menu`, dan `OperationalNote` |
| `app/Models/Concerns/HasVectorEmbedding.php` | Trait Eloquent untuk serialisasi vektor, `zeroVectorArray()`, `updateEmbeddingVector()`, dan `scopeNearestVectors()` |
| `app/Models/AiDailyBriefing.php` | Model cache briefing harian (`ai_daily_briefings`) |
| `app/Models/OperationalNote.php` | Model catatan operasional & alarm dengan trait `HasVectorEmbedding` |
| `app/Http/Controllers/Owner/CopilotController.php` | Endpoint `POST /owner/ai-copilot/chat` |
| `app/Http/Controllers/SemanticSearchController.php` | Endpoint `GET /search/semantic` (Command Palette `Cmd+K` / `/`) |
| `app/Http/Controllers/Owner/DashboardController.php` | Endpoint generate briefing (`POST /owner/ai-briefing/generate`), rekomendasi par (`POST /owner/booths/{booth}/ai-par-recommend`), dan apply par |
| `app/Http/Controllers/Owner/ParLevelController.php` | Halaman review & persetujuan rekomendasi par level (`GET /owner/par-levels`) |
| `database/migrations/2026_12_11_064742_create_warungops_core_tables.php` | Definisi kolom `VECTOR(768)`, `VECTOR INDEX ... M=16 DISTANCE=cosine`, `FULLTEXT`, `ai_suggested_par_base`, dan `ai_daily_briefings` |
| `resources/views/layouts/app.blade.php` | Container widget Copilot persisten (`#persistent-ai-copilot` dengan `data-turbo-permanent`) |
| `resources/js/copilot-store.js` | Alpine stores (`aiCopilot`, `aiTasks`, `alarms`), progressive status cycle, background fetch, dan HTML/text typewriter |

### Daftar Route AI (`routes/web.php`)

| Method | URI | Controller & Action | Middleware |
|---|---|---|---|
| `GET` | `/search/semantic` | `SemanticSearchController@search` | `auth` |
| `POST` | `/owner/ai-copilot/chat` | `CopilotController@chat` | `auth`, `role:owner`, `throttle:10,1` |
| `POST` | `/owner/ai-briefing/generate` | `Owner\DashboardController@generateBriefing` | `auth`, `role:owner`, `throttle:10,1` |
| `POST` | `/owner/booths/{booth}/ai-par-recommend` | `Owner\DashboardController@recommendParLevels` | `auth`, `role:owner`, `throttle:10,1` |
| `GET` | `/owner/par-levels` | `Owner\ParLevelController@index` | `auth`, `role:owner` |
| `POST` | `/owner/booth-stocks/{boothStock}/apply-par` | `Owner\DashboardController@applyParLevel` | `auth`, `role:owner` |
| `POST` | `/owner/booths/{booth}/apply-all-par` | `Owner\DashboardController@applyAllParLevels` | `auth`, `role:owner` |
| `GET` | `/owner/operational-notes/due-alarms` | `Owner\OperationalNoteController@dueAlarms` | `auth`, `role:owner` |

---

## 2. Daftar Lengkap Fitur AI, Agen, & Tools

### 2.1 AI Copilot Chat (`app/Ai/Agents/WarungOpsCopilotAgent.php`)

- **Tujuan:** Asisten interaktif *tool-calling* bagi Owner untuk menanyakan metrik operasional, stok, menu terlaris, biaya booth, serta mencatat operasional/pengingat.
- **Konfigurasi:** `#[Provider(Lab::Gemini)]`, `#[Model('gemini-3-flash-preview')]`, `#[MaxTokens(2500)]`, `#[Timeout(45)]`.
- **Input:** `message` (maks 1000 karakter), `history` (maks 6 giliran terakhir), dan `booth_id` opsional (divalidasi milik `owner_id` di `CopilotController::chat`).
- **Output:** JSON `{ reply, html, used_fallback }` dengan Markdown dirender aman menggunakan `Str::markdown(..., ['html_input' => 'escape', 'allow_unsafe_links' => false])`.
- **Persistensi SPA:** Widget diletakkan di luar region SPA (`resources/views/layouts/app.blade.php` dengan `data-turbo-permanent`). Riwayat disimpan di `sessionStorage` per user (`wo-copilot:{id}`, maks 40 pesan).

```php
// app/Ai/Agents/WarungOpsCopilotAgent.php
#[Provider(Lab::Gemini)]
#[Model('gemini-3-flash-preview')]
#[MaxTokens(2500)]
#[Timeout(45)]
class WarungOpsCopilotAgent implements Agent, HasTools
{
    use Promptable;

    public function __construct(protected int $ownerId) {}

    public function tools(): iterable
    {
        return [
            new GetSalesAndProfitSummaryTool($this->ownerId),
            new GetStockLevelsTool($this->ownerId),
            new GetTopMenusAndModifiersTool($this->ownerId),
            new GetBoothExpensesTool($this->ownerId),
            new CreateOperationalNoteTool($this->ownerId),
        ];
    }
}
```

---

### 2.2 Semua Read-Only AI Tools (`app/Ai/Tools/*`)

Keempat tool pembacaan data ini **100% read-only** dan menggunakan trait `ResolvesCopilotScope` (`app/Ai/Tools/Concerns/ResolvesCopilotScope.php`).

#### Mengapa Read-Only & Bagaimana Isolasi Tenant (`owner_id`) Ditegakkan?

1. **Tidak ada parameter `owner_id` di schema LLM:** LLM tidak pernah diminta atau diizinkan mengirim `owner_id`.
2. **Injeksi dari sesi PHP:** `CopilotController::chat()` mengambil `$ownerId = $request->user()->effectiveOwnerId()`, meneruskannya ke `CopilotService`, lalu ke konstruktor `new WarungOpsCopilotAgent($ownerId)`, yang menginstansiasi setiap tool dengan `$this->ownerId`.
3. **Scoping di level query:** `ResolvesCopilotScope::resolveBooths()` selalu diawali `Booth::where('owner_id', $this->ownerId)`, sehingga walaupun ada prompt injection yang mencoba menebak `booth_id` milik tenant lain, query tetap mengembalikan kosong dan pesan error aman.

```php
// app/Ai/Tools/Concerns/ResolvesCopilotScope.php
trait ResolvesCopilotScope
{
    public function __construct(protected int $ownerId) {}

    protected function resolveBooths(?int $boothId, ?string $boothName): array
    {
        $query = Booth::where('owner_id', $this->ownerId);

        if ($boothId) {
            $query->where('id', $boothId);
        } elseif (filled($boothName)) {
            $needle = str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $boothName));
            $query->where(function ($q) use ($needle): void {
                $q->where('name', 'like', "%{$needle}%")->orWhere('code', 'like', "%{$needle}%");
            });
        }

        $booths = $query->orderBy('code')->get(['id', 'name', 'code']);
        // ...
    }
}
```

#### Ringkasan 4 Read-Only Tools

| Tool & Path | Input Schema | Sumber Data | Output JSON |
|---|---|---|---|
| `GetSalesAndProfitSummaryTool`<br>`app/Ai/Tools/GetSalesAndProfitSummaryTool.php` | `period` (`today`, `yesterday`, `this_week`, `last_7_days`), `date`, `booth_id`, `booth_name` | `DailyBoothRecap`, `Transaction` | `total` (`transaksi_lunas`, `omzet`, `hpp`, `biaya_operasional`, `selisih_stok_fisik`, `laba_bersih`), `tagihan_tertahan_pada_periode`, `transaksi_void_pada_periode`, `per_booth` |
| `GetStockLevelsTool`<br>`app/Ai/Tools/GetStockLevelsTool.php` | `ingredient_name`, `only_low` (default `true`), `booth_id`, `booth_name` | `Ingredient`, `BoothStock` + `UnitConversionService` | `gudang_utama` (stok & batas minimum terformat, flag `kritis`), `stok_booth` (stok & target par terformat, flag `di_bawah_par`) |
| `GetTopMenusAndModifiersTool`<br>`app/Ai/Tools/GetTopMenusAndModifiersTool.php` | `period`, `date`, `booth_id`, `booth_name` | `TransactionItem`, `TransactionItemModifier` | `menu_terlaris` (top 5 qty), `menu_margin_tertinggi` (top 5 margin kotor), `modifier_teratas` (top 8 Add-On/Less-On) |
| `GetBoothExpensesTool`<br>`app/Ai/Tools/GetBoothExpensesTool.php` | `period`, `date`, `booth_id`, `booth_name` | `BoothExpense` + `ReportService::EXPENSE_LABELS` | `total_biaya`, `per_kategori` (`jumlah_nota`, `total`), `rincian_terbesar` (top 8) |

---

### 2.3 AI Daily Profit & Variance Briefing (`app/Ai/Agents/DailyBriefingAgent.php`)

- **Tujuan:** Menghasilkan laporan eksekutif harian terstruktur tepat **4 bagian**: Ringkasan Keseluruhan (7 Hari Terakhir), Ringkasan Khusus Hari Kemarin, Yang Harus Diperbaiki Hari Ini, dan Saran & Rencana Aksi Hari Ini.
- **Orkestrasi:** `GeminiAiService::getOrGenerateDailyBriefing()` (`app/Services/GeminiAiService.php`).
- **Grounding Anti-Halusinasi:** PHP menyusun `$factsPayload` berisi agregat SQL kompak dari:
  1. `daily_booth_recaps` rolling **7 hari terakhir** (`$anchorDate->copy()->subDays(6)` s/d `$targetDate`).
  2. Snapshot khusus **hari kemarin** + top 3 menu terlaris kemarin.
  3. Top 6 selisih stok opname terburuk (`booth_stock_opnames`).
  4. Top 5 menu margin tertinggi & top 6 tren modifier (7 hari).
  5. Peringatan stok kritis Gudang Utama (maks 6) & Booth (maks 8).
  6. Rekap biaya booth per kategori (7 hari).
- **Caching:** Hasil disimpan di tabel `ai_daily_briefings` (`App\Models\AiDailyBriefing`) berdasarkan `booth_id` + `recap_date`. Refresh paksa hanya terjadi saat Owner menekan tombol **Buat / Perbarui AI** (`forceRefresh: true`).

```php
// app/Ai/Agents/DailyBriefingAgent.php
#[Provider(Lab::Gemini)]
#[Model('gemini-3-flash-preview')]
#[MaxTokens(4096)]
#[Timeout(45)]
class DailyBriefingAgent implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        // Wajib 4 bagian Markdown; instruksi eksplisit:
        // "Gunakan HANYA angka dari data JSON yang diberikan; jangan pernah mengarang angka."
    }
}
```

---

### 2.4 AI Stock Par Level Recommender (`app/Ai/Agents/StockParRecommenderAgent.php`)

- **Tujuan:** Menganalisis histori pemakaian bahan **21 hari terakhir** di sebuah booth dan merekomendasikan target `suggested_par_base` (buffer 1.5x–2x kebutuhan harian puncak) beserta alasan singkat.
- **Orkestrasi:** `GeminiAiService::recommendParLevels(Booth $booth)`.
- **Structured JSON Output:** Menggunakan kontrak `HasStructuredOutput` agar respons Gemini dijamin sesuai skema JSON.
- **Human-in-the-Loop:** Rekomendasi **tidak langsung menimpa** `target_par_level_base`. Hasil hanya disimpan ke kolom `booth_stocks.ai_suggested_par_base`. Owner meninjau di halaman `/owner/par-levels` (`ParLevelController@index`), lalu menyetujui satu per satu (`applyParLevel`) atau sekaligus (`applyAllParLevels`).

```php
// app/Ai/Agents/StockParRecommenderAgent.php
public function schema(JsonSchema $schema): array
{
    return [
        'recommendations' => $schema->array()->items(
            $schema->object([
                'ingredient_id' => $schema->integer()->required(),
                'suggested_par_base' => $schema->number()->min(0)->required(),
                'reason' => $schema->string()->required(),
            ])
        )->required(),
        'summary_note' => $schema->string()->required(),
    ];
}
```

---

## 3. Alur AI Mengambil & Mencari Data (Data Flow Diagram)

```mermaid
flowchart TD
    U["Owner (Browser UI)"] -->|Pertanyaan / Klik Briefing / Par| SPA["Alpine Stores\n(aiCopilot / aiTasks)"]
    SPA -->|"fetch() + X-CSRF-TOKEN\n(di luar region SPA)"| RT["routes/web.php\n(auth, role:owner, throttle:10,1)"]

    RT --> CC["CopilotController@chat"]
    RT --> DC["DashboardController\n(generateBriefing / recommendParLevels)"]

    CC --> CS["CopilotService::chat()"]
    DC --> GAS["GeminiAiService"]

    CS -->|"prompt + 6 riwayat\n+ waktu WIB"| WCA["WarungOpsCopilotAgent\n(ownerId terikat)"]
    GAS --> DBA["DailyBriefingAgent"]
    GAS --> SPRA["StockParRecommenderAgent"]

    WCA -->|Tool Calling| T1["GetSalesAndProfitSummaryTool"]
    WCA -->|Tool Calling| T2["GetStockLevelsTool"]
    WCA -->|Tool Calling| T3["GetTopMenusAndModifiersTool"]
    WCA -->|Tool Calling| T4["GetBoothExpensesTool"]

    T1 & T2 & T3 & T4 -->|"WHERE owner_id = $this->ownerId"| DB[("MariaDB 13.1\nData Transaksi & Stok")]
    GAS -->|"Agregat SQL 7 hari / 21 hari"| DB

    DB -->|JSON Faktual| WCA & DBA & SPRA
    WCA & DBA & SPRA --> GEM["Google Gemini API\n(gemini-3-flash-preview)"]
    GEM -->|"Markdown / JSON Terstruktur"| UI_RES["JSON Response ke Client"]

    UI_RES -->|"Status progresif ->\nHTML/Text Typewriter (~12ms/3 char)"| U
    UI_RES -.->|"Jika Owner pindah halaman:\npendingRender = true + Toast"| SPA
```

### Cara `Alpine.store('aiCopilot')` & `Alpine.store('aiTasks')` Menjaga Proses Tetap Hidup di SPA

Di `resources/js/copilot-store.js`, kedua store didaftarkan secara global di luar region `#spa-main-content`:

1. **Progressive Loading:** Selama menunggu `fetch()`, timer mengubah label status setiap `1200ms`:
   `"Mencari data..."` → `"Merapikan & menghitung metrik..."` → `"Menyusun ringkasan..."`.
2. **Background Completion & `pendingRender`:** Saat Owner berpindah halaman di tengah proses `startBriefing()` atau `startPar()`, request `fetch()` tidak dibatalkan. Ketika respons tiba:
   - Jika Owner masih di halaman target (`owner-dashboard` / `owner-par-levels`), animasi typewriter langsung dijalankan.
   - Jika Owner berada di halaman lain, store menyimpan `pendingRender = true` dan memunculkan **toast clickable** untuk kembali ke halaman hasil. Begitu Owner kembali, hasil langsung di-render dengan animasi typewriter.
3. **HTML-Safe Typewriter:** Fungsi `createHtmlTypewriter()` menggunakan `document.createTreeWalker(container, NodeFilter.SHOW_TEXT)` untuk menulis `3` karakter setiap `12ms` langsung ke *text nodes*, sehingga tag HTML hasil Markdown (`<strong>`, `<ul>`, `<h3>`) **tidak pernah terpotong atau rusak**.

---

## 4. Deep Dive: RAG & Hybrid Vector Search (Paling Penting)

WarungOps AI menggunakan **Native MariaDB 13.1 `VECTOR(768)` + indeks `MHNSW`** sehingga tidak memerlukan vector database eksternal terpisah (Qdrant/Pinecone/Chroma).

### 4.1 Skema Database (`database/migrations/2026_12_11_064742_create_warungops_core_tables.php`)

Tiga tabel utama yang diindeks secara semantik adalah `ingredients`, `menus`, dan `operational_notes`:

```php
// database/migrations/2026_12_11_064742_create_warungops_core_tables.php
private function addEmbeddingColumn(string $table, string $after, string $index): void
{
    $driver = DB::connection()->getDriverName();

    if ($driver === 'mariadb') {
        DB::statement("ALTER TABLE `{$table}` ADD COLUMN `embedding` VECTOR(768) NOT NULL AFTER `{$after}`");
        DB::statement("ALTER TABLE `{$table}` ADD VECTOR INDEX `{$index}` (`embedding`) M=16 DISTANCE=cosine");
        return;
    }

    Schema::table($table, function (Blueprint $blueprint): void {
        $blueprint->longText('embedding')->nullable();
    });
}
```

Selain itu, ketiga tabel memiliki indeks `FULLTEXT`:
- `ingredients`: `ft_ing_name_desc` (`name`, `description`)
- `menus`: `ft_menus_name_desc` (`name`, `description`)
- `operational_notes`: `ft_notes_title_content` (`title`, `content`)

### 4.2 Pipeline Indexing (Write Path)

1. `AppServiceProvider::boot()` mendaftarkan `EmbeddingObserver` pada `Ingredient`, `Menu`, dan `OperationalNote`.
2. Saat model disimpan (`saved`), `EmbeddingObserver::saved()` memanggil `EmbeddingService::syncModelEmbedding($model)` (kecuali saat `$autoSyncEnabled = false`, mis. bulk seeder).
3. `buildIndexText()` menyusun representasi teks kaya konteks (contoh Menu: nama, SKU, kategori, tipe pemenuhan, deskripsi, dan komposisi bahan dari `recipes.ingredient`).
4. `embedText()` memanggil Gemini Embeddings API dengan dimensi `768`, cache database, timeout `12` detik, dan fallback chain model.
5. `HasVectorEmbedding::updateEmbeddingVector()` menyimpan vektor ke MariaDB menggunakan `VEC_FromText(?)`.

```php
// app/Services/EmbeddingService.php
public function embedText(string $text): array
{
    $cleaned = trim($text);
    if ($cleaned === '') {
        return HasVectorEmbedding::zeroVectorArray();
    }

    if (blank(config('ai.providers.gemini.key'))) {
        return HasVectorEmbedding::zeroVectorArray();
    }

    $modelsToTry = array_values(array_unique([
        config('ai.providers.gemini.models.embeddings.default', 'gemini-embedding-001'),
        'gemini-embedding-2',
        'text-embedding-004',
    ]));

    foreach ($modelsToTry as $model) {
        try {
            $response = Embeddings::for([$cleaned])
                ->dimensions(768)
                ->cache()
                ->timeout(12)
                ->generate(provider: Lab::Gemini, model: $model);

            $vector = $response->first();
            if (is_array($vector) && count($vector) === 768) {
                return array_map(fn ($v): float => (float) $v, $vector);
            }
        } catch (Throwable $e) {
            Log::warning('Gemini embedding attempt failed.', [
                'model' => $model,
                'error' => $e->getMessage(),
            ]);
        }
    }

    return HasVectorEmbedding::zeroVectorArray();
}
```

### 4.3 Pipeline Retrieval (Read Path) & Rumus Hybrid Scoring

Saat pengguna mengetik query di Command Palette (`Cmd+K` / `/`), `SemanticSearchController::search()` memanggil `GlobalSemanticSearchService::search()`.

Query menggabungkan **3 sinyal relevansi** sekaligus dalam satu eksekusi SQL MariaDB:

1. **Keyword Boosting (`kw_hit`):** bernilai `1` jika cocok dengan `LIKE %query%` pada nama/SKU/deskripsi/judul/isi.
2. **Lexical Full-Text (`ft_score`):** skor `MATCH(...) AGAINST(? IN BOOLEAN MODE)` menggunakan prefix wildcard untuk kata ≥ 3 huruf (maks 5 token, contoh: `ayam* fillet*`).
3. **Semantic Vector Distance (`vec_dist`):** `COALESCE(VEC_DISTANCE_COSINE(embedding, VEC_FromText(?)), 1.0)` (makin kecil makin mirip, rentang 0 = identik s/d 2 = berlawanan).

**Rumus Ranking Aktual:**

$$\text{Score} = (\text{kw\_hit} \times 1.5) + (\text{ft\_score} \times 0.6) - \text{COALESCE}(\text{VEC\_DISTANCE\_COSINE}(\text{embedding}, \text{query\_vec}), 1.0)$$

```php
// app/Services/GlobalSemanticSearchService.php
$menuRows = Menu::query()
    ->with(['category', 'recipes.ingredient'])
    ->where('menus.owner_id', $ownerId)
    ->where('menus.is_active', true)
    ->select('menus.*')
    ->selectRaw('COALESCE(VEC_DISTANCE_COSINE(menus.embedding, VEC_FromText(?)), 1.0) AS vec_dist', [$vecText])
    ->selectRaw(
        ($ftTerms !== ''
            ? 'MATCH(menus.name, menus.description) AGAINST(? IN BOOLEAN MODE)'
            : '0').' AS ft_score',
        $ftTerms !== '' ? [$ftTerms] : []
    )
    ->selectRaw('CASE WHEN menus.name LIKE ? OR menus.sku LIKE ? OR menus.description LIKE ? THEN 1 ELSE 0 END AS kw_hit', [$likePattern, $likePattern, $likePattern])
    ->orderByRaw('(kw_hit * 1.5 + ft_score * 0.6 - COALESCE(VEC_DISTANCE_COSINE(menus.embedding, VEC_FromText(?)), 1.0)) DESC', [$vecText])
    ->limit($limit)
    ->get();
```

*(Pola yang sama diterapkan untuk tabel `ingredients` dan `operational_notes`, masing-masing dengan filter `owner_id` dan `booth_id` opsional.)*

### 4.4 Contoh Query Bahasa Natural

| Query Pengguna | Sinyal Dominan | Hasil yang Ditemukan |
|---|---|---|
| `"supplier ayam fillet wa"` | `vec_dist` + `ft_score` (`ayam* fillet*`) | Catatan operasional info supplier ayam fillet & bahan terkait meskipun urutan kata berbeda |
| `"minuman kopi manis gula aren"` | `vec_dist` (semantik komposisi bahan) + `ft_score` | Menu kopi yang di `buildIndexText()` memiliki *Komposisi Bahan: Gula Aren, Espresso, Susu* |
| `"ING-001"` atau `"KOPI-02"` | `kw_hit` (`SKU LIKE`) | Pencocokan eksak SKU langsung mendapat boost `+1.5` di peringkat teratas |

---

## 5. Handler Error & Graceful Degradation (Fallback Deterministik)

WarungOps AI dirancang agar operasional POS dan dashboard **tidak pernah crash** ketika layanan AI bermasalah.

| Skenario Gangguan | Dampak & Mekanisme Fallback | File |
|---|---|---|
| `GEMINI_API_KEY` kosong / belum diatur | Skip pemanggilan API; langsung jalankan fallback deterministik atau pesan informatif | `CopilotService.php`, `GeminiAiService.php`, `EmbeddingService.php` |
| Offline / timeout (`45s` agen, `12s` embedding) | Ditangkap `catch (Throwable $e)`, dicatat ke `Log::warning()`, lalu jatuh ke fallback | Semua service AI |
| Rate limit HTTP `429` | Di frontend `copilot-store.js`, pesan ramah ditampilkan: *"Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi."* | `resources/js/copilot-store.js` |
| Driver non-MariaDB (SQLite / MySQL) | `GlobalSemanticSearchService::search()` otomatis beralih ke `keywordSearch()` berbasis `LIKE` | `app/Services/GlobalSemanticSearchService.php` |

### 5.1 Fallback AI Copilot (`app/Services/CopilotService.php`)

```php
if (blank(config('ai.providers.gemini.key'))) {
    return $this->fallback('Asisten AI belum aktif karena `GEMINI_API_KEY` belum diatur. Anda tetap dapat melihat angka terkini pada kartu KPI, grafik tren, dan Rekap Mingguan di dashboard ini.');
}

try {
    $response = (new WarungOpsCopilotAgent($ownerId))->prompt(
        $prompt,
        provider: Lab::Gemini,
        model: config('ai.providers.gemini.models.text.default', 'gemini-3-flash-preview')
    );

    $text = trim((string) $response->text);
    if ($text === '') {
        return $this->fallback('Maaf, asisten belum dapat menyusun jawaban untuk pertanyaan ini. Coba ulangi dengan kalimat lebih spesifik (mis. sebutkan periode atau nama booth).');
    }

    return ['reply' => $text, 'html' => $this->render($text), 'used_fallback' => false];
} catch (Throwable $e) {
    Log::warning('WarungOps Copilot gagal dijalankan.', ['error' => $e->getMessage()]);

    return $this->fallback('Asisten AI sedang sibuk atau melewati batas waktu. Silakan coba lagi sebentar lagi. Sementara itu, data terkini tersedia pada dashboard.');
}
```

### 5.2 Fallback Semantic Search (`app/Services/GlobalSemanticSearchService.php` & `EmbeddingService.php`)

- **Non-MariaDB:**
  ```php
  if (DB::connection()->getDriverName() !== 'mariadb') {
      return $this->keywordSearch($trimmed, $ownerId, $boothId, $limit);
  }
  ```
- **API Embedding Gagal / Rate Limit:** `EmbeddingService::embedText()` mencoba 3 model berurutan lalu mengembalikan `HasVectorEmbedding::zeroVectorArray()` (vektor nol 768 dimensi), sehingga query SQL MariaDB tetap berjalan dan peringkat otomatis ditopang oleh `kw_hit` (`LIKE`) dan `ft_score` (`FULLTEXT`).

### 5.3 Fallback Daily Briefing (`app/Services/GeminiAiService.php`)

```php
try {
    if (filled(config('ai.providers.gemini.key'))) {
        $response = (new DailyBriefingAgent)->prompt(/* ... */);
        $markdown = trim((string) $response->text);
    }
} catch (Throwable $e) {
    Log::warning('Gemini DailyBriefingAgent failed, using deterministic summary.', ['error' => $e->getMessage()]);
}

if ($markdown === '') {
    $modelUsed = 'deterministic-fallback';
    $markdown = $this->buildFallbackBriefingMarkdown($factsPayload);
}
```

`buildFallbackBriefingMarkdown()` tetap menghasilkan 4 bagian lengkap langsung dari `$factsPayload` (omzet, laba bersih, biaya ops, susut opname, menu terlaris kemarin, dan peringatan stok kritis).

### 5.4 Fallback Stock Par Recommender (`app/Services/GeminiAiService.php`)

```php
if ($usedFallback || empty($recommendations)) {
    $usedFallback = true;
    $recommendations = array_map(function (array $item): array {
        $avgDaily = (float) $item['avg_daily_usage_base'];
        $suggested = $avgDaily > 0
            ? round($avgDaily * 1.75, 2)
            : max((float) $item['current_par_base'], 1.0);

        return [
            'ingredient_id' => $item['ingredient_id'],
            'suggested_par_base' => $suggested,
            'reason' => $avgDaily > 0
                ? "Rata-rata pemakaian harian {$avgDaily} {$item['base_unit']}; buffer 1.75x disarankan untuk antisipasi lonjakan akhir pekan."
                : 'Belum ada histori pemakaian 21 hari; pertahankan par level saat ini.',
        ];
    }, $itemsPayload);

    $summaryNote = 'Rekomendasi dihitung secara deterministik berdasarkan rata-rata pemakaian harian 21 hari terakhir dengan buffer 1.75x.';
}
```

---

## 6. Alur AI Menulis Data ke Database Tanpa SQL Mentah (Paling Akhir)

Ini adalah highlight teknis keamanan WarungOps AI: **AI dapat membuat Catatan Operasional dan Alarm Pengingat di database tanpa pernah menghasilkan atau mengeksekusi SQL mentah (`INSERT` / `UPDATE` / `DELETE`).**

### Langkah Demi Langkah

1. **Input Bahasa Natural + Konteks Waktu WIB:**
   `WarungOpsCopilotAgent::instructions()` dan `CopilotService::buildPrompt()` menyuntikkan waktu server `Asia/Jakarta` (WIB) saat ini sehingga frasa relatif seperti *"besok jam 8 pagi"* atau *"2 jam lagi"* dikonversi akurat menjadi `Y-m-d H:i:s` WIB.
2. **Structured Tool-Calling (`CreateOperationalNoteTool`):**
   Gemini memilih `CreateOperationalNoteTool` dan mengirim argumen JSON tervalidasi (`title`, `content`, `category`, opsional `booth_id`/`booth_name`, opsional `remind_at`).
3. **Delegasi ke Service Layer Laravel (`OperationalNoteService`):**
   Tool memanggil `app(OperationalNoteService::class)->createNote($this->ownerId, [...])` yang menggunakan Eloquent `OperationalNote::create(...)`.
4. **Auto-Indexing Vektor 768-dim:**
   Begitu `OperationalNote::create()` selesai, `EmbeddingObserver::saved()` otomatis memanggil `EmbeddingService::syncModelEmbedding()`, sehingga catatan baru buatan AI **langsung bisa ditemukan di Semantic Search (`Cmd+K`)** dan dipantau oleh `Alpine.store('alarms')` (polling tiap `45000ms`).

```php
// app/Ai/Tools/CreateOperationalNoteTool.php
public function handle(Request $request): Stringable|string
{
    $title = trim((string) $this->arg($request, 'title'));
    $content = trim((string) $this->arg($request, 'content'));

    if ($title === '' || $content === '') {
        return $this->json(['error' => 'Judul dan isi catatan wajib diisi.']);
    }

    // Validasi kepemilikan booth terhadap $this->ownerId
    $resolvedBoothId = null;
    $boothLabel = 'Semua Booth';
    if ($boothIdArg || filled($boothNameArg)) {
        $booths = $this->resolveBooths($boothIdArg, $boothNameArg ? (string) $boothNameArg : null);
        if ($booths['error']) {
            return $this->json(['error' => $booths['error']]);
        }
        $resolvedBoothId = $booths['ids'][0] ?? null;
        $boothLabel = $booths['label'];
    }

    try {
        $note = app(OperationalNoteService::class)->createNote($this->ownerId, [
            'booth_id' => $resolvedBoothId,
            'category' => (string) $this->arg($request, 'category'),
            'title' => mb_substr($title, 0, 150),
            'content' => $content,
            'remind_at' => $this->arg($request, 'remind_at'),
        ]);
    } catch (Throwable $e) {
        return $this->json(['error' => 'Gagal menyimpan catatan: '.$e->getMessage()]);
    }

    return $this->json([
        'status' => 'saved',
        'note_id' => $note->id,
        'title' => $note->title,
        'category' => $note->category,
        'booth' => $boothLabel,
        'remind_at' => $note->remind_at?->format('Y-m-d H:i:s'),
        'remind_at_label' => $note->remind_at ? $note->remind_at->translatedFormat('d M Y, H:i').' WIB' : null,
    ]);
}
```

### Keamanan & Defense-in-Depth

- **Zero Raw SQL:** Tidak ada query builder bebas atau SQL yang ditulis LLM. Semua persistensi melewati Eloquent ORM dan `OperationalNoteService`.
- **Strict Tenant Isolation:** `owner_id` **tidak pernah** berasal dari argumen AI; selalu disuntikkan dari `$this->ownerId` (sesi PHP). Di `OperationalNoteService::createNote()`, `booth_id` juga divalidasi ulang dengan `Booth::where('owner_id', $ownerId)->findOrFail(...)`.
- **No Destructive Tools:** Tidak ada tool `delete`, `update`, `truncate`, atau tool pengubah stok/harga/transaksi yang didaftarkan pada `WarungOpsCopilotAgent`.
- **Validasi Aman:** Jika `title`/`content` kosong, booth tidak ditemukan, atau format gagal diproses, tool mengembalikan JSON `{ error: ... }` tanpa menghentikan aplikasi.

### Sequence Diagram: Safe AI Write Flow

```mermaid
sequenceDiagram
    actor Owner
    participant UI as Alpine (aiCopilot)
    participant Ctrl as CopilotController
    participant Agent as WarungOpsCopilotAgent
    participant Tool as CreateOperationalNoteTool
    participant Svc as OperationalNoteService
    participant Obs as EmbeddingObserver
    participant DB as MariaDB 13.1

    Owner->>UI: "Ingatkan besok jam 8 pagi order ayam ke Pak Hendra"
    UI->>Ctrl: POST /owner/ai-copilot/chat
    Note over Ctrl,Agent: ownerId diambil dari sesi PHP<br/>+ konteks waktu WIB (Asia/Jakarta)
    Ctrl->>Agent: prompt(message + history + WIB)
    Agent->>Tool: Tool Call JSON {title, content, category, remind_at}
    Tool->>Tool: Cek field wajib & resolveBooths(ownerId)
    Tool->>Svc: createNote($this->ownerId, $data)
    Svc->>DB: OperationalNote::create(...) [Eloquent, Zero Raw SQL]
    DB-->>Obs: Event saved(OperationalNote)
    Obs->>DB: Sync VECTOR(768) via EmbeddingService
    Tool-->>Agent: JSON {status: "saved", note_id, remind_at_label}
    Agent-->>UI: Konfirmasi bahasa natural + detail pengingat
    Note over UI: Polling Alpine.store('alarms') tiap 45s<br/>memunculkan pop-up saat remind_at tiba
```
