# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Pembaca komik Bahasa Indonesia (pelajar, mahasiswa, pekerja muda) yang menjelajah katalog dan membaca manga, manhwa, serta manhua secara rutin di desktop maupun ponsel (sering pada jaringan seluler Indonesia yang tidak selalu kencang). Pengguna terbagi dalam tiga peran operasional: Tamu (baca & jelajah tanpa akun), Pengguna Terdaftar (pustaka diikuti, riwayat baca, antrean bab, rating, ulasan, komentar, koleksi, komunitas, dan gelar/XP), serta Admin/Super Admin (panel terisolasi untuk pengelolaan katalog, unggah bab, moderasi, dan pengaturan situs).

## Product Purpose

Menyediakan platform baca komik Bahasa Indonesia yang cepat, rapi, ringan, dan nyaman digunakan sehari-hari lintas desktop dan mobile, sekaligus memenuhi seluruh syarat teknis proyek UAS Pemrograman Web 2 (PHP Native 7.4–8.3, MySQL PDO, HTML5 valid W3C, anggaran gabungan aset CSS+JS gzip < 50 KB, serta siap deploy gratis di InfinityFree).

## Positioning

Pengalaman baca dan pengelolaan pustaka komik berbahasa Indonesia yang terstruktur penuh (filter katalog multi-taksonomi instan, antrean baca beruntun lintas bab, pembaca multi-mode long strip/webtoon/single page, serta sistem pustaka dan komunitas terintegrasi) dengan bobot aset super ringan tanpa ketergantungan framework berat atau build step.

## Operating Context

- Digunakan berulang kali untuk menemukan pembaruan bab terbaru, menyaring judul berdasarkan genre/status/tipe, memeriksa detail & ulasan komik, mengelola bookmark/antrean baca, serta membaca bab panjang pada kondisi pencahayaan malam maupun siang.
- Lingkungan operasional: PHP Native 7.4–8.3, MySQL/MariaDB PDO, Apache/PHP built-in server, target hosting gratis InfinityFree, tanpa Node/Composer runtime build.

## Capabilities and Constraints

- **Ruang lingkup redesain:** Merombak seluruh halaman publik (Beranda, Daftar Komik, Detail Komik, Reader, Komunitas, Koleksi, Profil/Pustaka, Hubungi Kami, Kebijakan Privasi, 404, Pemeliharaan) serta merombak tema utama (`Main` Dark & Light) sambil mempertahankan 12 preset warna di modal Tema. Panel Admin tetap terisolasi dan fungsional.
- **Aturan bahasa:** Menyeragamkan seluruh label UI, judul seksi, dan menu akun ke Bahasa Indonesia yang natural sambil mempertahankan istilah universal yang akrab bagi pembaca (`Login`, `Chapter`, `Manga`, `Manhwa`, `Manhua`).
- **Prioritas perangkat:** Kualitas dan kenyamanan seimbang antara Desktop dan Mobile pada semua halaman utama (Beranda, Daftar Komik, Detail Komik, Reader).
- **Batasan struktural & fungsional wajib dipertahankan:**
  - Navbar transparan sticky khusus di Beranda; solid & statis di halaman lain; hamburger menu di kiri logo; kotak pencarian di kanan dekat tombol Login/Profil.
  - Isi menu hamburger: Koleksi, Daftar Komik, Tema (Dark/Light), Informasi (Hubungi Kami, Kebijakan Privasi, Pustaka & Profil), Kanal Darurat (Telegram, Discord, Instagram).
  - Beranda memuat Coverflow Top 10 Sorotan Utama (tanpa tombol jeda), carousel horizontal 5 titik dengan hover sinopsis di desktop, daftar Pembaruan Terbaru, Seri Tamat, dan Jelajah Genre.
  - Daftar Komik (`browse.php`) memakai drawer filter terlipat secara default dengan auto-submit instan saat filter/urutan diubah dan chip filter aktif yang bisa dihapus satu klik.
  - Detail Komik (`comic.php`) memuat rating bintang 1–5 menyala kiri-ke-kanan saat hover/fokus/klik, bookmark folder, koleksi, catatan pribadi, tab Bab/Ulasan/Komentar, dan pelacak eksternal.
  - Reader (`read.php`) memuat floating dock (Chapters, Auto-scroll, Pengaturan, Ke Atas, Ke Bawah) dan mode Long Strip, Webtoon, Single Page dengan pengaturan latar jarak gambar dan skala halaman.
  - Mobile (`<= 768px`) memakai kapsul navigasi bawah 4 item (Home, Search, Community, Profil) dengan auto-collapse saat scroll dan melebar kembali setelah 2 detik diam, serta footer menyatu ke tepi bawah tanpa celah kosong.
- **Batasan teknis keras:** Gabungan CSS + JS utama terkompresi gzip harus `< 51.200` byte, patuh PHP 7.4–8.3, lolos seluruh test suite (`tests/run_tests.php all`), dan perubahan tidak di-push ke GitHub sebelum disetujui user setelah review lokal.

## Brand Commitments

- **Nama:** Iro Komik (`iro komik`).
- **Aset resmi wajib dipertahankan:** Logo [logo-dark.png](assets/img/logo-dark.png), [logo-light.png](assets/img/logo-light.png), dan [favicon.png](assets/img/favicon.png) dengan ciri warna merah-koral (`#FF3355`) dan cincin tiga-warna (oranye, sian, ungu) pada huruf `o`.
- **Preferensi arah & tolok ukur kualitas:** Standar Kategori (Canon) yang akrab bagi pembaca komik, disejajarkan dengan **Comix**, **MangaDex**, dan **Shinigami** pada tingkat kerapian visual, tipografi, dan kecepatan setara **AniList** dan **Manga Plus**.
- **Suara:** Bahasa Indonesia akrab, jernih, langsung pada tindakan, tanpa nada promosi berlebihan.

## Evidence on Hand

- Katalog demo legal berjumlah 28 judul `Safe`, 102 bab, dan aset SVG original di `uploads/seed/` (367 halaman/sampul terverifikasi).
- Seluruh 57 tes otomatis (`tests/run_tests.php all`) lulus pada baseline `e111343` (disimpan lokal pada branch `backup/pre-impeccable` & tag `pre-impeccable-2026-12-28`).
- Tidak ada angka klaim pemasaran atau testimoni eksternal yang perlu dikarang.

## Product Principles

1. **Karya komik selalu menjadi pusat perhatian:** Krom antarmuka, batas kotak, dan kontrol pendukung harus mundur agar sampul, judul, dan halaman baca yang memimpin layar.
2. **Satu klik dari niat ke bacaan:** Dari Beranda, pencarian, filter genre, hingga antrean bab, pembaca harus mencapai halaman baca dengan hambatan minimal di desktop maupun ponsel.
3. **Ringan dan responsif di jaringan nyata:** Aset ramping, interaksi terasa cepat dan taktil tanpa animasi berat yang menghambat koneksi seluler.
4. **Satu bahasa, satu tata kelola komponen:** Seluruh layar publik berbicara dalam Bahasa Indonesia yang konsisten dengan pola interaksi dan umpan balik yang seragam.

## Accessibility & Inclusion

- Kontras teks normal minimal `4.5:1` dan teks besar/kontrol non-teks minimal `3:1` pada mode Gelap maupun Terang.
- Target sentuh mobile minimal `44×44px`, fokus keyboard selalu terlihat (`:focus-visible`), dukungan penuh `prefers-reduced-motion`, dan bebas luapan horizontal (`0px` overflow) dari lebar `320px` hingga desktop lebar.
