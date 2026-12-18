<?php
declare(strict_types=1);
// Testing only: retain cross-society isolation coverage without a production create-society route.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
if(($argv[1]??'')==='legacy-profile'){
    // In CI only, simulate an older installation before any profiles are saved.
    if((int)$db->query('SELECT COUNT(*) FROM chs_society_profiles')->fetchColumn()!==0)exit(1);
    $db->exec('DROP TABLE chs_society_profiles');
    exit;
}
$db->exec("INSERT INTO chs_societies(name,slug,timezone,currency) VALUES('Other Society','other','Asia/Kolkata','INR')");
