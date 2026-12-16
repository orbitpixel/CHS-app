<?php
declare(strict_types=1);
// Copy to config.local.php outside the web document root; fill your own values.
// Generate two different random values with: php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
return [
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'chs_app',
    'db_user' => 'chs_user',
    'db_password' => '',
    'app_key' => '',
    'setup_token' => '',
    'allow_local_http' => false, // true ONLY for loopback development
    'db_ssl_ca' => '', // optional path to trusted MySQL CA; mandatory for remote DB hosts
];
