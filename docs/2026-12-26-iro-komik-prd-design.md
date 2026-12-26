# PRD & Dokumen Desain — Iro Komik (v1 UAS & Fondasi v2)

- **Nama Produk:** Iro Komik
- **Tipe:** Website Baca Komik Bahasa Indonesia (Web App Responsif Desktop & Mobile)
- **Versi Dokumen:** 1.2 — Final Approved (2026-12-26)
- **Target v1:** Proyek UAS Pemrograman Web 2 (100% patuh materi [PHP7_1.pptx](../../Materi/PHP7_1.pptx), 3 kelompok peran + sub-role Super Admin, siap deploy publik)
- **Target v2 (Masa Depan):** Rombak skala besar (UI/UX, framework, bahasa pemrograman) dengan tetap memanfaatkan PRD, alur bisnis, dan struktur data dari dokumen ini
- **Alat Desain UI/UX:** Figcraft (MCP terhubung — wireframe & hi-fi mockup dibuat sebelum implementasi kode)

---

## 1. Executive Summary & Intent (The Why)

**Iro Komik** adalah platform web baca komik Bahasa Indonesia yang menggabungkan kejelasan katalog ala **Comix**, tata letak bersih dan fitur baca cepat ala **MangaDex**, serta interaktivitas ringan bergaya aplikasi mobile ala **Shinigami**.

Proyek ini memiliki dua tujuan yang berjalan beriringan:
1. **Kebutuhan Akademis & Deployment (Versi 1 / UAS):** Membangun web fungsional penuh dengan 3 peran utama (**Tamu**, **User**, dan **Admin** dengan pembagian **Admin** & **Super Admin**) menggunakan **PHP Native bergaya PHP 7**, **MySQL (`PDO`)**, dan **HTML5 valid W3C (`0 errors / 0 warnings`)**, sesuai seluruh kaidah materi kuliah Pemrograman Web 2, lalu men-deploy-nya agar dapat diakses langsung secara online.
2. **Kebutuhan Jangka Panjang (Versi 2):** Menjadikan Iro Komik sebagai proyek serius yang siap dikembangkan dan dirombak total ke depannya (termasuk potensi migrasi ke framework atau bahasa modern) tanpa harus mengulang perancangan fitur, alur pengguna, dan skema data dari awal.

---

## 2. Goals, Non-Goals, dan Anti-Goals

### 2.1 Goals (Target Keberhasilan)
- **Kepatuhan 100% Materi Kuliah (`PHP7_1.pptx`):** Menggunakan PHP Native bergaya PHP 7 (scalar type & return type declarations, `??`, `<=>`, full tag `<?php`, tanpa `?>` pada file logika murni, tanpa `mysql_*`, tanpa tag ASP/short tag), koneksi database `PDO` *prepared statements*, dan markup HTML5 valid W3C.
- **Sistem Peran Lengkap & Terisolasi:** Tamu, User (Login & Register), Admin (Editor & Moderator), dan Super Admin (Kontrol penuh + Pengumuman + Sistem + Iklan) dengan halaman login Admin terpisah dan terisolasi.
- **Ringan & Interaktif untuk Jaringan Indonesia:** Ukuran aset CSS + JS sangat kecil (tanpa framework JS/CSS raksasa), animasi GPU-accelerated murni CSS (`transform`, `opacity`), *lazy-loading* gambar, dan *on-demand fetch* pada tab Review/Komentar & Live Search.
- **Pengalaman Desktop & Mobile Teroptimasi:** Desktop terasa hidup (coverflow edge-hover, klik tepi kanan geser carousel, hover sinopsis, klik kanan context menu), sementara Mobile terasa seperti aplikasi native (floating bottom nav auto-collapse setelah scroll & muncul lagi setelah 2 detik diam, long-press context menu, tombol akses cepat).
- **Operasional Admin Efisien:** Tarik metadata komik dari API eksternal (**AniList**, **MyAnimeList/Jikan**, **MangaUpdates**) dan upload bab cepat lewat Multi-File Drag & Drop, Upload `.zip`, atau Daftar URL.
- **Siap Deploy:** Dapat dijalankan di Laragon, XAMPP, shared hosting PHP/MySQL, maupun VPS/Docker tanpa ketergantungan build step atau konfigurasi server yang rapuh.

### 2.2 Non-Goals (Eksplisit Dihapus / Di Luar Ruang Lingkup v1)
Fitur-fitur yang terlihat pada situs referensi namun **sengaja tidak dibuat di v1**:
- **Upload Chapter oleh User / Grup Scanlation:** Hanya Admin & Super Admin yang mengunggah komik dan bab. Kolom/filter nama uploader/grup pada daftar bab **dihapus**.
- **Halaman Settings User & Field Bio/Social Links:** Halaman Settings user, fitur Upload user, serta field Bio & Social Links pada Edit Profil **dihapus** di v1 agar profil fokus dan ringkas (Edit Profil cukup mencakup Avatar, Banner atas, Display Name, Username, Email, dan Password).
- **Upload Gambar pada Postingan Komunitas:** Tidak termasuk di v1 — postingan Komunitas fokus pada teks, tag spoiler, polling, dan tautan 1 komik dari katalog agar hemat ruang hosting.
- **Konten `Pornographic`:** Tidak digunakan — hanya mendukung 3 level rating konten (`Safe`, `Suggestive`, `Erotica`).
- **Elemen Home yang Dibuang:** Kotak *Announcements* besar di Home (diganti Hero Banner + Strip Info Darurat opsional), *User Collections* di bawah Home (diganti Banner Iklan Bawah), *Install PWA*, tab *Recently Added* di sidebar kanan, *Top 10 Uploaders*, *Latest Posts*, *Latest Reviews*, dan *Latest Comments* di sidebar Home.
- **Elemen Detail Komik & Komunitas yang Dibuang:** *Featured in Collections* di sidebar Detail Komik, *Sepuh Komik Ini*, *Edit History*, *Multi-Cover Gallery*, serta kanal *Premium / Diskusi-Elit* di Komunitas.
- **Integrasi Auth Eksternal & Anti-Bot Pihak Ketiga di v1:** *Continue with Google (OAuth)*, *Cloudflare Turnstile*, dan *Forgot Password via SMTP Email* ditunda ke v2 agar v1 tidak bergantung pada kunci API berbayar/eksternal saat demo UAS.

### 2.3 Anti-Goals (Kegagalan Meskipun Secara Teknis Jalan)
- Menggunakan ekstensi `mysql_*`, `short_open_tag`, atau membungkus kode dalam framework PHP/JS berat yang menyalahi materi PPT atau membuat HP RAM kecil lag.
- Menggabungkan halaman Detail Komik menjadi satu halaman scroll raksasa yang memuat ratusan komentar sekaligus saat baru dibuka.
- Membiarkan tautan login Admin muncul di halaman publik atau akun User biasa dapat masuk ke panel Admin.
- Menampilkan iklan di dalam Panel Admin atau menimpa gambar halaman komik saat sedang membaca.

---

## 3. Technical & Academic Constraints

### 3.1 Kepatuhan Materi `PHP7_1.pptx`
| Poin Materi PPT | Implementasi Wajib di v1 |
| :--- | :--- |
| PHP 7 Native + MySQL | PHP Native kompatibel **PHP 7.4 sampai PHP 8.3** (tanpa fitur PHP 8-only seperti `match`, named args, union types, constructor promotion) + MySQL/MariaDB. |
| Scalar Type & Return Type (Slide 5) | Seluruh fungsi pada `config/` dan `models/` mendeklarasikan tipe parameter & return (mis. `int`, `string`, `bool`, `array`, `?array`). |
| Operator Spaceship `<=>` (Slide 6) | Digunakan nyata pada fungsi pengurutan (mis. pengurutan nomor bab desimal seperti `10.5` vs `10`, skor, dan ranking). |
| Null Coalesce `??` (Slide 7) | Digunakan konsisten pada pembacaan `$_GET`, `$_POST`, `$_SESSION`, dan default konfigurasi. |
| Hapus `mysql_*`, pakai `mysqli`/`PDO` (Slide 8) | Wajib **`PDO`** dengan *prepared statements* dan mode error `PDO::ERRMODE_EXCEPTION` serta `PDO::ATTR_EMULATE_PREPARES => false`. |
| Tag PHP Penuh & Tanpa `?>` Penutup (Slide 12–13, 17) | Selalu gunakan `<?php`; file PHP murni (`config/`, `models/`, `api/`) tidak memakai tag penutup `?>`. Tidak memakai `<?`, `<% %>`, atau `<script language="php">`. |
| HTML5 Valid W3C `0 errors / 0 warnings` (Slide 18–20) | Setiap halaman publik dan admin dimulai dengan `<!doctype html>`, `<html lang="id">`, `<meta charset="utf-8">`, `<meta name="viewport">`, `<title>` dinamis, dan semantik HTML5 valid. |
| Komentar & Konfigurasi Server (Slide 14–16, 21) | Komentar ringkas standar PHP (`//`, `/* ... */`); path dan `BASE_URL` berbasis file konfigurasi agar bebas dipindah antara XAMPP, Laragon, custom `hosts`, dan server hosting. |

