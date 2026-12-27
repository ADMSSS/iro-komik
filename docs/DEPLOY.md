# Panduan Deployment — Iro Komik (v1)

Dokumen ini menjelaskan cara memasang dan menjalankan **Iro Komik v1** (PHP Native patuh PHP 7.4+, MySQL `PDO`, tanpa build step Node/Composer) di **Laragon/XAMPP**, **Shared Hosting (cPanel/DirectAdmin)**, **VPS Apache + MySQL**, maupun **Docker**.

---

## 1. Persyaratan Server

| Komponen | Minimum | Rekomendasi |
| :--- | :--- | :--- |
| PHP | **7.4** (patuh penuh materi PHP 7) | 7.4 – 8.3 |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `fileinfo`, `json` | + `zip` (upload bab `.zip`), `curl` (API AniList/MAL/MU) |
| Database | MySQL 5.7+ / MariaDB 10.3+ (`utf8mb4`) | MySQL 8.0 / 8.4 |
| Web Server | Apache (dengan `.htaccess`) atau PHP built-in server (uji lokal) | Apache 2.4 (`mod_headers`, `mod_deflate`, `mod_rewrite` opsional untuk blokir direktori) |

---

## 2. Akun Demo Siap Pakai (`database/seed.sql`)

Seed awal memuat **28 judul komik original berstatus `Safe`** (10 Hero Spotlight, 10 Tamat, 102 bab, 367 halaman SVG original di `uploads/seed/`, 27 genre, 9 format, 18 tag, koleksi, ulasan, komentar, dan thread komunitas + polling).

| Peran | Username | Email | Password | Alamat Login |
| :--- | :--- | :--- | :--- | :--- |
| **Super Admin** | `superadmin` | `superadmin@irokomik.local` | `SuperAdmin#2026` | `/admin/login.php` *(terisolasi)* |
| **Admin** | `admin_editor` | `admin@irokomik.local` | `AdminIro#2026` | `/admin/login.php` *(terisolasi)* |
| **Pembaca (User)** | `pembaca` | `pembaca@irokomik.local` | `Pembaca#2026` | Modal *Log in* di halaman publik |
| **Pembaca Kedua (User)** | `nadiam` | `nadiam@irokomik.local` | `Nadia#2026` | Modal *Log in* di halaman publik |

> **Penting:** Untuk deployment publik nyata, **segera ganti seluruh password akun demo** (atau hapus akun demo) dan aktifkan `admin_login_key` di `config/env.php`!

---

## 3. Deploy di Laragon / XAMPP (Lokal)

1. Pastikan folder proyek berada di:
   - Laragon: `C:\laragon\www\iro-komik` (atau jalankan PHP built-in server langsung dari folder `Komik Iro/`).
   - XAMPP: `C:\xampp\htdocs\iro-komik`.
2. Aktifkan ekstensi `zip`, `fileinfo`, `mbstring`, `pdo_mysql`, dan `curl` di `php.ini` (hapus tanda `;` di depan baris `extension=zip` jika belum aktif, lalu restart Apache).
3. Buat database baru bernama `iro_komik` dengan collation `utf8mb4_unicode_ci`.
4. Import skema lalu data demo:
   ```bash
   mysql -u root --default-character-set=utf8mb4 iro_komik < database/schema.sql
   mysql -u root --default-character-set=utf8mb4 iro_komik < database/seed.sql
   ```
   *(Atau import `schema.sql` lalu `seed.sql` lewat phpMyAdmin / HeidiSQL.)*
5. Salin `config/env.example.php` menjadi `config/env.php`, lalu sesuaikan:
   ```php
   'db_host' => '127.0.0.1',
   'db_port' => 3306,
   'db_name' => 'iro_komik',
   'db_user' => 'root',
   'db_pass' => '',
   'base_url' => 'http://localhost/iro-komik', // atau http://localhost:8000
   'admin_login_key' => '',
   'app_env' => 'local',
   ```
6. Buka `http://localhost/iro-komik` (atau jalankan cepat: `php -S localhost:8000`).

> **Catatan `seed.sql`:** File `database/seed.sql` menggunakan `TRUNCATE TABLE` agar idempoten saat demo ulang. **Jangan jalankan `seed.sql` pada database produksi yang sudah berisi data pengguna nyata!**

---

## 4. Deploy di Shared Hosting (cPanel / DirectAdmin)

1. **Upload File:** Kompres isi folder `Komik Iro/` (tanpa `.git/` dan `.superpowers/`) lalu ekstrak ke `public_html/` (atau subdomain). Pastikan file tersembunyi `.htaccess` dan `uploads/.htaccess` ikut terunggah!
2. **Database MySQL:**
   - Buat database + user database melalui menu *MySQL Databases*.
   - Berikan hak penuh (*ALL PRIVILEGES*) kepada user tersebut pada database Iro Komik.
   - Buka **phpMyAdmin**, pilih database, lalu import `database/schema.sql` diikuti `database/seed.sql`.
