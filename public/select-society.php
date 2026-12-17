<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
[$config,$db]=boot();
if ($_SERVER['REQUEST_METHOD']!=='POST') fail_page('Method not allowed.',405);
verify_csrf();
try {
    $user=current_user($db);
    if (!$user) fail_page('Sign in required.',403);
    $id=filter_var(post_string('society_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $selected=$id?authorized_society(memberships($db,(int)$user['id']),$id):null;
    if (!$selected) fail_page('Society not found.',404);
    $_SESSION['society_id']=$id;
    redirect_to(security_only($selected)?'visitors.php':'index.php');
} catch (Throwable $e) { fail_page('Society selection unavailable.'); }