### 3.2 Environment & Keamanan
- **Lokal Saat Ini:** Windows + Laragon (`PHP 8.3.30`) + MySQL/MariaDB. Kode dijaga tetap kompatibel PHP 7.4+ agar aman jika diuji pada XAMPP PHP 7 dosen atau hosting PHP 7.4/8.x.
- **Keamanan Aplikasi:**
  - Password di-hash dengan `password_hash($pw, PASSWORD_DEFAULT)` dan diverifikasi dengan `password_verify()`.
  - Proteksi CSRF token pada seluruh form POST dan request `api/*.php` yang mengubah state.
  - Seluruh output user/database di-escape via helper `e(string $s): string` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
  - Session hardening: `session_regenerate_id(true)` saat login/logout, cookie `httponly`, `samesite=Lax`, `secure` otomatis saat HTTPS, serta pemisahan **total** antara sesi User (`$_SESSION['user']`) dan sesi Admin (`$_SESSION['admin']`). Halaman publik dan `api/*.php` hanya membaca `$_SESSION['user']`; seluruh aktivitas Admin/Super Admin (termasuk moderasi & pembuatan Pengumuman) dilakukan 100% dari dalam `admin/`.
  - Upload gambar/ZIP tervalidasi ketat (cek `finfo_file()` MIME asli `image/jpeg`, `image/png`, `image/webp`, batas ukuran file, rename file aman, dan proteksi *Zip-Slip* saat ekstrak `ZipArchive`).

---

## 4. Architecture Approaches Considered

Tiga pendekatan PHP Native dievaluasi sebelum menetapkan desain:

1. **Opsi 1 — PHP Native Modular + Endpoint JSON Ringan (`PDO` + Vanilla CSS/JS) [DIPILIH]**
   - Halaman utama berupa file `.php` langsung (`index.php`, `browse.php`, `comic.php`, `read.php`, `collections.php`, `community.php`, `user.php`, `contact.php`, `privacy.php`, dan folder terisolasi `admin/`).
   - Lapisan `config/`, `models/`, `includes/`, dan `api/` terpisah bersih.
   - Aksi mikro interaktif (live search, bookmark/folder, antrean baca, tab Review/Komentar on-demand, vote/polling, `My Note`, notifikasi, fetch API pelacak di Admin) memakai `api/*.php` mengembalikan JSON ringan tanpa reload halaman.
   - **Alasan Dipilih:** 100% sesuai materi PPT, tercepat dan paling hemat kuota di Indonesia (HTML langsung server-rendered + aksi tanpa kedip), bebas drama `mod_rewrite` saat deploy di hosting mana pun, serta memisahkan data/API sehingga siap direfaktor ke v2.
2. **Opsi 2 — PHP Native Klasik Full-Reload (Form POST Biasa)**
   - *Ditolak:* Setiap aksi kecil memaksa reload penuh halaman, terasa kaku, dan boros kuota pada koneksi lambat.
3. **Opsi 3 — PHP Native Custom Mini-MVC Router + Frontend SPA-Like**
   - *Ditolak:* Bergantung ketat pada `.htaccess` / `mod_rewrite` (rawan 404 lintas hosting/XAMPP), lebih berat untuk HP RAM kecil, dan menjauh dari keterbacaan langsung file `.php` pada materi kuliah.

### Struktur Direktori Target (`Komik Iro/`)
```text
Komik Iro/
├── config/
│   ├── env.php                  # Konfigurasi DB, BASE_URL, ADMIN_LOGIN_KEY (disesuaikan saat deploy)
│   ├── env.example.php          # Template konfigurasi aman untuk dokumentasi/git
│   ├── database.php             # Koneksi PDO singleton + helper query PHP 7
│   ├── auth.php                 # Guard role (Tamu, User, Admin, Super Admin) + CSRF + session
│   └── helpers.php              # Escape HTML, format waktu relatif ID, pagination, spaceship sort
├── models/                      # Lapisan akses data PHP 7 bertipe jelas (PDO prepared statements)
│   ├── ComicModel.php           # Home sections, coverflow, browse/filter, detail, rekomendasi, stats
│   ├── ChapterModel.php         # Daftar bab, halaman gambar, prev/next, upload & ekstrak ZIP
│   ├── UserLibraryModel.php     # Follow + status folder, reading history, antrean baca (maks 30), My Note
│   ├── CollectionModel.php      # Koleksi publik & pribadi, item, like, komposisi tipe/genre/tag
│   ├── ReviewCommentModel.php   # Review + verdict + helpful vote, komentar bertingkat + spoiler + vote
│   ├── CommunityModel.php       # Post forum, kategori, pin/lock, polling, vote
│   ├── NotificationModel.php    # Notifikasi bab baru & balasan komunitas, mark read
│   ├── AdminSystemModel.php     # Setting global, maintenance, strip darurat, iklan, laporan, contact, user/admin
│   └── ExternalTrackerService.php # PHP cURL adapter ke AniList GraphQL, Jikan (MAL), MangaUpdates
├── includes/
│   ├── head.php                 # <!doctype html>, <html lang="id">, anti-FOUC theme script, CSS
│   ├── navbar.php               # Navbar Desktop (transparan+sticky di Home, solid non-sticky di page lain)
│   ├── bottom_nav.php           # Floating bottom nav Mobile (auto-collapse + 2s expand + notif dot)
│   ├── footer.php               # Footer Iro Komik + link kanal eksternal darurat
│   ├── modals.php               # Modal Login/Register, Theme Picker (Dark/Light+12 preset), Report, Queue Picker
│   ├── ad_banner.php            # Renderer slot Banner Iklan Atas/Bawah + Pop-Tab config injector
│   └── comic_card.php           # Komponen kartu komik reusable (hover sinopsis + context menu data attrs)
├── api/                         # Endpoint JSON ringan (CSRF-verified untuk mutasi)
│   ├── auth.php                 # Login, Register, Logout (User only — menolak akun admin)
│   ├── search.php               # Live search cepat komik
│   ├── library.php              # Toggle follow/folder, notif bab, My Note, rating bintang
│   ├── queue.php                # Tambah/hapus/urut/ambil Antrean Baca (maks 30)
│   ├── comic_tabs.php           # On-demand loader untuk tab Chapter, Review, Komentar + submit aksi
│   ├── collections.php          # CRUD koleksi, add/remove komik, like koleksi
│   ├── community.php            # Vote post, vote polling, komentar thread
│   ├── notifications.php        # Ambil unread/list & mark as read
│   └── report.php               # Kirim laporan komik/bab
├── admin/                       # Area Admin & Super Admin terisolasi (tanpa link di publik)
│   ├── login.php                # Halaman login khusus Admin/Super Admin
│   ├── logout.php
│   ├── index.php                # Dashboard statistik & ringkasan operasional
│   ├── comics.php               # CRUD komik + tombol Tarik API (AniList/MAL/MangaUpdates)
│   ├── chapters.php             # Upload bab (Drag&Drop multi-file / ZIP / URL list) & kelola halaman
│   ├── moderation.php           # Moderasi Komunitas, Komentar, Laporan Komik, Pesan Contact Us
│   ├── announcements.php        # [Super Admin] Pengumuman komunitas & Strip Info Darurat Home
│   ├── ads_banner.php           # [Super Admin] Hero Banner Spotlight, Banner Iklan Atas/Bawah, Pop-Tab Config
│   ├── users.php                # [Super Admin] Kelola akun User & Admin (create/ban/role)
│   ├── settings.php             # [Super Admin] Mode Maintenance, kanal darurat, konfigurasi API
│   └── api_tracker.php          # Endpoint JSON Admin untuk tarik metadata AniList/Jikan/MangaUpdates
├── assets/
│   ├── css/
│   │   ├── themes.css           # CSS Variables untuk Dark/Light + 12 preset warna
│   │   ├── app.css              # Layout Desktop, komponen Comix/MangaDex/Shinigami, animasi ringan GPU
│   │   ├── mobile.css           # Floating bottom nav, responsive grid, mobile detail sheet
│   │   └── admin.css            # Styling panel Admin yang bersih & produktif
│   └── js/
│       ├── theme.js             # Pengelola Dark/Light & 12 preset + modal theme
│       ├── app.js               # Navbar scroll state, modal auth, live search, notif, pop-tab ad cooldown
│       ├── carousel.js          # Coverflow edge-hover, mouse wheel, klik tepi kanan geser, 5 dots, swipe
│       ├── context-queue.js     # Klik kanan (desktop) / long-press (mobile) & mode pilih chapter antrean
│       ├── comic-detail.js      # Tab Chapter/Review/Komentar on-demand, folder dropdown, My Note, rating
│       ├── reader.js            # Mode Scroll Vertikal / Per Halaman, keyboard nav, auto-save history, antrean
│       ├── mobile-nav.js        # Floating bottom nav auto-collapse saat scroll & expand setelah 2 detik diam
│       └── admin.js             # Drag & drop reorder multi-upload, ZIP preview, fetch API tracker
├── uploads/                     # Media terunggah (cover, avatar, banner, halaman bab, gambar iklan)
├── database/
│   ├── schema.sql               # DDL lengkap 25 tabel MySQL (utf8mb4, foreign keys, indexes)
│   └── seed.sql                 # Akun demo (Super Admin, Admin, User) + katalog komik contoh legal/original
├── index.php                    # Home (Tamu & User)
├── browse.php                   # Browse All Titles + Advanced Filters + List/Grid + I'm Feeling Lucky
├── comic.php                    # Detail Komik (Hybrid Desktop & Mobile)
├── read.php                     # Comic Reader (Long Strip & Single Page + Antrean)
├── collections.php              # Koleksi Publik & Detail Koleksi
├── community.php                # Komunitas (Feed + Kategori + Buat Post + Detail Thread & Polling)
├── user.php                     # Area Profil User (Edit Profil, Pustaka, Riwayat, Antrean, Koleksi, Notif)
├── contact.php                  # Contact Us
├── privacy.php                  # Privacy Policy (Bahasa Indonesia)
├── maintenance.php              # Halaman Mode Maintenance
└── 404.php                      # Halaman Tidak Ditemukan
```

