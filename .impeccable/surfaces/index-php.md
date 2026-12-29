---
version: 1
slug: "index-php"
primary_target: "index.php"
related_targets: ["browse.php","comic.php","read.php","collections.php","community.php","user.php"]
---

# Surface Brief — Iro Komik (Public Web App)

- **Scope:** Public web surfaces (`index.php`, `browse.php`, `comic.php`, `read.php`, `collections.php`, `community.php`, `user.php`, `contact.php`, `privacy.php`, `404.php`, `maintenance.php`) + shared styling (`assets/css/themes.css`, `assets/css/app.css`, `assets/css/mobile.css`).
- **Mode:** Operate (code-led).
- **Audience:** Pembaca komik Bahasa Indonesia di desktop dan ponsel (Tamu & Pengguna Terdaftar).
- **Job:** Menemukan pembaruan bab terbaru, menyaring katalog multi-taksonomi secara instan, menilai/mengulas/mengelola pustaka & antrean baca, dan membaca bab tanpa gangguan.
- **Benchmark:** Comix, MangaDex, dan Shinigami pada tingkat kerapian visual, tipografi, dan kecepatan setara AniList dan Manga Plus.
- **Constraints:** PHP 7.4–8.3 native, MySQL PDO, HTML5 valid W3C, gabungan CSS+JS gzip `< 51.200` byte, 12 preset tema tetap tersedia, seluruh label publik dalam Bahasa Indonesia natural (mempertahankan `Login`, `Chapter`, `Manga`/`Manhwa`/`Manhua`), tidak push ke GitHub sebelum review pengguna.

## Direction contract

- **THESIS:** Standar kategori situs baca komik modern yang dieksekusi dengan presisi penuh — menghilangkan palet slate-cyan AI generik, kotak statistik SaaS, dan ikon glyph teks demi antarmuka netral gelap/kertas hangat dengan aksen merah-koral logo `iro komik` yang menempatkan sampul dan bab komik sebagai pusat perhatian.
- **OWN-WORLD:** Permukaan arang netral gelap (`#111114` / `#17171c` / `#1d1d24`) dan kertas hangat pada mode terang (`#f4f3f0` / `#fbfaf8` / `#ffffff`) dipadukan aksen merah-koral bermerek (`#ff5c77` teks / `#d41e41` tombol solid pada Gelap, `#c9183c` pada Terang), tipografi self-hosted `Schibsted Grotesk` (display) + `Figtree` (UI/body), ikon SVG 1.8px seragam, permukaan browser bertema, serta bilah spesifikasi horizontal bersih menggantikan kartu metrik SaaS.
- **STORY:** Pembaca langsung mengenali identitas Iro Komik dari layar pertama, memindai Sorotan Utama dan pembaruan terbaru dalam hitungan detik, menyaring genre dengan satu klik, memeriksa detail/rating/bab tanpa kepadatan kotak, dan masuk ke halaman baca secara mulus di desktop maupun ponsel.
- **FIRST VIEWPORT:** Navbar transparan sticky (hamburger kiri logo, cari + tombol `Login` merah-koral di kanan) membingkai panggung Coverflow Top 10 dengan pusat fokus tinggi, lalu langsung bertransisi ke rak **Populer Pekan Ini** 5-kolom dan sidebar **Seri Tamat** tanpa penumpukan banner berlebih.
- **FORM:** Standar Kategori (Canon — `.impeccable/mocks/decision/canon.html`), dipilih pengguna dari kartu canon (pilihan standar kategori, disejajarkan dengan Comix, MangaDex, Shinigami pada level AniList/Manga Plus); `seed:322770d95f2e2c1c`.
- **FINISH:** "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
