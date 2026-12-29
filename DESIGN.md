---
name: Iro Komik
description: Platform baca komik manga, manhwa, dan manhua Bahasa Indonesia yang cepat, rapi, dan berfokus pada karya.
colors:
  crimson-solid: "#d41e41"
  crimson-hover: "#e3274b"
  crimson-bright: "#ff5c77"
  crimson-light: "#c9183c"
  crimson-light-hover: "#a81231"
  carbon-bg: "#111114"
  carbon-surface: "#17171c"
  carbon-card: "#1d1d24"
  carbon-elevated: "#26262f"
  carbon-border: "#2a2a34"
  ink-light: "#f3f3f6"
  ink-muted-dark: "#a1a1af"
  paper-bg: "#f4f3f0"
  paper-surface: "#fbfaf8"
  paper-card: "#ffffff"
  paper-elevated: "#eae8e3"
  paper-border: "#d8d5ce"
  ink-dark: "#141417"
  ink-muted-light: "#565561"
  rating-gold-dark: "#f5b942"
  rating-gold-light: "#9a5104"
  status-safe-dark: "#34d399"
  status-safe-light: "#047857"
  status-warn-dark: "#f59e0b"
  status-danger-dark: "#f87171"
  status-danger-light: "#b91c1c"
typography:
  display:
    fontFamily: "Schibsted Grotesk, system-ui, -apple-system, sans-serif"
    fontSize: "1.875rem"
    fontWeight: 800
    lineHeight: 1.18
    letterSpacing: "-0.03em"
  section:
    fontFamily: "Schibsted Grotesk, system-ui, -apple-system, sans-serif"
    fontSize: "1.2rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.02em"
  card-title:
    fontFamily: "Figtree, system-ui, -apple-system, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.35
    letterSpacing: "-0.005em"
  body:
    fontFamily: "Figtree, system-ui, -apple-system, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.65
  meta:
    fontFamily: "Figtree, system-ui, -apple-system, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: 1.35
rounded:
  sm: "8px"
  cover: "10px"
  md: "12px"
  lg: "16px"
  pill: "999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
  xl: "36px"
components:
  button-primary:
    backgroundColor: "{colors.crimson-solid}"
    textColor: "{colors.paper-card}"
    rounded: "{rounded.sm}"
    padding: "0 16px"
    height: "40px"
  button-primary-hover:
    backgroundColor: "{colors.crimson-hover}"
  button-secondary:
    backgroundColor: "{colors.carbon-card}"
    textColor: "{colors.ink-light}"
    rounded: "{rounded.sm}"
    padding: "0 16px"
    height: "40px"
  chip:
    backgroundColor: "{colors.carbon-card}"
    textColor: "{colors.ink-muted-dark}"
    rounded: "{rounded.pill}"
    padding: "6px 12px"
  spec-bar:
    backgroundColor: "{colors.carbon-bg}"
    textColor: "{colors.ink-light}"
    padding: "14px 0"
  chapter-row:
    backgroundColor: "{colors.carbon-surface}"
    textColor: "{colors.ink-light}"
    rounded: "{rounded.sm}"
    padding: "12px 16px"
---

# Design System: Iro Komik

## Overview

**Creative North Star: "Katalog Baca Arang & Merah-Koral"**

Iro Komik menerapkan standar kategori situs baca komik modern yang disejajarkan dengan Comix, MangaDex, dan Shinigami pada tingkat kerapian visual dan kecepatan setara AniList dan Manga Plus. Permukaan gelap arang netral dan kertas hangat pada mode terang dibuat agar sampul komik dan panel bacaan tampil penuh warna tanpa gangguan krom antarmuka, sementara merah-koral dari logo resmi `iro komik` mengambil alih peran aksi utama dan status aktif.

Desain ini menolak tegas kebiasaan AI-slop yang sebelumnya menempel pada antarmuka: palet biru-slate dingin dengan aksen sian neon, empat kotak kartu metrik SaaS pada halaman detail komik, kartu bersarang di dalam panel sidebar, teks ganda yang tembus di belakang gradien sorotan, label campur Inggris–Indonesia, serta karakter Unicode yang menggantikan ikon SVG.