---

## 5. User Personas & Role Permission Matrix

| Fitur / Akses | Tamu (Guest) | User (Login) | Admin (Editor/Mod) | Super Admin |
| :--- | :---: | :---: | :---: | :---: |
| Lihat Home, Browse, Detail Komik, Reader, Koleksi Publik, Komunitas, Contact Us, Privacy Policy | ✅ | ✅ | ✅ (via publik) | ✅ (via publik) |
| Ganti Theme (Dark/Light + 12 preset warna) | ✅ (local) | ✅ (local + sync) | ✅ | ✅ |
| Login & Register (Modal Publik) | ✅ | — | ❌ (ditolak di modal publik) | ❌ (ditolak di modal publik) |
| Section Home khusus (`New Chapters from Followed`, `Reading History`, `Recommended for You`) | ❌ | ✅ | — | — |
| Follow + Status Folder (`Membaca`, `Selesai`, `Ditangguhkan`, `Rencanakan`, `Dijatuhkan`, `Menabung Bab`), Bookmark, `My Note`, Rating, Notifikasi | ❌ (prompt Login) | ✅ | — | — |
| Antrean Baca (maks. 30 bab, via Klik Kanan/Long-Press/Tombol Pilih) | ❌ (prompt Login) | ✅ | — | — |
| Buat/Edit/Hapus Koleksi Pribadi (Publik/Privat) & Like Koleksi | ❌ (prompt Login) | ✅ | — | — |
| Buat Postingan Komunitas (Teks + Spoiler + Polling + Tautan Komik), Komentar, Ulasan, Vote, Ikut Polling, Lapor Komik | ❌ (prompt Login) | ✅ | ❌ (via Panel Admin saja) | ❌ (via Panel Admin saja) |
| Edit Profil (Avatar, Banner atas, Display Name, Username, Email, Password — perubahan Banner/Avatar/Nama otomatis tampil di Profil Pembaca publik) | ❌ | ✅ | — | — |
| Lihat Profil Pembaca Orang Lain (klik username di Komunitas/Komentar/Review/Koleksi → tampil `Iro XP`, `Gelar`, tab `Bookmark`, `Postingan`, `Komentar`) | ✅ | ✅ | ✅ (via publik) | ✅ (via publik) |
| Akses Halaman Login Admin Khusus (`admin/login.php`) | ❌ (tidak ada link publik) | ❌ (ditolak) | ✅ | ✅ |
| CRUD Komik, Genre/Tag/Format, Tarik Metadata API (`AniList`, `MAL`, `MangaUpdates`) | ❌ | ❌ | ✅ | ✅ |
| Upload & Kelola Bab + Halaman Gambar (Multi-file / ZIP / URL) | ❌ | ❌ | ✅ | ✅ |
| Moderasi Komunitas (edit/hapus/kunci thread non-Pengumuman), Komentar, Laporan, Pesan Contact Us — **semua dari Panel Admin** | ❌ | ❌ | ✅ | ✅ |
| Buat/Edit/Pin **Pengumuman** (dari Panel Admin → tampil di Komunitas) & Aktifkan **Strip Info Darurat** di Home | ❌ | ❌ | ❌ | ✅ |
| **Mode Maintenance**, **Hero Spotlight**, **Banner Iklan Atas/Bawah**, **Pop-Tab Ad Config** | ❌ | ❌ | ❌ | ✅ |
| Kelola Akun **Admin & User** (tambah/nonaktifkan Admin, ban User) & Pengaturan Global/API | ❌ | ❌ | ❌ | ✅ |

---

## 6. Spesifikasi Detail UI/UX & Fitur

### 6.1 Sistem Tema & Visual (Gaya Comix + MangaDex + Shinigami)
- **Palet Default (Dark — Main):** Latar gelap slate (`#13171b` / `#181d22`), permukaan kartu (`#1e252c`), teks utama putih lembut (`#edf2f7`), teks sekunder (`#94a3b8`), aksen utama **Cyan/Aqua** (`#5ce1e6` / `#67e8f9`).
- **Modal Theme Picker:** Diakses dari menu `☰` (Desktop) atau menu `Profil` (Mobile). Memiliki tab **Dark** & **Light** di atas, 12 preset warna (**Main, Dark, Midnight, Nord, Dusk, Plum, Rose, Mocha, Gruvbox, Moss, Forest, Deep Teal**) dengan preview mini-kartu, tombol **Reset theme**, dan tombol **Done**.
- **Anti-FOUC:** Script inline mini di `<head>` langsung menerapkan atribut `data-theme` dan `data-mode` dari `localStorage` sebelum render pertama.

