<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
require_once __DIR__.'/demo-guard.php';
const SNCHS_NAME = 'Shanta Niketan Co-Operative Housing Society';
const SNCHS_SHORT_NAME = 'SNCHS';
// Preserve the existing database identifier and all foreign-key relationships.
const SNCHS_PRIMARY_SLUG = 'main-society';
function configured_society_name(array $config):string {
    $name=trim($config['society_name']);
    return $name===''||strcasecmp($name,'Housing Society')===0?SNCHS_NAME:$name;
}
const CHS_SESSION_SECONDS = 4 * 60 * 60;
ini_set('display_errors', '0');

function esc(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function is_https(): bool {
    return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string)$_SERVER['HTTPS']) !== 'off';
}
function local_request(): bool {
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}
function fail_page(string $message, int $status = 503): never {
    if(PHP_SAPI==='cli'){fwrite(STDERR,$message.PHP_EOL);exit(1);}
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SNCHS</title><link rel="stylesheet" href="assets/app.css"><body><main><h1>SNCHS</h1><p>' . esc($message) . '</p></main></body></html>';
    exit;
}
function app_config(): array {
    $file = APP_ROOT . '/config/config.local.php';
    if (!is_file($file)) fail_page('Configuration required. Copy config/config.example.php to config/config.local.php and enter your database and private application values.');
    $config = require $file;
    if (!is_array($config)) fail_page('Invalid server configuration.');
    foreach (['db_host','db_name','db_user','db_password','app_key','admin_email','admin_password','society_name','db_ssl_ca'] as $key) {
        if (!isset($config[$key]) || !is_string($config[$key])) fail_page('Invalid server configuration.');
    }
    if (!preg_match('/^[A-Za-z0-9_.:-]+$/D', $config['db_host']) ||
        !preg_match('/^[A-Za-z0-9_]+$/D', $config['db_name']) ||
        trim($config['db_user']) === '' || ($config['db_password'] === '' && !(($config['allow_local_http'] ?? false) === true && (local_request() || PHP_SAPI==='cli') && in_array($config['db_host'], ['localhost','127.0.0.1','::1'], true))) ||
        strlen($config['app_key']) < 32 ||
        !is_int($config['db_port'] ?? null) || $config['db_port'] < 1 || $config['db_port'] > 65535) {
        fail_page('Invalid server configuration. Check database settings and generate a strong application key.');
    }
    if (!in_array($config['db_host'], ['localhost','127.0.0.1','::1'], true) &&
        ($config['db_ssl_ca'] === '' || !is_readable($config['db_ssl_ca']))) {
        fail_page('Remote database connections require a trusted MySQL CA file.');
    }
    return $config;
}
function db(array $config): PDO {
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5];
    if ($config['db_ssl_ca'] !== '') {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $config['db_ssl_ca'];
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_port'], $config['db_name']),
        $config['db_user'], $config['db_password'], $options);
    demo_guard($pdo,$config);
    return $pdo;
}
// Keep CHS sessions separate from other PHP apps that may use a short GC lifetime.
function configure_session_storage():void {
    $path=APP_ROOT.'/config/.sessions';
    if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))fail_page('Session directory unavailable. Check server permissions.');
    if(!is_writable($path))fail_page('Session directory is not writable. Contact your server administrator.');
    ini_set('session.save_handler','files');
    session_save_path($path);
    ini_set('session.gc_maxlifetime',(string)CHS_SESSION_SECONDS);
    ini_set('session.gc_probability','1');
    ini_set('session.gc_divisor','100');
    if(ini_get('session.save_handler')!=='files'||session_save_path()!==$path||(int)ini_get('session.gc_maxlifetime')<CHS_SESSION_SECONDS)fail_page('Session storage configuration unavailable.');
}
function session_remaining_seconds():int {
    $login=$_SESSION['login_at']??null;
    if(!is_int($login)||$login>time())return 0;
    return max(0,CHS_SESSION_SECONDS-(time()-$login));
}
function boot(): array {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET',['GET','POST'],true)) fail_page('Method not allowed.',405);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    $config = app_config();
    $secure = is_https();
    if (!$secure && !(($config['allow_local_http'] ?? false) === true && local_request())) fail_page('HTTPS is required. Configure SSL on your hosting server.', 403);
    ini_set('display_errors', '0');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    configure_session_storage();
    session_name('chs_session');
    session_set_cookie_params(['lifetime'=>CHS_SESSION_SECONDS,'path'=>rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/')),'/').'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
    if (!session_start()) fail_page('Session storage is unavailable.');
    if (isset($_SESSION['user_id']) && session_remaining_seconds()===0) {
        $_SESSION=[];
        if(!session_regenerate_id(true))fail_page('Session storage unavailable.');
        $_SESSION['auth_notice']='Your four-hour session has ended. Please sign in again.';
    }
    if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    try { $database=db($config); require_once APP_ROOT.'/app/schema.php'; ensure_schema($database); define('CHS_DEMO_MODE',demo_mode_enabled($config)); return [$config, $database]; }
    catch (DomainException $e) { fail_page($e->getMessage(),403); }
    catch (Throwable $e) { fail_page('Database connection failed. Check the server configuration and database user permissions.'); }
}
function csrf(): string { return (string)$_SESSION['csrf']; }
function verify_csrf(): void {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) fail_page('Invalid form session. Reload the page and retry.', 403);
}
function redirect_to(string $path): never { header('Location: ' . $path, true, 303); exit; }
function post_string(string $name): string {
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}
function flash(string $message): void { $_SESSION['flash'] = $message; }
function take_flash(): string { $value = (string)($_SESSION['flash'] ?? ''); unset($_SESSION['flash']); return $value; }
