<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/billing-schedule.php';
[$config,$db]=boot();
$user=current_user($db);$society=$user?selected_society($db,$user):null;
if(!$user||!can_access($society,'billing'))fail_page('Access denied.',403);
$sid=(int)$society['id'];$today=bill_today($society);$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed. Reload the page.',409);
    try{billing_schedule_save($db,$society,(int)$user['id']);flash('Billing schedule saved.');redirect_to('billing-settings.php');}
    catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS schedule error: '.$e->getCode());fail_page('Could not save schedule.');}
}
$s=billing_schedule($db,$sid);
$nextMonth=(new DateTimeImmutable($today))->modify('first day of next month')->format('Y-m');
page_header('Recurring billing settings',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<nav class="mb-3"><a href="billing.php">&lsaquo; Maintenance billing</a></nav>
<h1 class="h2 fw-bold">Recurring billing settings</h1><p class="text-secondary"><?=esc($society['name'])?></p>
<?php alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>'; ?>
<section class="card panel p-4 mb-4">
<h2 class="h4">Monthly schedule</h2><p class="text-secondary">Apply the same charges to every active flat once per month. Existing invoices are never replaced. Run the server-side billing task daily; missed months are not backfilled automatically.</p>
<form method="post" class="row g-3"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>">
<div class="col-md-4"><label for="enabled" class="form-label">Automatic billing</label><select id="enabled" name="enabled" class="form-select"><option value="0" <?=empty($s['enabled'])?'selected':''?>>Disabled</option><option value="1" <?=!empty($s['enabled'])?'selected':''?>>Enabled</option></select></div>
<div class="col-md-4"><label for="start_month" class="form-label">First billing month</label><input id="start_month" name="start_month" type="month" class="form-control" value="<?=esc($s?substr($s['start_period'],0,7):$nextMonth)?>" required></div>
<div class="col-md-2"><label for="issue_day" class="form-label">Issue day</label><input id="issue_day" name="issue_day" type="number" min="1" max="28" required class="form-control" value="<?=esc($s['issue_day']??1)?>"></div>
<div class="col-md-2"><label for="due_day" class="form-label">Due day</label><input id="due_day" name="due_day" type="number" min="1" max="28" required class="form-control" value="<?=esc($s['due_day']??10)?>"></div>
<?php foreach(BILL_CHARGES as $key=>$label): $n=(int)($s[$key.'_minor']??0); ?><div class="col-md-4"><label for="<?=esc($key)?>" class="form-label"><?=esc($label.' ('.$society['currency'].')')?></label><input class="form-control" id="<?=esc($key)?>" name="<?=esc($key)?>" type="number" min="0" max="9999999.99" step="0.01" value="<?=esc(intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT))?>" required></div><?php endforeach ?>
<div class="col-md-4"><label class="form-label" for="other_label">Other charge description</label><input class="form-control" name="other_label" id="other_label" maxlength="100" value="<?=esc($s['other_label']??'')?>"></div>
<div class="col-12"><button class="btn btn-primary">Save schedule</button></div></form></section>
<section class="card panel p-4"><h2 class="h4">Last successful monthly generation</h2>
<?php if(!empty($s['last_period'])): ?><dl class="row mb-0"><dt class="col-sm-5">Month</dt><dd class="col-sm-7"><?=esc(substr($s['last_period'],0,7))?></dd><dt class="col-sm-5">New bills</dt><dd class="col-sm-7"><?=esc($s['last_count'])?></dd><dt class="col-sm-5">Processed at</dt><dd class="col-sm-7"><?=esc((new DateTimeImmutable('@'.$s['last_run_at']))->setTimezone(new DateTimeZone($society['timezone']))->format('Y-m-d H:i T'))?></dd></dl><?php else: ?><p class="mb-0 text-secondary">No schedule has processed a month yet.</p><?php endif ?>
<p class="small text-secondary mt-3 mb-0">The server must run <code>php app/generate-bills.php</code> daily via Windows Task Scheduler or cron. Enabling this setting alone does not launch the task.</p></section>
<?php page_footer(); ?>
