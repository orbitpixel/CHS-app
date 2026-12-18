<?php
declare(strict_types=1);
require_once __DIR__.'/billing.php';
function billing_report_rows(PDO $db,int $sid,string $period):PDOStatement {
    return sql($db,'SELECT b.id,b.flat_label,b.owner_name,b.due_date,b.currency,b.total_minor,COALESCE((SELECT SUM(p.amount_minor) FROM chs_bill_payments p WHERE p.bill_id=b.id AND p.society_id=b.society_id AND p.reversed_at IS NULL),0) AS paid_minor FROM chs_bills b WHERE b.society_id=? AND b.period_start=? ORDER BY b.flat_label,b.id',[$sid,$period]);
}
function billing_report_collections(PDO $db,int $sid,string $period):array {
    $end=(new DateTimeImmutable($period))->modify('+1 month')->format('Y-m-d');
    return sql($db,'SELECT b.currency,p.method,COUNT(*) AS receipt_count,SUM(p.amount_minor) AS received_minor FROM chs_bill_payments p JOIN chs_bills b ON b.id=p.bill_id AND b.society_id=p.society_id WHERE p.society_id=? AND p.payment_date>=? AND p.payment_date<? AND p.reversed_at IS NULL GROUP BY b.currency,p.method ORDER BY b.currency,p.method',[$sid,$period,$end])->fetchAll();
}
function billing_csv_safe(string $v):string {
    // Prevent spreadsheet formula execution even when an attacker prefixes whitespace.
    return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\x00-\x1f]/u',$v)?"'".$v:$v;
}
function billing_decimal(int $minor):string {
    return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
}
