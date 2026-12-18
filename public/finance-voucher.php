<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/finance.php';
[$config,$db]=boot();$user=require_page_user($db);$society=finance_scope($db,$user);$sid=(int)$society['id'];$uid=(int)$user['id'];$today=bill_today($society);$errors=[];
$id=isset($_GET['id'])?filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
if(isset($_GET['id'])&&!$id)fail_page('Voucher not found.',404);
$v=$id!==null?finance_voucher($db,$sid,$id):null;if($id!==null&&!$v)fail_page('Voucher not found.',404);
$kind=is_string($_GET['kind']??null)&&isset(FIN_KINDS[$_GET['kind']])?$_GET['kind']:'expense';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed. Reload the page.',409);
    try{
        if($v&&post_string('action')==='reverse'){finance_reverse_voucher($db,$sid,$uid,$id);flash('Voucher reversed.');redirect_to('finance-voucher.php?id='.$id);}
        if(!$v&&post_string('action')==='create'){if(post_string('kind')!==$kind)throw new DomainException('Choose the correct voucher type.');$new=finance_post_voucher($db,$society,$uid);flash('Voucher saved.');redirect_to('finance-voucher.php?id='.$new);}
        fail_page('Invalid action.',400);
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS finance voucher error: '.$e->getCode());http_response_code(400);$errors[]='Unable to save voucher. Check the details and try again.';}
}
page_header('Financial vouchers',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<nav class="mb-3"><a href="finance.php?view=vouchers">&lsaquo; Financial vouchers</a></nav>
<h1 class="h2 fw-bold"><?=$v?'Voucher V-'.esc($v['id']):esc(FIN_KINDS[$kind])?></h1><p class="text-secondary"><?=esc($society['name'])?></p>
<?php alert_list($errors);$flash=take_flash();if($flash!==''): ?><div class="alert alert-success" role="status"><?=esc($flash)?></div><?php endif ?>
<?php if($v): ?>
<section class="card panel p-4 mb-4"><div class="d-flex justify-content-between"><h2 class="h4"><?=esc(FIN_KINDS[$v['kind']])?></h2><span class="badge text-bg-light border align-self-start"><?=$v['reversed_at']!==null?'Reversed':'Recorded'?></span></div>
<dl class="row"><dt class="col-sm-4">Date</dt><dd class="col-sm-8"><?=esc($v['entry_date'])?></dd><dt class="col-sm-4">Amount</dt><dd class="col-sm-8 fw-bold"><?=esc(bill_money($v['amount_minor'],$v['currency']))?></dd><dt class="col-sm-4">Party</dt><dd class="col-sm-8"><?=esc($v['party']?:'—')?></dd><dt class="col-sm-4">Description</dt><dd class="col-sm-8"><?=esc($v['description'])?></dd><dt class="col-sm-4">Reference</dt><dd class="col-sm-8"><?=esc($v['reference_no']?:'—')?></dd><dt class="col-sm-4">Debit</dt><dd class="col-sm-8"><?=esc(FIN_ACCOUNTS[$v['debit_account']][0])?></dd><dt class="col-sm-4">Credit</dt><dd class="col-sm-8"><?=esc(FIN_ACCOUNTS[$v['credit_account']][0])?></dd><?php if($v['reversed_at']!==null): ?><dt class="col-sm-4">Reversal</dt><dd class="col-sm-8"><?=esc(finance_date((int)$v['reversed_at'],$society).' · '.$v['reversal_reason'])?></dd><?php endif ?></dl>
<?php if($v['has_attachment']): ?><p><a href="finance-attachment.php?id=<?=esc($id)?>">Download supporting document</a></p><?php endif ?>
<p class="small text-secondary d-print-none">Print this voucher or save it as PDF using your browser.</p>
<?php if($v['reversed_at']===null): ?><form method="post" class="row g-2 d-print-none"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="reverse"><div class="col-md-8"><label for="reason" class="form-label">Reversal reason</label><input class="form-control" id="reason" name="reason" required maxlength="200"></div><div class="col-md-4 align-self-end"><button class="btn btn-outline-danger">Reverse voucher</button></div></form><?php endif ?></section>
<?php else: ?>
<nav class="d-flex flex-wrap gap-2 mb-3"><?php foreach(FIN_KINDS as $k=>$label): ?><a class="btn <?=$k===$kind?'btn-primary':'btn-outline-primary'?>" href="finance-voucher.php?kind=<?=esc($k)?>"><?=esc($label)?></a><?php endforeach ?></nav>
<section class="card panel p-4"><h2 class="h4">New <?=esc(strtolower(FIN_KINDS[$kind]))?></h2>
<?php if($kind==='income'): ?><p class="text-secondary">Record money actually received. Maintenance and parking receipts are imported automatically from their existing billing registers; do not enter them again here.</p><?php elseif($kind==='expense'): ?><p class="text-secondary">Record a paid expense, not an unpaid vendor bill.</p><?php elseif($kind==='opening'): ?><p class="text-secondary">Record a verified opening balance only once per account and currency. Existing member invoices already create receivable balances; do not include these again.</p><?php endif ?>
<form method="post" enctype="multipart/form-data" class="row g-3"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="create"><input type="hidden" name="kind" value="<?=esc($kind)?>"><input type="hidden" name="request_key" value="<?=esc(bin2hex(random_bytes(16)))?>">
<?php if($kind!=='transfer'): $options=match($kind){'income'=>['facility'=>'Facility booking receipts','interest'=>'Bank interest','other_income'=>'Other income'],'expense'=>finance_account_options('expense'),default=>['cash'=>'Cash','bank'=>'Bank','other_assets'=>'Other assets','payable'=>'Other liabilities']}; ?><div class="col-md-6"><label class="form-label" for="account">Account / category</label><select class="form-select" id="account" name="account" required><?php foreach($options as $k=>$label): ?><option value="<?=esc($k)?>"><?=esc($label)?></option><?php endforeach ?></select></div><?php endif ?>
<?php if($kind!=='opening'): ?><div class="col-md-6"><label class="form-label" for="fund"><?=$kind==='transfer'?'Transfer from':'Cash / bank account'?></label><select id="fund" name="fund" class="form-select"><option value="cash">Cash<?=$kind==='transfer'?' → Bank':''?></option><option value="bank">Bank<?=$kind==='transfer'?' → Cash':''?></option></select></div><?php endif ?>
<div class="col-md-6"><label class="form-label" for="amount">Amount (<?=esc($society['currency'])?>)</label><input type="number" class="form-control" id="amount" name="amount" min="0.01" max="9999999.99" step="0.01" required></div><div class="col-md-6"><label class="form-label" for="entry_date">Transaction date</label><input type="date" class="form-control" id="entry_date" name="entry_date" min="2000-01-01" max="<?=esc($today)?>" value="<?=esc($today)?>" required></div>
<div class="col-md-6"><label class="form-label" for="party">Payee / payer<?=in_array($kind,['opening','transfer'],true)?' (optional)':''?></label><input class="form-control" name="party" id="party" maxlength="150" <?=in_array($kind,['income','expense'],true)?'required':''?>></div><div class="col-md-6"><label class="form-label" for="reference_no">Invoice / transaction reference (optional)</label><input class="form-control" name="reference_no" id="reference_no" maxlength="100"></div>
<div class="col-12"><label class="form-label" for="description">Description</label><input class="form-control" id="description" name="description" maxlength="250" required></div><div class="col-12"><label class="form-label" for="attachment">Supporting invoice or receipt (optional)</label><input class="form-control" id="attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png"><small class="form-text">PDF, JPEG or PNG, maximum 5 MB.</small></div><div class="col-12"><button class="btn btn-primary">Save voucher</button></div></form></section>
<?php endif;page_footer(); ?>
