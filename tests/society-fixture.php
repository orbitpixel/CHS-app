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
// Provision the legacy test society without exposing cross-society account grants in production.
$other=(int)$db->lastInsertId();
$db->exec("INSERT INTO chs_memberships(user_id,society_id,status) SELECT id,".$other.",'active' FROM chs_users WHERE is_platform_admin=1");
$db->exec("INSERT INTO chs_membership_roles(membership_id,role) SELECT id,'society_admin' FROM chs_memberships WHERE society_id=".$other);
echo $other.PHP_EOL;
