<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/modules.php';
require APP_ROOT.'/app/module-views.php';
[$config,$db]=boot();
$user=current_user($db);
$society=$user?selected_society($db,$user):null;
if(!$user||!can_access($society,'staff'))fail_page('Access denied.',403);
$sid=(int)$society['id'];$uid=(int)$user['id'];
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('Staff member not found.',404);
$load=function(bool $lock=false)use($db,$id,$sid){
    return sql($db,"SELECT s.id,s.name,s.status,s.staff_role,a.user_id,u.email,n.username FROM chs_staff s LEFT JOIN chs_staff_accounts a ON a.staff_id=s.id LEFT JOIN chs_users u ON u.id=a.user_id LEFT JOIN chs_staff_usernames n ON n.staff_id=s.id WHERE s.id=? AND s.society_id=?".($lock?' FOR UPDATE':''),[$id,$sid])->fetch();
};
$staff=$load();
if(!$staff)fail_page('Staff member not found.',404);
if($staff['staff_role']!=='security'||$staff['status']!=='active')fail_page('Only active security staff can have a security login.',400);
$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid||post_string('id')!==(string)$id)fail_page('Staff or society selection changed.',409);
    try{
        $action=post_string('action');
        $username=strtolower(trim(post_string('username')));
        if(in_array($action,['create_login','set_username'],true)&&!valid_staff_username($username))throw new DomainException('Enter a username of 3–32 letters, numbers, dots, underscores or hyphens, starting with a letter or number.');
        $hash=null;
        if(in_array($action,['create_login','reset_password'],true)){
            $password=post_string('password');
            if(strlen($password)<12||strlen($password)>72||str_contains($password,"\0"))throw new DomainException('Use a password of 12–72 bytes.');
            if($password!==post_string('confirm_password'))throw new DomainException('Passwords must match.');
            $hash=password_hash($password,PASSWORD_DEFAULT);
        }
        $db->beginTransaction();
        $staff=$load(true);
        if(!$staff||$staff['status']!=='active'||$staff['staff_role']!=='security')throw new DomainException('Security staff member is unavailable.');
        if(in_array($action,['create_login','set_username'],true)&&sql($db,'SELECT staff_id FROM chs_staff_usernames WHERE username=? AND staff_id<>?',[$username,$id])->fetchColumn())throw new DomainException('This username is already in use.');
        if($action==='create_login'&&!$staff['user_id']){
            $email=strtolower(trim(post_string('email')));
            if(strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid unique email address.');
            if(sql($db,'SELECT id FROM chs_users WHERE email=?',[$email])->fetchColumn())throw new DomainException('This email already belongs to a login. Use a different email for this security account.');
            sql($db,'INSERT INTO chs_users(email,password_hash) VALUES(?,?)',[$email,$hash]);
            $newUser=(int)$db->lastInsertId();
            sql($db,"INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active')",[$newUser,$sid]);
            $membership=(int)$db->lastInsertId();
            sql($db,"INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,'security')",[$membership]);
            sql($db,'INSERT INTO chs_staff_accounts(staff_id,user_id,created_by,updated_by) VALUES(?,?,?,?)',[$id,$newUser,$uid,$uid]);
            sql($db,'INSERT INTO chs_staff_usernames(staff_id,username) VALUES(?,?)',[$id,$username]);
            $notice='Security login created. Share the credentials privately with this staff member.';
        }elseif($action==='set_username'&&$staff['user_id']){
            if($staff['username']===null)sql($db,'INSERT INTO chs_staff_usernames(staff_id,username) VALUES(?,?)',[$id,$username]);
            else sql($db,'UPDATE chs_staff_usernames SET username=? WHERE staff_id=?',[$username,$id]);
            sql($db,'UPDATE chs_staff_accounts SET updated_by=?,updated_at=UTC_TIMESTAMP() WHERE staff_id=?',[$uid,$id]);
            $notice='Security username saved. This staff member may sign in with username or email.';
        }elseif($action==='reset_password'&&$staff['user_id']){
            sql($db,'UPDATE chs_users SET password_hash=? WHERE id=? AND is_platform_admin=0',[$hash,$staff['user_id']]);
            sql($db,'UPDATE chs_staff_accounts SET generation=generation+1,updated_by=?,updated_at=UTC_TIMESTAMP() WHERE staff_id=?',[$uid,$id]);
            $notice='Security password updated. Existing sessions have been signed out.';
        }else throw new DomainException('Login state changed. Reload and retry.');
        $db->commit();flash($notice);redirect_to('staff.php');
    }catch(DomainException $e){if($db->inTransaction())$db->rollBack();http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){if($db->inTransaction())$db->rollBack();if($e->getCode()==='23000'){http_response_code(409);$errors[]='A login already exists with these details.';}else{error_log('CHS credentials database error: '.$e->getCode());fail_page('Unable to save login.');}}
    $staff=$load();if(!$staff)fail_page('Staff member not found.',404);
}
$existing=!!$staff['user_id'];
page_header($existing?'Manage security login':'Create security login',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<nav class="mb-4"><?=link_button('staff.php','← Staff Management','btn-outline-secondary')?></nav>
<div class="login-wrap mx-auto"><section class="card panel p-4 p-md-5">
<p class="text-secondary mb-1"><?=esc($staff['name'])?> &middot; Security</p>
<h1 class="h3 fw-bold mb-3"><?=$existing?'Manage login':'Create login'?></h1>
<p class="text-secondary">This account can access Visitor Management only, for <?=esc($society['name'])?>.</p>
<?php alert_list($errors); ?>
<?php if($existing): ?>
<p><strong>Email:</strong> <?=esc($staff['email'])?></p>
<form method="post" action="staff-credentials.php?id=<?=esc($id)?>">
<?=tokens($sid,'set_username',$id)?>
<?=field('username','Username',$staff['username']??'',32,true,'text','minlength="3" autocomplete="off" pattern="[a-zA-Z0-9][a-zA-Z0-9_.\-]{2,31}"')?>
<p class="form-text">Use a unique username. The email and password remain unchanged.</p>
<?=submit_button('Save username')?>
</form><hr><h2 class="h5 fw-bold">Reset password</h2>
<?php endif; ?>
<form method="post" action="staff-credentials.php?id=<?=esc($id)?>">
<?=tokens($sid,$existing?'reset_password':'create_login',$id)?>
<?php if(!$existing): ?>
<?=field('username','Username','',32,true,'text','minlength="3" autocomplete="off" pattern="[a-zA-Z0-9][a-zA-Z0-9_.\-]{2,31}"')?>
<?=field('email','Login email','',254,true,'email','autocomplete="off"')?>
<?php endif; ?>
<?=field('password','New password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<?=field('confirm_password','Confirm password','',72,true,'password','minlength="12" autocomplete="new-password"')?>
<p class="form-text">Use a unique strong password of at least 12 characters and share it privately. Passwords cannot be displayed after saving.</p>
<?=submit_button($existing?'Reset password':'Create login')?> <?=link_button('staff.php','Cancel','btn-outline-secondary')?>
</form>
</section></div>
<?php page_footer();
