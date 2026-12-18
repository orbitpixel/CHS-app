<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/vendors.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);$society=finance_scope($db,$user);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$type=$_GET['type']??null;
if(!$id||!in_array($type,['contract','invoice'],true))fail_page('Document not found.',404);
$table=$type==='contract'?'chs_vendor_contract_docs':'chs_vendor_invoice_docs';$key=$type==='contract'?'contract_id':'invoice_id';
$file=sql($db,"SELECT mime_type,file_bytes FROM $table WHERE $key=? AND society_id=?",[$id,$society['id']])->fetch();
$ext=$file?(['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$file['mime_type']]??null):null;if(!$ext)fail_page('Document not found.',404);
session_write_close();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="vendor-'.$type.'-'.$id.'.'.$ext.'"');header('Content-Length: '.strlen($file['file_bytes']));echo $file['file_bytes'];