### 6.2 Navigasi Global
- **Desktop Navbar:**
  - Kiri: `[ ☰ Garis 3 ]` tepat di sisi kiri `[ Logo + "Iro Komik" ]`. Icon gear/setting & chat ala Comix dihapus.
  - Kanan (Tamu): `[ 🔍 Search... ]` tepat di sebelah kiri `[ Log in ]`.
  - Kanan (User): `[ 🔍 Search... ]` `[ 🔔 Notif + titik unread ]` `[ Avatar ]`.
  - **Perilaku Scroll:**
    - Di **Home**: `position: fixed; top: 0;` — benar-benar **transparan** saat `scrollY === 0` di atas Coverflow/Hero, lalu berubah menjadi transparan gelap tipis + `backdrop-filter: blur(8px)` begitu mulai di-scroll.
    - Di **halaman selain Home**: `position: relative;` berlatar solid dan **tidak sticky** (ikut ter-scroll naik).
  - **Isi Menu Garis 3 (`☰`):** Tepat **4 item**: `Collections`, `Community`, `Browse all titles >`, dan `Theme (Dark / Light)`.
  - **Live Search Dropdown:** Saat mengetik ≥ 2 karakter, fetch `api/search.php` (debounced 250ms) menampilkan daftar hasil komik (cover, judul, tipe, bab terakhir, rating) + tombol bawah `Lihat semua hasil untuk "..." >` menuju `browse.php?q=...&sort=best_match`.
  - **Dropdown Avatar User:** Header (Avatar, Display Name, `@username`), diikuti `My Profile`, `Followed Titles`, `Read History`, `Collections`, `Notifications`, divider, `Sign out`.
  - **Popup Notifikasi (`🔔`):** Header jumlah unread + `✓ Tandai semua dibaca`, 2 tab (`Komik` dengan badge angka & `Komunitas`), daftar item (icon, judul, waktu & bab, thumbnail cover), tombol `Lihat semua notifikasi >`.
- **Mobile Navigation (≤ 768px):**
  - Top bar minimal (Logo Iro Komik + tombol cepat Login/Search ringan jika di top), sementara navigasi utama pindah ke **Floating Bottom Navigation Bar** bergaya pil melayang:
    - **4 Menu:** `Home`, `Search` (menuju Browse/Search), `Community`, dan `Profil` (dilengkapi **badge/titik notifikasi kecil** di samping icon Profil saat ada notifikasi belum dibaca).
    - **Auto-Collapse & 2-Detik Auto-Expand:** Saat user mulai melakukan scroll halaman, pill menyusut halus (CSS transform/width) menjadi **1 pill kecil berisi icon & label menu aktif saja**. Setelah **2 detik tanpa gerakan scroll**, pill otomatis mengembang halus kembali menampilkan **4 menu**.
    - **Menu Profil Mobile:** Menjadi hub fitur yang tidak ada di 3 tab lain (*Pustaka/Followed, Riwayat Baca, Antrean Baca, Koleksi, Notifikasi, Edit Profil, Theme Dark/Light, Contact Us, Privacy Policy, Masuk/Keluar*).

### 6.3 Halaman Home (Desktop & Mobile)
*(Catatan Desain Figcraft: Untuk Home Desktop akan dibuatkan **2 varian mockup side-by-side di Figcraft** terlebih dahulu — **Varian A: Hybrid 2-Kolom** vs **Varian B: Full Terpusat Single-Column** — agar pemilik proyek memilih 1 varian final sebelum implementasi kode `index.php`.)*
1. **Top Spotlight Coverflow Carousel (10 Judul):**
   - Menampilkan **10 judul** unggulan terbaik; kartu di tengah membesar dengan rating bintang & judul; kartu kiri-kanan lebih kecil dan sedikit meredup.
   - **Desktop:** Arahkan kursor ke zona tepi kanan/kiri → bergeser halus otomatis (*edge-hover auto-scroll*), plus tombol `< >` dan scroll mouse.
   - **Mobile:** Geser manual (*touch swipe* + `scroll-snap`).
2. **Strip Info Darurat (Opsional):** Hanya dirender bila Super Admin mengaktifkannya (dengan tombol tutup `[x]` per sesi).
3. **Konten Utama Home (Varian A: Kolom Kiri ~72% + Sidebar Kanan ~28% | Varian B: Full Single-Column Terpusat `max-width: 1240px`):**
   - Bar **Share** (FB, X, WA, Telegram, Copy Link) + **Banner Iklan Atas**.
   - *(Pada Varian B, **Browse by Genre** chip ditaruh sebagai baris pill rapi di area atas/tengah, dan **Complete Series** menjadi section carousel 20 judul tersendiri.)*
   - *(Khusus User Login — tepat di atas Most Recent Popular, masing-masing hingga **20 judul** scroll samping)*:
     - **New Chapters from Followed Comics (maks. 20 judul):** Bab baru dari komik yang di-follow (disembunyikan otomatis jika belum ada follow).
     - **Reading History (maks. 20 judul):** Komik terakhir dibaca + indikator progres (`Ch. 12 / 45`) (disembunyikan jika belum ada riwayat).
     - **Recommended for You (20 judul):** Query otomatis berdasarkan **top 3 genre yang paling sering dilihat & dibaca** oleh user (dari `comic_views_log` + `reading_history`), mengecualikan komik yang sudah ditandai *Selesai* atau *Dijatuhkan*; fallback ke komik populer bila user baru belum punya riwayat.
   - **Most Recent Popular (20 judul):** Carousel scroll samping dengan badge peringkat `#1`–`#20` (5 kartu tampil sekaligus di desktop).
   - **New / Komik Baru (20 judul):** Carousel scroll samping komik yang baru ditambahkan ke Iro Komik (menggantikan `Most Follows · New Comics` dan tab `Recently Added`).
   - **Latest Updates (25 judul per halaman):** Tab `Hot` / `New`, grid **5 kolom × 5 baris = 25 judul** di Desktop (ringan, rapi genap, tidak membebani memori/kuota; 2–3 kolom di Mobile) + pagination `< Previous / Next >` + link `Lihat selengkapnya →`.
   - **Banner Iklan Bawah:** Menggantikan *User Collections*.
4. **Sidebar Kanan (Khusus Varian A di Desktop; di Mobile / Varian B menyatu di alur tengah):**
   - **Complete Series:** Daftar vertikal komik tamat (thumbnail, tipe, judul, bab akhir, waktu) + tombol `Lihat selengkapnya >`.
   - **Browse by Genre:** Daftar chip genre bergaya SS 6 (hover/aktif border & teks cyan, klik langsung menuju `browse.php?genre=...`).
5. **Interaksi Carousel Section (Section 1–5):**
   - **Mobile:** Touch swipe horizontal.
   - **Desktop:** Mendukung **3 kontrol**: (a) scroll mouse wheel horizontal saat pointer berada di atas carousel, (b) **klik kartu pada sisi kanan tepi viewport otomatis menggeser carousel ke kanan** (bukan langsung membuka komik), dan (c) tombol panah `< >` + **indikator 5 titik** di bawah carousel.
   - **Hover Sinopsis (Desktop):** Mengarahkan kursor ke cover komik menampilkan overlay gelap dengan cuplikan sinopsis + tombol **`Baca`** & panah detail (`→`).

### 6.4 Browse All Titles (`browse.php`)
- Search bar + tombol **Advanced Filters** (lengkap sesuai referensi 9 dropdown Comix):
  - **`SORT BY` (13 opsi radio):** `Best match`, `Latest update`, `Recently added`, `Title (A–Z)`, `Title (Z–A)`, `Year (newest)`, `Year (oldest)`, `Highest rated`, `Most viewed · 7 days`, `Most viewed · 30 days`, `Most viewed · 90 days`, `Most viewed · all time`, `Most followed`.
  - **`CONTENT RATING` (3 checkbox — semua tampil & aktif default `Safe + 2`):** `Safe`, `Suggestive`, `Erotica` *(tanpa `Pornographic`)*.
  - **`TYPES` (multi-checkbox):** `Manga`, `Manhwa`, `Manhua`, `Other`.
  - **`GENRES`, `TAGS` & `FORMATS` (dropdown terpadu dengan toggle `MATCH: AND | OR`):**
    - Input `TAGS`: ketik tag lalu tekan `Enter` untuk menambahkan chip filter.
    - `GENRES` (27 pilihan): Action, Adult, Adventure, Boys Love, Comedy, Crime, Drama, Ecchi, Fantasy, Girls Love, Harem, Hentai, Historical, Horror, Isekai, Magical Girls, Mature, Mecha, Medical, Mystery, Philosophical, Psychological, Romance, Sci-Fi, Slice of Life, Smut, Sports, Superhero, Thriller, Tragedy, Wuxia.
    - `FORMATS` (9 pilihan): `4-Koma`, `Adaptation`, `Anthology`, `Award Winning`, `Doujinshi`, `Full Color`, `Long Strip`, `Oneshot`, `Web Comic`.
  - **`DEMOGRAPHIC` (multi-checkbox):** `Josei`, `Seinen`, `Shoujo`, `Shounen`.
  - **`RELEASE STATUS` (multi-checkbox):** `Releasing`, `Finished`, `On hiatus`, `Discontinued`, `Not yet released`.
  - **`CHAPTERS`:** `Min` – `Max` | **`RELEASE YEAR`:** `From` – `To`.
  - **`AUTHORS` & `ARTISTS`:** Dropdown dengan kotak ketik pencarian (`Type to search authors/artists...`).
  - Tombol **`Reset Filters`** & **`I'm Feeling Lucky`** (mengarahkan ke 1 komik acak dari database).
