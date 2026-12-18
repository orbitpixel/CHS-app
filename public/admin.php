<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
[$config,$db]=boot();
try { $user=require_page_user($db); }
catch (Throwable $e) { fail_page('Application database unavailable.'); }
if ((int)$user['is_platform_admin']!==1||has_owner_profile($db,(int)$user['id'])) fail_page('Access denied.',403);
$primary=primary_society($db);
if(!$primary)fail_page('SNCHS user management is unavailable.');
$errors=[];
$roles=['society_admin','treasurer','committee','resident','security','maintenance','manager'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        $action=post_string('action');
        if ($action==='grant_membership') {
            $email=strtolower(trim(post_string('email'))); $password=post_string('password'); $role=post_string('role');
            $society=filter_var(post_string('society_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($society!==(int)$primary['id']) fail_page('User management is restricted to SNCHS.',409);
            if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 || !in_array($role,$roles,true)) $errors[]='Enter a valid email and role.';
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
                $stmt->execute([$mid,$role]); $db->commit(); flash('User role saved.'); redirect_to('admin.php');
            }
        } else { http_response_code(400); $errors[]='Invalid action.'; }
    } catch (DomainException $e) { if ($db->inTransaction()) $db->rollBack(); $errors[]=$e->getMessage(); }
    catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); $errors[]='Unable to save. Check for duplicate or invalid records.'; }
}
try {
    $brand=application_name($db);
    $stmt=$db->prepare("SELECT u.email,u.active,m.status,GROUP_CONCAT(r.role ORDER BY r.role SEPARATOR ', ') AS roles FROM chs_memberships m JOIN chs_users u ON u.id=m.user_id LEFT JOIN chs_membership_roles r ON r.membership_id=m.id WHERE m.society_id=? GROUP BY m.id,u.email,u.active,m.status ORDER BY u.email");
    $stmt->execute([(int)$primary['id']]);$members=$stmt->fetchAll();
}catch(Throwable $e){fail_page('User management unavailable.');}
page_header('User & Role Management',$brand,$user,false,null,admin_workspace($db,$user));
$roleLabels=['society_admin'=>'Admin','manager'=>'Manager','treasurer'=>'Treasurer','committee'=>'Committee member','resident'=>'Resident','security'=>'Security','maintenance'=>'Maintenance staff','flat_owner'=>'Flat owner'];
?>
<h1 class="h2 fw-bold mb-2">User &amp; Role Management</h1><p class="text-secondary"><?=esc($primary['name'])?></p>
<?php $notice=take_flash(); if($notice!==''): ?><div class="alert alert-success" role="status"><?=esc($notice)?></div><?php endif; alert_list($errors); ?>
<section class="card panel p-4 mb-4"><h2 class="h5 fw-bold mb-3">Create user or assign role</h2>
<p class="text-secondary">Manage society account access. For flat owners use <a href="flat-owners.php?status=pending">Resident Management</a>; for dedicated security logins use <a href="staff.php">Staff Management</a>.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="action" value="grant_membership"><input type="hidden" name="society_id" value="<?=esc($primary['id'])?>">
<div class="row g-3">
<div class="col-md-4"><label class="form-label" for="email">User email</label><input class="form-control" type="email" name="email" id="email" required maxlength="254"></div>
<div class="col-md-4"><label class="form-label" for="password">Password (new account only)</label><input class="form-control" type="password" name="password" id="password" minlength="12" maxlength="72" autocomplete="new-password"><div class="form-text">Leave blank for an existing account.</div></div>
<div class="col-md-4"><label class="form-label" for="role">Role</label><select class="form-select" id="role" name="role" required><option value="">Select role</option><?php foreach($roles as $r): ?><option value="<?=esc($r)?>"><?=esc($roleLabels[$r])?></option><?php endforeach ?></select></div>
<div class="col-12"><button class="btn btn-primary">Save user role</button></div>
</div></form></section>
<section class="card panel p-4"><h2 class="h5 fw-bold mb-3">Society users</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Email</th><th>Roles</th><th>Status</th></tr></thead><tbody>
<?php if(!$members): ?><tr><td colspan="3" class="text-secondary">No users found.</td></tr><?php endif ?>
<?php foreach($members as $member): $active=(bool)$member['active']&&$member['status']==='active'; ?><tr><td><?=esc($member['email'])?></td><td><?php foreach(array_filter(explode(', ',(string)$member['roles'])) as $role): ?><span class="badge text-bg-light border me-1"><?=esc($roleLabels[$role]??$role)?></span><?php endforeach ?></td><td><span class="badge <?=$active?'text-bg-success':'text-bg-secondary'?>"><?=esc(!$member['active']?'Inactive':ucfirst($member['status']))?></span></td></tr><?php endforeach ?>
</tbody></table></div></section>
<?php page_footer(); ?>
