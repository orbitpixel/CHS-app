<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/notices.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);
[$society,$owner]=notice_scope($db,$user);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('Attachment not found.',404);
$args=[$id,$society['id']];$where='n.id=? AND n.society_id=?';
if($owner){$today=notice_today($society);$where.=" AND n.status='published' AND n.starts_on<=? AND (n.expires_on IS NULL OR n.expires_on>=?)";array_push($args,$today,$today);}
$file=sql($db,'SELECT a.mime_type,a.file_bytes FROM chs_notice_attachments a JOIN chs_notices n ON n.id=a.notice_id AND n.society_id=a.society_id WHERE '.$where,$args)->fetch();
$ext=$file?(['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$file['mime_type']]??null):null;
if(!$ext)fail_page('Attachment not found.',404);
session_write_close();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="notice-'.$id.'.'.$ext.'"');header('Content-Length: '.strlen($file['file_bytes']));header('Cache-Control: private, no-store');echo $file['file_bytes'];