- Jumlah total hasil (`X judul`) + toggle **List View** (2 kolom detail + sinopsis) & **Grid View** (7 kolom desktop / 2–3 kolom mobile) + pagination angka.

### 6.4.1 Formula Skor, Ranking, Populer & Kebijakan Konten (Builder Calls)
- **Skala Rating Tunggal (0.0–10.0):** Semua kartu, Coverflow, Detail Komik, dan urutan `Highest rated` menampilkan skor skala **0.0–10.0** (1 desimal). Quick star rating User (`1–5` di `user_ratings`, maks. 1 per user/komik) dikonversi `× 2` saat digabung bersama skor ulasan (`1–10` di `reviews`, maks. 1 per user/komik) ke `comics.avg_rating`. Jika belum ada rating user (`rating_count = 0`), tampilkan `external_score` sebagai fallback bila tersedia.
- **Rumus `Rank`:** Dihitung dari skor komposit `(avg_rating * 10 + LOG10(views_count + 1) * 5 + followers_count * 0.2)` (diurutkan dengan operator spaceship `<=>` atau query SQL terindeks).
- **Rumus `Most Recent Popular` & `Latest Updates → Hot`:** `Most Recent Popular` menggunakan views terbanyak dalam **30 hari terakhir** dari `comic_views_log` (fallback ke `views_count` all-time jika data 30 hari masih sedikit). `Latest Updates → Hot` mengambil komik yang memiliki bab rilis dalam **14 hari terakhir** diurutkan berdasarkan views terbaru tertinggi.
- **Tampil Konten 3 Level:** Seluruh halaman publik menampilkan 3 level konten (`Safe`, `Suggestive`, `Erotica`) sesuai default Browse (`Safe + 2`) dengan badge label jelas; data seed awal untuk demo UAS seluruhnya menggunakan konten `Safe`.

### 6.5 Context Menu & Sistem Antrean Baca (Maks. 30 Bab)
- **Trigger Kartu Komik:** Klik kanan (Desktop) atau tekan lama ~500ms (Mobile) membuka menu mengambang:
  1. `Buka di tab baru`
  2. `Bookmark / Ikuti`
  3. `Tambah chapter terbaru ke Antrean`
  4. `Pilih Chapter Untuk Antrean...` (membuka modal daftar bab komik tersebut)
- **Trigger Daftar Chapter (Detail Komik):** Klik kanan (Desktop) / tekan lama (Mobile) pada item bab **atau** klik tombol **`☑ Pilih`** di samping kotak pencarian bab masuk ke **Mode Pilih Antrean**:
  - Checklist multi-bab + tombol cepat **`Pilih yang belum dibaca`**
  - Teks status: `Sisa tempat antrean: X dari 30 · urut dari chapter terlama`
  - Tombol aksi bawah: **`Tambah N chapter ke Antrean`**
- **Aturan Akses:** Khusus User login (jika Tamu memicu aksi Bookmark/Antrean, diarahkan ke modal Login). Daftar Antrean tampil sebagai tab di **Pustaka (`Bookmark | Riwayat | Antrean 0/30`)** dan terintegrasi di halaman Reader.

### 6.6 Halaman Detail Komik (`comic.php` — 100% Single-Column Terpusat)
- **Header & Info Utama (Desktop — Single-Column Terpusat `max-width: 1200px`):**
  - Cover kiri + tombol aksi utama tepat di bawah cover: **`Mulai Membaca` / `Lanjutkan Bab X`**, dropdown **`Bookmark / Pindah ke Folder`** (*Membaca, Selesai, Ditangguhkan, Rencanakan untuk Membaca, Dijatuhkan, Menabung Bab, Berhenti Mengikuti*), tombol **`Notif Bab (On/Off)`**, dan dropdown **`Tambahkan ke Koleksi`** (search koleksi + checkbox + `+ Buat koleksi baru`).
  - Sisi kanan header: Judul utama, tipe/status, **4 Kartu Statistik Ringkas** (`Rating`, `Bookmark`, `Views`, `Rank` — *tanpa Sepuh*), Author, Artist, Sinopsis (expandable), Judul Alternatif, `Beri Rating (1–5)`, tombol `Laporan` (modal Reason + Details maks 1000 karakter), tombol `Bagikan`, chip **Genre · Tag · Format · Demografi**, badge **Pelacak Eksternal (`AL`, `MAL`, `MU`)**, serta kotak **`My Note`** (catatan pribadi auto-save per user+komik).
- **Section Tengah — `Komik Serupa` (Carousel Horizontal, Desktop & Mobile):**
  - Diletakkan tepat di tengah di antara header komik dan tab bab (seperti gaya Shinigami SS 2): menampilkan carousel cover besar komik serupa berdasarkan irisan tertinggi pada `genre`, `tag`, dan `type` komik saat ini (mendukung interaksi carousel yang sama: scroll mouse / klik tepi kanan / `< >` / swipe mobile / hover sinopsis).
- **Area Konten Bawah (Desktop — Tab Terpisah & On-Demand, Single-Column Penuh):**
  - **3 Tab Utama:** `[ 📖 Chapter (N) ]` | `[ ✏️ Review (N) ]` | `[ 💬 Komentar (N) ]`
  - **Tab Chapter (default aktif):** Grid 2 kolom bersih (hanya nomor bab, judul bab opsional, waktu rilis, tanda sudah dibaca — **tanpa nama uploader/grup**), `Cari chapter...`, tombol `Pilih` (Antrean), urutkan `Terbaru / Terlama`, dan pagination.
  - **Tab Review (lazy-fetch via `api/comic_tabs.php`):** Ringkasan **Statistik / Putusan Pembaca** yang mudah dibaca di bagian atas tab (persentase rekomendasi positif + bar visual Direkomendasikan/Campuran/Tidak + distribusi rating 1–10), diikuti filter `Semua / Direkomendasikan / Campuran / Tidak disarankan`, sort `Paling membantu / Terbaru`, kartu review (verdict, skor /10, tag pujian, tombol `Helpful? Ya/Tidak`), dan form tulis/edit review untuk User login.
  - **Tab Komentar (lazy-fetch via `api/comic_tabs.php`):** Kotak tulis komentar (User login; Tamu lihat tombol Masuk), sort `Terbaik / Terbaru / Terlama`, komentar bertingkat (reply), tag spoiler (`||...||`), dan like/dislike.
- **Layout Mobile Detail Komik:**
  - Cover di tengah atas + Judul + Tipe/Status + **4 Kartu Statistik** (`Rating`, `Bookmark`, `Views`, `Rank`) + grid tombol aksi (`Mulai baca`, `Notif`, `Bookmark`, `Beri Rating`) + sinopsis singkat + 3 tombol pintas **`# Detail Komik`** (membuka panel/modal metadata lengkap, koleksi, My Note, pelacak), **`💬 Komentar`**, dan **`👁 Review`**, diikuti carousel **`Komik Serupa`** di tengah dan daftar **Chapter** langsung di bawahnya.

### 6.7 Halaman Baca Komik / Reader (`read.php`)
- Bar atas: `← Judul Komik`, tombol `<` (Bab Sebelumnya), dropdown pilih bab, tombol `>` (Bab Berikutnya), tombol pengaturan **Mode Baca** (*Scroll Vertikal / Long Strip* [default] vs *Per Halaman / Single Page*, pilihan lebar gambar: *Pas Layar / Sedang / Penuh*).
- Jika dibuka dalam mode **Antrean (`?queue=1`)**, tampil bar kecil `Antrean: X tersisa` dan tombol selesai bab otomatis menandai bab selesai dari antrean lalu membuka bab berikutnya di antrean.
- Semua gambar halaman menggunakan `loading="lazy"` & `decoding="async"`.
- Saat User login membuka bab → otomatis update `reading_history`, menandai bab sudah dibaca, dan mencatat `comic_views_log` (throttled per sesi agar tidak menggelembungkan views).
- Navigasi bawah (`← Bab Sebelumnya` / `Bab Berikutnya →`) + section **Komentar khusus Bab** (*on-demand* atau ringkas).
- Banner iklan hanya di atas dan bawah halaman baca (tidak pernah menutupi gambar komik).

