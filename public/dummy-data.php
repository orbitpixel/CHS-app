<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/dummy-data.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=selected_society($db,$user);
if(!in_array('society_admin',explode(',',(string)($society['roles']??'')),true)||has_owner_profile($db,(int)$user['id']))fail_page('Access denied.',403);
$sid=(int)$society['id'];$errors=[];
try{dummy_schema($db);}catch(DomainException $e){fail_page($e->getMessage(),409);}
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        if(post_string('action')==='seed'){
            if(post_string('confirmation')!=='ADD DUMMY DATA')throw new DomainException('Type ADD DUMMY DATA to confirm.');
            $password=dummy_seed($db,$society,(int)$user['id']);
            flash('Dummy data added. Dummy owner: dummy-owner01@example.test. Security username: dummy-security (email: dummy-security@example.test). Shared test password: '.$password.' — save it now; it is shown only once.');
        }elseif(post_string('action')==='clear'){
            if(post_string('confirmation')!=='CLEAR DUMMY DATA')throw new DomainException('Type CLEAR DUMMY DATA to confirm.');
            dummy_clear($db,$sid,(int)$user['id']);flash('Dummy records cleared. Existing society records and management accounts preserved.');
        }else fail_page('Invalid action.',400);
        redirect_to('dummy-data.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(Throwable $e){error_log('CHS dummy data: '.$e->getCode());http_response_code(500);$errors[]='Dummy data operation failed. No partial changes were saved. Check the server error log.';}
}
$seeded=dummy_count($db,$sid)>0;
page_header('Dummy Data Management',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<h1 class="h2 fw-bold mb-1">Dummy Data Management</h1>
<p class="text-secondary mb-4">Test SNCHS workflows using fictional records.</p>
<?php alert_list($errors);$message=take_flash();if($message!==''): ?><div class="alert alert-success" role="status"><?=esc($message)?></div><?php endif ?>
<div class="alert alert-warning" role="status"><strong>Testing only.</strong> Dummy records appear in your normal dashboard, reports and workflows until cleared. Do not use this data for actual billing, payments or society operations.</div>
<div class="row g-4">
    <div class="col-lg-7"><section class="card panel p-4 h-100">
        <h2 class="h5 fw-bold">Add dummy data</h2>
        <p class="text-secondary">Populate linked sample records for dashboard and workflow testing.</p>
        <div class="row g-3 mb-4">
        <?php foreach(['Wings'=>4,'Flats'=>40,'Flat owners'=>40,'Family members'=>100,'Tenants'=>10,'Visitors'=>50,'Staff'=>8,'Maintenance bills'=>120,'Parking spaces'=>40,'Complaints'=>15,'Notices'=>5,'Vendors'=>10,'Assets'=>15,'Facilities'=>2,'Bookings'=>4,'Expense vouchers'=>5] as $label=>$count): ?>
        <div class="col-6 col-sm-4"><div class="border rounded p-3"><strong class="fs-4 d-block"><?=esc($count)?></strong><span class="small text-secondary"><?=esc($label)?></span></div></div>
        <?php endforeach ?>
        </div>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="seed">
            <label class="form-label" for="add-confirmation">Type <strong>ADD DUMMY DATA</strong> to confirm</label><input class="form-control mb-3" name="confirmation" id="add-confirmation" autocomplete="off" required <?=$seeded?'disabled':''?>>
            <button class="btn btn-primary" <?=$seeded?'disabled':''?>>Add dummy data</button>
            <?php if($seeded): ?><p class="small text-secondary mt-2 mb-0">Sample batch already added. Clear dummy data before adding it again.</p><?php endif ?>
        </form>
    </section></div>
    <div class="col-lg-5"><section class="card panel p-4 border-danger">
        <h2 class="h5 fw-bold">Clear dummy data</h2>
        <p>Delete only the records created by Add Dummy Data. Existing records and management accounts remain. If additional records depend on dummy records, clearing will stop without deleting anything.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="clear">
            <label class="form-label" for="confirmation">Type <strong>CLEAR DUMMY DATA</strong> to confirm</label>
            <input class="form-control mb-3" name="confirmation" id="confirmation" autocomplete="off" required>
            <button class="btn btn-outline-danger" <?=$seeded?'':'disabled'?>>Clear dummy data</button>
        </form>
    </section></div>
</div>
<?php page_footer(); ?>