**Key Characteristics:**
- Netral arang gelap (`#111114`) dan kertas hangat (`#f4f3f0`) agar warna karya komik tidak pernah tercemar bias biru dingin.
- Aksen merek merah-koral terpisah secara kontrastik antara teks/ikon (`#ff5c77`) dan tombol solid (`#d41e41` / `#c9183c`) untuk menjamin rasio WCAG AA minimal `4.5:1`.
- Tipografi self-hosted variable font `Schibsted Grotesk` (tajuk) dan `Figtree` (UI/isi) dalam Bahasa Indonesia yang konsisten.
- Ikon SVG seragam (tebal garis `2px`, bintang dan hati terisi rapi) tanpa glyph Unicode.
- Elevasi tunggal: permukaan diam memakai batas `1px`, permukaan melayang memakai bayangan berlapis halus.

## Colors

Palet dirancang sebagai sistem dua-lapis (Gelap bawaan untuk sesi baca malam yang nyaman, Terang kertas hangat untuk baca siang), dengan 12 preset warna sekunder tetap tersedia di modal Tema tanpa mengubah struktur token.

### Primary
- **Merah-Koral Solid** (`#d41e41`, hover `#e3274b` pada Gelap; `#c9183c`, hover `#a81231` pada Terang): Tombol aksi utama (`Login`, `Mulai Bab 1`, tab aktif, penggeser pengaturan baca, titik bab belum dibaca, dan indikator progres).
- **Merah-Koral Teks** (`#ff5c77` pada Gelap; `#c9183c` pada Terang): Tautan interaktif, tab aktif, ikon status aktif, dan sorotan chip terpilih pada latar permukaan gelap (`5.62:1`–`6.00:1`).

### Semantic
- **Emas Peringkat** (`#f5b942` pada Gelap; `#9a5104` pada Terang): Eksklusif untuk skor rating dan bintang penilaian komik.
- **Hijau Aman** (`#34d399` / `#047857`): Label rating konten `Safe` dan umpan balik sukses.
- **Kuning Peringatan** (`#f59e0b` / `#9a5104`): Strip informasi darurat dan konten `Suggestive`.
- **Merah Bahaya** (`#f87171` / `#b91c1c`): Aksi hapus, tombol `Laporan`, dan galat formulir.

### Neutral
- **Lapisan Arang Gelap** (`#111114` dasar, `#17171c` permukaan, `#1d1d24` kartu, `#26262f` hover/elevasi, `#2a2a34` batas): Tangga kontras rendah-silau untuk teks putih lembut (`#f3f3f6`, `17.02:1`) dan sekunder (`#a1a1af`, `6.57:1`).
- **Lapisan Kertas Hangat Terang** (`#f4f3f0` dasar, `#fbfaf8` permukaan, `#ffffff` kartu, `#eae8e3` elevasi, `#d8d5ce` batas): Mengurangi silau putih murni dengan teks arang pekat (`#141417`, `16.57:1`) dan sekunder (`#565561`, `6.60:1`).

### Named Rules
**The Split-Crimson Contrast Rule.** Pada mode Gelap, jangan pernah memakai `#ff5c77` sebagai latar tombol bertinta putih maupun `#d41e41` sebagai warna teks kecil di atas kartu gelap; pisahkan `--accent` (teks/ikon) dan `--accent-solid` (isi tombol bertinta putih) agar setiap kombinasi tetap di atas `4.5:1`.

**The Artwork-First Neutrality Rule.** Jangan beri sapuan gradien aksen atau cahaya neon pada latar belakang halaman; warna jenuh hanya hadir pada sampul komik, CTA utama, dan penanda status aktif.

## Typography

**Display & UI Fonts:** `Schibsted Grotesk` (variable `.woff2` self-hosted, bobot 600–800) untuk judul halaman, judul komik, tajuk seksi, dan angka spesifikasi; `Figtree` (variable `.woff2` self-hosted, bobot 400–700) untuk seluruh navigasi, kartu, formulir, dan sinopsis. Kombinasi ini memberi ketegasan editorial tanpa ketergantungan jaringan eksternal saat dibuka di koneksi seluler Indonesia.

