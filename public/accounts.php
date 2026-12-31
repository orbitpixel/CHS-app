<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/finance.php';
[$config,$db]=boot();$user=require_page_user($db);$society=finance_scope($db,$user);
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$sid=(int)$society['id'];[$year,$start,$end,$asof]=finance_range($society,null);
$entries=finance_ledger($db,$society,$asof);[$totals,$members]=finance_aggregate($entries,$start,$asof);
$summary=finance_table('summary',$entries,$totals,$members,$start,$asof);
$day=new DateTimeImmutable($asof,new DateTimeZone($society['timezone']));
$period=$day->format('Y-m-01');
$maintenance=sql($db,'SELECT b.currency,COUNT(*) AS invoice_count,SUM(b.total_minor) AS billed,SUM(COALESCE(p.paid,0)) AS paid,SUM(CASE WHEN b.due_date<? AND b.total_minor>COALESCE(p.paid,0) THEN 1 ELSE 0 END) AS overdue FROM chs_bills b LEFT JOIN (SELECT bill_id,SUM(amount_minor) AS paid FROM chs_bill_payments WHERE society_id=? AND reversed_at IS NULL GROUP BY bill_id) p ON p.bill_id=b.id WHERE b.society_id=? AND b.period_start=? GROUP BY b.currency ORDER BY b.currency',[$asof,$sid,$sid,$period])->fetchAll();
$expiring=(int)sql($db,'SELECT COUNT(*) FROM chs_vendor_contracts WHERE society_id=? AND terminated_at IS NULL AND ends_on>=? AND ends_on<=?',[$sid,$asof,$day->modify('+30 days')->format('Y-m-d')])->fetchColumn();
page_header('Accounts Dashboard',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<section class="dash-welcome accounts-welcome">
    <div><h1>Accounts &amp; Finance</h1><p><?=esc($society['name'])?></p><span class="dash-date">FY <?=esc($year)?>–<?=esc($year+1)?> · Through <?=esc($day->format('d F Y'))?></span></div>
    <a class="btn dash-welcome-action" href="finance-voucher.php?kind=expense">Record expense <span aria-hidden="true">↗</span></a>
</section>
<section aria-labelledby="accounts-summary-title" class="mb-4">
    <h2 id="accounts-summary-title" class="h5 fw-bold mb-3">Financial year overview</h2>
    <?php if(!$summary['rows']): ?><div class="dash-panel">No financial records yet. <a href="finance-voucher.php?kind=opening">Record opening balances</a> or <a href="billing.php">generate maintenance bills</a>.</div><?php endif ?>
    <?php foreach($summary['rows'] as $r): ?>
    <div class="accounts-metric-grid mb-3" aria-label="<?=esc($r[0].' financial summary')?>">
        <?php foreach([['Total income',3,'income'],['Expenditure',4,'income'],['Member receivables',8,'members'],['Surplus / deficit',5,'income'],['Cash balance',6,'cash'],['Bank balance',7,'bank'],['Vendor payables',11,'balance'],['Maintenance collections',9,'members'],['Parking collections',10,'members']] as [$label,$i,$view]): ?>
        <a class="accounts-metric" href="finance.php?year=<?=esc($year)?>&amp;view=<?=esc($view)?>"><span><?=esc($label)?></span><strong><?=esc(finance_signed((int)$r[$i],$r[0]))?></strong><small><?=esc($r[0])?> · View report <span aria-hidden="true">↗</span></small></a>
        <?php endforeach ?>
    </div>
    <?php endforeach ?>
    <p class="small text-secondary mb-0">Income includes issued bills, not just collections. Cash, bank, receivable and payable balances include earlier financial years.</p>
</section>
<div class="dash-content-grid">
    <section class="dash-panel">
        <div class="dash-panel-heading"><div><h2>Maintenance overview</h2><p><?=esc($day->format('F Y'))?> invoices · current balances</p></div><a href="billing-reports.php">Maintenance reports <span aria-hidden="true">↗</span></a></div>
        <?php if(!$maintenance): ?><div class="dash-empty">No maintenance invoices for this month. <a href="billing.php">Generate bills</a>.</div>
        <?php else: foreach($maintenance as $f): $billed=(int)$f['billed'];$paid=(int)$f['paid'];$currency=$f['currency']; ?>
        <div class="dash-finance"><div class="dash-finance-total"><span>Collected</span><strong><?=esc(bill_money($paid,$currency))?></strong></div>
        <meter class="dash-meter" min="0" max="<?=esc(max(1,$billed,$paid))?>" value="<?=esc(max(0,$paid))?>" aria-label="<?=esc('Collected '.$currency.' against billed amount')?>"></meter>
        <div class="dash-finance-details"><div><span>Billed</span><strong><?=esc(bill_money($billed,$currency))?></strong></div><div><span>Outstanding</span><strong><?=esc(finance_signed($billed-$paid,$currency))?></strong></div></div>
        <p class="dash-finance-note"><?=esc($f['invoice_count'])?> invoices · <?=esc($f['overdue'])?> overdue</p></div>
        <?php endforeach; endif ?>
    </section>
    <section class="dash-panel">
        <div class="dash-panel-heading"><div><h2>Accounts tasks</h2><p>Billing, payments and financial records</p></div></div>
        <div class="dash-task-list">
            <a href="billing.php"><span><strong>Maintenance bills</strong><small>Generate bills and record payments</small></span><span aria-hidden="true">↗</span></a>
            <a href="parking.php?view=charges"><span><strong>Parking charges</strong><small>Issue charges and track payments</small></span><span aria-hidden="true">↗</span></a>
            <a href="finance.php?view=vouchers"><span><strong>Vouchers</strong><small>Receipts, expenses and transfers</small></span><span aria-hidden="true">↗</span></a>
            <a href="vendors.php"><span><strong>Vendor invoices</strong><small>Payables and payment history</small></span><span aria-hidden="true">↗</span></a>
            <a href="vendors.php#expiring"><span><strong>Expiring vendor contracts</strong><small>Next 30 days</small></span><span class="dash-count"><?=esc($expiring)?></span></a>
            <a href="tax.php"><span><strong>GST &amp; taxes</strong><small>Tax settings and reports</small></span><span aria-hidden="true">↗</span></a>
        </div>
    </section>
    <section class="dash-panel accounts-report-panel">
        <div class="dash-panel-heading"><h2>Financial reports</h2><a href="finance.php">All reports <span aria-hidden="true">↗</span></a></div>
        <div class="accounts-report-links"><?php foreach(FIN_REPORTS as $view=>$label): ?><a href="finance.php?year=<?=esc($year)?>&amp;view=<?=esc($view)?>"><?=esc($label)?> <span aria-hidden="true">↗</span></a><?php endforeach ?></div>
    </section>
</div>
<?php page_footer(); ?>
