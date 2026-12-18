<?php
declare(strict_types=1);
// Simulate the previous schema only in the disposable CI database.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
$db->exec('ALTER TABLE chs_units DROP COLUMN floor_no, DROP COLUMN occupancy_declaration');
// The next HTTP request must add the nullable column without deleting existing units or links.
