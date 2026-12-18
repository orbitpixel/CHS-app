<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
if(($argv[1]??'')==='legacy-status'){
    $db->exec("ALTER TABLE chs_units MODIFY status ENUM('active','inactive') NOT NULL DEFAULT 'active'");
    exit;
}
if(count($argv)!==5)exit(1);
$sid=$db->query("SELECT id FROM chs_societies WHERE slug='main-society'")->fetchColumn();
$stmt=$db->prepare("INSERT INTO chs_units(society_id,wing,floor_no,flat_number,unit_type,area_sqft,status,created_at,updated_at) VALUES(?,?,?,?,'flat',?,'active',?,?)");
$stmt->execute([$sid,$argv[1],(int)$argv[2],$argv[3],$argv[4]===''?null:$argv[4],time(),time()]);
