<?php
declare(strict_types=1);
// Only used by disposable CI after the existing login tests.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
$db->exec('DELETE FROM chs_login_attempts');
