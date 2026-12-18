<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/admin-dashboard.php';
[$config,$db] = boot();
try { $brand=application_name($db); $user=current_user($db); }
catch(Throwable $e) { fail_page('Application database unavailable. Contact your server administrator.'); }
$errors=[]; $email='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    if ($user) redirect_to('index.php');
    $email=trim(post_string('email')); $password=post_string('password');
    try {
        if (!claim_login_attempt($db,$config)) { http_response_code(429); $errors[]='Too many sign-in attempts. Try again in 15 minutes.'; }
        else {
            if (!installation_locked($db) && $config['admin_email']!=='' && $config['admin_password']!=='' &&
                hash_equals(strtolower(trim($config['admin_email'])),strtolower($email)) && hash_equals($config['admin_password'],$password)) {
                $values=['application_name'=>SNCHS_SHORT_NAME,'society_name'=>configured_society_name($config),'society_slug'=>SNCHS_PRIMARY_SLUG,'timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>strtolower($email),'password'=>$password,'confirm_password'=>$password];
                if (validate_install($values)) fail_page('Initial administrator configuration is invalid.');
                try { perform_install($db,$values); } catch (DomainException $e) { if (!installation_locked($db)) throw $e; }
            }
            $valid=strlen($email)<=254 && (filter_var($email,FILTER_VALIDATE_EMAIL) || valid_staff_username($email)) && strlen($password)>=12 && strlen($password)<=72 && !str_contains($password,"\0");
            $signed=$valid?authenticate($db,$email,$password):null;
            if (!$signed) { http_response_code(401); $errors[]='Invalid email, username or password.'; }
            else { $members=memberships($db,(int)$signed['id']);start_login($signed);if(has_owner_profile($db,(int)$signed['id']))redirect_to('owner.php');redirect_to(count($members)===1&&security_only($members[0])?'visitors.php':'index.php'); }
        }
    } catch (Throwable $e) { fail_page('Sign-in unavailable. Please try again later.'); }
}
if($user&&has_owner_profile($db,(int)$user['id']))redirect_to('owner.php');
$dashboardSociety=$user?selected_society($db,$user):null;
if($user&&security_only($dashboardSociety))redirect_to('visitors.php');
$workspace=$user?admin_workspace($db,$user):null;
page_header($user?'Dashboard':'Sign in',$brand,$user,false,null,$workspace);
$notice=take_flash();
if ($notice!=='') echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>';
if (!$user): ?>
<div class="login-wrap mx-auto"><section class="card panel p-4 p-md-5"><h1 class="h2 fw-bold">Sign in</h1><p class="text-secondary mb-4"><?=esc(primary_society($db)['name']??configured_society_name($config))?></p>
<?php $authNotice=(string)($_SESSION['auth_notice']??'');unset($_SESSION['auth_notice']);if($authNotice===''&&($_GET['expired']??null)==='1')$authNotice='Your four-hour session has ended. Please sign in again.';if($authNotice!=='')echo '<div class="alert alert-info" role="status">'.esc($authNotice).'</div>';alert_list($errors); ?>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>">
<div class="mb-3"><label class="form-label" for="email">Email or username</label><input class="form-control" type="text" name="email" id="email" value="<?=esc($email)?>" required autocomplete="username" maxlength="254"></div>
<div class="mb-4"><label class="form-label" for="password">Password</label><input class="form-control" type="password" name="password" id="password" required autocomplete="current-password" maxlength="72"></div>
<button class="btn btn-primary w-100">Sign in</button></form><p class="mt-3 mb-0 text-center"><a href="register-owner.php">Register as a flat owner</a></p></section></div>
<?php else:
    try { $list=memberships($db,(int)$user['id']); } catch(Throwable $e) { fail_page('Societies are unavailable.'); }
    $selected=isset($_SESSION['society_id']) ? authorized_society($list,(int)$_SESSION['society_id']) : null;
    if (!$selected && count($list)===1) $selected=$list[0];
    if (!$selected) unset($_SESSION['society_id']);
?>
<?php if($workspace&&$selected&&can_access($selected,'staff'))render_admin_dashboard($db,$selected); ?>
<?php if(!$workspace||!$selected||count($list)>1): ?>
<section id="society-workspaces" class="<?= $workspace?'admin-workspaces':'' ?>">
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4"><div><p class="text-secondary mb-1"><?=esc($user['email'])?></p><?php if($workspace&&$selected&&can_access($selected,'staff')): ?><h2 class="h4 fw-bold">Your societies</h2><?php else: ?><h1 class="h2 fw-bold">Your societies</h1><?php endif ?></div><span class="badge text-bg-light border"><?=esc(count($list))?> active <?=count($list)===1?'membership':'memberships'?></span></div>
<?php if (!$list): ?><div class="card panel p-4"><h2 class="h5">No active memberships</h2><p class="text-secondary mb-0">Ask your society administrator to activate your membership.</p></div><?php else: ?>
<div class="row g-3"><?php foreach($list as $s): ?><div class="col-md-6 col-lg-4"><form method="post" action="select-society.php" class="h-100"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($s['id'])?>"><button class="card panel society-card text-start h-100 w-100 p-4 <?= $selected && $selected['id']===$s['id']?'active-society':'' ?>"><span class="h5 fw-bold"><?=esc($s['name'])?></span><span class="text-secondary small"><?=esc(str_replace(['_',','],[' ', ', '],$s['roles']??'Member'))?></span><span class="mt-3 text-primary fw-semibold">Open society &rsaquo;</span></button></form></div><?php endforeach ?></div>
<?php if ($selected&&!($workspace&&can_access($selected,'staff'))): ?><section class="card panel p-4 mt-4"><h2 class="h4 fw-bold"><?=esc($selected['name'])?></h2><p class="text-secondary mb-2"><?=esc($selected['timezone'])?> &middot; <?=esc($selected['currency'])?></p><div class="row g-3 mt-2"><?php foreach(['properties'=>'Property Management','residents'=>'Resident Management','visitors'=>'Visitor Management','staff'=>'Staff Management','billing'=>'Maintenance Billing & Payments'] as $route=>$label): if(can_access($selected,$route)||($route==='residents'&&can_access($selected,'flat-owners'))): ?><div class="col-sm-6"><a class="module-link panel d-block p-3 text-decoration-none fw-bold" href="<?=esc($route)?>.php"><?=esc($label)?></a></div><?php endif; endforeach ?></div></section><?php endif; endif; ?></section><?php endif; endif; page_footer();
