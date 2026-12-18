<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('Logo not found.',404);
if(!authorized_society(memberships($db,(int)$user['id']),$id))fail_page('Access denied.',403);
$stmt=$db->prepare('SELECT mime_type,file_bytes FROM chs_society_logos WHERE society_id=?');$stmt->execute([$id]);
$file=$stmt->fetch();
if(!$file||!in_array($file['mime_type'],['image/png','image/jpeg'],true))fail_page('Logo not found.',404);
header('Content-Type: '.$file['mime_type']);
header('Content-Disposition: inline');
header('Content-Length: '.strlen($file['file_bytes']));
echo $file['file_bytes'];
