# Iro Komik (v1 UAS — PHP 7 Native) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membangun dan men-deploy website baca komik Bahasa Indonesia **Iro Komik** (3 kelompok peran: Tamu, User, Admin + sub-role Super Admin) dengan desain UI/UX di **FigCraft** terlebih dahulu, lalu implementasi PHP Native bergaya PHP 7 + MySQL `PDO` + HTML5 valid W3C yang ringan, interaktif (Desktop & Mobile), dan siap direfaktor ke v2.

**Architecture:** Menggunakan **Opsi 1 — PHP Native Modular + Endpoint JSON Ringan**: file halaman utama langsung (`index.php`, `browse.php`, `comic.php`, `read.php`, `collections.php`, `community.php`, `user.php`, `contact.php`, `privacy.php`, dan area terisolasi `admin/`), lapisan data terpisah di `models/` (PDO *prepared statements* dengan deklarasi tipe PHP 7), komponen tampilan reusable di `includes/`, dan endpoint AJAX ringan di `api/` untuk interaksi tanpa reload halaman serta Vanilla CSS/JS modular tanpa framework berat.

**Tech Stack:** FigCraft MCP (UI/UX Design), PHP Native (kompatibel PHP 7.4 – 8.3), MySQL/MariaDB (`utf8mb4`, `InnoDB`, `PDO`), Vanilla CSS (CSS Variables untuk 12 preset Dark/Light), Vanilla JS (ES6 ringan, GPU CSS transitions), Apache (Laragon/XAMPP/cPanel/VPS) + Docker cadangan, Chrome DevTools / Browser verification.

**Spec:** [2026-12-26-iro-komik-prd-design.md](../2026-12-26-iro-komik-prd-design.md)

---

## Global Constraints

- **Kompatibilitas PHP 7:** 100% PHP Native kompatibel **PHP 7.4 sampai PHP 8.3** — wajib scalar type & return type declarations, operator `??`, operator `<=>`, full tag `<?php`, tanpa tag penutup `?>` pada file PHP murni (`config/`, `models/`, `api/`), tanpa `mysql_*`, tanpa `short_open_tag`/`<% %>`, dan tanpa sintaks PHP 8-only (`match`, named args, union types, constructor promotion, `str_contains` tanpa helper).
- **Database & Keamanan:** Wajib `PDO` (`ERRMODE_EXCEPTION`, `ATTR_EMULATE_PREPARES => false`), 100% *prepared statements*, `password_hash`/`password_verify`, proteksi CSRF pada semua POST & mutasi `api/*.php`, escape output `e()`, isolasi total `$_SESSION['user']` vs `$_SESSION['admin']` (halaman publik hanya membaca `$_SESSION['user']`, seluruh moderasi & Pengumuman dilakukan 100% dari `admin/`).
- **Validasi HTML5 W3C:** Seluruh halaman publik dan admin wajib diawali `<!doctype html>`, `<html lang="id">`, `<meta charset="utf-8">`, `<meta name="viewport">`, `<title>` dinamis, serta lulus validasi `0 errors / 0 warnings`.
- **Performa Jaringan Indonesia:** 0 framework CSS/JS eksternal berat, total CSS+JS < 50 KB gzip, gambar memakai `loading="lazy"` & `decoding="async"`, animasi GPU (`transform`/`opacity`), tab Review/Komentar dimuat *on-demand*.
- **Aturan Produk & Angka Pasti:** Top Spotlight **10 judul**, carousel samping **20 judul**, Latest Updates **25 judul/halaman (5×5 desktop)**, Antrean Baca maks. **30 bab/user**, Content Rating **3 level (`safe`, `suggestive`, `erotica`)** tanpa `pornographic`, 13 opsi `Sort By`, 27 `Genres` + `Tags` + 9 `Formats` dengan `MATCH: AND | OR`, 5 `Release Status`, 4 `Demographic`, gamifikasi **`Iro XP`** (*Sketsa → Garis → Tinta → Warna → Spektrum → Maestro Iro*) & **`Gelar`**, Pop-Tab Ad cooldown **3–5 menit** (ON/OFF Super Admin, nonaktif di `admin/`).
- **Urutan Kerja Desain → Kode:** Desain UI/UX dibuat di **FigCraft** terlebih dahulu (termasuk **2 varian Home Desktop: Varian A Hybrid 2-Kolom vs Varian B Full Terpusat** untuk dipilih user sebelum implementasi `index.php`).

## Review Focus

Lima kelas input/kegagalan berisiko tinggi yang dipin langsung dengan pengujian pada task pemiliknya:
1. **Zip-Slip & file non-gambar pada upload `.zip` bab (`ChapterModel`, Task 4):** Arsip `.zip` berisi `../../evil.php` atau skrip PHP berkedok `.jpg` wajib ditolak total via validasi path + `finfo_file()` MIME asli tanpa menyisakan file sementara.
2. **Batas 30 Antrean Baca & duplikasi bab (`UserLibraryModel`, Task 5):** Penambahan batch bab melebihi sisa slot 30 atau mengandung bab yang sudah ada di antrean harus bersifat idempoten, menjaga `COUNT(*) <= 30`, dan melaporkan sisa slot akurat.
3. **Cross-Session & Privilege Escalation (`auth.php` & `admin/`, Task 2 & Task 9):** Akun `admin`/`super_admin` ditolak di `api/auth.php` publik; akun `user` ditolak di `admin/login.php`; akun `admin` ditolak (HTTP 403) pada seluruh rute khusus `super_admin` (`announcements`, `ads_banner`, `users`, `settings`).
4. **Filter `MATCH: AND | OR` + multi-JOIN Browse (`ComicModel`, Task 3):** Kombinasi `genres + tags + formats` dalam mode `AND` tidak boleh menghasilkan baris komik duplikat atau gagal di MySQL `ONLY_FULL_GROUP_BY`, dan filter `chapters_min/max` tetap akurat untuk komik ber-0 bab.
5. **Timeout/Error API Pelacak Eksternal & Anti-Timpa Teks Indonesia (`ExternalTrackerService`, Task 9):** Kegagalan jaringan/HTTP 429 pada `AniList`/`Jikan`/`MangaUpdates` mengembalikan error JSON terstruktur tanpa PHP fatal error, dan impor default tidak menimpa judul/sinopsis Bahasa Indonesia yang sudah terisi kecuali `overwrite=1`.