### Hierarchy
- **Display** (`Schibsted Grotesk`, 800, `1.875rem` / `1.5rem` mobile, line-height `1.18`, tracking `-0.03em`, `text-wrap: balance`): Judul komik pada halaman Detail.
- **Section Heading** (`Schibsted Grotesk`, 700, `1.2rem`, line-height `1.25`, tracking `-0.02em`): Kepala rak Beranda (`Populer Pekan Ini`, `Pembaruan Terbaru`, `Seri Tamat`, `Jelajah Genre`).
- **Card & List Title** (`Figtree`, 600, `0.875rem`, line-height `1.35`): Judul kartu komik satu baris dengan elipsis rapi.
- **Body & Synopsis** (`Figtree`, 400, `0.9375rem`, line-height `1.65`, lebar baca maksimal `68ch`): Sinopsis komik, ulasan, komentar, dan halaman kebijakan.
- **Metadata & Tabular Figures** (`Figtree`, 500–600, `0.75rem`–`0.8125rem`, `font-variant-numeric: tabular-nums`): Nomor bab, waktu rilis, peringkat, rating, dan penghitung halaman.

## Layout

Kontainer utama dibatasi `1280px` dengan bantalan samping `24px` di desktop dan `16px` di mobile (`<= 768px`). Halaman Beranda membagi ruang `72fr / 28fr` (sidebar minimal `268px`, celah `32px`, jarak vertikal antar rak `36px`) dan runtuh ke satu kolom pada `<= 1024px`. Katalog `browse.php` mengalir 7 kolom di desktop, 5 kolom di `<= 1024px`, 3 kolom di `<= 768px`, dan 2 kolom di `<= 480px`. Halaman Detail Komik memakai grid `248px` kolom sampul + `1fr` informasi (`32px` celah) dan menumpuk rapi terpusat pada `<= 768px`.

Pada mobile (`<= 768px`), jarak aman `92px + env(safe-area-inset-bottom)` diletakkan di dalam `.site-footer` sehingga warna footer menyatu mulus sampai tepi bawah layar tanpa celah gelap terpisah, sekaligus menjaga teks hak cipta tetap ~`21px` di atas kapsul navigasi bawah.

## Elevation & Depth

Permukaan diam tidak memakai bayangan; pembedaan lapisan dibangun lewat tangga warna permukaan (`--bg` → `--bg-surface` → `--bg-card`) dan garis tipis `1px`. Bayangan hanya digunakan untuk elemen yang benar-benar terangkat di atas konten.

**Shadow Vocabulary:**
- **Subtle (`--shadow-sm`):** `0 2px 6px rgba(0, 0, 0, 0.28)` — lencana nomor halaman pada Reader.
- **Medium (`--shadow-md`):** `0 10px 24px rgba(0, 0, 0, 0.38)` — sampul utama Detail Komik, toast notifikasi, dan pager Reader.
- **Overlay (`--shadow-lg`):** `0 18px 42px rgba(0, 0, 0, 0.50)` — dropdown, modal, panel pengaturan Reader, kartu Coverflow aktif, dan kapsul navigasi bawah.

**The Single Elevation Rule.** Deklarasikan elevasi sekali: panel diam memakai `1px solid var(--border)` tanpa `box-shadow`, sedangkan permukaan melayang memakai `var(--shadow-lg)` dengan garis lembut `var(--border-soft)`.

## Shapes

Radius sudut mengikuti skala ketat: `8px` untuk tombol, input, item bab, dan kartu aksi kecil; `10px` untuk bingkai sampul komik (`aspect-ratio: 2/3`); `12px` untuk panel, kartu daftar, dan Coverflow; `16px` untuk dialog modal dan panel pengaturan; serta `999px` (kapsul) untuk chip filter, dock Reader, dan navigasi bawah mobile.

## Components

