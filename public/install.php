<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/layout.php';

[$config,$db] = boot();
try { if (installation_locked($db)) redirect_to('index.php'); }
catch (Throwable $e) { fail_page('Unable to verify installation state. Check database configuration.'); }
if (!setup_enabled($config)) fail_page('Setup is disabled. Configure a private setup token of at least 32 characters on the server.', 403);

$errors = [];
$values = ['application_name'=>'CHS App','society_name'=>'','society_slug'=>'','timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>'','password'=>'','confirm_password'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key=>$default) $values[$key] = in_array($key,['password','confirm_password'],true) ? post_string($key) : trim(post_string($key));
    $values['email'] = strtolower($values['email']);
    if (!setup_authorized($config)) { http_response_code(403); $errors[] = 'Setup authorization failed.'; }
    else {
        $errors = validate_install($values);
        if (!$errors) {
            try { perform_install($db,$values); session_regenerate_id(true); $_SESSION=['csrf'=>bin2hex(random_bytes(32))]; flash('Installation complete. Sign in with your new administrator account. Remove the setup token from your server configuration.'); redirect_to('index.php'); }
            catch (DomainException $e) { http_response_code(409); $errors[] = 'Installation already completed or existing records found.'; }
            catch (Throwable $e) { http_response_code(503); $errors[] = 'Installation could not complete. Check database privileges and retry.'; }
        }
    }
    $values['password']=$values['confirm_password']='';
}
page_header('Install CHS App');
?>
<div class="install-wrap mx-auto">
  <div class="mb-4"><h1 class="display-6 fw-bold">Set up your society</h1><p class="text-secondary">Create your CHS App workspace and first administrator.</p></div>
  <ol class="steps list-unstyled d-grid gap-2 mb-4" aria-label="Installation steps">
    <li data-step-label="0"><span>1</span> Database</li><li data-step-label="1"><span>2</span> Society</li><li data-step-label="2"><span>3</span> Administrator</li><li data-step-label="3"><span>4</span> Confirm</li>
  </ol>
  <section class="card panel p-4 p-md-5">
    <?php alert_list($errors); ?>
    <form method="post" id="installer-form">
      <input type="hidden" name="csrf" value="<?=esc(csrf())?>">
      <fieldset data-step="0" class="mb-4">
        <legend class="h4 fw-bold">Database &amp; setup authorization</legend>
        <div class="alert alert-success mt-3">Configured MySQL database connection is available.</div>
        <p class="text-secondary">Database settings are managed in your private server configuration. Enter the setup token you generated when configuring the application.</p>
        <label class="form-label" for="setup_token">Private setup token</label>
        <input class="form-control" id="setup_token" name="setup_token" type="password" required minlength="32" autocomplete="off">
      </fieldset>
      <fieldset data-step="1" class="mb-4">
        <legend class="h4 fw-bold">Application and society</legend>
        <div class="mb-3"><label class="form-label" for="application_name">Application name</label><input class="form-control" id="application_name" name="application_name" value="<?=esc($values['application_name'])?>" required maxlength="100"></div>
        <div class="mb-3"><label class="form-label" for="society_name">Society name</label><input class="form-control" id="society_name" name="society_name" value="<?=esc($values['society_name'])?>" required maxlength="180"></div>
        <div class="mb-3"><label class="form-label" for="society_slug">Society identifier</label><input class="form-control" id="society_slug" name="society_slug" value="<?=esc($values['society_slug'])?>" required pattern="[a-z0-9][a-z0-9_\-]{0,49}" maxlength="50"><div class="form-text">Lowercase letters, numbers, hyphens and underscores.</div></div>
        <div class="row g-3"><div class="col-sm-7"><label class="form-label" for="timezone">Time zone</label><input class="form-control" id="timezone" name="timezone" value="<?=esc($values['timezone'])?>" required maxlength="64"></div><div class="col-sm-5"><label class="form-label" for="currency">Currency</label><select class="form-select" id="currency" name="currency"><?php foreach (['INR','USD','EUR','GBP'] as $c): ?><option <?= $values['currency']===$c?'selected':'' ?>><?=esc($c)?></option><?php endforeach ?></select></div></div>
      </fieldset>
      <fieldset data-step="2" class="mb-4">
        <legend class="h4 fw-bold">Administrator</legend>
        <p class="text-secondary">This account manages the platform and initial society.</p>
        <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" value="<?=esc($values['email'])?>" required maxlength="254" autocomplete="username"></div>
        <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" type="password" name="password" id="password" required minlength="12" maxlength="72" autocomplete="new-password"></div>
        <div><label class="form-label" for="confirm_password">Confirm password</label><input class="form-control" type="password" name="confirm_password" id="confirm_password" required minlength="12" maxlength="72" autocomplete="new-password"></div>
      </fieldset>
      <fieldset data-step="3"><legend class="h4 fw-bold">Ready to install?</legend><p class="text-secondary">This creates your database tables, first society and administrator. Installation locks automatically once completed.</p><dl class="row" id="summary"><dt class="col-5">Society</dt><dd class="col-7" data-summary="society_name"></dd><dt class="col-5">Administrator</dt><dd class="col-7" data-summary="email"></dd></dl></fieldset>
      <div class="d-flex justify-content-between gap-3 border-top pt-4 mt-4"><button type="button" class="btn btn-outline-secondary" id="prev-step" hidden>Back</button><button type="button" class="btn btn-primary ms-auto" id="next-step" hidden>Continue</button><button type="submit" class="btn btn-primary ms-auto" id="install-submit">Install CHS App</button></div>
    </form>
  </section>
</div>
<?php page_footer();
