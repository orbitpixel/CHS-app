<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/modules.php';
require APP_ROOT.'/app/module-views.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);$society=$user?selected_society($db,$user):null;
if(!$user||!security_only($society))fail_page('Access denied.',403);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-CHS-Visit-Date: '.visitor_day($society['timezone'])[0]);
$items=visitor_attention($db,(int)$society['id'],$society['timezone']);
header('X-CHS-Notification-Count: '.count($items));
echo visitor_attention_html($society,$items);
