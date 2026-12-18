<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/module-views.php';
require APP_ROOT.'/app/owners.php';
require APP_ROOT.'/app/owner-views.php';
[$config,$db]=boot();
if(current_user($db))redirect_to('index.php');
$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        if(!claim_login_attempt($db,$config,'owner-register'))fail_page('Too many registration attempts. Try again in 15 minutes.',429);
        $result=register_owner($db);flash($result==='existing_owner'?'You already have a flat owner account. No duplicate application was created. Sign in with your existing credentials to see your current approval status.':'Registration submitted for approval. Sign in to check your approval status.');redirect_to('index.php');}
    catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){
        // Do not expose SQL, credentials or applicant personal data in the response/log.
        error_log('CHS owner registration database failure: SQLSTATE '.($e->errorInfo[0]??'unknown').' driver code '.(int)($e->errorInfo[1]??0));
        http_response_code(503);$errors[]='Registration is temporarily unavailable due to a database problem. Please retry later or contact the society manager.';
    }
}
page_header('Register as a flat owner',application_name($db));
?>
<div class="owner-register-wrap mx-auto"><section class="panel p-4">
<h1 class="h3 fw-bold">Register as a flat owner</h1>
<p class="text-secondary">Your society manager or administrator must verify your ownership before you can access the dashboard. Enter your society identifier, wing, floor and flat number. New flats are added to Property Management only as unverified records until approval.</p>
<div class="alert alert-info">Already registered, including pending applications? <a class="alert-link" href="index.php">Sign in to check your status</a>. Submit this form only for a new owner account.</div>
<?php alert_list($errors); ?>
<form method="post" enctype="multipart/form-data">
<?=hidden_field('csrf',csrf())?>
<?=field('name','Full name',post_string('name'))?>
<?=field('email','Email',post_string('email'),254,true,'email')?>
<?=field('phone','Phone',post_string('phone'),32,true,'tel')?>
<?=field('society_code','Society identifier',post_string('society_code')?:'main-society',50)?>
<p class="form-text">Your manager can find the identifier in Resident Management → Flat owners.</p>
<div class="row g-2"><div class="col-md-4"><?=field('wing','Wing',post_string('wing'),40,false)?></div><div class="col-md-4"><?=field('floor_no','Floor number',post_string('floor_no'),4,true,'number','min="-99" max="999" step="1"')?></div><div class="col-md-4"><?=field('flat_number','Flat / unit number',post_string('flat_number'),40)?></div></div>
<p class="form-text">Enter the registered wing (for example A or A Wing). Leave the wing blank only if the flat has no wing. Floor 0 is ground floor; -1 is basement 1.</p>
<?=registration_household_fields()?>
<h2 class="h6 fw-bold">Login credentials</h2>
<?=field('password','Password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=field('confirm_password','Confirm password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=submit_button('Submit for approval','btn-primary w-100')?>
</form><p class="text-center mt-3 mb-0"><a href="index.php">Back to sign in</a></p>
</section></div>
<?php page_footer();
