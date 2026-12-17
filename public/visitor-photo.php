<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/modules.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);$society=$user?selected_society($db,$user):null;
if(!$user||!can_access($society,'visitors'))fail_page('Access denied.',403);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('Photo not found.',404);
$query='SELECT p.photo_jpeg FROM chs_visit_photos p JOIN chs_visits v ON v.id=p.visit_id AND v.society_id=p.society_id WHERE p.visit_id=? AND p.society_id=?';$params=[$id,(int)$society['id']];
if(security_only($society)){[, $start,$end]=visitor_day($society['timezone']);$query.=' AND v.checked_in_at>=? AND v.checked_in_at<?';array_push($params,$start,$end);}
$jpeg=sql($db,$query,$params)->fetchColumn();
if(!is_string($jpeg)||$jpeg==='')fail_page('Photo not found.',404);
session_write_close();
header('Content-Type: image/jpeg');
header('Content-Disposition: inline; filename="visitor-photo.jpg"');
header('Content-Length: '.strlen($jpeg));
header('Cache-Control: private, no-store');
echo $jpeg;
