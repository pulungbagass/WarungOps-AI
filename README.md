# WarungOps AI

**Smart F&B & Retail POS, Multi-Unit Central Warehouse, Persistent Booth Inventory, and AI Operational Copilot**

[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![MariaDB](https://img.shields.io/badge/MariaDB-13.1_Vector-003545?style=for-the-badge&logo=mariadb&logoColor=white)](https://mariadb.org)
[![Gemini AI](https://img.shields.io/badge/Google_Gemini-laravel%2Fai-4285F4?style=for-the-badge&logo=googlegemini&logoColor=white)](https://ai.google.dev)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Alpine.js](https://img.shields.io/badge/Alpine.js-3.x-8BC0D0?style=for-the-badge&logo=alpinedotjs&logoColor=black)](https://alpinejs.dev)
[![Chart.js](https://img.shields.io/badge/Chart.js-Dashboard-FF6384?style=for-the-badge&logo=chartdotjs&logoColor=white)](https://www.chartjs.org)

**WarungOps AI** adalah platform manajemen operasional *end-to-end* untuk UMKM F&B dan Retail multi-cabang (*multi-booth*) yang menggabungkan sistem kasir (POS), gudang utama multi-satuan, inventori booth persisten, dan kecerdasan buatan berbasis Google Gemini API. Aplikasi ini dibangun di atas filosofi arsitektur utama **"Deterministic Math First, AI for Intelligence"**: seluruh kalkulasi stok, HPP (*Moving Average*), konversi satuan, pengurangan resep, dan laba bersih dieksekusi secara deterministik oleh PHP Service layer di dalam `DB::transaction()` dengan *pessimistic locking* (`lockForUpdate()`), sementara AI bertugas menangani pencarian semantik, ringkasan eksekutif, rekomendasi *par level*, serta tanya-jawab operasional berbasis data riil tanpa risiko halusinasi angka.

---

## 1. Fokus Utama: Arsitektur & Fitur AI

Seluruh kapabilitas AI di **WarungOps AI** dibangun menggunakan paket resmi `laravel/ai` (`Lab::Gemini`) dan dukungan tipe data vektor native MariaDB (`VECTOR(768)` + indeks `MHNSW`). Setiap fitur AI memiliki isolasi data ketat per `owner_id` serta mekanisme *graceful degradation* jika API tidak tersedia.

### 1.1 Asisten AI Copilot dengan Tool-Calling (`WarungOpsCopilotAgent`)
Asisten interaktif yang memungkinkan Owner bertanya menggunakan bahasa alami mengenai performa bisnis terkini dan mendapatkan jawaban terstruktur dalam format Markdown.

* **Mekanisme Tool-Calling:** `WarungOpsCopilotAgent` (`#[Provider(Lab::Gemini)]`, `#[Model('gemini-3-flash-preview')]`, `#[MaxTokens(2500)]`, `#[Timeout(45)]`) dilarang mengarang angka dan wajib memanggil tool yang terisolasi ketat pada `owner_id` melalui trait `ResolvesCopilotScope`:
  1. `GetSalesAndProfitSummaryTool` — Mengambil omzet bruto, HPP terpakai, biaya operasional booth, susut stok opname (`stock_variance_cost`), jumlah transaksi, dan laba bersih.
  2. `GetStockLevelsTool` — Memeriksa stok Gudang Utama yang menipis (`warehouse_stock_base <= min_warehouse_alert`) dan stok booth di bawah target *par level*.
  3. `GetTopMenusAndModifiersTool` — Menganalisis menu terlaris, menu dengan margin tertinggi, serta tren modifier `add_on` dan `less_on`.
  4. `GetBoothExpensesTool` — Merangkum pengeluaran operasional per kategori (`gas_fuel`, `packaging`, `ice_water`, dll.) dan per booth.
  5. `CreateOperationalNoteTool` — Membuat catatan operasional & pengingat alarm baru lewat `OperationalNoteService::createNote(...)` (otomatis mengindeks vektor 768-dim via `EmbeddingObserver`) dengan `owner_id` selalu dari sesi server dan parsing waktu natural `WIB` (mis. *"besok jam 8 pagi order ayam ke Pak Hendra"*).
* **Keamanan Prompt & Konteks:** `CopilotService` menyematkan maksimal 6 giliran riwayat percakapan terakhir di dalam blok `<riwayat>` sebagai data (bukan instruksi), menyertakan waktu server `Asia/Jakarta` (WIB), dan menginjeksikan konteks booth aktif apabila Owner sedang memfokuskan tampilan pada satu cabang.
* **Widget Chat Persistent, Progressive Loading & Typewriter (SPA):** Tombol mengambang **Tanya Asisten AI** (`owner.ai.copilot.chat`) berada di luar region SPA bersama `Alpine.store('aiTasks')` sehingga proses AI tetap berjalan di background saat Owner berpindah halaman, lengkap dengan siklus status progresif (*"Mencari data..."* → *"Merapikan & menghitung metrik..."* → *"Menyusun ringkasan..."*), animasi typewriter aman-HTML, tombol **"Tampilkan Langsung"**, dan notifikasi *toast* yang dapat diklik.

### 1.2 Global Semantic Search (`Ctrl/Cmd + K` atau `/`) — Hybrid Vector Search
Pencarian cepat lintas entitas yang memahami maksud pengguna secara semantik maupun kecocokan kata kunci persis (`GlobalSemanticSearchService` & `SemanticSearchController`).

* **Arsitektur Hybrid Search (MariaDB 13.1):** Menggabungkan **Native `VECTOR(768)` + Indeks `MHNSW`** (`M=16 DISTANCE=cosine`) dengan fungsi `VEC_DISTANCE_COSINE`, pencarian `FULLTEXT` (`MATCH ... AGAINST ... IN BOOLEAN MODE`), dan *keyword boosting* (`LIKE`):
  $$\text{Score} = (\text{kw\_hit} \times 1.5) + (\text{ft\_score} \times 0.6) - \text{VEC\_DISTANCE\_COSINE}$$
* **Cakupan 3 Entitas Utama:**
  * **Menu (`menus`)** — Nama menu, SKU, kategori, tipe pemenuhan, deskripsi, dan komposisi resep.
  * **Bahan Gudang (`ingredients`)** — Nama bahan, SKU, tipe item, deskripsi, dan satuan tampilan.
  * **Catatan Operasional (`operational_notes`)** — Judul catatan, kategori, cakupan booth, dan isi catatan.
* **Pipeline Embedding:** `EmbeddingService` menghasilkan vektor 768 dimensi melalui `Laravel\Ai\Embeddings` dengan *fallback chain* model (`gemini-embedding-001` $\rightarrow$ `gemini-embedding-2` $\rightarrow$ `text-embedding-004`) dan *caching* otomatis.
* **Contoh Query Bahasa Alami:**
  * *"supplier ayam fillet wa"* $\rightarrow$ Menemukan catatan operasional kontak supplier ayam beserta bahan terkait.
  * *"minuman kopi manis gula aren"* $\rightarrow$ Menemukan menu kopi susu gula aren dan bahan bakunya meskipun kata persisnya berbeda.

### 1.3 AI Daily Profit & Variance Briefing (`DailyBriefingAgent`)
Ringkasan eksekutif harian otomatis dalam Bahasa Indonesia yang disusun dari agregasi SQL ringkas (*rolling* 7 hari terakhir + snapshot khusus hari kemarin) agar tidak membebani token dan bebas halusinasi angka.

* **Struktur 4 Bagian Wajib (`DailyBriefingAgent`, `#[MaxTokens(4096)]`):**
  1. **Ringkasan Keseluruhan (Beberapa Hari Terakhir):** Tren omzet, laba bersih, biaya operasional, dan pola hari ramai/sepi selama 7 hari terakhir.
  2. **Ringkasan Khusus Hari Kemarin:** Angka aktual kemarin (Omzet, HPP, Biaya Ops, Susut Stok Opname, Laba Bersih, transaksi lunas, dan menu terlaris kemarin).
  3. **Yang Harus Diperbaiki Hari Ini:** Evaluasi konkret dari anomali kemarin/minggu ini (susut stok opname terbesar, biaya ops naik, stok kritis Gudang/Booth, atau menu margin tipis).
  4. **Saran & Rencana Aksi Hari Ini:** 3–4 rekomendasi praktis dan terukur yang siap dieksekusi Owner/Kasir.
* **Caching & UX Membaca:** Hasil disimpan di tabel `ai_daily_briefings` per kombinasi `booth_id` dan `recap_date` (dapat diperbarui manual lewat `owner.ai.briefing`). Ditampilkan via `Alpine.store('aiTasks')` dengan status progresif, animasi typewriter + tombol **"Tampilkan Langsung"**, serta auto-collapse dilengkapi tombol **"Baca Selengkapnya ↓" / "Lebih Sedikit ↑"** saat kembali ke Dashboard.

### 1.4 AI Stock Par Level Recommender (`StockParRecommenderAgent` — Halaman Khusus)
Perencana rantai pasok berbasis AI yang kini memiliki halaman khusus Owner (**AI Par Level Stok** — `GET /owner/par-levels`, route `owner.par_levels.index`) dengan antarmuka berbasis **card grid responsif** (tanpa perlu geser tabel ke kanan/kiri).

* **Analisis Histori 21 Hari:** `GeminiAiService::recommendParLevels` mengagregasi pemakaian bahan aktual 21 hari terakhir (berdasarkan `transaction_items` × `menu_recipes`) serta pola hari aktif Senin–Minggu dari `daily_booth_recaps`.
* **Structured JSON Output:** `StockParRecommenderAgent` (`#[MaxTokens(3072)]`, `HasStructuredOutput`) menghasilkan JSON tervalidasi berisi `ingredient_id`, `suggested_par_base` (buffer realistis 1.5×–2× kebutuhan puncak), dan `reason`.
* **UX & Background Execution:** Baris rekomendasi muncul dengan *staggered fade-in* dan animasi typewriter pada kolom alasan analisis AI. Proses berjalan di `Alpine.store('aiTasks')` sehingga Owner dapat berpindah menu tanpa membatalkan analisis.
* **Kontrol Penuh Owner (Human-in-the-Loop):** Rekomendasi hanya disimpan sementara pada kolom `booth_stocks.ai_suggested_par_base` dan **tidak pernah mengubah target stok secara sepihak**. Owner meninjau alasan AI lalu memilih **Terapkan Satu** (`owner.ai.par.apply`) atau **Terapkan Semua** (`owner.ai.par.apply_all`).

### 1.5 Diagram Alur Pipeline AI & Graceful Degradation

```mermaid
flowchart LR
    subgraph Indexing["Pipeline Embedding (Write Path)"]
        M1["Menu / Bahan / Catatan"] --> ES["EmbeddingService"]
        ES -->|"Gemini Embedding (768-dim)"| DBV[("MariaDB VECTOR(768) + MHNSW")]
    end

    subgraph Search["Global Semantic Search (Read Path)"]
        Q["Query User (Ctrl+K)"] --> ES2["EmbeddingService"]
        ES2 -->|"Query Vector"| HYB["Hybrid Scoring: Keyword + FULLTEXT + VEC_DISTANCE_COSINE"]
        DBV --> HYB
    end

    subgraph Copilot["AI Copilot & Agents (Tool-Calling / Grounded)"]
        U["Pertanyaan / Trigger Owner"] --> CS["CopilotService / GeminiAiService"]
        CS -->|"owner_id scoped"| AG["WarungOpsCopilotAgent / Briefing / ParAgent"]
        AG <-->|"Read-Only SQL Tools / JSON Facts"| DB[("MariaDB Core Tables")]
    end
```

**Graceful Degradation (Fallback Deterministik):**
Apabila `GEMINI_API_KEY` belum diisi, server sedang *offline*, atau API terkena *rate limit*, aplikasi tetap berjalan normal tanpa error:
* **Copilot:** Mengembalikan pesan informatif yang mengarahkan Owner ke metrik KPI dan grafik dashboard.
* **Semantic Search:** `EmbeddingService` mengembalikan *768-dim zero vector* sehingga pencarian otomatis bertumpu pada `FULLTEXT` dan kecocokan `LIKE` (serta *pure keyword search* jika driver non-MariaDB).
* **Stock Par Recommender:** Menghitung rekomendasi secara deterministik menggunakan formula $\text{rata-rata pemakaian harian 21 hari} \times 1.75$.
* **Daily Briefing:** Menyusun ringkasan eksekutif terstruktur langsung dari agregasi angka SQL tanpa ketergantungan LLM.

---

## 2. Fitur Dasar yang Menguntungkan Owner (Core Business Value)

Fitur fondasi **WarungOps AI** dirancang khusus untuk menutup kebocoran profit yang sering terjadi pada operasional UMKM F&B dan Retail:

* **Multi-Booth Terpusat & Kontrol Akses (RBAC):**
  * Satu **Gudang Utama** menyuplai banyak cabang/booth dengan mode operasional fleksibel: `hybrid` (F&B + Retail), `fnb_kitchen`, maupun `retail_kelontong`.
  * Registrasi publik (`/register`) dikhususkan bagi Owner dan otomatis membuat `BOOTH-01`. Akun Kasir hanya dapat dibuat oleh Owner (`owner.cashiers.store`) dengan penugasan booth spesifik (`UserBoothAssignment`) serta izin granular per booth (`can_restock` dan `can_record_expense`).
* **Gudang Utama Multi-Satuan & HPP Otomatis (*Moving Average*):**
  * `UnitConversionService` dan `WarehouseService` mendukung satuan baku (`gr`, `ons`, `kg`, `ml`, `L`, `pcs`) sekaligus satuan kustom per bahan melalui `IngredientUnitConversion` (contoh: `1 bks = 200 gr`, `1 btl = 600 ml`).
  * Setiap pembelian stok masuk (`purchaseIn`) otomatis menghitung ulang **Moving Average Cost** (`avg_cost_per_base_unit`) dan melakukan *cascade recalculation* ke HPP (`calculated_hpp`) seluruh menu yang menggunakan bahan tersebut.
* **Rekap Otomatis Senin–Minggu & Biaya Operasional Belakang Layar:**
  * Pencatatan biaya non-bahan (`gas_fuel`, `packaging`, `ice_water`, dll.) dilakukan di modul khusus (`booth.expenses`) terpisah dari layar utama POS agar tidak mengganggu kecepatan transaksi kasir.
  * `RecapService` menyusun rekap harian `DailyBoothRecap` (siklus Senin–Minggu) dan otomatis menandai **Hari Libur (`is_holiday = true`)** apabila pada tanggal tersebut tidak ada pemasukan maupun pemakaian stok.
* **Grafik Tren Dashboard & Ekspor Laporan (PDF / Excel):**
  * Dashboard Owner menyajikan grafik interaktif **Chart.js** yang membandingkan Omzet, HPP, Biaya Operasional, dan Laba Bersih dari waktu ke waktu.
  * `ReportService` menyediakan ekspor laporan siap cetak berformat **PDF** (`owner.reports.pdf`) dan **Excel `.xlsx`** (`owner.reports.excel`) untuk keperluan pembukuan dan audit.

---

## 3. Fitur Unggulan Aplikasi (Operasional & UX Non-AI)

Di luar modul kecerdasan buatan, **WarungOps AI** menghadirkan alur kerja operasional lapangan yang cepat, akurat, dan ramah pengguna:

* **Inventori Booth Persisten & 1-Klik Auto-Restock:**
  * Stok bahan di booth (`BoothStock`) bersifat **persisten**—sisa stok hari ini otomatis terbawa ke hari berikutnya dan tidak pernah reset.
  * Fitur **1-Klik Auto-Restock** (`BoothStockService::autoRestock`) menghitung selisih `target_par_level_base - current_stock_base` untuk seluruh bahan yang kurang dan memindahkannya dari Gudang Utama dalam satu transaksi aman (`lockForUpdate`). Tersedia juga restock manual, pengembalian stok ke gudang (`returnStock`), dan pencatatan stok matang (`prepReadyBatch`).
* **POS Dinamis (*Made-to-Order*, *Ready-Batch* & *Direct Retail*):**
  * Mendukung tiga tipe pemenuhan menu dalam satu layar kasir (`PosCheckoutService`): potong bahan baku saat dipesan (*made-to-order*), potong porsi siap saji (*ready-batch*), dan potong stok barang jadi (*direct retail*).
  * **Modifier Tanpa Batas:** Kasir dapat menambahkan modifier **Add-On (+)** dan **Less-On (-)** pada tiap item; fitur *Less-On* otomatis menghemat pengurangan stok bahan dan mencatatnya untuk evaluasi resep tanpa mengubah resep master.
  * **Hold Bill & Void:** Mendukung transaksi gantung (**Hold Bill** dengan alur *Hold $\rightarrow$ Tagihan $\rightarrow$ Riwayat* melalui `settleHold`) serta pembatalan transaksi (**Void**) yang otomatis mengembalikan stok booth secara presisi.
  * **Switch Kasir Cepat via PIN 6-Digit & Struk Thermal 80mm:** Pergantian shift kasir di perangkat yang sama cukup memasukkan PIN 6 digit (`booth.pos.switch_pin`), lengkap dengan cetak struk thermal 80mm (`booth.pos.receipt`).
* **Stok Opname Fisik (`stock_variance_cost`):**
  * Staf lapangan dapat mencatat hasil hitung fisik stok (`booth.inventory.opname` / `BoothStockOpname`) langsung dari halaman inventori booth. Sistem otomatis menghitung selisih jumlah, mengonversinya menjadi nilai rupiah susut (`variance_cost`), memperbarui stok sistem, dan memasukkannya ke perhitungan laba bersih harian.
* **Catatan Operasional & Pengingat Alarm (Owner Only):**
  * Catatan ops mendukung kolom opsional `remind_at` dan `is_reminded` (dapat diisi dari form buat/edit maupun langsung lewat perintah natural ke **Asisten AI**).
  * Layout Owner melakukan polling ringan setiap 45 detik ke `GET /owner/operational-notes/due-alarms` dan menampilkan pengingat jatuh tempo sebagai *stacked floating pop-up cards* (bukan modal fullscreen, tersembunyi saat `@media print`, durasi tak terbatas hingga direspons) dengan 3 aksi: **`Nanti`** (tunda +10 menit), **`Ok`** (selesai & tandai teresolve), dan **`Lihat`** (navigasi SPA ke catatan terkait dengan highlight).
* **Monitoring Kehadiran Kasir (Online/Offline & Active Booth Presence):**
  * Middleware ringan `TrackUserActivity` memperbarui `users.last_seen_at` (di-throttle tiap 60 detik) dan `users.active_booth_id` saat kasir mengakses route booth, serta mengosongkannya otomatis saat `logout`.
  * Di halaman **Booth & Kasir** (`/owner/booths-staff`), setiap kartu Booth menampilkan **Kasir Bertugas** saat ini, dan daftar kasir menampilkan pill status **Online** (beserta kode booth aktif) / **Offline** (beserta waktu terakhir terlihat).
* **Penjadwalan Shift Kasir, Izin/Tukar Shift & Kalender Operasional (Owner Only):**
  * `ShiftSchedulerService` memungkinkan Owner membuat jadwal shift otomatis **7 hari atau 30 hari** per booth (`cashier_shifts`) dengan pembagian jam operasional merata, *handover overlap* antar-shift, dan rotasi adil di antara kasir aktif booth tersebut (`DB::transaction()`).
  * Pencatatan izin/tukar shift (`shift_leave_records`) dikelola eksklusif oleh Owner: izin terencana (≥ 7 hari) menyertakan indikator stabilitas cadangan booth, sedangkan izin mendadak (< 7 hari) **wajib memilih pengganti** dari booth yang sama tanpa bentrok jadwal (`lockForUpdate()`).
  * **Kalender Operasional Terpadu** (`GET /owner/calendar`, `GET /owner/calendar/{date}`) menyatukan shift kasir, izin/tukar shift, dan catatan/pengingat ops dengan toggle **Mingguan / Bulanan**, filter booth & kategori, serta strip ringkasan **H-1 / H / H+1** di Dashboard Owner.
* **Dashboard Kasir Khusus (`GET /cashier/dashboard`):**
  * Setelah login, akun Kasir langsung diarahkan ke **Dashboard Kasir** yang menampilkan status online, **Ringkasan Aktivitas Hari Ini**, **Jadwal Shift Saya** (*read-only* 7 hari ke depan), dan shortcut booth penugasan berbasis izin (`POS` selalu tersedia, `Stok & Opname` hanya jika `can_restock`, `Biaya Operasional` hanya jika `can_record_expense`).
* **Navigasi SPA Modern & Antarmuka Terpadu (PC, Tablet, Mobile):**
  * Seluruh halaman—termasuk halaman **Login** dan **Register** (`layouts/auth.blade.php`)—menggunakan palet emerald/slate yang seragam dengan Tailwind CSS v4 dan Alpine.js, dilengkapi side navbar bertingkat (*collapsible accordion*), perpindahan antar halaman tanpa *full-page reload* (SPA), toggle visibilitas kata sandi, *skeleton loading*, notifikasi *toast*, serta modal yang responsif untuk desktop, tablet kasir, hingga smartphone.

---

## 4. Keamanan, Arsitektur & Instalasi Cepat

### 4.1 Keamanan & Isolasi Data
* **Tenant Scoping (`owner_id`):** Seluruh query data bisnis (booth, bahan, menu, catatan, laporan, dan AI tools) dibatasi secara eksplisit pada `owner_id` yang terautentikasi serta dilindungi middleware `role:owner` dan `booth.access`.
* **Keamanan PIN Kasir:** PIN 6-digit di-hash menggunakan `Hash::make` (`User::pinAttributes`) untuk verifikasi login/switch cepat, disertai kolom terenkripsi (`pin_encrypted`) dengan fitur *hold-to-reveal* dan *one-click copy* khusus Owner (`owner.cashiers.pin`).
* **Rate Limiting & Pessimistic Locking:** Endpoint sensitif dilindungi `throttle:10,1` (login, registrasi, switch PIN, endpoint AI), `throttle:20,1` (ekspor laporan), dan `throttle:40,1` (reveal PIN). Seluruh mutasi stok dan checkout menggunakan `DB::transaction()` dengan `lockForUpdate()` untuk mencegah *race condition*.

### 4.2 Persyaratan Sistem
* **PHP:** 8.3+ (disarankan **8.4+**) dengan ekstensi `ext-zip`, `ext-mbstring`, dan `ext-pdo` (`pdo_mysql`)
* **Framework:** Laravel 13.x (`laravel/ai` ^0.1)
* **Database:** MariaDB 11.7+ (disarankan **MariaDB 13.1+** dengan dukungan `VECTOR` & `MHNSW`)
* **Tooling:** Composer 2.x, Node.js 20+ & npm

### 4.3 Langkah Instalasi Lokal & Konfigurasi `.env`

1. **Clone repositori dan masuk ke direktori proyek:**
   ```bash
   git clone <repository-url> warungops-ai
   cd warungops-ai
   ```

2. **Install dependensi PHP & JavaScript:**
   ```bash
   composer install
   npm install && npm run build
   ```

3. **Salin konfigurasi environment & generate app key:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Sesuaikan konfigurasi timezone, MariaDB, dan Google Gemini API pada `.env`:**
   ```env
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mariadb
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=warungops_ai
   DB_USERNAME=root
   DB_PASSWORD=

   # Opsional: kosongkan jika ingin menguji mode fallback deterministik
   GEMINI_API_KEY=your_gemini_api_key_here
   GEMINI_TEXT_MODEL=gemini-3-flash-preview
   GEMINI_EMBEDDING_MODEL=gemini-embedding-001
   ```

5. **Jalankan migrasi database dan seeder data demo:**
   ```bash
   php artisan migrate:fresh --seed
   ```

6. **Jalankan server pengembangan lokal:**
   ```bash
   php artisan serve
   ```
   Akses aplikasi melalui `http://localhost:8000`.

### 4.4 Akun Demo Siap Pakai

Seeder bawaan (`database/seeders/DatabaseSeeder.php`) menyediakan 1 akun Owner, 4 akun Kasir, 4 cabang booth (`BOOTH-01` s/d `BOOTH-04`), 28 bahan gudang, resep menu, dan histori transaksi siap uji:

| Peran | Nama | Email | Password | PIN 6-Digit | Akses Booth |
| :--- | :--- | :--- | :--- | :---: | :--- |
| **Owner** | Budi Santoso | `owner@warungops.id` | `password123` | `112233` | Semua Booth + Gudang Utama |
| **Kasir** | Siti Aminah | `siti@warungops.id` | `password123` | `123456` | `BOOTH-01`, `BOOTH-02` |
| **Kasir** | Rizky Pratama | `rizky@warungops.id` | `password123` | `654321` | `BOOTH-02` |
| **Kasir** | Dewi Lestari | `dewi@warungops.id` | `password123` | `111222` | `BOOTH-01`, `BOOTH-03` |
| **Kasir** | Agus Setiawan | `agus@warungops.id` | `password123` | `333444` | `BOOTH-03`, `BOOTH-04` |
