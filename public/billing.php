<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/billing.php';
[$config,$db]=boot();
$user=require_page_user($db);
$owner=owner_by_user($db,(int)$user['id']);
if($owner){
    if(!owner_ready($owner))fail_page('Owner approval required.',403);
    $society=sql($db,'SELECT id,name,currency,timezone FROM chs_societies WHERE id=?',[$owner['society_id']])->fetch();
}else{
    $society=selected_society($db,$user);
    if(!can_access($society,'billing'))fail_page('Access denied.',403);
}
$sid=(int)$society['id'];$ownerId=$owner?(int)$owner['id']:null;$today=bill_today($society);
$periodRaw=is_string($_GET['month']??null)?$_GET['month']:substr($today,0,7);
try{$period=bill_period($periodRaw);}catch(DomainException $e){fail_page($e->getMessage(),400);}
$id=null;if(isset($_GET['id'])){$id=filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)fail_page('Bill not found.',404);}
$page=max(1,min(100000,(int)($_GET['page']??1)));$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    if($owner)fail_page('Access denied.',403);
    verify_csrf();if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed. Reload the page.',409);
    try{
        $action=post_string('action');
        if($action==='issue'&&$id===null){$count=bill_issue($db,$society,(int)$user['id']);flash($count.' new bill(s) issued. Existing bills were not changed.');redirect_to('billing.php?month='.substr(bill_period(post_string('period')),0,7));}
        if($id!==null&&in_array($action,['record','reverse'],true)){bill_payment($db,$society,(int)$user['id'],$id,$action);flash('Payment ledger updated.');redirect_to('billing.php?id='.$id);}
        throw new DomainException('Invalid billing action.');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS billing database error: '.$e->getCode());fail_page('Could not save billing changes.');}
}
$rows=bill_rows($db,$sid,$ownerId,$period,$id,$page);
if($id!==null&&!$rows)fail_page('Bill not found.',404);
page_header('Maintenance Billing & Payments',application_name($db),$user,false,null,($owner?null:admin_workspace($db,$user)),$owner?society_logo_context($db,$sid):null);
?>
<nav class="mb-3 d-print-none"><a href="<?= $owner?'owner.php':'index.php' ?>"> &lsaquo; Dashboard</a><?php if($id!==null): ?> · <a href="billing.php?month=<?=esc(substr($rows[0]['period_start'],0,7))?>">Back to bills</a><?php endif ?></nav>
<h1 class="h2 fw-bold">Maintenance Billing &amp; Payments</h1><p class="text-secondary"><?=esc($society['name'])?></p>
<?php alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success d-print-none" role="status">'.esc($notice).'</div>'; ?>
<?php if($id===null): ?>
<?php if(!$owner): ?><nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Billing tools"><a class="btn btn-outline-primary" href="billing-settings.php">Recurring billing settings</a><a class="btn btn-outline-primary" href="billing-reports.php">Billing reports</a></nav><?php $units=sql($db,"SELECT id,wing,flat_number,floor_no FROM chs_units WHERE society_id=? AND status='active' AND unit_type='flat' ORDER BY wing,floor_no,flat_number",[$sid])->fetchAll(); ?>
<section class="card panel p-4 mb-4"><h2 class="h4">Generate monthly bills</h2><p class="text-secondary">Select one flat or apply the same charges to all active flats. Existing bills for that month are skipped. Issue individual bills first when charges differ. Enter pre-tax amounts; GST is added only if enabled in society tax settings.</p>
<form method="post" class="row g-3">
<input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="issue">
<div class="col-md-4"><label for="unit_id" class="form-label">Property</label><select id="unit_id" name="unit_id" required class="form-select"><option value="">Choose a flat or all flats</option><option value="all">All active flats</option><?php foreach($units as $u): ?><option value="<?=esc($u['id'])?>"><?=esc(unit_option_label($u))?></option><?php endforeach ?></select></div>
<div class="col-md-4"><label for="period" class="form-label">Billing month</label><input id="period" name="period" type="month" class="form-control" value="<?=esc($periodRaw)?>" required></div>
<div class="col-md-4"><label for="due_date" class="form-label">Due date</label><input id="due_date" name="due_date" type="date" class="form-control" required></div>
<?php foreach(BILL_CHARGES as $key=>$label): ?><div class="col-md-4"><label for="<?=esc($key)?>" class="form-label"><?=esc($label.' ('.$society['currency'].')')?></label><input class="form-control" id="<?=esc($key)?>" name="<?=esc($key)?>" type="number" min="0" max="9999999.99" step="0.01" value="0.00" required></div><?php endforeach ?>
<div class="col-md-4"><label for="other_label" class="form-label">Other charge description</label><input id="other_label" name="other_label" class="form-control" maxlength="100"></div>
<div class="col-12"><button class="btn btn-primary">Generate bills</button></div>
</form></section>
<?php endif ?>
<section class="card panel p-4"><div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><h2 class="h4 mb-0"><?= $owner?'My bills':'Monthly bill register' ?></h2><form method="get" class="d-flex align-items-end gap-2"><div><label for="month" class="form-label">Billing month</label><input name="month" id="month" type="month" class="form-control" value="<?=esc($periodRaw)?>" required></div><button class="btn btn-outline-primary">View</button></form></div>
<?php
$more=count($rows)>50;$rows=array_slice($rows,0,50);
if(!$rows): ?><p class="mb-0 text-secondary">No bills issued for this month.</p>
<?php else: ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Invoice</th><th>Flat</th><th>Due</th><th>Total</th><th>Paid</th><th>Outstanding</th><th>Status</th></tr></thead><tbody>
<?php foreach($rows as $b): ?><tr><td><a href="billing.php?id=<?=esc($b['id'])?>">INV-<?=esc($b['id'])?></a></td><td><?=esc($b['flat_label'])?></td><td><?=esc($b['due_date'])?></td><td><?=esc(bill_money($b['total_minor'],$b['currency']))?></td><td><?=esc(bill_money($b['paid_minor'],$b['currency']))?></td><td><?=esc(bill_money((int)$b['total_minor']-(int)$b['paid_minor'],$b['currency']))?></td><td><?=esc(bill_status($b,$today))?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endif; if($page>1||$more): ?><nav class="d-flex gap-2" aria-label="Bills pages"><?php if($page>1): ?><a class="btn btn-outline-primary" href="?month=<?=esc($periodRaw)?>&amp;page=<?=esc($page-1)?>">Previous</a><?php endif; if($more): ?><a class="btn btn-outline-primary" href="?month=<?=esc($periodRaw)?>&amp;page=<?=esc($page+1)?>">Next</a><?php endif ?></nav><?php endif ?>
</section>
<?php else:
$b=$rows[0];$balance=(int)$b['total_minor']-(int)$b['paid_minor'];$currency=$b['currency'];
$payments=sql($db,'SELECT * FROM chs_bill_payments WHERE bill_id=? AND society_id=? ORDER BY id',[$id,$sid])->fetchAll();
?>
<section class="card panel p-4 mb-4">
<div class="d-flex justify-content-between flex-wrap"><div><h2 class="h4">Invoice INV-<?=esc($b['id'])?></h2><p><?=esc($b['flat_label'])?> · <?=esc($b['owner_name']?:'Owner not recorded at issue')?></p></div><div><span class="badge text-bg-light border"><?=esc(bill_status($b,$today))?></span></div></div>
<?php $tax=tax_invoice($db,$sid,'maintenance',(int)$b['id']);tax_invoice_header($tax); ?>
<dl class="row"><dt class="col-sm-4">Billing month</dt><dd class="col-sm-8"><?=esc(substr($b['period_start'],0,7))?></dd><dt class="col-sm-4">Due date</dt><dd class="col-sm-8"><?=esc($b['due_date'])?></dd></dl>
<table class="table"><thead><tr><th>Charge</th><th class="text-end">Amount</th></tr></thead><tbody>
<?php foreach(BILL_CHARGES as $key=>$label): if((int)$b[$key.'_minor']===0)continue; ?><tr><td><?=esc($key==='other'?$b['other_label']:$label)?></td><td class="text-end"><?=esc(bill_money($b[$key.'_minor'],$currency))?></td></tr><?php endforeach ?>
<?php tax_invoice_rows($tax,$currency); ?>
<tr class="fw-bold"><td>Total</td><td class="text-end"><?=esc(bill_money($b['total_minor'],$currency))?></td></tr><tr><td>Paid</td><td class="text-end"><?=esc(bill_money($b['paid_minor'],$currency))?></td></tr><tr class="fw-bold"><td>Outstanding</td><td class="text-end"><?=esc(bill_money($balance,$currency))?></td></tr>
</tbody></table><p class="small text-secondary d-print-none mb-0">Use your browser's Print or Save as PDF to retain a copy of this invoice and payment history.</p></section>
<?php if(!$owner&&$balance>0): ?>
<section class="card panel p-4 mb-4 d-print-none"><h2 class="h4">Record payment received</h2><p class="text-secondary">Record only payments actually received or cleared. This does not initiate an online payment.</p>
<form method="post" class="row g-3">
<input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="record"><input type="hidden" name="request_key" value="<?=esc(bin2hex(random_bytes(16)))?>">
<div class="col-md-3"><label for="amount" class="form-label">Amount (<?=esc($currency)?>)</label><input id="amount" name="amount" class="form-control" type="number" min="0.01" max="<?=esc(intdiv($balance,100).'.'.str_pad((string)($balance%100),2,'0',STR_PAD_LEFT))?>" step="0.01" required></div>
<div class="col-md-3"><label for="method" class="form-label">Method</label><select name="method" id="method" class="form-select" required><?php foreach(BILL_METHODS as $key=>$label): ?><option value="<?=esc($key)?>"><?=esc($label)?></option><?php endforeach ?></select></div>
<div class="col-md-3"><label for="payment_date" class="form-label">Received date</label><input name="payment_date" id="payment_date" class="form-control" type="date" max="<?=esc($today)?>" value="<?=esc($today)?>" required></div>
<div class="col-md-3"><label for="reference_no" class="form-label">Transaction / cheque reference</label><input class="form-control" name="reference_no" id="reference_no" maxlength="100"><div class="form-text">Required except for cash.</div></div><div class="col-12"><button class="btn btn-primary">Record payment</button></div></form></section>
<?php endif ?>
<section class="card panel p-4"><h2 class="h4">Payment history</h2>
<?php if(!$payments): ?><p class="text-secondary mb-0">No payments recorded.</p><?php else: foreach($payments as $p): ?>
<article class="border rounded p-3 mb-3"><div class="d-flex flex-wrap justify-content-between"><h3 class="h6">Receipt REC-<?=esc($p['id'])?></h3><strong><?=esc(bill_money($p['amount_minor'],$currency))?></strong></div>
<p class="mb-1"><?=esc($p['payment_date'])?> · <?=esc(BILL_METHODS[$p['method']])?><?= $p['reference_no']!==''?' · '.esc($p['reference_no']):'' ?></p>
<?php if($p['reversed_at']!==null): ?><p class="text-danger mb-0">Reversed<?= !$owner?' — '.esc($p['reversal_reason']):'' ?></p>
<?php elseif(!$owner): ?><details class="d-print-none"><summary>Reverse erroneous payment</summary><form method="post" class="mt-2"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="reverse"><input type="hidden" name="payment_id" value="<?=esc($p['id'])?>"><label class="form-label" for="reason-<?=esc($p['id'])?>">Reason</label><input class="form-control mb-2" name="reason" id="reason-<?=esc($p['id'])?>" maxlength="200" required><button class="btn btn-outline-danger btn-sm">Reverse payment</button></form></details><?php endif ?>
</article><?php endforeach; endif ?></section>
<?php endif; page_footer(); ?>
