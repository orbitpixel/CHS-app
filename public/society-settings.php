<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/society-profile.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=selected_society($db,$user);
if(!can_manage_society_logo($society)||has_owner_profile($db,(int)$user['id']))fail_page('Access denied.',403);
$sid=(int)$society['id'];$errors=[];
$profile=array_merge(['name'=>$society['name']],society_profile($db,$sid));
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        if(post_string('action')==='save_profile'){
            $values=society_profile_input();
            society_profile_save($db,$sid,(int)$user['id'],$values);
            flash('Society details saved.');
        }elseif(post_string('action')==='upload'){
            society_logo_save($db,$sid,(int)$user['id'],is_array($_FILES['logo']??null)?$_FILES['logo']:[]);
            flash('Society logo saved.');
        }elseif(post_string('action')==='remove'){
            society_logo_remove($db,$sid);flash('Society logo removed.');
        }else fail_page('Invalid action.',400);
        redirect_to('society-settings.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS society settings save: '.$e->getCode());http_response_code(400);$errors[]='Unable to save society settings. Please try again.';}
}
if($errors&&post_string('action')==='save_profile'){
    foreach(array_keys($profile) as $key)$profile[$key]=post_string($key);
}
$field=static function(string $key,string $label,int $max,string $type='text',bool $required=false)use($profile):void{
    echo '<label class="form-label" for="profile-'.$key.'">'.esc($label).'</label><input class="form-control" id="profile-'.$key.'" name="'.$key.'" type="'.$type.'" maxlength="'.$max.'" value="'.esc($profile[$key]).'"'.($required?' required':'').'>';
};
page_header('Society Settings',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<h1 class="h2 fw-bold mb-1">Society Settings</h1>
<p class="text-secondary mb-4"><?=esc($society['name'])?></p>
<?php alert_list($errors);$message=take_flash();if($message!==''): ?><div class="alert alert-success" role="status"><?=esc($message)?></div><?php endif ?>
<div class="row g-4 align-items-start">
<div class="col-lg-8">
<section class="card panel p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Society profile</h2>
    <form method="post" class="row g-3">
        <input type="hidden" name="csrf" value="<?=esc(csrf())?>">
        <input type="hidden" name="society_id" value="<?=esc($sid)?>">
        <input type="hidden" name="action" value="save_profile">
        <div class="col-12"><?php $field('name','Society name',180,'text',true); ?></div>
        <div class="col-md-7"><?php $field('registration_number','Government registration number',120); ?><div class="form-text">Enter the official registration number issued to your society.</div></div>
        <div class="col-md-5"><label class="form-label" for="society-identifier">Short name</label><input id="society-identifier" class="form-control" value="<?=esc($society['slug']===SNCHS_PRIMARY_SLUG?SNCHS_SHORT_NAME:$society['slug'])?>" readonly><div class="form-text">Owners register automatically with SNCHS; no identifier is required.</div></div>
        <div class="col-12"><hr class="my-1"><h3 class="h6 fw-bold mt-3 mb-0">Registered address</h3></div>
        <div class="col-12"><label for="profile-address" class="form-label">Address</label><textarea name="address" id="profile-address" class="form-control" rows="3" maxlength="1000"><?=esc($profile['address'])?></textarea></div>
        <div class="col-sm-4"><?php $field('city','City',120); ?></div>
        <div class="col-sm-4"><?php $field('state','State',120); ?></div>
        <div class="col-sm-4"><?php $field('postal_code','PIN / postal code',20); ?></div>
        <div class="col-12"><hr class="my-1"><h3 class="h6 fw-bold mt-3 mb-0">Contact details</h3></div>
        <div class="col-sm-6"><?php $field('phone','Society phone number',32,'tel'); ?></div>
        <div class="col-sm-6"><?php $field('email','Official email address',254,'email'); ?></div>
        <div class="col-12"><?php $field('contact_person','Contact person',120); ?></div>
        <div class="col-12"><button class="btn btn-primary">Save society details</button></div>
    </form>
</section>
</div>
<div class="col-lg-4">
<section class="card panel p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Society logo</h2>
    <div class="row g-3">
        <div class="col-12">
            <div class="society-logo-preview border rounded bg-light d-flex align-items-center justify-content-center">
                <?php if($society['has_logo']): ?>
                    <img src="society-logo.php?id=<?=esc($sid)?>" alt="<?=esc($society['name'])?> logo" class="img-fluid">
                <?php else: ?>
                    <span class="brand-mark">SNCHS</span>
                <?php endif ?>
            </div>
            <p class="small text-secondary mt-2 mb-0"><?=$society['has_logo']?'Current logo':'Default SNCHS branding'?></p>
        </div>
        <div class="col-12">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?=esc(csrf())?>">
                <input type="hidden" name="society_id" value="<?=esc($sid)?>">
                <input type="hidden" name="action" value="upload">
                <label class="form-label" for="logo"><?=$society['has_logo']?'Replace logo':'Upload logo'?></label>
                <input class="form-control" id="logo" name="logo" type="file" accept="image/png,image/jpeg" aria-describedby="logo-help" required>
                <p class="form-text" id="logo-help">PNG or JPEG, up to 2 MB and 2048 × 2048 pixels. A square image with a transparent or light background works best.</p>
                <button class="btn btn-primary">Save logo</button>
            </form>
            <?php if($society['has_logo']): ?>
            <form method="post" class="mt-3">
                <input type="hidden" name="csrf" value="<?=esc(csrf())?>">
                <input type="hidden" name="society_id" value="<?=esc($sid)?>">
                <input type="hidden" name="action" value="remove">
                <button class="btn btn-outline-danger">Remove logo</button>
                <span class="small text-secondary ms-2">Restores the default SNCHS branding.</span>
            </form>
            <?php endif ?>
        </div>
    </div>
</section>
</div>
</div>
<?php page_footer(); ?>
