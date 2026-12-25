<?php
declare(strict_types=1);
// Copy to config.local.php. Never commit this file after editing.
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'chs_app',
    'db_user' => 'root', // XAMPP loopback development only; use a limited user for deployment
    'db_password' => '',
    'app_key' => '', // generate: C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    'admin_email' => '', 
    'admin_password' => '', // temporary first sign-in password, remove after login
    'society_name' => 'Shanta Niketan Co-Operative Housing Society',
    'allow_local_http' => true, // never enable outside loopback development
    'db_ssl_ca' => '',
    'demo_mode' => false, // true only in a separate fresh local database ending in _demo
];
