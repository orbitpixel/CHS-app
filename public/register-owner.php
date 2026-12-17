<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/module-views.php';
require APP_ROOT.'/app/owners.php';
[$config,$db]=boot();
if(current_user($db))redirect_to('index.php');
$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(!claim_login_attempt($db,$config,'owner-register'))fail_page('Too many registration attempts. Try again in 15 minutes.',429);
    try{register_owner($db);flash('Registration submitted. Sign in to check your approval status.');redirect_to('index.php');}
    catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(400);$errors[]='Registration could not be completed. Check your details or contact the society manager.';}
}
page_header('Register as a flat owner',application_name($db));
?>
<div class="login-wrap mx-auto"><section class="panel p-4">
<h1 class="h3 fw-bold">Register as a flat owner</h1>
<p class="text-secondary">Your society manager or administrator must verify your ownership before you can access the dashboard. Ask them for your society identifier.</p>
<?php alert_list($errors); ?>
<form method="post">
<?=hidden_field('csrf',csrf())?>
<?=field('name','Full name',post_string('name'))?>
<?=field('email','Email',post_string('email'),254,true,'email')?>
<?=field('phone','Phone',post_string('phone'),32,true,'tel')?>
<?=field('society_code','Society identifier',post_string('society_code')?:'main-society',50)?>
<div class="row g-2"><div class="col-6"><?=field('wing','Wing',post_string('wing'),40,false)?></div><div class="col-6"><?=field('flat_number','Flat number',post_string('flat_number'),40)?></div></div>
<?=field('password','Password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=field('confirm_password','Confirm password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=submit_button('Submit for approval','btn-primary w-100')?>
</form><p class="text-center mt-3 mb-0"><a href="index.php">Back to sign in</a></p>
</section></div>
<?php page_footer();