### 6.8 Koleksi (`collections.php`) & Komunitas (`community.php`)
- **Koleksi:**
  - Halaman **Koleksi Publik** (dapat diakses Tamu & User dari menu `☰` → `Collections`) dengan pencarian, filter, dan jumlah like.
  - Halaman **Detail Koleksi:** Header judul, pembuat, jumlah judul, tombol Like & Edit (pemilik), ringkasan komposisi (`Tipe`, `Genre Utama`, `Tag Utama`), filter & toggle Grid/List komik, dan komentar koleksi.
- **Komunitas (Hybrid Desktop & Mobile):**
  - Kategori: `Semua`, `Pengumuman` *(khusus dibuat & di-pin oleh Super Admin dari Panel Admin)*, `Info Komik`, `Tanya`, `Teori`, `Rekomendasi`, `Umpan Balik & Bug`, `Umum`.
  - **Isi Postingan:** Mendukung **Teks**, **Tag Spoiler (`||...||`)**, **Polling opsional**, dan **Tautan 1 Komik dari katalog** (opsional — tampil sebagai kartu mini komik di dalam post; tanpa upload gambar di v1 agar ringan).
  - **Desktop:** Sidebar kategori kiri + kartu pintas kanal ringkas di atas + daftar thread (upvote/downvote, badge `Disematkan`/`Terkunci`/`Polling`, penulis [teks non-klik], waktu, jumlah komentar) + search + sort (`Panas / Baru / Terbaik`) + `+ Postingan baru`.
  - **Mobile:** Chip kategori swipe horizontal di atas + search/sort ringkas + kartu thread + tombol `+ Post`.
  - **Detail Thread:** Isi post + kartu komik tertaut (jika ada) + **Polling** (opsi pilihan, grafik hasil tampil setelah memilih) + komentar bertingkat. Tamu bisa membaca post & melihat opsi polling, namun tombol Vote / Pilih Polling / Komentar menampilkan **`Masuk untuk ...`** yang membuka Modal Login.
- **Pemicu Notifikasi (Tab `Komik` & Tab `Komunitas` + Indikator Titik Unread):**
  - Baik notifikasi **Komik** (utama: update bab baru dari komik yang diikuti dengan `notify_enabled = 1`) maupun **Komunitas** (balasan komentar/thread, like koleksi, dan Pengumuman baru Super Admin via `announcement_reads`) sama-sama menyalakan **titik indikator unread** pada icon `🔔` (Desktop) dan pada icon **Profil** di Floating Bottom Nav (Mobile).

### 6.9 Area Profil Pembaca & Pustaka User (`user.php` — Single-Column Terpusat)
- **Tampilan Profil Pembaca Orang Lain (`user.php?u=<username>` — dapat diklik dari Komunitas, Komentar, Review, dan Koleksi):**
  - Header: **Banner Profil atas + Avatar + Display Name + `@username` + Tanggal Gabung** (otomatis mengikuti perubahan yang dilakukan pemilik akun di Edit Profil).
  - **4 Kartu Statistik:** `Riwayat` (total bab dibaca), `Bookmark`, `Review`, `Komentar`.
  - **Sistem Gamifikasi Orisinal Iro Komik:**
    - **`Iro XP`:** Bar progres poin & peringkat pembaca (*Sketsa → Garis → Tinta → Warna → Spektrum → Maestro Iro*) yang bertambah otomatis saat membaca bab, menulis review, berkomentar, dan membuat postingan komunitas.
    - **`Gelar`:** Deretan badge pencapaian yang otomatis terbuka berdasarkan aktivitas (*Pembaca Awal, Penjaga Arsip, Pengulas Tajam, Suara Komunitas, Maraton 50/100 Bab, Pecinta Manhwa/Manga*, dll.).
  - **3 Tab Publik:** **`Bookmark`** (grid 2 kolom kartu komik publik dengan rank, bookmark, rating, cuplikan sinopsis, & chapter terakhir), **`Postingan`** (semua postingan user di Komunitas), dan **`Komentar`** (riwayat komentar user).
- **Area Pribadi User (`user.php` — Pemilik Akun Sendiri):**
  - Jika diakses **Tamu** tanpa parameter `?u=` → tampil halaman kosong bersih: icon + *"Masuk untuk melihat library — Masuk untuk mengakses bookmark, riwayat, dan antrean baca kamu."* + tombol **`Masuk`** (berlaku di Desktop & Mobile).
  - Jika diakses **User Login**, menampilkan profil pribadinya (termasuk `Iro XP` & `Gelar`) ditambah tab/menu privat:
    1. **Edit Profil** (Upload Avatar ≤ 1MB, Upload Banner atas ≤ 3MB, Display Name, Username, Email, Ubah Password — *tanpa Bio & Social Links*).
    2. **Pustaka / Judul yang Diikuti** (Sub-tab folder: `Semua`, `Menabung Bab`, `Membaca`, `Selesai`, `Ditangguhkan`, `Rencanakan`, `Dijatuhkan` + cari, sort, Grid/List).
    3. **Riwayat Baca** (Grid 2 kolom dengan progres `Ch. X / Y`, waktu terakhir baca, lingkaran `%` atau centang `✓` + pagination).
    4. **Antrean Baca (`X / 30`)** (Daftar bab antrean berurutan, tombol `Mulai Baca Antrean`, hapus satuan, bersihkan semua).
    5. **Koleksi Saya** (`+ Koleksi baru`, tab `Milik Saya` & `Disukai`, edit/hapus, preview 4 cover).
    6. **Notifikasi** (Tab `Komik` & `Komunitas`, filter `Semua / Belum dibaca`, `Tandai semua dibaca`).

### 6.10 Sistem Iklan & Monetisasi (Kontrol Super Admin)
- **Banner Iklan Atas & Bawah:** Tersedia di seluruh halaman publik (Home, Browse, Detail Komik, Reader atas/bawah, Collections, Community, Contact, Privacy). Super Admin dapat mengunggah gambar banner + URL tujuan + teks alt, atau menonaktifkannya.
- **Pop-Tab Ad Transparan (Cooldown 3–5 Menit):**
  - Dikonfigurasi oleh Super Admin: saklar **Aktif/Nonaktif**, **URL tujuan iklan**, dan **interval cooldown** (default **4 menit**, rentang 3–5 menit).
  - Mekanisme client-side ringan: menyimpan timestamp klik terakhir di `localStorage`. Bila cooldown habis, klik pertama pengguna pada area halaman publik membuka 1 tab baru (`window.open(adUrl, '_blank', 'noopener,noreferrer')`) sambil tetap mempertahankan halaman baca, lalu mengunci kembali selama durasi cooldown.
  - **Otomatis nonaktif** di seluruh rute `admin/*` dan dapat dimatikan dalam 1 klik saat demo UAS.

### 6.11 Halaman Statis & Penanganan Down/Maintenance
- **Contact Us (`contact.php`):** Form Email, Subject, Message (maks. 1000 karakter) → tersimpan ke tabel `contact_messages` untuk ditinjau Admin.
- **Privacy Policy (`privacy.php`):** Kebijakan privasi Iro Komik dalam Bahasa Indonesia + tautan ke Contact Us.
- **Mode Maintenance (`maintenance.php`):** Saat diaktifkan Super Admin, seluruh halaman publik (selain `admin/*`) mengembalikan HTTP `503 Service Unavailable` dengan halaman info perbaikan yang bersih berisi pesan, estimasi selesai, dan tautan kanal eksternal darurat (**Telegram / Discord / Instagram**). Link kanal eksternal tersebut juga selalu terpasang di **Footer** sebagai cadangan jika server mati total.

