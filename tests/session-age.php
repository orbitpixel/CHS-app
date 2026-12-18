<?php
declare(strict_types=1);
// Manipulates synthetic test sessions only, never production data.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$id=$argv[1]??'';$age=filter_var($argv[2]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>86400]]);
if(!preg_match('/^[a-zA-Z0-9,-]{16,128}$/D',$id)||$age===false)exit(1);
configure_session_storage();ini_set('session.use_strict_mode','1');session_name('chs_session');session_id($id);
if(!session_start()||session_id()!==$id||!isset($_SESSION['user_id']))exit(1);
$_SESSION['login_at']=time()-$age;session_write_close();
