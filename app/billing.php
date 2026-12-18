<?php
declare(strict_types=1);
require_once __DIR__.'/owners.php';
require_once __DIR__.'/tax.php';

const BILL_CHARGES=['maintenance'=>'Maintenance','parking'=>'Parking','sinking'=>'Sinking fund','repair'=>'Repair fund','other'=>'Other charge'];
const BILL_METHODS=['cash'=>'Cash','cheque'=>'Cheque','bank_transfer'=>'Bank transfer','upi'=>'UPI'];

function bill_minor(string $raw):int {
    if(!preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/D',trim($raw),$m))throw new DomainException('Enter an amount from 0 to 9,999,999.99 with up to two decimal places.');
    return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
}
function bill_money(mixed $amount,string $currency):string {
    $n=(int)$amount;return $currency.' '.number_format(intdiv($n,100)).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);
}
function bill_period(string $raw):string {
    if(!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$raw))throw new DomainException('Choose a valid billing month (2000–2099).');
    return $raw.'-01';
}
function bill_today(array $society):string {
    return (new DateTimeImmutable('now',new DateTimeZone($society['timezone'])))->format('Y-m-d');
}
function bill_status(array $row,string $today):string {
    if((int)$row['paid_minor']===(int)$row['total_minor'])return 'Paid';
    if($row['due_date']<$today)return 'Overdue';
    return (int)$row['paid_minor']>0?'Part paid':'Unpaid';
}
function bill_rows(PDO $db,int $sid,?int $owner,string $period,?int $id=null,int $page=1):array {
    $args=[$sid];$where='b.society_id=?';
    if($owner!==null){$where.=' AND b.owner_id=?';$args[]=$owner;}
    if($id!==null){$where.=' AND b.id=?';$args[]=$id;}else{$where.=' AND b.period_start=?';$args[]=$period;}
    return sql($db,'SELECT b.*,COALESCE((SELECT SUM(p.amount_minor) FROM chs_bill_payments p WHERE p.bill_id=b.id AND p.society_id=b.society_id AND p.reversed_at IS NULL),0) AS paid_minor FROM chs_bills b WHERE '.$where.' ORDER BY b.flat_label,b.id LIMIT '.($id!==null?'1':'51 OFFSET '.(($page-1)*50)),$args)->fetchAll();
}
function bill_issue(PDO $db,array $society,int $uid):int {
    $sid=(int)$society['id'];$period=bill_period(post_string('period'));$due=owner_date('due_date');
    if($due<$period)throw new DomainException('Due date cannot precede the billing month.');
    $target=post_string('unit_id');$unit=$target==='all'?null:id_field('unit_id');
    $amounts=[];foreach(BILL_CHARGES as $key=>$label)$amounts[]=bill_minor(post_string($key));
    $total=array_sum($amounts);if($total<=0)throw new DomainException('Enter at least one positive charge.');
    $other=clean_field('other_label',100,$amounts[4]>0);if($amounts[4]===0)$other='';
    $db->beginTransaction();
    try{
        // Serializes issuance in this society; unique flat/month also protects resubmissions.
        sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        $count=bill_issue_locked($db,$society,$uid,$period,$due,$unit,$amounts,$other);
        $db->commit();return $count;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
// The caller holds a transaction and the society row lock.
function bill_issue_locked(PDO $db,array $society,int $uid,string $period,string $due,?int $unit,array $amounts,string $other):int {
    $sid=(int)$society['id'];$quote=tax_quote($db,$society,'maintenance',array_combine(['maintenance','bill_parking','sinking','repair','other'],$amounts));$total=array_sum($amounts)+tax_total($quote);
        $units=sql($db,"SELECT id,wing,flat_number FROM chs_units WHERE society_id=? AND status='active' AND unit_type='flat'".($unit===null?'':' AND id=?').' ORDER BY id FOR UPDATE',$unit===null?[$sid]:[$sid,$unit])->fetchAll();
        if(!$units)throw new DomainException('No matching active flats.');
        $count=0;
        foreach($units as $u){
            if(sql($db,'SELECT id FROM chs_bills WHERE society_id=? AND unit_id=? AND period_start=?',[$sid,$u['id'],$period])->fetchColumn())continue;
            $owner=sql($db,"SELECT id,name FROM chs_flat_owners WHERE society_id=? AND unit_id=? AND status='approved' FOR UPDATE",[$sid,$u['id']])->fetch();
            $issued=time();sql($db,'INSERT INTO chs_bills(society_id,unit_id,owner_id,flat_label,owner_name,period_start,due_date,currency,maintenance_minor,parking_minor,sinking_minor,repair_minor,other_minor,other_label,total_minor,issued_at,issued_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',array_merge([$sid,$u['id'],$owner['id']??null,unit_label($u),$owner['name']??'',$period,$due,$society['currency']],$amounts,[$other,$total,$issued,$uid]));
            tax_snapshot($db,$sid,'maintenance',(int)$db->lastInsertId(),$quote,$issued);
            $count++;
        }
    return $count;
}
function bill_payment(PDO $db,array $society,int $uid,int $id,string $action):void {
    $sid=(int)$society['id'];$db->beginTransaction();
    try{
        $bill=sql($db,'SELECT * FROM chs_bills WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
        if(!$bill)throw new DomainException('Bill not found.');
        if($action==='record'){
            $amount=bill_minor(post_string('amount'));$method=choice_field('method',array_keys(BILL_METHODS));
            $reference=clean_field('reference_no',100,$method!=='cash');
            $date=owner_date('payment_date');if($date>bill_today($society))throw new DomainException('Payment date cannot be in the future.');
            $key=post_string('request_key');if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new DomainException('Reload the payment form.');
            $old=sql($db,'SELECT id FROM chs_bill_payments WHERE bill_id=? AND request_key=?',[$id,$key])->fetchColumn();
            if(!$old){
                $paid=(int)sql($db,'SELECT COALESCE(SUM(amount_minor),0) FROM chs_bill_payments WHERE bill_id=? AND society_id=? AND reversed_at IS NULL',[$id,$sid])->fetchColumn();
                if($amount<=0||$amount>(int)$bill['total_minor']-$paid)throw new DomainException('Payment must be positive and cannot exceed the outstanding balance.');
                sql($db,'INSERT INTO chs_bill_payments(bill_id,society_id,amount_minor,method,reference_no,payment_date,request_key,recorded_at,recorded_by) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$sid,$amount,$method,$reference,$date,$key,time(),$uid]);
            }
        }elseif($action==='reverse'){
            $reason=clean_field('reason',200);
            $r=sql($db,'UPDATE chs_bill_payments SET reversed_at=?,reversed_by=?,reversal_reason=? WHERE id=? AND bill_id=? AND society_id=? AND reversed_at IS NULL',[time(),$uid,$reason,id_field('payment_id'),$id,$sid]);
            if(!$r->rowCount())throw new DomainException('Payment not found or already reversed.');
        }else throw new DomainException('Invalid action.');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
