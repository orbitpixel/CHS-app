<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/demo-data.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=selected_society($db,$user);
if(!in_array('society_admin',explode(',',(string)($society['roles']??'')),true)||has_owner_profile($db,(int)$user['id']))fail_page('Access denied.',403);
$sid=(int)$society['id'];$enabled=demo_mode_enabled($config);$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!$enabled)fail_page('Demo actions are disabled in the live application.',403);
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        if(post_string('action')==='seed'){
            $password=demo_seed($db,$config,$society,(int)$user['id']);
            flash('Dummy data added. Demo owner: demo-owner01@example.test. Security username: demo-security (email: demo-security@example.test). Shared test password: '.$password.' — save it now; it is shown only once.');
        }elseif(post_string('action')==='clear'){
            if(post_string('confirmation')!=='CLEAR DEMO DATA')throw new DomainException('Type CLEAR DEMO DATA to confirm.');
            demo_clear($db,$config,$sid,(int)$user['id']);flash('Demo operating records cleared. Administrator and manager accounts and society profile preserved.');
        }else fail_page('Invalid action.',400);
        redirect_to('demo-data.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(Throwable $e){error_log('CHS demo data: '.$e->getCode());http_response_code(500);$errors[]='Demo operation failed. No partial changes were saved. Check the server error log.';}
}
$seeded=$enabled?$db->query('SELECT seeded_at FROM chs_demo_guard WHERE id=1')->fetchColumn():null;
page_header('Demo Data Management',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<h1 class="h2 fw-bold mb-1">Demo Data Management</h1>
<p class="text-secondary mb-4">Test SNCHS workflows using fictional records.</p>
<?php alert_list($errors);$message=take_flash();if($message!==''): ?><div class="alert alert-success" role="status"><?=esc($message)?></div><?php endif ?>
<?php if(!$enabled): ?>
<section class="card panel p-4">
    <h2 class="h5">Demo mode is off</h2>
    <p>Your live database is protected. To enable testing, install a separate local copy of CHS App with a fresh database ending in <code>_demo</code> and set <code>demo_mode</code> to <code>true</code> in that copy's local configuration.</p>
    <p class="mb-0">See <code>docs/demo-data.md</code> in the repository for the XAMPP setup instructions.</p>
</section>
<?php else: ?>
<div class="alert alert-warning" role="status"><strong>Demo database:</strong> <?=esc($config['db_name'])?>. Never enter real resident or financial information here.</div>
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
            <button class="btn btn-primary" <?=$seeded!==null?'disabled':''?>>Add dummy data</button>
            <?php if($seeded!==null): ?><p class="small text-secondary mt-2 mb-0">Sample batch already added. Clear demo data before adding it again.</p><?php endif ?>
        </form>
    </section></div>
    <div class="col-lg-5"><section class="card panel p-4 border-danger">
        <h2 class="h5 fw-bold">Clear dummy data</h2>
        <p>Delete all operational data in this isolated demo database, including manually added test records and non-management accounts. Administrator and manager accounts and society settings remain.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="clear">
            <label class="form-label" for="confirmation">Type <strong>CLEAR DEMO DATA</strong> to confirm</label>
            <input class="form-control mb-3" name="confirmation" id="confirmation" autocomplete="off" required>
            <button class="btn btn-outline-danger">Clear dummy data</button>
        </form>
    </section></div>
</div>
<?php endif; page_footer(); ?>
