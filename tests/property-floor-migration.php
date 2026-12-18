<?php
declare(strict_types=1);
// Simulate a legacy database only in disposable CI, without changing real records.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
if(($argv[1]??'')==='verify'){
    $stmt=$db->prepare('SELECT floor_no FROM chs_units WHERE id=?');$stmt->execute([$argv[2]]);
    if((int)$stmt->fetchColumn()!==7)throw new RuntimeException('Existing floor data was modified.');
    exit;
}
if((int)$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chs_units' AND column_name='floor_no'")->fetchColumn()!==0)throw new RuntimeException('New installations must not create a floor column.');
$db->exec('ALTER TABLE chs_units ADD COLUMN floor_no SMALLINT NULL DEFAULT NULL, DROP COLUMN occupancy_declaration');
$db->exec('UPDATE chs_units SET floor_no=7');
