<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
[$config,$db]=boot();
if ($_SERVER['REQUEST_METHOD']!=='POST') fail_page('Method not allowed.',405);
if(!isset($_SESSION['user_id']))redirect_to('index.php');
verify_csrf();
$_SESSION=[];
$params=session_get_cookie_params();
setcookie(session_name(), '', ['expires'=>time()-3600,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>$params['secure'],'httponly'=>$params['httponly'],'samesite'=>'Strict']);
session_destroy();
redirect_to('index.php');
