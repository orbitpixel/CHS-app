<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/billing-reports.php';
[$config,$db]=boot();
$user=current_user($db);$society=$user?selected_society($db,$user):null;
if(!$user||!can_access($society,'billing'))fail_page('Access denied.',403);
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$sid=(int)$society['id'];$today=bill_today($society);$month=is_string($_GET['month']??null)?$_GET['month']:substr($today,0,7);
try{$period=bill_period($month);}catch(DomainException $e){fail_page($e->getMessage(),400);}
$rows=billing_report_rows($db,$sid,$period);
if(($_GET['export']??null)==='csv'){
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="billing-'.$month.'.csv"');
    $out=fopen('php://output','wb');fputcsv($out,['Invoice','Flat','Owner','Due date','Currency','Billed','Paid','Outstanding','Status'],',','"','');
    foreach($rows as $b)fputcsv($out,['INV-'.$b['id'],billing_csv_safe($b['flat_label']),billing_csv_safe($b['owner_name']),$b['due_date'],$b['currency'],billing_decimal((int)$b['total_minor']),billing_decimal((int)$b['paid_minor']),billing_decimal((int)$b['total_minor']-(int)$b['paid_minor']),bill_status($b,$today)],',','"','');
    fclose($out);exit;
}
$totals=[];$bills=$rows->fetchAll();
foreach($bills as $b){
    $currency=$b['currency'];$total=(int)$b['total_minor'];$paid=(int)$b['paid_minor'];$balance=$total-$paid;
    $totals[$currency]??=['count'=>0,'billed'=>0,'paid'=>0,'outstanding'=>0,'overdue'=>0];
    $totals[$currency]['count']++;$totals[$currency]['billed']+=$total;$totals[$currency]['paid']+=$paid;$totals[$currency]['outstanding']+=$balance;
    if($b['due_date']<$today)$totals[$currency]['overdue']+=$balance;
}
$collections=billing_report_collections($db,$sid,$period);
page_header('Billing reports',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<nav class="mb-3"><a href="billing.php">&lsaquo; Maintenance billing</a></nav>
<h1 class="h2 fw-bold">Billing reports</h1><p class="text-secondary"><?=esc($society['name'])?></p>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-4"><div><label for="month" class="form-label">Month</label><input type="month" class="form-control" id="month" name="month" value="<?=esc($month)?>" required></div><button class="btn btn-primary">View report</button><a class="btn btn-outline-primary" href="?month=<?=esc($month)?>&amp;export=csv">Export invoice CSV</a></form>
<section class="card panel p-4 mb-4"><h2 class="h4">Invoice totals</h2><p class="text-secondary">Invoices issued for the selected billing month, balances as of today. Reversed payments are excluded. Currencies are kept separate.</p>
<?php if(!$totals): ?><p class="mb-0">No invoices for this month.</p><?php else: ?>
<div class="table-responsive"><table class="table"><thead><tr><th>Currency</th><th>Invoices</th><th>Billed</th><th>Paid</th><th>Outstanding</th><th>Overdue</th></tr></thead><tbody><?php foreach($totals as $c=>$t): ?><tr><td><?=esc($c)?></td><td><?=esc($t['count'])?></td><?php foreach(['billed','paid','outstanding','overdue'] as $k): ?><td><?=esc(bill_money($t[$k],$c))?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<section class="card panel p-4 mb-4"><h2 class="h4">Collections received during the month</h2><p class="text-secondary">Non-reversed payments dated in the selected month, including payments against earlier invoices.</p>
<?php if(!$collections): ?><p class="mb-0">No collections for this month.</p><?php else: ?><div class="table-responsive"><table class="table"><thead><tr><th>Method</th><th>Receipts</th><th>Amount</th></tr></thead><tbody><?php foreach($collections as $c): ?><tr><td><?=esc(BILL_METHODS[$c['method']])?></td><td><?=esc($c['receipt_count'])?></td><td><?=esc(bill_money($c['received_minor'],$c['currency']))?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<section class="card panel p-4"><h2 class="h4">Flat-wise invoice register</h2>
<?php if(!$bills): ?><p class="mb-0">No invoices.</p><?php else: ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Invoice</th><th>Flat</th><th>Owner</th><th>Billed</th><th>Paid</th><th>Outstanding</th><th>Status</th></tr></thead><tbody><?php foreach($bills as $b): ?><tr><td><a href="billing.php?id=<?=esc($b['id'])?>">INV-<?=esc($b['id'])?></a></td><td><?=esc($b['flat_label'])?></td><td><?=esc($b['owner_name'])?></td><td><?=esc(bill_money($b['total_minor'],$b['currency']))?></td><td><?=esc(bill_money($b['paid_minor'],$b['currency']))?></td><td><?=esc(bill_money((int)$b['total_minor']-(int)$b['paid_minor'],$b['currency']))?></td><td><?=esc(bill_status($b,$today))?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<?php page_footer(); ?>