---

## File Structure Overview

- **Desain UI/UX:** `Komik Iro/design/iro-komik-ui.figcraft` + export PNG preview (`Komik Iro/design/previews/*.png`)
- **Konfigurasi & Infrastruktur:** `Komik Iro/config/{env.example.php, env.php, database.php, auth.php, helpers.php}`, `Komik Iro/database/{schema.sql, seed.sql}`, `Komik Iro/tests/run_tests.php`
- **Models PHP 7 (`Komik Iro/models/`):** `ComicModel.php`, `ChapterModel.php`, `UserLibraryModel.php`, `CollectionModel.php`, `ReviewCommentModel.php`, `CommunityModel.php`, `NotificationModel.php`, `GamificationModel.php`, `AdminSystemModel.php`, `ExternalTrackerService.php`
- **API JSON Ringan (`Komik Iro/api/`):** `auth.php`, `search.php`, `library.php`, `queue.php`, `comic_tabs.php`, `collections.php`, `community.php`, `notifications.php`, `report.php`
- **Komponen & Halaman Publik (`Komik Iro/`):** `includes/{head.php, navbar.php, bottom_nav.php, footer.php, modals.php, ad_banner.php, comic_card.php}`, `index.php`, `browse.php`, `comic.php`, `read.php`, `collections.php`, `community.php`, `user.php`, `contact.php`, `privacy.php`, `maintenance.php`, `404.php`
- **Aset Ringan (`Komik Iro/assets/`):** `css/{themes.css, app.css, mobile.css, admin.css}`, `js/{theme.js, app.js, carousel.js, context-queue.js, comic-detail.js, reader.js, mobile-nav.js, admin.js}`
- **Panel Admin Terisolasi (`Komik Iro/admin/`):** `login.php`, `logout.php`, `index.php`, `comics.php`, `chapters.php`, `moderation.php`, `announcements.php`, `ads_banner.php`, `users.php`, `settings.php`, `api_tracker.php`, `includes/admin_layout.php`
- **Deployment & Seed Assets:** `Komik Iro/uploads/seed/*`, `Komik Iro/Dockerfile`, `Komik Iro/docker-compose.yml`, `Komik Iro/docs/DEPLOY.md`

---

### Task 1: Desain UI/UX Lengkap di FigCraft (Termasuk Perbandingan Home Varian A vs Varian B)

**Files:**
- Create: `Komik Iro/design/iro-komik-ui.figcraft`
- Export Previews: `Komik Iro/design/previews/{01-home-varian-a.png, 02-home-varian-b.png, 03-browse.png, 04-comic-detail.png, 05-reader.png, 06-community-profile.png, 07-mobile-screens.png, 08-admin-panel.png}`

**Interfaces:**
- Produces: Design tokens (palet Dark Main `#13171b` / `#1e252c` / `#5ce1e6`, Light Main, tipografi, radius, spacing), perbandingan visual **Home Desktop Varian A (Hybrid 2-Kolom)** vs **Home Desktop Varian B (Full Terpusat)** untuk dipilih user, serta wireframe/mockup hi-fi seluruh layar inti Desktop, Mobile, dan Admin.

- [ ] **Step 1: Susun halaman Design Tokens & Komponen di FigCraft**
  Gunakan MCP `figcraft` (`batch`, `create_node`, `set_properties`) untuk membuat Page `00 Design System` berisi palet warna Dark/Light + 12 preset swatch, Navbar (Tamu & User), Dropdown `☰` (4 menu), Modal Login/Register, Modal Theme Picker, Kartu Komik + Hover Sinopsis, Context Menu, dan Floating Bottom Nav Mobile (Normal 4 menu + Collapsed 1 menu).

- [ ] **Step 2: Desain perbandingan Home Desktop Varian A vs Varian B side-by-side di FigCraft**
  Buat Page `01 Home Comparison` dengan 2 frame `1440px` berdampingan:
  - **Varian A (Hybrid 2-Kolom):** Navbar transparan di atas Top Spotlight Coverflow (10 judul), Strip Info Darurat opsional, kolom kiri (Share + Banner Iklan Atas + section User/Populer/New/Latest Updates 5×5 + Banner Iklan Bawah) + sidebar kanan ramping (**Complete Series** & **Browse by Genre**).
  - **Varian B (Full Terpusat Single-Column):** Navbar transparan di atas Top Spotlight Coverflow, seluruh konten fokus ke tengah (`max-width: 1240px`), chip **Browse by Genre** sebagai baris pill rapi, dan **Complete Series** sebagai section carousel tersendiri.

