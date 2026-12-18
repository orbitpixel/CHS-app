<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
[$config,$db]=boot();
try { $user=current_user($db); }
catch (Throwable $e) { fail_page('Application database unavailable.'); }
if (!$user || (int)$user['is_platform_admin']!==1) fail_page('Access denied.',403);
$errors=[];
$roles=['society_admin','treasurer','committee','resident','security','maintenance','manager'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        $action=post_string('action');
        if ($action==='create_society') {
            $name=trim(post_string('name')); $slug=trim(post_string('slug')); $tz=trim(post_string('timezone')); $currency=post_string('currency');
            if ($name==='' || strlen($name)>180 || !preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/D',$slug) ||
                !in_array($tz,timezone_identifiers_list(),true) || !in_array($currency,['INR','USD','EUR','GBP'],true)) {
                $errors[]='Enter valid society details.';
            } else {
                $stmt=$db->prepare('INSERT INTO chs_societies(name,slug,timezone,currency) VALUES(?,?,?,?)');
                $stmt->execute([$name,$slug,$tz,$currency]); flash('Society created. Assign membership below.'); redirect_to('admin.php');
            }
        } elseif ($action==='grant_membership') {
            $email=strtolower(trim(post_string('email'))); $password=post_string('password'); $role=post_string('role');
            $society=filter_var(post_string('society_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 || !$society || !in_array($role,$roles,true)) $errors[]='Enter a valid email, active society and role.';
            else {
                $db->beginTransaction();
                $stmt=$db->prepare("SELECT id FROM chs_societies WHERE id=? AND status='active' FOR UPDATE"); $stmt->execute([$society]);
                if (!$stmt->fetchColumn()) throw new DomainException('Society unavailable.');
                $stmt=$db->prepare('SELECT id,active FROM chs_users WHERE email=? FOR UPDATE'); $stmt->execute([$email]); $existing=$stmt->fetch();
                if (!$existing) {
                    if (strlen($password)<12 || strlen($password)>72 || str_contains($password,"\0")) throw new DomainException('New user requires a password of 12–72 bytes.');
                    $stmt=$db->prepare('INSERT INTO chs_users(email,password_hash) VALUES(?,?)'); $stmt->execute([$email,password_hash($password,PASSWORD_DEFAULT)]);
                    $uid=$db->lastInsertId();
                } else {
                    $check=$db->prepare('SELECT staff_id FROM chs_staff_accounts WHERE user_id=?'); $check->execute([$existing['id']]);
                    if ($check->fetchColumn()) throw new DomainException('Dedicated security accounts must be managed from Staff Management.');
                    if(has_owner_profile($db,(int)$existing['id']))throw new DomainException('Dedicated flat owner accounts must be managed from Flat Owners.');
                    if (!$existing['active']) throw new DomainException('Account inactive.');
                    if ($password!=='') throw new DomainException('Leave password blank when granting access to an existing user.');
                    $uid=$existing['id'];
                }
                $stmt=$db->prepare("INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active') ON DUPLICATE KEY UPDATE status='active'");
                $stmt->execute([$uid,$society]);
                $stmt=$db->prepare('SELECT id FROM chs_memberships WHERE user_id=? AND society_id=?'); $stmt->execute([$uid,$society]); $mid=$stmt->fetchColumn();
                $stmt=$db->prepare('INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,?) ON DUPLICATE KEY UPDATE role=role');
                $stmt->execute([$mid,$role]); $db->commit(); flash('Membership and role granted.'); redirect_to('admin.php');
            }
        } else $errors[]='Invalid action.';
    } catch (DomainException $e) { if ($db->inTransaction()) $db->rollBack(); $errors[]=$e->getMessage(); }
    catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); $errors[]='Unable to save. Check for duplicate or invalid records.'; }
}
try { $societies=$db->query('SELECT id,name,slug,status,timezone,currency FROM chs_societies ORDER BY name')->fetchAll(); $brand=application_name($db); }
catch (Throwable $e) { fail_page('Administration unavailable.'); }
page_header('Administration',$brand,$user,false,null,admin_workspace($db,$user));
?>
<h1 class="h2 fw-bold mb-2">Platform administration</h1><p class="text-secondary">Create societies and explicitly grant user memberships. Platform administrator status does not grant automatic access to society workspaces.</p>
<?php $notice=take_flash(); if($notice!==''): ?><div class="alert alert-success" role="status"><?=esc($notice)?></div><?php endif; alert_list($errors); ?>
<div class="row g-4">
<section class="col-lg-6"><div class="card panel p-4 h-100"><h2 class="h5 fw-bold mb-4">Create society</h2>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="action" value="create_society">
<div class="mb-3"><label class="form-label" for="name">Society name</label><input class="form-control" name="name" id="name" required maxlength="180"></div>
<div class="mb-3"><label class="form-label" for="slug">Identifier</label><input class="form-control" name="slug" id="slug" required maxlength="50"></div>
<div class="row g-3 mb-4"><div class="col-sm-7"><label class="form-label" for="timezone">Time zone</label><input class="form-control" name="timezone" id="timezone" value="Asia/Kolkata" required></div><div class="col-sm-5"><label class="form-label" for="currency">Currency</label><select class="form-select" name="currency" id="currency"><?php foreach(['INR','USD','EUR','GBP'] as $c): ?><option><?=esc($c)?></option><?php endforeach ?></select></div></div>
<button class="btn btn-primary">Create society</button></form></div></section>
<section class="col-lg-6"><div class="card panel p-4 h-100"><h2 class="h5 fw-bold mb-4">Grant society membership</h2>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="action" value="grant_membership">
<div class="mb-3"><label class="form-label" for="email">User email</label><input class="form-control" type="email" name="email" id="email" required maxlength="254"></div>
<div class="mb-3"><label class="form-label" for="password">Password (new account only)</label><input class="form-control" type="password" name="password" id="password" minlength="12" maxlength="72" autocomplete="new-password"><div class="form-text">Leave blank for an existing account.</div></div>
<div class="mb-3"><label class="form-label" for="society_id">Society</label><select class="form-select" id="society_id" name="society_id" required><?php foreach($societies as $s): if($s['status']==='active'): ?><option value="<?=esc($s['id'])?>"><?=esc($s['name'])?></option><?php endif; endforeach ?></select></div>
<div class="mb-4"><label class="form-label" for="role">Role</label><select class="form-select" id="role" name="role"><?php foreach($roles as $r): ?><option value="<?=esc($r)?>"><?=esc(str_replace('_',' ',$r))?></option><?php endforeach ?></select></div>
<button class="btn btn-primary">Grant membership</button></form></div></section></div>
<section class="card panel p-4 mt-4"><h2 class="h5 fw-bold">Societies</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Identifier</th><th>Status</th><th>Currency</th></tr></thead><tbody><?php foreach($societies as $s): ?><tr><td><?=esc($s['name'])?></td><td><?=esc($s['slug'])?></td><td><?=esc($s['status'])?></td><td><?=esc($s['currency'])?></td></tr><?php endforeach ?></tbody></table></div></section>
<?php page_footer();
