<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/finance.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);
$society=finance_scope($db,$user);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)fail_page('Attachment not found.',404);
$file=sql($db,'SELECT mime_type,file_bytes FROM chs_finance_attachments WHERE voucher_id=? AND society_id=?',[$id,$society['id']])->fetch();
$ext=$file?(['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$file['mime_type']]??null):null;
if(!$ext)fail_page('Attachment not found.',404);
session_write_close();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="voucher-'.$id.'.'.$ext.'"');header('Content-Length: '.strlen($file['file_bytes']));echo $file['file_bytes'];