- [ ] **Step 3: Desain layar inti Desktop lain, Mobile, dan Panel Admin di FigCraft**
  Buat frame terorganisir untuk:
  - `02 Browse & Detail Komik`: Browse (Advanced Filters 9 dropdown + List/Grid toggle) & Detail Komik single-column (4 kartu stats, tombol aksi + Folder Dropdown, carousel tengah `Komik Serupa`, tab `Chapter | Review | Komentar`).
  - `03 Reader, Community & Profile`: Comic Reader (bar atas + Long Strip + bar Antrean), Komunitas (sidebar kategori + kartu forum + feed + Polling), Profil Pembaca (Banner, 4 stats, `Iro XP`, `Gelar`, tab `Bookmark | Postingan | Komentar`).
  - `04 Mobile (390px)`: Home + Floating Bottom Nav (4 menu + dot notif & versi collapsed), Detail Komik Mobile (4 stats + `# Detail Komik` / `Komentar` / `Review` + `Komik Serupa`), Context Menu Long-Press & Mode Pilih Antrean (maks. 30).
  - `05 Admin & Super Admin`: Login Khusus terisolasi, Dashboard ringkas, Form Komik + Tarik API Pelacak, Upload Bab (Drag&Drop/ZIP/URL), dan kontrol Super Admin (Pengumuman, Iklan/Pop-Tab, Maintenance).

- [ ] **Step 4: Simpan file FigCraft, ekspor preview PNG, dan minta pilihan Varian A vs Varian B dari user**
  Jalankan `figcraft:save_file` ke `Komik Iro/design/iro-komik-ui.figcraft` dan `figcraft:screenshot` / `figcraft:export` ke `Komik Iro/design/previews/`. Tampilkan preview **Home Varian A vs Varian B** (serta ringkasan layar lain) ke user untuk memilih varian Home final sebelum masuk ke implementasi `index.php`.

---

### Task 2: Fondasi Database MySQL, Konfigurasi PHP 7, Auth Terisolasi, CSRF & Test Runner

**Files:**
- Create: `Komik Iro/database/schema.sql`
- Create: `Komik Iro/config/env.example.php`
- Create: `Komik Iro/config/env.php`
- Create: `Komik Iro/config/database.php`
- Create: `Komik Iro/config/helpers.php`
- Create: `Komik Iro/config/auth.php`
- Create: `Komik Iro/tests/run_tests.php`
- Create: `Komik Iro/tests/test_foundation.php`

**Interfaces:**
- Produces:
  - `db(): PDO` di `config/database.php`
  - `e(string $value): string`, `slugify(string $text): string`, `time_ago_id(string $datetime): string`, `json_response(array $payload, int $status = 200): void`, `compare_chapter_numbers(float $a, float $b): int` (menggunakan `<=>`), `get_setting(string $key, string $default = ''): string` di `config/helpers.php`
  - `csrf_token(): string`, `verify_csrf(?string $token): bool`, `current_user(): ?array`, `current_admin(): ?array`, `require_user_api(): array`, `require_admin(bool $superOnly = false): array`, `login_user_session(array $user): bool`, `login_admin_session(array $admin): bool`, `is_maintenance_active(): bool` di `config/auth.php`

