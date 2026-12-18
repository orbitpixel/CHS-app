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
$primary=primary_society($db);
if(!$primary)fail_page('Owner registration is not available yet. Contact the SNCHS administrator.');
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
$flats=sql($db,"SELECT wing,floor_no,flat_number FROM chs_units WHERE society_id=? AND unit_type='flat' AND status='active' AND floor_no IS NOT NULL AND wing<>'' ORDER BY wing,floor_no,flat_number",[(int)$primary['id']])->fetchAll();
$wings=$floors=$numbers=[];
foreach($flats as $flat){
    $wings[$flat['wing']]=$flat['wing'];$floors[(int)$flat['floor_no']]=floor_label($flat['floor_no']);$numbers[$flat['flat_number']]=$flat['flat_number'];
}
ksort($floors,SORT_NUMERIC);
page_header('Register as a flat owner',application_name($db));
?>
<div class="owner-register-wrap mx-auto"><section class="panel p-4">
<h1 class="h3 fw-bold">Register as a flat owner</h1>
<p class="text-secondary">Register with <strong><?=esc($primary['name'])?></strong>. Your manager or administrator must verify your ownership before you can access the dashboard. Enter your wing, floor and flat number.</p>
<div class="alert alert-info">Already registered, including pending applications? <a class="alert-link" href="index.php">Sign in to check your status</a>. Submit this form only for a new owner account.</div>
<?php alert_list($errors); ?>
<form method="post" enctype="multipart/form-data">
<?=hidden_field('csrf',csrf())?>
<?=field('name','Full name',post_string('name'))?>
<?=field('email','Email',post_string('email'),254,true,'email')?>
<?=field('phone','Phone',post_string('phone'),32,true,'tel')?>
<fieldset class="mb-3" id="owner-flat-picker" data-flats="<?=esc(json_encode($flats,JSON_THROW_ON_ERROR))?>">
<legend class="h6 fw-bold">Property details</legend>
<div class="row g-2">
    <div class="col-md-4"><?=choose('wing','Wing',[''=>'Select wing']+$wings,post_string('wing'))?></div>
    <div class="col-md-4"><?=choose('floor_no','Floor',[''=>'Select floor']+$floors,post_string('floor_no'))?></div>
    <div class="col-md-4"><?=choose('flat_number','Flat number',[''=>'Select flat']+$numbers,post_string('flat_number'))?></div>
</div>
<p class="form-text mb-0">Select your wing, then floor, then flat number. If your flat is missing, contact the society manager to add it.</p>
<?php if(!$flats): ?><p class="alert alert-warning mt-2 mb-0">No flats are available yet. Ask the administrator or manager to configure Property Management before registering.</p><?php endif ?>
</fieldset>
<?=registration_household_fields()?>
<h2 class="h6 fw-bold">Login credentials</h2>
<?=field('password','Password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=field('confirm_password','Confirm password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=submit_button('Submit for approval','btn-primary w-100')?>
</form><p class="text-center mt-3 mb-0"><a href="index.php">Back to sign in</a></p>
</section></div>
<?php page_footer();
