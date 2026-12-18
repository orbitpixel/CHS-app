<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/finance.php';
[$config,$db]=boot();$user=require_page_user($db);$society=finance_scope($db,$user);
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$sid=(int)$society['id'];
try{[$year,$start,$end,$asof]=finance_range($society,$_GET['year']??null);}catch(DomainException $e){fail_page($e->getMessage(),400);}
$view=is_string($_GET['view']??null)&&isset(FIN_REPORTS[$_GET['view']])?$_GET['view']:'summary';
$flat=is_string($_GET['flat']??null)&&strlen($_GET['flat'])<=100?$_GET['flat']:'';
if(!in_array($view,['journal','members'],true))$flat='';
$entries=finance_ledger($db,$society,$asof);[$totals,$members]=finance_aggregate($entries,$start,$asof);
$flats=array_values(array_unique(array_column($members,'flat')));sort($flats,SORT_NATURAL);
if($flat!==''&&!in_array($flat,$flats,true))fail_page('Flat not found in financial records.',404);
if($view==='vouchers'){
    $vouchers=sql($db,'SELECT * FROM chs_finance_vouchers WHERE society_id=? AND entry_date>=? AND entry_date<=? ORDER BY entry_date DESC,id DESC',[$sid,$start,$asof])->fetchAll();
    $table=['columns'=>['Voucher','Date','Type','Party','Description','Currency','Amount','Status'],'rows'=>[],'links'=>[],'money'=>[6=>5]];
    foreach($vouchers as $v){$table['links'][count($table['rows'])]='finance-voucher.php?id='.$v['id'];$table['rows'][]=['V-'.$v['id'],$v['entry_date'],FIN_KINDS[$v['kind']],$v['party'],$v['description'],$v['currency'],(int)$v['amount_minor'],$v['reversed_at']!==null&&finance_date((int)$v['reversed_at'],$society)<=$asof?'Reversed':'Recorded'];}
}else{$table=finance_table($view,$entries,$totals,$members,$start,$asof,$flat);}
if(($_GET['export']??null)==='csv')finance_csv($table,'chs-finance-'.$view.'-'.$year.'.csv');
$summary=finance_table('summary',$entries,$totals,$members,$start,$asof);
$url=static function(string $v,array $extra=[])use($year):string{return 'finance.php?'.http_build_query(array_merge(['year'=>$year,'view'=>$v],$extra));};
$notes=[
    'summary'=>'Income includes invoices issued, not just payments received. Manual expenses are recorded when paid; vendor invoices are recognized when entered. Balances include earlier financial years.',
    'income'=>'Income is recognized when maintenance and parking invoices are issued; other receipts and paid expenses are recorded via vouchers; vendor invoices accrue expenses when entered. Fund contributions are shown separately as income for this internal report.',
    'journal'=>'Each row posts equal debits and credits. Reversals are separate offsetting entries; use the reference to open the underlying record.',
    'cash'=>'Opening balance includes all earlier recorded cash postings. Cash withdrawals, payments and reversals are recorded as movements, not automatically reconciled to physical cash.',
    'bank'=>'Bank includes non-cash receipts marked recorded in billing and manual bank vouchers. Reconcile these figures with actual bank statements.',
    'members'=>'Opening plus this year’s billed charges less net collections equals outstanding as of the report date. Select a flat to inspect its journal entries.',
    'trial'=>'Cumulative closing balances, not merely this year’s movements. Total debit and credit balances must match.',
    'balance'=>'Internal balance sheet for the tracked accounts, including opening balances and cumulative surplus. It is not an audited or statutory financial statement.',
    'vouchers'=>'Manual vouchers posted in the selected financial year. Maintenance and parking invoices and receipts remain in their original registers and are included in the journal.'
];
page_header('Financial Reports & Accounting',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<nav class="mb-3 d-print-none"><a href="index.php">&lsaquo; Dashboard</a> · <a href="billing-reports.php">Maintenance reports</a> · <a href="parking.php">Parking register</a> · <a href="vendors.php">Vendors</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3"><div><h1 class="h2 fw-bold">Financial Reports & Accounting</h1><p class="text-secondary"><?=esc($society['name'])?> · FY <?=esc($year)?>–<?=esc($year+1)?> · Through <?=esc($asof)?></p></div><a class="btn btn-primary d-print-none" href="finance-voucher.php?kind=expense">Record expense</a></div>
<?php if($view==='summary'): ?>
<div class="row g-3 mb-4"><?php foreach($summary['rows'] as $r): foreach([['Billed income',1],['Maintenance collections',9],['Parking collections',10],['Total expenditure',4],['Surplus / deficit',5],['Member receivables',8]] as [$label,$i]): ?><div class="col-sm-6 col-xl-4"><section class="card panel p-3 h-100"><div class="small text-secondary"><?=esc($label)?></div><strong class="h4 mb-0"><?=esc(finance_signed((int)$r[$i],$r[0]))?></strong></section></div><?php endforeach;endforeach ?></div>
<?php endif ?>
<section class="card panel p-3 mb-4 d-print-none">
<form method="get" class="row g-3 align-items-end"><input type="hidden" name="view" value="<?=esc($view)?>"><div class="col-md-3"><label for="year" class="form-label">Financial year (April–March)</label><select id="year" name="year" class="form-select"><?php for($y=finance_year($society);$y>=2000;$y--): ?><option value="<?=esc($y)?>" <?=$y===$year?'selected':''?>><?=esc($y.'–'.($y+1))?></option><?php endfor ?></select></div>
<?php if(in_array($view,['journal','members'],true)): ?><div class="col-md-3"><label for="flat" class="form-label">Flat</label><select class="form-select" id="flat" name="flat"><option value="">All flats</option><?php foreach($flats as $f): ?><option value="<?=esc($f)?>" <?=$f===$flat?'selected':''?>><?=esc($f)?></option><?php endforeach ?></select></div><?php endif ?>
<div class="col-md-auto d-flex flex-wrap gap-2"><button class="btn btn-outline-primary">View report</button><a class="btn btn-outline-primary" href="<?=esc($url($view,['flat'=>$flat,'export'=>'csv']))?>">Download CSV</a></div></form>
<nav aria-label="Financial reports" class="d-flex flex-wrap gap-2 mt-3"><?php foreach(FIN_REPORTS as $key=>$label): ?><a class="btn btn-sm <?=$view===$key?'btn-primary':'btn-outline-secondary'?>" href="<?=esc($url($key))?>" <?=$view===$key?'aria-current="page"':''?>><?=esc($label)?></a><?php endforeach ?></nav>
<?php if($view==='vouchers'): ?><nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Create voucher"><?php foreach(FIN_KINDS as $k=>$label): ?><a class="btn btn-outline-primary" href="finance-voucher.php?kind=<?=esc($k)?>">New <?=esc(strtolower($label))?></a><?php endforeach ?></nav><?php endif ?></section>
<section class="card panel p-4"><h2 class="h4"><?=esc(FIN_REPORTS[$view])?></h2><p class="text-secondary"><?=esc($notes[$view])?></p>
<?php if($view==='members'&&$flat!==''): ?><p><a href="<?=esc($url('journal',['flat'=>$flat]))?>">View this flat’s journal entries</a></p><?php endif ?>
<?php if(!$table['rows']): ?><p class="mb-0">No financial records for this report.</p><?php else: ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><?php foreach($table['columns'] as $i=>$col): ?><th scope="col" <?=isset($table['money'][$i])?'class="text-end"':''?>><?=esc($col)?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach($table['rows'] as $r=>$row): ?><tr><?php foreach($row as $i=>$value): $money=$table['money'][$i]??null;$link=$table['links'][$r]??'';$isLink=($i===0&&in_array($view,['members','vouchers'],true)||$i===1&&in_array($view,['cash','bank','journal'],true))&&$link!==''; ?><td <?=$money!==null?'class="text-end text-nowrap"':''?>><?php if($money!==null): echo esc(finance_signed((int)$value,(string)$row[$money]));elseif($isLink): ?><a href="<?=esc($link)?>"><?=esc($value)?></a><?php else: echo esc($value);endif ?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<p class="small text-secondary mb-0 d-print-none">Download a spreadsheet-compatible CSV or use your browser’s Print / Save as PDF. Review and reconcile these internal records before relying on them for formal accounts.</p></section>
<?php page_footer(); ?>
