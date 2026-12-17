<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/owners.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('Document not found.',404);
$o=owner_by_user($db,(int)$user['id']);
$society=selected_society($db,$user);
$query='SELECT d.mime_type,d.file_bytes FROM chs_tenant_documents d JOIN chs_owner_tenants t ON t.id=d.tenant_id JOIN chs_flat_owners o ON o.id=t.owner_id WHERE d.id=?';
if($o){
    if(!owner_ready($o))fail_page('Access denied.',403);
    $query.=' AND o.id=?';$params=[$id,$o['id']];
}elseif(can_access($society,'flat-owners')){
    $query.=' AND o.society_id=?';$params=[$id,$society['id']];
}else fail_page('Access denied.',403);
$file=sql($db,$query,$params)->fetch();
if(!$file)fail_page('Document not found.',404);
$extensions=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];$ext=$extensions[$file['mime_type']]??null;
if(!$ext)fail_page('Document not found.',404);
session_write_close();
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="tenant-document-'.$id.'.'.$ext.'"');
header('Content-Length: '.strlen($file['file_bytes']));
header('Cache-Control: private, no-store');
echo $file['file_bytes'];