- [ ] **Step 1: Buat test runner PHP CLI & failing tests fondasi (`tests/run_tests.php`, `tests/test_foundation.php`)**
  Tulis assertion untuk:
  - `test_php7_lint_and_helpers()`: cek `e('<script>')`, `compare_chapter_numbers(10.5, 10.0) === 1` (`<=>`), `slugify('Ichi si Penyihir!') === 'ichi-si-penyihir'`.
  - `test_csrf_generation_and_verification()`: token valid return `true`, token salah/kosong return `false`.
  - `test_role_session_isolation()` *(Review Focus #3)*: `login_user_session` menolak akun ber-role `admin`/`super_admin`; `login_admin_session` menolak akun ber-role `user`; sesi `$_SESSION['admin']` tidak membuat `current_user()` terisi; guard `require_admin(true)` menolak role `admin` dan meloloskan `super_admin`.
  - `test_schema_tables_exist()`: memeriksa seluruh 22 kelompok tabel utama (`users`, `user_titles`, `genres`, `tags`, `formats`, `comics`, `comic_genres`, `comic_tags`, `comic_formats`, `comic_trackers`, `chapters`, `chapter_pages`, `user_follows`, `user_ratings`, `reading_history`, `reading_queue`, `user_comic_notes`, `comic_views_log`, `collections`, `collection_items`, `collection_likes`, `reviews`, `review_votes`, `comments`, `comment_votes`, `community_posts`, `community_post_votes`, `community_polls`, `community_poll_options`, `community_poll_votes`, `notifications`, `announcement_reads`, `reports`, `contact_messages`, `site_settings`) berhasil di-import ke MySQL test DB.

- [ ] **Step 2: Jalankan test untuk memastikan FAIL sebelum implementasi**
  Run: `php "Komik Iro/tests/run_tests.php" foundation`
  Expected: FAIL (file config/schema belum ada).

- [ ] **Step 3: Tulis `database/schema.sql` dan file `config/{env.example.php, env.php, database.php, helpers.php, auth.php}`**
  - Buat skema MySQL `InnoDB utf8mb4_unicode_ci` lengkap dengan index `(comic_id, viewed_at)`, `(user_id, viewed_at)`, `UNIQUE(user_id, comic_id)` pada `user_follows`, `user_ratings`, `reviews`, `user_comic_notes`, `UNIQUE(user_id, chapter_id)` pada `reading_queue`, dan `UNIQUE(comic_id, provider)` pada `comic_trackers`.
  - Pastikan semua file PHP murni tidak memiliki tag penutup `?>`, memakai `declare(strict_types=1);` atau deklarasi tipe PHP 7.4-kompatibel, `PDO::ATTR_EMULATE_PREPARES => false`, dan `session_regenerate_id(true)`.
  - Jalankan import `schema.sql` ke database lokal Laragon (`iro_komik` dan `iro_komik_test`).

- [ ] **Step 4: Jalankan test fondasi & syntax lint PHP**
  Run: `php "Komik Iro/tests/run_tests.php" foundation`
  Expected: PASS seluruh assertion, 0 PHP warnings/notices.

---

### Task 3: `ComicModel` — Home Sections, Coverflow 10, Browse 13 Sort + 9 Filter (`AND/OR`), Detail & Rekomendasi

**Files:**
- Create: `Komik Iro/models/ComicModel.php`
- Create: `Komik Iro/tests/test_comic_model.php`

**Interfaces:**
- Consumes: `db(): PDO`, `compare_chapter_numbers()`
- Produces (`ComicModel` static/instance methods):
  - `getHeroSpotlight(int $limit = 10): array`
  - `getHomePopular(int $limit = 20): array` (views 30 hari, fallback all-time)
  - `getHomeNewComics(int $limit = 20): array`
  - `getLatestUpdates(string $tab = 'new', int $page = 1, int $perPage = 25): array` (`items`, `total`, `total_pages`)
  - `getCompleteSeries(int $limit = 10): array`
  - `getRecommendedForUser(int $userId, int $limit = 20): array` (top 3 genre dari `comic_views_log` + `reading_history`, exclude `completed`/`dropped`, fallback populer)
  - `getSimilarComics(int $comicId, int $limit = 10): array` (irisan tertinggi `genre`, `tag`, `type`)
  - `browse(array $filters, int $page = 1, int $perPage = 24): array` (mendukung semua 13 `sort`, 3 `content_rating` default aktif, `types`, `genres`, `tags`, `formats`, `match` [`and`|`or`], `demographics`, `statuses`, `chapters_min/max`, `year_from/to`, `author`, `artist`, `q`)
  - `getRandomSlug(): ?string` (`I'm Feeling Lucky`)
  - `getBySlug(string $slug): ?array` (termasuk 4 kartu stats + `rank`, genres, tags, formats, trackers)
  - `quickSearch(string $query, int $limit = 8): array`
  - `recordView(int $comicId, ?int $userId): void` & `recalculateRating(int $comicId): void`

- [ ] **Step 1: Tulis failing tests di `tests/test_comic_model.php`**
  Mencakup:
  - `test_browse_and_or_no_duplicates_and_zero_chapter()` *(Review Focus #4)*: filter gabungan `genres=['action','fantasy'] + formats=['full-color']` dengan `match='and'` hanya mengembalikan komik yang punya seluruh atribut tersebut tanpa baris duplikat; `chapters_min=0&chapters_max=0` mengembalikan komik 0 bab tanpa error `ONLY_FULL_GROUP_BY`.
  - `test_browse_all_13_sorts_and_3_content_ratings()`: verifikasi `most_viewed_7d`, `most_viewed_30d`, `highest_rated`, `title_az`, dan default hanya `safe/suggestive/erotica`.
  - `test_rating_scale_10_and_rank()`: quick star `4` (`×2 = 8.0`) + review `10` menghasilkan `avg_rating = 9.00`; jika `rating_count = 0`, fallback `external_score`.
  - `test_recommended_for_user_from_viewed_genres()` & `test_similar_comics_overlap()`.

- [ ] **Step 2: Jalankan test untuk memastikan FAIL**
  Run: `php "Komik Iro/tests/run_tests.php" comic`
  Expected: FAIL (`ComicModel` belum ada).

- [ ] **Step 3: Implementasikan `models/ComicModel.php`**
  Gunakan subquery/agregasi aman terhadap `ONLY_FULL_GROUP_BY` untuk `HAVING COUNT(DISTINCT ...) = ?` pada mode `AND`, serta query jendela waktu `INTERVAL 7/30/90 DAY` terindeks pada `comic_views_log`.

- [ ] **Step 4: Jalankan test untuk verifikasi PASS**
  Run: `php "Komik Iro/tests/run_tests.php" comic`
  Expected: PASS.

---

### Task 4: `ChapterModel` — Daftar Bab, Halaman Reader, dan Upload Efisien (Multi-File / ZIP Aman / URL)

**Files:**
- Create: `Komik Iro/models/ChapterModel.php`
- Create: `Komik Iro/tests/test_chapter_model.php`

**Interfaces:**
- Consumes: `db(): PDO`, `compare_chapter_numbers()`
- Produces (`ChapterModel`):
  - `listByComic(int $comicId, string $search = '', string $order = 'desc', int $page = 1, int $perPage = 20, ?int $userId = null): array`
  - `getChapterWithPages(int $chapterId): ?array` (termasuk `prev_chapter_id`, `next_chapter_id`, `pages` urut `page_number`)
  - `createFromUploadedFiles(int $comicId, float $chapterNum, string $title, array $files, int $adminId): int`
  - `createFromZip(int $comicId, float $chapterNum, string $title, string $zipTmpPath, int $adminId): int`
  - `createFromUrlList(int $comicId, float $chapterNum, string $title, array $urls, int $adminId): int`
  - `validateZipEntries(string $zipPath): array` (anti Zip-Slip + whitelist ekstensi gambar)
  - `deleteChapter(int $chapterId): bool`

- [ ] **Step 1: Tulis failing tests di `tests/test_chapter_model.php`**
  Mencakup:
  - `test_zip_slip_and_fake_image_rejected()` *(Review Focus #1)*: buat arsip `.zip` sementara di `sys_get_temp_dir()` berisi entry `../../escape.jpg` dan entry `payload.jpg` berisi `<?php echo 1;` → pastikan `createFromZip()` melempar exception validasi dan tidak menulis 1 file pun ke `uploads/`.
  - `test_natural_sort_and_url_chapter_creation()`: cek urutan `2.jpg`, `10.jpg`, `1.jpg` → tersimpan sebagai `1, 2, 10`; cek `prev_chapter_id`/`next_chapter_id` untuk bab desimal `10`, `10.5`, `11` menggunakan `<=>`.

- [ ] **Step 2: Jalankan test untuk memastikan FAIL**
  Run: `php "Komik Iro/tests/run_tests.php" chapter`
  Expected: FAIL.

- [ ] **Step 3: Implementasikan `models/ChapterModel.php`**
  Terapkan `ZipArchive` dengan pengecekan `strpos($name, '..')`, `finfo_file()` MIME asli (`image/jpeg`, `image/png`, `image/webp`), `natsort()`, dan transaksi PDO (`beginTransaction`/`commit`/`rollBack` + cleanup file bila gagal).

- [ ] **Step 4: Jalankan test untuk verifikasi PASS**
  Run: `php "Komik Iro/tests/run_tests.php" chapter`
  Expected: PASS.

---

### Task 5: `UserLibraryModel` & `GamificationModel` — Folder Status, History, Antrean Maks. 30, `My Note`, `Iro XP` & `Gelar`

**Files:**
- Create: `Komik Iro/models/UserLibraryModel.php`
- Create: `Komik Iro/models/GamificationModel.php`
- Create: `Komik Iro/tests/test_library_gamification.php`

**Interfaces:**
- Consumes: `db(): PDO`, `ComicModel::recalculateRating()`
- Produces:
  - `UserLibraryModel`: `setFollowStatus(int $userId, int $comicId, ?string $folder): bool` (6 folder: `reading`, `completed`, `on_hold`, `plan_to_read`, `dropped`, `marinating`, atau `null` unfollow), `toggleNotify(int $userId, int $comicId): bool`, `setRating(int $userId, int $comicId, int $score): float`, `saveNote(int $userId, int $comicId, string $note): bool`, `recordReadProgress(int $userId, int $comicId, int $chapterId, int $lastPage, bool $completed): void`, `getFollowedNewChapters(int $userId, int $limit = 20): array`, `getReadHistory(int $userId, int $page = 1, int $perPage = 20): array`, `addChaptersToQueue(int $userId, array $chapterIds): array` (return `added`, `skipped`, `remaining_slots`, `total`), `getQueue(int $userId): array`, `removeFromQueue(int $userId, int $chapterId): bool`, `popNextQueueItem(int $userId, int $currentChapterId): ?array`
  - `GamificationModel`: `awardXp(int $userId, int $amount, string $reason): void`, `getRankInfo(int $xp): array` (*Sketsa → Garis → Tinta → Warna → Spektrum → Maestro Iro* + progress %), `syncTitles(int $userId): array` (`Gelar` otomatis), `getPublicProfile(string $username): ?array`

- [ ] **Step 1: Tulis failing tests di `tests/test_library_gamification.php`**
  Mencakup:
  - `test_queue_cap_30_and_deduplication()` *(Review Focus #2)*: masukkan 25 bab lalu coba masukkan 10 bab (termasuk 2 duplikat) → pastikan total tepat `30`, `remaining_slots === 0`, tidak ada duplikat, dan urutan dari chapter terlama terjaga.
  - `test_follow_folders_my_note_and_history()`: verifikasi 6 folder status, unfollow, auto-save `My Note` terisolasi per user, dan `recordReadProgress`.
  - `test_iro_xp_ranks_and_auto_titles()`: verifikasi kenaikan rank *Sketsa* → *Garis* → *Tinta* dan terbukanya `Gelar` otomatis.

- [ ] **Step 2: Jalankan test untuk memastikan FAIL**
  Run: `php "Komik Iro/tests/run_tests.php" library`
  Expected: FAIL.

- [ ] **Step 3: Implementasikan `models/UserLibraryModel.php` & `models/GamificationModel.php`**
  Gunakan transaksi & `SELECT COUNT(*)` untuk penegakan batas 30 antrean di DB serta update denormalisasi `comics.followers_count`.

- [ ] **Step 4: Jalankan test untuk verifikasi PASS**
  Run: `php "Komik Iro/tests/run_tests.php" library`
  Expected: PASS.

---

### Task 6: `CollectionModel`, `ReviewCommentModel`, `CommunityModel` & `NotificationModel`

**Files:**
- Create: `Komik Iro/models/CollectionModel.php`
- Create: `Komik Iro/models/ReviewCommentModel.php`
- Create: `Komik Iro/models/CommunityModel.php`
- Create: `Komik Iro/models/NotificationModel.php`
- Create: `Komik Iro/tests/test_social_models.php`

**Interfaces:**
- Consumes: `db(): PDO`, `ComicModel::recalculateRating()`, `GamificationModel::awardXp()`
- Produces:
  - `CollectionModel`: `create()`, `update()`, `delete()`, `toggleItem()`, `toggleLike()`, `listPublic()`, `listByUser()`, `getDetail(int $collectionId, ?int $viewerId)` (termasuk komposisi `types`, `main_genres`, `main_tags`)
  - `ReviewCommentModel`: `saveReview()` (1/user/komik, update `comics.avg_rating`), `listReviews()` + `getVerdictSummary(int $comicId)`, `voteReviewHelpful()`, `addComment()` (polimorfik `comic|chapter|collection|post` + `parent_id` + spoiler), `listComments()`, `voteComment()`
  - `CommunityModel`: `createPost()` (menolak kategori `announcement` dari user biasa; mendukung `comic_id` nullable & optional poll options), `listPosts()`, `getPostDetail()`, `votePost()`, `votePoll()` (1x per user per poll, return hasil persentase)
  - `NotificationModel`: `notifyChapterPublished(int $comicId, int $chapterId, string $comicTitle, float $chNum, string $coverPath): int`, `notifyUser()`, `getUnreadCounts(int $userId): array` (menggabungkan `notifications` + `announcement_reads`), `listNotifications(int $userId, string $tab = 'comic', bool $unreadOnly = false): array`, `markAllRead(int $userId, ?string $tab = null): void`

- [ ] **Step 1: Tulis failing tests di `tests/test_social_models.php`**
  Verifikasi: koleksi publik vs privat + komposisi genre/tag; 1 review per user + summary verdict; komentar bertingkat + spoiler + vote; postingan komunitas dengan tautan komik & polling (user biasa ditolak membuat kategori `announcement`); notifikasi bab baru hanya terkirim ke follower `notify_enabled = 1` + notifikasi `Pengumuman` muncul untuk semua user via `announcement_reads` hingga ditandai dibaca.

- [ ] **Step 2: Jalankan test untuk memastikan FAIL**
  Run: `php "Komik Iro/tests/run_tests.php" social`
  Expected: FAIL.

- [ ] **Step 3: Implementasikan ke-4 model sosial & notifikasi**

- [ ] **Step 4: Jalankan test untuk verifikasi PASS**
  Run: `php "Komik Iro/tests/run_tests.php" social`
  Expected: PASS.

---

### Task 7: Endpoint JSON Ringan (`api/*.php`) & Sistem Aset Interaktif Ringan (CSS + JS)

**Files:**
- Create: `Komik Iro/api/{auth.php, search.php, library.php, queue.php, comic_tabs.php, collections.php, community.php, notifications.php, report.php}`
- Create: `Komik Iro/assets/css/{themes.css, app.css, mobile.css}`
- Create: `Komik Iro/assets/js/{theme.js, app.js, carousel.js, context-queue.js, comic-detail.js, reader.js, mobile-nav.js}`
- Create: `Komik Iro/tests/test_api_contracts.php`

**Interfaces:**
- Consumes: seluruh `config/*` dan `models/*` dari Task 2–6.
- Produces: kontrak JSON standar `{"ok": bool, "data"?: ..., "error"?: string}` dengan validasi CSRF pada semua mutasi, plus aset CSS/JS modular (< 50 KB gzip):
  - `themes.css` + `theme.js`: Dark & Light + 12 preset (`Main, Dark, Midnight, Nord, Dusk, Plum, Rose, Mocha, Gruvbox, Moss, Forest, Deep Teal`) + anti-FOUC.
  - `carousel.js`: Top Spotlight Coverflow (Desktop edge-hover auto-scroll; Mobile swipe) + carousel section (Desktop wheel + **klik kartu tepi kanan otomatis geser kanan** + panah `< >` + 5 titik indikator + hover overlay sinopsis).
  - `mobile-nav.js`: Floating bottom nav 4 menu (`Home`, `Search`, `Community`, `Profil` + dot notif) yang auto-collapse jadi 1 menu aktif saat scroll dan kembali 4 menu setelah **2 detik** idle.
  - `context-queue.js`: Klik kanan (Desktop) / tekan lama 500ms (Mobile) pada kartu komik & chapter + modal pilih batch antrean (maks 30, tombol *Pilih yang belum dibaca*).
  - `app.js`: Navbar transparan+sticky (blur saat scroll) khusus Home vs solid non-sticky halaman lain, live search debounce 250ms, modal login/register/theme/report, popup notifikasi, dan **Pop-Tab Ad** cooldown 3–5 menit (nonaktif di `admin/`).

- [ ] **Step 1: Tulis failing tests kontrak API di `tests/test_api_contracts.php`**
  Uji langsung handler `api/auth.php` (register, login user, tolak login admin di publik, tolak CSRF invalid), `api/search.php`, `api/queue.php`, `api/comic_tabs.php`, dan cek ukuran total file CSS+JS (< 50 KB gzip).

- [ ] **Step 2: Jalankan test untuk memastikan FAIL**
  Run: `php "Komik Iro/tests/run_tests.php" api`
  Expected: FAIL.

- [ ] **Step 3: Implementasikan seluruh `api/*.php`, `assets/css/*.css`, dan `assets/js/*.js`**
  Pastikan semua desain visual di CSS selaras tepat dengan token & mockup **FigCraft** dari Task 1.

- [ ] **Step 4: Jalankan test kontrak API & audit ukuran payload CSS+JS**
  Run: `php "Komik Iro/tests/run_tests.php" api`
  Expected: PASS dan total gzip CSS + JS < 50 KB.

---

### Task 8: Seluruh Halaman Publik (Tamu & User) — Desktop, Mobile, & Comic Reader

**Files:**
- Create: `Komik Iro/includes/{head.php, navbar.php, bottom_nav.php, footer.php, modals.php, ad_banner.php, comic_card.php}`
- Create: `Komik Iro/{index.php, browse.php, comic.php, read.php, collections.php, community.php, user.php, contact.php, privacy.php, maintenance.php, 404.php}`

**Interfaces:**
- Consumes: `config/*`, `models/*`, `api/*`, `assets/*`, dan keputusan pilihan user atas **Home Desktop Varian A vs Varian B** dari Task 1.
- Produces: 11 halaman PHP publik + 7 partial view yang 100% HTML5 valid W3C (`<!doctype html>`, `<html lang="id">`), mengaktifkan guard `is_maintenance_active()` (HTTP 503 → `maintenance.php`), Banner Iklan Atas & Bawah, serta Pop-Tab Ad sesuai setting Super Admin.

- [ ] **Step 1: Bangun komponen reusable `includes/*`**
  - `navbar.php`: Kiri `[ ☰ ] [Logo Iro Komik]`, kanan `[ 🔍 Search... ] [ Log in ]` (Tamu) atau `[ 🔍 Search... ] [ 🔔 ] [ Avatar ]` (User). Menu `☰` hanya 4 item (`Collections`, `Community`, `Browse all titles`, `Theme`). Dropdown Avatar hanya 6 item (tanpa Public Profile link terpisah, Settings, Upload).
  - `bottom_nav.php`, `modals.php`, `ad_banner.php`, `comic_card.php`, `footer.php` (dengan link kanal darurat Telegram/Discord/Instagram).

- [ ] **Step 2: Bangun `index.php` (sesuai Varian A atau B pilihan user di Task 1) dan `browse.php`**
  - `index.php`: Coverflow 10 judul, Strip Info Darurat opsional, 3 section User (maks 20 judul masing-masing), Most Recent Popular (20), New (20), Latest Updates (25 = 5×5 + Hot/New + pagination), Complete Series & Browse by Genre.
  - `browse.php`: 9 dropdown filter lengkap (13 Sort, 3 Content Rating default aktif, Types, Genres+Tags+Formats dengan `MATCH: AND|OR`, Demographic, 5 Release Status, Chapters Min–Max, Year From–To, searchable Authors/Artists, Reset, I'm Feeling Lucky, List/Grid view).

- [ ] **Step 3: Bangun `comic.php` (Single-Column Terpusat) & `read.php` (Comic Reader)**
  - `comic.php`: Header + 4 kartu stats + tombol aksi & Folder Dropdown + Koleksi Dropdown + `My Note` + Pelacak Eksternal + carousel tengah `Komik Serupa` + 3 Tab *on-demand* (`Chapter` tanpa uploader + tombol `Pilih` Antrean, `Review` + Putusan Pembaca, `Komentar`) + layout Mobile (`# Detail Komik`, `Komentar`, `Review`).
  - `read.php`: Mode Scroll Vertikal (default) & Per Halaman, lebar gambar, navigasi prev/next & dropdown bab, mode Antrean (`?queue=1`), auto-save `reading_history`, komentar bab, banner iklan hanya di atas/bawah bab.

- [ ] **Step 4: Bangun `collections.php`, `community.php`, `user.php`, `contact.php`, `privacy.php`, `maintenance.php`, `404.php`**
  - `user.php`: mendukung `user.php?u=<username>` (Profil Pembaca publik: Banner, Avatar, 4 stats, `Iro XP`, `Gelar`, tab `Bookmark | Postingan | Komentar`), empty state login untuk Tamu, dan area pribadi User login (Edit Profil ringkas tanpa Bio/Social, Pustaka 6 folder, Riwayat Baca, Antrean 0/30, Koleksi Saya, Notifikasi).
  - `community.php`: Hybrid Desktop & Mobile, kategori `Semua / Pengumuman / Info Komik / Tanya / Teori / Rekomendasi / Umpan Balik & Bug / Umum`, detail thread + kartu komik tertaut + Polling + tombol Masuk untuk Tamu.

- [ ] **Step 5: Verifikasi sintaks PHP & validasi HTML5 pada seluruh halaman publik**
  Run: `php -l` pada semua file `.php` + uji HTTP render lewat server lokal Laragon/PHP built-in tanpa PHP Warning/Notice.

---

### Task 9: Panel Admin & Super Admin Terisolasi + Integrasi API Pelacak Eksternal

**Files:**
- Create: `Komik Iro/models/AdminSystemModel.php`
- Create: `Komik Iro/models/ExternalTrackerService.php`
- Create: `Komik Iro/assets/css/admin.css`
- Create: `Komik Iro/assets/js/admin.js`
- Create: `Komik Iro/admin/includes/admin_layout.php`
- Create: `Komik Iro/admin/{login.php, logout.php, index.php, comics.php, chapters.php, moderation.php, announcements.php, ads_banner.php, users.php, settings.php, api_tracker.php}`
- Create: `Komik Iro/tests/test_admin_tracker.php`

**Interfaces:**
- Consumes: `config/*`, `ComicModel`, `ChapterModel`, `CommunityModel`, `NotificationModel`.
- Produces:
  - `ExternalTrackerService`: `search(string $provider, string $query): array`, `fetchByIdOrUrl(string $provider, string $idOrUrl): array`, `mergeNonDestructive(array $existing, array $fetched, bool $overwrite = false): array` (provider: `anilist`, `mal` [Jikan v4], `mangaupdates` [v1], dengan cache file 15 menit dan timeout cURL aman).
  - `AdminSystemModel`: dashboard metrics, CRUD settings (Maintenance, Strip Info Darurat, Banner Atas/Bawah, Pop-Tab Ad ON/OFF/URL/Cooldown 3–5 menit, kanal darurat, provider API toggles/TTL), kelola akun Admin/User, moderasi komunitas/komentar/laporan/Contact Us, dan terbit Pengumuman oleh Super Admin.

- [ ] **Step 1: Tulis failing tests di `tests/test_admin_tracker.php`**
  Mencakup:
  - `test_admin_cannot_access_super_admin_actions()` *(Review Focus #3)*: role `admin` ditolak (403) pada aksi Pengumuman, Maintenance, Iklan, dan Manajemen User/Admin; role `super_admin` lolos.
  - `test_tracker_error_resilience_and_no_overwrite()` *(Review Focus #5)*: simulasi timeout/HTTP 429 menghasilkan array error terkendali; `mergeNonDestructive()` tidak menimpa `title`/`synopsis` Bahasa Indonesia yang sudah diisi kecuali `$overwrite = true`.

- [ ] **Step 2: Jalankan test untuk memastikan FAIL**
  Run: `php "Komik Iro/tests/run_tests.php" admin`
  Expected: FAIL.

- [ ] **Step 3: Implementasikan `AdminSystemModel.php`, `ExternalTrackerService.php`, dan seluruh halaman `admin/*`**
  - Pastikan `admin/*` tidak pernah merender script Pop-Tab Ad atau banner iklan, serta menyembunyikan menu Super Admin dari sidebar saat login sebagai `admin` biasa (plus proteksi server-side `require_admin(true)` di setiap file/aksi Super Admin).
  - `admin/chapters.php`: UI Drag & Drop multi-gambar dengan reorder preview + tab Upload `.zip` + tab Daftar URL gambar + auto-trigger `NotificationModel::notifyChapterPublished()`.

- [ ] **Step 4: Jalankan test admin & tracker**
  Run: `php "Komik Iro/tests/run_tests.php" admin`
  Expected: PASS.

---

### Task 10: Seed Data Katalog Legal, Verifikasi E2E Browser (Desktop & Mobile), Audit W3C & Paket Deploy

**Files:**
- Create: `Komik Iro/database/seed.sql`
- Create: `Komik Iro/uploads/seed/*` (cover & halaman bab komik contoh lokal legal/original SVG/WebP/PNG yang tajam & ringan)
- Create: `Komik Iro/Dockerfile`
- Create: `Komik Iro/docker-compose.yml`
- Create: `Komik Iro/docs/DEPLOY.md`

**Interfaces:**
- Produces: Katalog demo UAS siap pakai (≥ 25 judul komik `Safe` beragam genre/tipe/status agar Spotlight 10, Carousel 20, dan Latest Updates 25 langsung terisi penuh, akun demo Super Admin / Admin / User, contoh koleksi, thread komunitas + polling, review, dan komentar), plus panduan deploy cPanel/VPS/Docker & hasil verifikasi menyeluruh.

- [ ] **Step 1: Buat generator aset seed legal & `database/seed.sql`**
  Hasilkan cover dan halaman bab contoh lokal beresolusi rapi dan ringan (`uploads/seed/`), isi 27 `genres`, 9 `formats`, `tags`, 26+ komik `Safe`, puluhan bab + halaman, serta akun demo (`superadmin`, `admin`, `pembaca`) dengan password ter-hash aman.

- [ ] **Step 2: Jalankan seluruh suite automated test & PHP 7 compatibility check**
  Run: `php "Komik Iro/tests/run_tests.php" all` dan cek lint seluruh file `.php` (`php -l`) + audit grep nol penggunaan `mysql_*`, `<? `, `<%`, `match(`, atau tag penutup `?>` di file logika murni.
  Expected: 100% PASS, 0 error/warning.

- [ ] **Step 3: Verifikasi E2E langsung di Browser (Desktop 1440px & Mobile 390px)**
  Jalankan aplikasi di server lokal Apache/PHP (Laragon) lalu gunakan browser/DevTools untuk menguji & menangkap screenshot bukti:
  - Tamu: Home (transparan+sticky navbar, coverflow, hover sinopsis, klik tepi kanan geser carousel, 5 titik), Browse (filter `AND/OR`, 13 sort, List/Grid), Detail Komik (4 stats, `Komik Serupa`, tab `Chapter/Review/Komentar`), Reader (Long Strip & Single Page), Komunitas + Polling (prompt Login), Pustaka empty state, Theme Modal (Dark/Light + preset), Contact Us, Privacy Policy.
  - User: Register/Login modal, Home User (Followed/History/Recommended), Folder Status, Koleksi, `My Note`, Rating, Context Menu & Antrean 30 bab, Profil Pembaca (`Iro XP` & `Gelar`), Notifikasi dot.
  - Mobile (390px): Floating Bottom Nav auto-collapse saat scroll & expand kembali 2 detik diam, long-press context menu, Detail Komik Mobile.
  - Admin vs Super Admin: Login khusus, upload bab, tarik API tracker, tolak 403 akses Super Admin oleh Admin, Mode Maintenance 503, Strip Info Darurat, Pop-Tab Ad ON/OFF.
  - Validasi markup HTML5 (`0 errors / 0 warnings`) dan 0 console error JS.

- [ ] **Step 4: Siapkan `Dockerfile`, `docker-compose.yml`, `docs/DEPLOY.md`, dan bantu proses Deploy live**
  Sediakan paket siap upload untuk Shared Hosting cPanel/VPS serta panduan langkah demi langkah import SQL, konfigurasi `config/env.php`, dan verifikasi live URL setelah deploy.