### 6.12 Panel Admin & Super Admin (`admin/`)
- **Login Khusus Terisolasi (`admin/login.php`):** Tanpa tautan di halaman publik; opsional dapat memerlukan parameter kunci akses jika dikonfigurasi di `config/env.php`; menolak akun ber-role `user`; menyimpan sesi pada namespace terpisah `$_SESSION['admin']`.
- **Modul untuk Admin & Super Admin:**
  - **Dashboard:** Kartu ringkasan total komik, total bab, total user, total views, laporan terbuka, pesan Contact Us belum dibaca.
  - **Kelola Komik + Integrasi API Pelacak Eksternal:** Form tambah/edit/hapus komik (judul, slug, alt titles, cover upload, tipe, status [`releasing`, `finished`, `hiatus`, `discontinued`, `not_yet_released`], tahun, rating konten [`safe`, `suggestive`, `erotica`], demografi, author, artist, sinopsis, genre, tag, format, dan daftar pelacak eksternal di tabel `comic_trackers`).
    - **Alur Tarik API (`AniList GraphQL`, `Jikan/MAL`, `MangaUpdates`):** Admin dapat mencari berdasarkan judul (memilih dari daftar hasil) **atau** menempel langsung ID/URL provider. Hasil tarik API secara default **hanya mengisi field yang masih kosong** (dengan opsi tombol *"Timpa Field"*) agar judul/sinopsis Bahasa Indonesia yang sudah ditulis manual tidak hilang. Cover dapat dipilih simpan lokal ke `uploads/covers/` atau simpan URL; genre/tag dicocokkan otomatis ke master katalog (mencegah duplikasi campuran bahasa).
  - **Upload & Kelola Bab Efisien:**
    1. *Mode 1 — Multi-File Drag & Drop:* Pilih/tarik puluhan gambar halaman sekaligus, urut otomatis (`natsort`), preview urutan dengan kemampuan geser ulang & hapus sebelum simpan.
    2. *Mode 2 — Upload 1 File `.zip`:* PHP `ZipArchive` memvalidasi path (anti Zip-Slip) dan mengekstrak hanya file gambar valid (`jpg/jpeg/png/webp`) dengan pengurutan natural.
    3. *Mode 3 — Daftar URL Gambar:* 1 URL per baris (sangat hemat storage).
    - Saat bab dipublikasikan → otomatis mengirim notifikasi ke semua User yang mengikuti komik tersebut dengan status `notify_enabled = 1`.
  - **Moderasi (100% dari Panel Admin):** Kelola thread Komunitas (non-Pengumuman: edit, kunci, hapus), moderasi komentar, tindak lanjuti Laporan Komik/Bab (`open` → `resolved`/`dismissed`), baca & tandai pesan Contact Us.
- **Modul Eksklusif Super Admin:**
  - **Pengumuman (100% dari Panel Admin):** Buat/edit/sematkan thread kategori `Pengumuman` (yang tampil di Komunitas publik & memicu notifikasi `Komunitas` via `announcement_reads`) + aktifkan/ubah **Strip Info Darurat** di Home.
  - **Hero Banner & Iklan:** Pilih komik unggulan Coverflow Spotlight, kelola Banner Iklan Atas/Bawah, dan atur Pop-Tab Ad (ON/OFF, URL, Cooldown 3–5 menit).
  - **Kelola User & Staf Admin:** Tambah akun Admin baru, ubah status aktif/ban User maupun Admin.
  - **Pengaturan Sistem & API:** Saklar **Mode Maintenance** + pesan & estimasi, link kanal info eksternal (Telegram/Discord/Instagram), pengaturan dasar situs, serta toggle aktif/nonaktif provider API pelacak (`AniList`, `Jikan/MAL`, `MangaUpdates`) & durasi cache TTL (default memakai API publik gratis tanpa API key).

---

## 7. Skema Database Konseptual (MySQL `utf8mb4`)

Seluruh tabel memakai engine `InnoDB`, charset `utf8mb4_unicode_ci`, foreign key cascade yang tepat, dan index pada kolom pencarian/sorting utama:

1. **`users`**: `id`, `username` (UNIQUE), `display_name`, `email` (UNIQUE), `password_hash`, `role` (`user`, `admin`, `super_admin`), `avatar_path`, `banner_path`, `iro_xp` (`INT DEFAULT 0`), `status` (`active`, `banned`), `created_at`, `updated_at` + **`user_titles`** (`id`, `user_id`, `code`, `label`, `tier`, `unlocked_at` — menyimpan `Gelar` pembaca).
2. **`genres`**: `id`, `name` (UNIQUE), `slug` (UNIQUE) *(27 genre standar Browse)*.
3. **`tags`**: `id`, `name` (UNIQUE), `slug` (UNIQUE).
4. **`formats`**: `id`, `name` (UNIQUE), `slug` (UNIQUE) *(9 format: 4-Koma, Adaptation, Anthology, Award Winning, Doujinshi, Full Color, Long Strip, Oneshot, Web Comic)*.
5. **`comics`**: `id`, `slug` (UNIQUE), `title`, `alt_titles`, `synopsis`, `cover_path`, `type` (`manga`, `manhwa`, `manhua`, `other`), `status` (`releasing`, `finished`, `hiatus`, `discontinued`, `not_yet_released`), `content_rating` (`safe`, `suggestive`, `erotica`), `demographic` (`shounen`, `seinen`, `shoujo`, `josei`, `none`), `release_year`, `author`, `artist`, `views_count`, `followers_count`, `avg_rating` (`DECIMAL(4,2)` skala 0–10), `rating_count`, `external_score` (`DECIMAL(4,2)`), `is_featured_hero`, `hero_order`, `created_by`, `created_at`, `updated_at`.
6. **`comic_genres`** (`comic_id`, `genre_id`), **`comic_tags`** (`comic_id`, `tag_id`), **`comic_formats`** (`comic_id`, `format_id`), dan **`comic_trackers`** (`id`, `comic_id`, `provider` [`anilist`, `mal`, `mangaupdates`, `mangadex`, `other`], `external_id`, `external_url`, `external_score`, UNIQUE `(comic_id, provider)`).
7. **`chapters`**: `id`, `comic_id`, `chapter_number` (`DECIMAL(8,2)` untuk mendukung bab `.5`), `title`, `views_count`, `published_at`, `created_by`.
8. **`chapter_pages`**: `id`, `chapter_id`, `page_number`, `image_source_type` (`local`, `url`), `image_path`.
9. **`user_follows`**: `user_id`, `comic_id`, `folder_status` (`reading`, `completed`, `on_hold`, `plan_to_read`, `dropped`, `marinating`), `notify_enabled` (`TINYINT(1)`), `updated_at`.
10. **`user_ratings`**: `user_id`, `comic_id`, `score` (`TINYINT`, 1–5), `updated_at`.
11. **`reading_history`**: `id`, `user_id`, `comic_id`, `chapter_id`, `last_page`, `is_completed`, `read_at`.
12. **`reading_queue`**: `id`, `user_id`, `comic_id`, `chapter_id`, `position`, `added_at` *(dibatasi maks 30 baris per `user_id` di lapisan model)*.
13. **`user_comic_notes`**: `user_id`, `comic_id`, `note_text`, `updated_at`.
14. **`comic_views_log`**: `id`, `user_id` (NULL untuk tamu), `comic_id`, `viewed_at` *(index `(comic_id, viewed_at)` dan `(user_id, viewed_at)` untuk analitik `Most viewed · 7/30/90 days` dan `Recommended for You`)*.
15. **`collections`**, **`collection_items`** (`collection_id`, `comic_id`, `position`), **`collection_likes`** (`collection_id`, `user_id`).
16. **`reviews`** (`id`, `user_id`, `comic_id`, UNIQUE `(user_id, comic_id)`, `verdict` [`recommended`, `mixed`, `not_recommended`], `score` [`TINYINT` 1–10], `body`, `praise_tags`, `is_spoiler`, `helpful_yes`, `helpful_no`, `created_at`) & **`review_votes`**.
17. **`comments`** (`id`, `user_id`, `target_type` [`comic`, `chapter`, `collection`, `post`], `target_id`, `parent_id`, `body`, `has_spoiler`, `likes_count`, `dislikes_count`, `created_at`) & **`comment_votes`**.
18. **`community_posts`** (`id`, `user_id`, `comic_id` [NULLable FK ke `comics` untuk tautan komik], `category` [`announcement`, `comic_info`, `question`, `theory`, `recommendation`, `feedback`, `general`], `title`, `body`, `is_pinned`, `is_locked`, `upvotes_count`, `comments_count`, `created_at`), **`community_post_votes`**, **`community_polls`**, **`community_poll_options`**, **`community_poll_votes`**.
19. **`notifications`**: `id`, `user_id`, `type` (`comic`, `community`), `title`, `subtitle`, `link_url`, `thumbnail_path`, `is_read`, `created_at` + **`announcement_reads`** (`post_id`, `user_id`, `read_at`) untuk status baca Pengumuman global.
20. **`reports`**: `id`, `user_id`, `comic_id`, `chapter_id` (NULLable), `reason`, `details`, `status` (`open`, `resolved`, `dismissed`), `handled_by`, `created_at`.
21. **`contact_messages`**: `id`, `email`, `subject`, `message`, `status` (`unread`, `read`, `replied`), `created_at`.
22. **`site_settings`**: `setting_key` (PK), `setting_value` — menyimpan config Mode Maintenance, Strip Info Darurat, Banner Iklan Atas/Bawah, Pop-Tab Ad (enabled, url, cooldown_minutes), dan tautan sosial darurat.

