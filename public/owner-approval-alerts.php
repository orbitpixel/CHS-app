<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/admin-shell.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);$society=$user?selected_society($db,$user):null;
if(!$user||!can_access($society,'flat-owners')||has_owner_profile($db,(int)$user['id']))fail_page('Access denied.',403);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
echo json_encode(['society_id'=>(int)$society['id'],'count'=>pending_owner_count($db,(int)$society['id'])],JSON_THROW_ON_ERROR);