3. **Konfigurasi Environment:**
   - Salin `config/env.example.php` menjadi `config/env.php`.
   - Isi `db_host` (`localhost`), `db_name`, `db_user`, `db_pass`, `base_url` (contoh: `https://irokomik.domainmu.id`), `app_env` (`production`), dan opsional `admin_login_key` (string acak panjang sehingga halaman login admin hanya terbuka melalui `/admin/login.php?key=RAHASIA`).
4. **Izin Folder & Versi PHP:**
   - Set izin folder `uploads/` beserta subfoldernya (`comics`, `covers`, `avatars`, `banners`, `ads`, `seed`) ke `755` (atau `775` jika diminta server).
   - Melalui *Select PHP Version*, pilih PHP **7.4** atau **8.2**, dan aktifkan ekstensi `pdo_mysql`, `zip`, `fileinfo`, `mbstring`, `curl`.
   - Naikkan `upload_max_filesize` (≥ `50M`) dan `post_max_size` (≥ `64M`) bila mengunggah bab berupa arsip `.zip`.

---

## 5. Deploy di VPS (Ubuntu + Apache + MySQL)

1. Instal paket:
   ```bash
   sudo apt update
   sudo apt install -y apache2 mysql-server php php-mysql php-zip php-mbstring php-curl php-xml libapache2-mod-php
   sudo a2enmod headers deflate rewrite
   ```
2. Letakkan kode di `/var/www/iro-komik` dan atur izin:
   ```bash
   sudo chown -R www-data:www-data /var/www/iro-komik/uploads
   sudo chmod -R 775 /var/www/iro-komik/uploads
   ```
3. Buat database & user khusus MySQL:
   ```sql
   CREATE DATABASE iro_komik CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'iro_user'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';
   GRANT ALL PRIVILEGES ON iro_komik.* TO 'iro_user'@'localhost';
   FLUSH PRIVILEGES;
   ```
4. Import `database/schema.sql` dan `database/seed.sql`, lalu buat `config/env.php` dari `config/env.example.php`.
5. Tambahkan VirtualHost Apache dengan `AllowOverride All` agar `.htaccess` dan `uploads/.htaccess` aktif, lalu restart Apache dan pasang SSL gratis via `certbot --apache`.

---

## 6. Deploy dengan Docker (`Dockerfile` & `docker-compose.yml`)

Cocok untuk demo portabel maupun VPS berbasis container.

1. Buka `docker-compose.yml` dan **ganti** nilai `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `IRO_DB_PASS`, serta `IRO_BASE_URL` (contoh: `https://irokomik.domainmu.id`).
2. Jalankan:
   ```bash
   docker compose up -d --build
   ```
3. Pada start pertama, container `db` otomatis mengimpor `database/schema.sql` lalu `database/seed.sql`, sedangkan volume `uploads_data` menjaga seluruh unggahan & aset `uploads/seed/` tetap persisten.
4. Akses aplikasi di `http://localhost:8080` (publik) dan `http://localhost:8080/admin/login.php` (Panel Admin).
5. Untuk melihat log atau mematikan:
   ```bash
   docker compose logs -f web
   docker compose down
   ```

---

## 7. Checklist Keamanan & Operasional Sebelum Publikasi

- [ ] `config/env.php` tidak pernah di-commit ke Git (sudah tercantum di `.gitignore`).
- [ ] `app_env` diset ke `'production'` dan `display_errors` dimatikan pada `php.ini`.
- [ ] Password `superadmin` dan `admin_editor` sudah diganti; `admin_login_key` diisi bila ingin menyamarkan pintu masuk admin.
- [ ] File `uploads/.htaccess` aktif sehingga tidak ada file PHP/skrip yang bisa dieksekusi di dalam `uploads/`.
- [ ] **Pop-Tab Ad** default nonaktif (`poptab_enabled = '0'`), dapat diaktifkan 1 klik dari `/admin/ads_banner.php` (Super Admin) dengan cooldown terkunci 3–5 menit.
- [ ] Folder `config/`, `database/`, `models/`, `tests/`, dan `docs/` diblokir dari akses HTTP langsung oleh `.htaccess` root.

---

## 8. Troubleshooting Singkat

- **Upload `.zip` gagal:** Pastikan ekstensi `zip` aktif (`php -m | grep zip`) dan `upload_max_filesize` ≥ `50M`.
- **Tarik metadata API eksternal gagal:** Pastikan ekstensi `curl` aktif dan server mengizinkan koneksi HTTPS keluar ke `graphql.anilist.co`, `api.jikan.moe`, dan `api.mangaupdates.com`. Jika dibatasi firewall hosting, gunakan input manual atau mode URL gambar pada form bab.
- **Tampilan CSS/gambar tidak termuat:** Periksa nilai `base_url` di `config/env.php` agar sesuai persis dengan URL browser (tanpa garis miring di akhir).
- **Menjalankan audit & test suite:**
  ```bash
  php -d extension=zip tests/run_tests.php all
  ```
