<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
$id=filter_var($argv[1]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)exit(1);
$stmt=$db->prepare("UPDATE chs_notices SET starts_on='2000-01-01',expires_on='2000-01-02' WHERE id=? AND status='published'");$stmt->execute([$id]);
if($stmt->rowCount()!==1)exit(1);
