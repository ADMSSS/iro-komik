FROM php:8.2-apache

# Catatan kompatibilitas: seluruh kode PHP Iro Komik patuh penuh PHP 7.4+ (juga berjalan mulus di PHP 8.x)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev \
        libonig-dev \
        libcurl4-openssl-dev \
        unzip \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        zip \
        fileinfo \
        mbstring \
        curl \
    && a2enmod headers deflate rewrite \
    && rm -rf /var/lib/apt/lists/*

# Konfigurasi Apache: aktifkan .htaccess di DocumentRoot dan sembunyikan versi server
RUN { \
        echo 'ServerTokens Prod'; \
        echo 'ServerSignature Off'; \
        echo '<Directory /var/www/html>'; \
        echo '    AllowOverride All'; \
        echo '    Options -Indexes +FollowSymLinks'; \
        echo '    Require all granted'; \
        echo '</Directory>'; \
    } > /etc/apache2/conf-available/iro-komik.conf \
    && a2enconf iro-komik

# Konfigurasi PHP produksi yang aman untuk upload multi-file & ZIP bab
RUN { \
        echo 'expose_php = Off'; \
        echo 'display_errors = Off'; \
        echo 'log_errors = On'; \
        echo 'error_reporting = E_ALL'; \
        echo 'upload_max_filesize = 50M'; \
        echo 'post_max_size = 64M'; \
        echo 'memory_limit = 256M'; \
        echo 'max_execution_time = 120'; \
        echo 'session.cookie_httponly = 1'; \
        echo 'session.use_strict_mode = 1'; \
    } > /usr/local/etc/php/conf.d/iro-komik.ini

WORKDIR /var/www/html

COPY . /var/www/html

# Pastikan folder upload siap tulis oleh Apache (termasuk aset uploads/seed/)
RUN mkdir -p uploads/comics uploads/covers uploads/avatars uploads/banners uploads/ads uploads/seed \
    && chown -R www-data:www-data uploads \
    && chmod -R 775 uploads

VOLUME ["/var/www/html/uploads"]

EXPOSE 80

# Buat ulang config/env.php jika belum ada atau saat IRO_DB_HOST diset agar env container selalu menang
CMD ["sh", "-c", "\
if [ ! -f /var/www/html/config/env.php ] || [ -n \"${IRO_DB_HOST:-}\" ]; then \
  php -r '\
    $cfg = array(\
      \"db_host\" => getenv(\"IRO_DB_HOST\") ?: \"db\",\
      \"db_port\" => (int) (getenv(\"IRO_DB_PORT\") ?: 3306),\
      \"db_name\" => getenv(\"IRO_DB_NAME\") ?: \"iro_komik\",\
      \"db_test_name\" => getenv(\"IRO_DB_TEST_NAME\") ?: \"iro_komik_test\",\
      \"db_user\" => getenv(\"IRO_DB_USER\") ?: \"iro_user\",\
      \"db_pass\" => getenv(\"IRO_DB_PASS\") !== false ? getenv(\"IRO_DB_PASS\") : \"\",\
      \"base_url\" => getenv(\"IRO_BASE_URL\") ?: \"http://localhost:8080\",\
      \"admin_login_key\" => getenv(\"IRO_ADMIN_LOGIN_KEY\") ?: \"\",\
      \"app_env\" => getenv(\"IRO_APP_ENV\") ?: \"production\",\
    );\
    $php = \"<?php\\n\\ndeclare(strict_types=1);\\n\\nreturn \" . var_export($cfg, true) . \";\\n\";\
    file_put_contents(\"/var/www/html/config/env.php\", $php);\
  '; \
fi && exec apache2-foreground"]