---

## 8. User Stories & Acceptance Criteria Utama

1. **Tamu Menjelajah & Membaca Komik:**
   - *As a Tamu*, saya dapat membuka Home, melihat Spotlight Coverflow, mencari komik cepat di navbar, menyaring komik di Browse (List/Grid), membuka detail komik, dan membaca bab di Reader tanpa login.
   - *AC:* Semua halaman terbuka dengan HTML5 valid (`0 errors / 0 warnings`); tombol aksi khusus User (Ikuti, Koleksi, Komentar, Vote, Pustaka) menampilkan ajakan/modal Login dengan jelas.
2. **User Mengelola Perpustakaan, Antrean & Rekomendasi Personal:**
   - *As a User*, setelah register/login, saya dapat memindahkan komik ke folder status baca, membuat koleksi, menulis `My Note`, mengantrekan hingga 30 bab lewat klik kanan/tekan lama/tombol Pilih, melihat riwayat baca, menerima notifikasi bab baru, dan mendapat rekomendasi sesuai genre yang paling sering saya baca.
   - *AC:* Progres baca tersimpan otomatis saat membuka bab; `Recommended for You` berubah sesuai genre yang dominan pada riwayat baca/view user; batas 30 antrean ditegakkan di backend & UI.
3. **Admin Mengelola Katalog & Moderasi Tanpa Akses Pengumuman:**
   - *As an Admin*, saya masuk lewat halaman login khusus, menarik metadata komik dari AniList/MAL/MangaUpdates, mengunggah 1 bab komik berisi puluhan gambar sekaligus (drag & drop / ZIP / URL), dan menangani laporan serta pesan Contact Us, namun tidak dapat mengakses menu Pengumuman, Iklan, Maintenance, atau Manajemen Admin.
   - *AC:* Akses langsung ke rute Super Admin oleh role `admin` ditolak (HTTP 403); publikasi bab baru otomatis menghasilkan notifikasi bagi follower.
4. **Super Admin Mengendalikan Operasional Situs:**
   - *As a Super Admin*, saya dapat menerbitkan Pengumuman di Komunitas, menyalakan/mematikan Strip Info Darurat di Home, mengaktifkan Mode Maintenance, mengatur slot Banner & Pop-Tab Ad (cooldown 3–5 menit), dan mengelola akun Admin/User.
   - *AC:* Mode Maintenance memblokir akses publik (HTTP 503) sambil tetap menjaga Panel Admin dapat diakses; perubahan cooldown/ON-OFF Pop-Tab Ad langsung berlaku di sisi pengunjung.

---

## 9. Success Metrics & Target Performa

- **Kepatuhan Akademis:** 100% bebas fitur terhapus PHP 7, 100% query memakai `PDO` *prepared statements*, validasi HTML5 W3C `0 errors / 0 warnings` pada seluruh halaman utama.
- **Performa Jaringan Indonesia:** Total payload CSS + JS utama < 50 KB (gzip), gambar memakai `loading="lazy"`, waktu render awal (FCP) < 1.5 detik pada simulasi Fast 3G/4G.
- **Fungsionalitas End-to-End:** Seluruh alur Tamu, User, Admin, Super Admin, Desktop, dan Mobile berjalan tanpa error PHP warning/notice maupun console error JS, baik di Laragon lokal maupun di server deploy.

---

## 10. Strategi Desain UI/UX (Figcraft), Deployment & Roadmap Versi 2

### 10.1 Alur Desain di Figcraft (Sebelum Coding)
Setelah dokumen ini disetujui dan rencana kerja dibuat, desain UI/UX akan disusun di **Figcraft** terlebih dahulu mencakup:
- Design System Tokens (warna Dark/Light + aksen Cyan, tipografi, radius, elevasi, komponen kartu/tombol/modal)
- Layar Desktop inti: Home (Tamu & User), Browse (Grid & List), Detail Komik (dengan Tab Chapter/Review/Komentar), Reader, Komunitas, Area Profil User, dan Dashboard Admin
- Layar Mobile inti: Home + Floating Bottom Nav (normal & collapsed), Detail Komik Mobile, Context Menu & Mode Pilih Antrean

### 10.2 Strategi Deployment v1 (Rekomendasi Utama)
- **Target Rekomendasi #1 — Shared Hosting PHP/MySQL (cPanel / DirectAdmin) atau VPS Apache + MySQL:** Paling ideal dan stabil untuk v1 PHP Native karena mendukung penuh `PDO`, penyimpanan lokal persisten di `uploads/`, `ZipArchive` untuk upload bab `.zip`, dan PHP `cURL` keluar ke AniList/Jikan/MangaUpdates tanpa terkena pembatasan hosting gratis.
- **Target Cadangan / Gratis — Container Docker (Apache + PHP 7.4/8.x + MySQL + Persistent Volume):** Disertakan `Dockerfile` + `docker-compose.yml` siap pakai (bisa dipakai di VPS atau PaaS ber-volume), sekaligus fitur upload bab mode **Daftar URL Gambar** & input manual pelacak sebagai jaring pengaman jika suatu saat dicoba di hosting dengan kuota disk atau `cURL` terbatas.
- **Langkah Deploy Ringkas:**
  1. Import `database/schema.sql` dan `database/seed.sql` (berisi akun demo Super Admin, Admin, User + katalog komik contoh `Safe` dengan aset gambar lokal legal/original).
  2. Salin `config/env.example.php` → `config/env.php` lalu isi kredensial MySQL dan `BASE_URL`.
  3. Pastikan folder `uploads/` memiliki izin tulis (`755`/`775`).

### 10.3 Peta Migrasi Menuju Versi 2 (Rombak Total)
- Skema MySQL 21 kelompok tabel yang ternormalisasi dan kontrak JSON `api/*.php` menjadi fondasi langsung apabila v2 bermigrasi ke framework modern (mis. Next.js + Laravel/Go/Node).
- Backlog v2 yang sudah disiapkan tempatnya: Login Google OAuth, Cloudflare Turnstile, Reset Password via SMTP/Resend, Object Storage + CDN (Cloudflare R2/S3) untuk ribuan chapter, PWA offline reader, dan notifikasi realtime.

---

## 11. What's Left to the Builder (Keputusan Teknis Implementer)

Hal-hal berikut dibebaskan kepada implementer selama tetap menjaga semua batasan di atas:
- Detail struktur penamaan class CSS, breakpoint minor di antara Desktop (>1024px), Tablet (768–1024px), dan Mobile (<768px), serta optimasi index komposit SQL.
- Mekanisme cache ringan di sisi PHP (mis. cache file sementara 15 menit untuk hasil fetch API AniList/Jikan/MangaUpdates agar tidak terkena rate limit).
- Desain ilustrasi placeholder/seed komik contoh Bahasa Indonesia untuk pengisian awal katalog demo UAS (menggunakan cover & halaman komik contoh yang bersih dan legal).
- Konfigurasi detail pagination per halaman (default diusulkan: 20–24 komik di Browse, 20 bab di Detail Komik, 15 thread di Komunitas).