- **Buttons:** Berkarakter ringkas dan langsung pada aksi (`height: 40px` desktop, `min-height: 44px` mobile, radius `8px`). Varian primer memakai merah-koral solid bertinta putih; varian sekunder memakai `--bg-card` dengan batas `--border`; hover mengubah latar ke `--bg-elevated` atau `--accent-hover` dalam `120ms`, tekan mengecil `scale(0.98)`, fokus menampilkan cincin `2px solid var(--accent)`.
- **Comic Card:** Sampul bersih tanpa lencana tipe yang menumpuk di pojok kiri atas; hanya lencana skor emas (`<svg star>`) yang tampil di pojok kanan atas saat memiliki rating. Tipe komik bergabung rapi pada baris metadata (`Manhwa · Ch. 6 · 23 jam lalu`), dan lencana peringkat (`#1`–`#3` merah-koral solid) duduk sejajar judul di bawah sampul. Overlay sinopsis hanya muncul pada perangkat pointer halus (`@media (hover: hover) and (pointer: fine)`).
- **Coverflow Spotlight:** Panggung sorotan 10 judul teratas dengan kartu aktif berskala `1.04` dan bayangan `--shadow-lg`. Masker bawah (`.coverflow-info`, `min-height: 38%` dengan solid `#111114` di `78%` bawah) menutup penuh teks bawaan SVG sampul agar tidak pernah terjadi teks ganda.
- **Detail Spec Bar:** Menggantikan empat kotak metrik SaaS dengan satu bilah spesifikasi horizontal bergaris atas-bawah (`Rating`, `Bookmark`, `Dilihat`, `Peringkat`) yang dipisahkan garis rambut vertikal (beralih ke grid 2×2 pada `<= 480px`).
- **Chapter Row & Status Dot:** Baris chapter 2 kolom di desktop (1 kolom di mobile) dengan titik status biner `8px` (penuh merah-koral untuk belum dibaca, cincin kosong untuk sudah dibaca) plus ikon centang SVG di sisi waktu rilis.
- **Star Rating:** Lima bintang SVG berurutan dengan pratinjau kiri-ke-kanan (`1..N`) saat hover maupun fokus keyboard, kembali mulus ke rating tersimpan saat keluar.
- **Reader Floating Dock & Settings:** Kapsul mengambang kaca-buram (`blur(14px)`) berisi 5 kontrol (`Chapter`, `Auto-scroll`, `Pengaturan`, ke atas, ke bawah) yang tetap muat `>= 44×44px` bahkan pada lebar `320px`, membuka popover `Pengaturan Baca` berbahasa Indonesia.
- **Mobile Auto-Collapse Bottom Nav:** Kapsul 4 tombol (`Beranda`, `Cari`, `Komunitas`, `Profil`) yang menyusut ke item aktif saat pengguna menggulir dan melebar kembali setelah `2000ms` diam.

## Do's and Don'ts

### Do:
- **Do** gunakan warna arang netral (`#111114` / `#17171c` / `#1d1d24`) dan kertas hangat (`#f4f3f0` / `#fbfaf8`) sebagai dasar tema utama, serta merah-koral (`#d41e41` solid, `#ff5c77` teks gelap, `#c9183c` terang) untuk aksi dan fokus utama.
- **Do** pakai helper `iro_icon()` (SVG seragam 1.8–2px) untuk seluruh ikon UI dan sertakan `aria-hidden="true"` saat berdampingan dengan teks.
- **Do** pertahankan semua kontrol interaktif minimal `44×44px` pada `<= 768px` dan bebas scroll horizontal (`0px` overflow) dari lebar `320px`.
- **Do** jaga seluruh label halaman publik dalam Bahasa Indonesia natural (kecuali istilah universal `Login`, `Chapter`, `Manga`, `Manhwa`, `Manhua`) dan jaga gabungan CSS+JS gzip di bawah `51.200` byte.

### Don't:
- **Don't** kembalikan palet biru-slate + aksen sian neon (`#13171b` + `#5ce1e6`), kotak kartu statistik SaaS di Detail Komik, atau garis strip warna di sisi kiri kotak/banner.
- **Don't** pakai karakter Unicode (`★`, `↗`, `◐`, `✓`, `▲`, `▼`, `×`, `♥`) sebagai pengganti ikon SVG.
- **Don't** tumpuk kartu berbingkai di dalam panel sidebar (`.compact-item` harus tetap baris bergaris rambut) atau menggabungkan batas tebal dengan bayangan lebar secara bersamaan.
- **Don't** tampilkan banner iklan di dalam `#readerCanvas` atau beri ruang kosong `padding-bottom` pada `body` di mobile di luar `.site-footer`.
