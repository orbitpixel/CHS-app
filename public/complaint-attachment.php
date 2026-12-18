<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/complaints.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);
[$society,$owner]=complaint_scope($db,$user);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('File not found.',404);
$args=[$id,$society['id']];if($owner)$args[]=$owner['id'];
$file=sql($db,'SELECT a.mime_type,a.file_bytes FROM chs_complaint_attachments a JOIN chs_complaints c ON c.id=a.complaint_id AND c.society_id=a.society_id WHERE c.id=? AND c.society_id=?'.($owner?' AND c.owner_id=?':''),$args)->fetch();
$ext=$file?(['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$file['mime_type']]??null):null;
if(!$ext)fail_page('File not found.',404);
session_write_close();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="complaint-'.$id.'.'.$ext.'"');header('Content-Length: '.strlen($file['file_bytes']));header('Cache-Control: private, no-store');echo $file['file_bytes'];
