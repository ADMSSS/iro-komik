<?php

declare(strict_types=1);

$envDbOverride = getenv('IRO_DB_NAME');
$defaultDbName = 'iro_komik';

return array(
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => ($envDbOverride !== false && $envDbOverride !== '') ? (string) $envDbOverride : $defaultDbName,
    'db_test_name' => 'iro_komik_test',
    'db_user' => 'root',
    'db_pass' => '',
    'base_url' => 'http://localhost/iro-komik',
    'admin_login_key' => '',
    'app_env' => 'production',
);
