<?php
declare(strict_types=1);
require_once __DIR__.'/billing.php';
const PARKING_TYPES=['car'=>'Open car parking','bike'=>'Common bike parking'];
const PARKING_CYCLES=['monthly'=>'Monthly','yearly'=>'Yearly'];
function parking_scope(PDO $db,array $user):array {
    $owner=owner_by_user($db,(int)$user['id']);
    if($owner){if(!owner_ready($owner))fail_page('Owner approval required.',403);$society=sql($db,'SELECT id,name,currency,timezone FROM chs_societies WHERE id=?',[$owner['society_id']])->fetch();}
    else{$society=selected_society($db,$user);if(!can_access($society,'parking'))fail_page('Access denied.',403);}
    return [$society,$owner];
}
function parking_number(string $field='parking_number'):string {
    $v=strtoupper(clean_field($field,50));if(!preg_match('/^[A-Z0-9][A-Z0-9 .\/_-]{0,49}$/D',$v))throw new DomainException('Use a parking number containing letters, digits, spaces, hyphens, dots or slashes.');return $v;
}
function parking_vehicle():string {
    $v=strtoupper(clean_field('vehicle_registration',30,false));
    if($v!==''&&!preg_match('/^[A-Z0-9 -]+$/D',$v))throw new DomainException('Enter a valid vehicle registration.');return $v;
}
function parking_lock(PDO $db,int $sid):void {
    if(!sql($db,"SELECT id FROM chs_societies WHERE id=? AND status='active' FOR UPDATE",[$sid])->fetchColumn())throw new DomainException('Society unavailable.');
}
function parking_owner(PDO $db,int $sid,int $oid):array {
    $o=sql($db,"SELECT o.*,u.wing,u.flat_number FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE o.id=? AND o.society_id=? AND o.status='approved' AND u.status='active' AND u.unit_type='flat' FOR UPDATE",[$oid,$sid])->fetch();
    if(!$o)throw new DomainException('Choose an approved flat owner.');return $o;
}
function parking_inventory(PDO $db,int $sid,int $uid):void {
    $type=choice_field('vehicle_type',array_keys(PARKING_TYPES));$number=parking_number();
    $count=filter_var(post_string('count'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>250]]);
    $start=filter_var(post_string('start_number'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999999]]);
    if(!$count||($count>1&&!$start))throw new DomainException('Enter between 1 and 250 spaces and a valid starting number.');
    for($i=0;$i<$count;$i++){
        $label=$count===1?$number:$number.($start+$i);
        if(strlen($label)>50)throw new DomainException('Parking number too long.');
        sql($db,'INSERT INTO chs_parking_spaces(society_id,vehicle_type,parking_number,created_at,created_by) VALUES(?,?,?,?,?)',[$sid,$type,$label,time(),$uid]);
    }
}
function parking_claim(PDO $db,int $sid,array $owner):void {
    $o=parking_owner($db,$sid,(int)$owner['id']);
    if(!owner_ready(owner_by_user($db,(int)$owner['user_id'])))throw new DomainException('Owner approval required.');
    $type=choice_field('vehicle_type',array_keys(PARKING_TYPES));$number=parking_number();$vehicle=parking_vehicle();
    if(sql($db,"SELECT id FROM chs_parking_claims WHERE society_id=? AND owner_id=? AND vehicle_type=? AND parking_number=? AND status='pending'",[$sid,$o['id'],$type,$number])->fetchColumn())throw new DomainException('This parking number is already awaiting review.');
    if(sql($db,'SELECT a.id FROM chs_parking_assignments a JOIN chs_parking_spaces s ON s.id=a.space_id WHERE a.society_id=? AND a.owner_id=? AND a.released_at IS NULL AND s.vehicle_type=? AND s.parking_number=?',[$sid,$o['id'],$type,$number])->fetchColumn())throw new DomainException('This parking number is already assigned to your flat.');
    sql($db,'INSERT INTO chs_parking_claims(society_id,owner_id,vehicle_type,parking_number,vehicle_registration,created_at) VALUES(?,?,?,?,?,?)',[$sid,$o['id'],$type,$number,$vehicle,time()]);
}
function parking_assign(PDO $db,array $society,int $uid):void {
    $sid=(int)$society['id'];$oid=id_field('owner_id');$o=parking_owner($db,$sid,$oid);$fid=id_field('space_id');
    $f=sql($db,'SELECT * FROM chs_parking_spaces WHERE id=? AND society_id=? AND active=1 FOR UPDATE',[$fid,$sid])->fetch();
    if(!$f||sql($db,'SELECT id FROM chs_parking_assignments WHERE active_space=?',[$fid])->fetchColumn())throw new DomainException('Parking number is unavailable.');
    $tenant=null;$name=$o['name'];$today=bill_today($society);
    if(post_string('tenant_id')!==''&&post_string('tenant_id')!=='0'){
        $tenant=id_field('tenant_id');$t=sql($db,'SELECT * FROM chs_owner_tenants WHERE id=? AND owner_id=? AND start_date<=? AND (end_date IS NULL OR end_date>=?) FOR UPDATE',[$tenant,$oid,$today,$today])->fetch();
        if(!$t)throw new DomainException('Choose a current tenant belonging to that flat owner.');$name=$t['name'];
    }
    $cycle=choice_field('billing_cycle',array_keys(PARKING_CYCLES));$rate=bill_minor(post_string('rate'));$period=bill_period(post_string('first_month'));
    if($period<substr($today,0,7).'-01'||$period>(new DateTimeImmutable(substr($today,0,7).'-01'))->modify('+12 months')->format('Y-m-d'))throw new DomainException('Choose the current month or a month within the next year.');
    $claim=null;$vehicle=parking_vehicle();
    if(post_string('claim_id')!==''&&post_string('claim_id')!=='0'){
        $claim=id_field('claim_id');$c=sql($db,"SELECT * FROM chs_parking_claims WHERE id=? AND society_id=? AND owner_id=? AND status='pending' FOR UPDATE",[$claim,$sid,$oid])->fetch();
        if(!$c||$c['vehicle_type']!==$f['vehicle_type']||strcasecmp($c['parking_number'],$f['parking_number'])!==0)throw new DomainException('Choose the parking number matching the owner claim.');
        if($vehicle==='')$vehicle=$c['vehicle_registration'];
    }
    sql($db,'INSERT INTO chs_parking_assignments(society_id,space_id,owner_id,tenant_id,flat_label,assignee_name,vehicle_registration,billing_cycle,rate_minor,currency,first_period,assigned_at,assigned_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$fid,$oid,$tenant,unit_label($o),$name,$vehicle,$cycle,$rate,$society['currency'],$period,time(),$uid]);
    if($claim!==null)sql($db,"UPDATE chs_parking_claims SET status='assigned',reviewed_at=?,reviewed_by=? WHERE id=? AND society_id=?", [time(),$uid,$claim,$sid]);
    // Also resolve a matching pending number submitted by this same owner.
    sql($db,"UPDATE chs_parking_claims SET status='assigned',reviewed_at=?,reviewed_by=? WHERE society_id=? AND owner_id=? AND vehicle_type=? AND parking_number=? AND status='pending'",[time(),$uid,$sid,$oid,$f['vehicle_type'],$f['parking_number']]);
}
function parking_mutate(PDO $db,array $society,?array $owner,int $uid):string {
    $sid=(int)$society['id'];$action=post_string('action');$db->beginTransaction();
    try{
        parking_lock($db,$sid);
        if($owner){
            if(!in_array($action,['claim','withdraw'],true))fail_page('Access denied.',403);
            if($action==='claim'){parking_claim($db,$sid,$owner);$msg='Parking number submitted for management verification.';}
            else{$r=sql($db,"UPDATE chs_parking_claims SET status='withdrawn',reviewed_at=?,reviewed_by=? WHERE id=? AND society_id=? AND owner_id=? AND status='pending'",[time(),$uid,id_field('claim_id'),$sid,$owner['id']]);if(!$r->rowCount())throw new DomainException('Pending request not found.');$msg='Request withdrawn.';}
        }elseif($action==='add_spaces'){parking_inventory($db,$sid,$uid);$msg='Parking inventory added.';}
        elseif($action==='assign'){parking_assign($db,$society,$uid);$msg='Parking assigned.';}
        elseif($action==='release'){
            $reason=clean_field('reason',200);$r=sql($db,'UPDATE chs_parking_assignments SET released_at=?,released_by=?,release_reason=? WHERE id=? AND society_id=? AND released_at IS NULL',[time(),$uid,$reason,id_field('assignment_id'),$sid]);
            if(!$r->rowCount())throw new DomainException('Active assignment not found.');$msg='Parking released. Past charges remain on record.';
        }elseif($action==='reject_claim'){
            $r=sql($db,"UPDATE chs_parking_claims SET status='rejected',reviewed_at=?,reviewed_by=? WHERE id=? AND society_id=? AND status='pending' AND EXISTS (SELECT 1 FROM chs_flat_owners o WHERE o.id=chs_parking_claims.owner_id AND o.status IN ('approved','revoked'))",[time(),$uid,id_field('claim_id'),$sid]);if(!$r->rowCount())throw new DomainException('Pending request not found.');$msg='Request rejected.';
        }elseif($action==='toggle_space'){
            $fid=id_field('space_id');$active=choice_field('active',['0','1']);
            if($active==='0'&&sql($db,'SELECT id FROM chs_parking_assignments WHERE society_id=? AND active_space=?',[$sid,$fid])->fetchColumn())throw new DomainException('Release the current assignment before deactivating parking.');
            if(!sql($db,'SELECT id FROM chs_parking_spaces WHERE id=? AND society_id=?',[$fid,$sid])->fetchColumn())throw new DomainException('Parking number not found.');
            sql($db,'UPDATE chs_parking_spaces SET active=? WHERE id=? AND society_id=?',[$active,$fid,$sid]);$msg='Parking availability updated.';
        }elseif($action==='generate'){
            $period=bill_period(post_string('month'));$today=bill_today($society);$due=owner_date('due_date');
            if($period!==substr($today,0,7).'-01'||$due<$today)throw new DomainException('Choose the current billing month and a due date today or later.');
            $n=parking_generate_locked($db,$society,$period,$due,$uid);$msg=$n.' parking charge(s) issued.';
        }else throw new DomainException('Invalid action.');
        $db->commit();return $msg;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
// Caller holds society lock. Charges snapshot rates and are never rewritten.
function parking_generate_locked(PDO $db,array $society,string $period,string $due,?int $issuer=null):int {
    $sid=(int)$society['id'];$today=bill_today($society);$count=0;
    $rows=sql($db,"SELECT a.*,s.parking_number,s.vehicle_type FROM chs_parking_assignments a JOIN chs_parking_spaces s ON s.id=a.space_id AND s.society_id=a.society_id JOIN chs_flat_owners o ON o.id=a.owner_id AND o.society_id=a.society_id JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id LEFT JOIN chs_owner_tenants t ON t.id=a.tenant_id AND t.owner_id=a.owner_id WHERE a.society_id=? AND a.released_at IS NULL AND a.first_period<=? AND a.rate_minor>0 AND o.status='approved' AND u.status='active' AND u.unit_type='flat' AND (a.tenant_id IS NULL OR (t.id IS NOT NULL AND t.start_date<=? AND (t.end_date IS NULL OR t.end_date>=?))) ORDER BY a.id FOR UPDATE",[$sid,$period,$today,$today])->fetchAll();
    foreach($rows as $a){
        if($a['billing_cycle']==='yearly'&&substr($a['first_period'],5,2)!==substr($period,5,2))continue;
        if($a['currency']!==$society['currency'])throw new DomainException('Parking assignment currency differs from society currency.');
        if(sql($db,'SELECT id FROM chs_parking_charges WHERE assignment_id=? AND period_start=?',[$a['id'],$period])->fetchColumn())continue;
        $end=(new DateTimeImmutable($period))->modify($a['billing_cycle']==='yearly'?'+1 year -1 day':'+1 month -1 day')->format('Y-m-d');
        $quote=tax_quote($db,$society,'parking',['parking'=>(int)$a['rate_minor']]);
        $issued=time();sql($db,'INSERT INTO chs_parking_charges(society_id,assignment_id,owner_id,parking_number,vehicle_type,flat_label,assignee_name,billing_cycle,period_start,period_end,due_date,total_minor,currency,issued_at,issued_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$a['id'],$a['owner_id'],$a['parking_number'],$a['vehicle_type'],$a['flat_label'],$a['assignee_name'],$a['billing_cycle'],$period,$end,$due,(int)$a['rate_minor']+tax_total($quote),$a['currency'],$issued,$issuer??$a['assigned_by']]);tax_snapshot($db,$sid,'parking',(int)$db->lastInsertId(),$quote,$issued);$count++;
    }return $count;
}
function parking_charge(PDO $db,int $sid,?int $owner,int $id):?array {
    $r=sql($db,'SELECT c.*,COALESCE((SELECT SUM(p.amount_minor) FROM chs_parking_payments p WHERE p.charge_id=c.id AND p.society_id=c.society_id AND p.reversed_at IS NULL),0) paid_minor FROM chs_parking_charges c WHERE c.id=? AND c.society_id=?'.($owner!==null?' AND c.owner_id=?':''),$owner!==null?[$id,$sid,$owner]:[$id,$sid])->fetch();return $r?:null;
}
function parking_payment(PDO $db,array $society,int $uid,int $id):void {
    $sid=(int)$society['id'];$db->beginTransaction();
    try{
        $c=sql($db,'SELECT * FROM chs_parking_charges WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
        if(!$c)throw new DomainException('Parking charge not found.');
        $action=post_string('action');
        if($action==='record'){
            $amount=bill_minor(post_string('amount'));$method=choice_field('method',array_keys(BILL_METHODS));$reference=clean_field('reference_no',100,$method!=='cash');$date=owner_date('payment_date');$key=post_string('request_key');
            if($date>bill_today($society)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new DomainException('Invalid payment date or form.');
            if(!sql($db,'SELECT id FROM chs_parking_payments WHERE charge_id=? AND request_key=?',[$id,$key])->fetchColumn()){
                $paid=(int)sql($db,'SELECT COALESCE(SUM(amount_minor),0) FROM chs_parking_payments WHERE charge_id=? AND society_id=? AND reversed_at IS NULL',[$id,$sid])->fetchColumn();
                if($amount<=0||$amount>(int)$c['total_minor']-$paid)throw new DomainException('Payment must be positive and within the outstanding balance.');
                sql($db,'INSERT INTO chs_parking_payments(society_id,charge_id,amount_minor,method,reference_no,payment_date,request_key,recorded_at,recorded_by) VALUES(?,?,?,?,?,?,?,?,?)',[$sid,$id,$amount,$method,$reference,$date,$key,time(),$uid]);
            }
        }elseif($action==='reverse'){
            $r=sql($db,'UPDATE chs_parking_payments SET reversed_at=?,reversed_by=?,reversal_reason=? WHERE id=? AND charge_id=? AND society_id=? AND reversed_at IS NULL',[time(),$uid,clean_field('reason',200),id_field('payment_id'),$id,$sid]);if(!$r->rowCount())throw new DomainException('Payment not found or already reversed.');
        }else throw new DomainException('Invalid payment action.');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
