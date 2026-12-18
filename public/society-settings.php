<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=selected_society($db,$user);
if(!can_manage_society_logo($society)||has_owner_profile($db,(int)$user['id']))fail_page('Access denied.',403);
$sid=(int)$society['id'];$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        if(post_string('action')==='upload'){
            society_logo_save($db,$sid,(int)$user['id'],is_array($_FILES['logo']??null)?$_FILES['logo']:[]);
            flash('Society logo saved.');
        }elseif(post_string('action')==='remove'){
            society_logo_remove($db,$sid);flash('Society logo removed.');
        }else fail_page('Invalid action.',400);
        redirect_to('society-settings.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS society logo save: '.$e->getCode());http_response_code(400);$errors[]='Unable to save the logo. Please try again.';}
}
page_header('Society Settings',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<h1 class="h2 fw-bold mb-1">Society Settings</h1>
<p class="text-secondary mb-4"><?=esc($society['name'])?></p>
<?php alert_list($errors);$message=take_flash();if($message!==''): ?><div class="alert alert-success" role="status"><?=esc($message)?></div><?php endif ?>
<section class="card panel p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Society logo</h2>
    <div class="row g-4 align-items-start">
        <div class="col-md-4 col-lg-3">
            <div class="society-logo-preview border rounded bg-light d-flex align-items-center justify-content-center">
                <?php if($society['has_logo']): ?>
                    <img src="society-logo.php?id=<?=esc($sid)?>" alt="<?=esc($society['name'])?> logo" class="img-fluid">
                <?php else: ?>
                    <span class="brand-mark">CHS</span>
                <?php endif ?>
            </div>
            <p class="small text-secondary mt-2 mb-0"><?=$society['has_logo']?'Current logo':'Default CHS branding'?></p>
        </div>
        <div class="col-md-8 col-lg-9">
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
                <span class="small text-secondary ms-2">Restores the default CHS branding.</span>
            </form>
            <?php endif ?>
        </div>
    </div>
</section>
<?php page_footer(); ?>
