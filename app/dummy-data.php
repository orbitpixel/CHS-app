<?php
declare(strict_types=1);
require_once __DIR__.'/modules.php';

// The registry contains exact primary keys of rows inserted by this feature.
// It is written in the same transaction as the samples. No prefix-based or table-wide deletions.
function dummy_keys():array {
    $keys=array_fill_keys(explode(' ','chs_users chs_memberships chs_units chs_flat_owners chs_owner_family chs_owner_tenants chs_staff chs_visits chs_bills chs_bill_payments chs_parking_spaces chs_parking_assignments chs_parking_charges chs_complaints chs_complaint_events chs_notices chs_facilities chs_facility_bookings chs_vendors chs_assets chs_finance_vouchers'),['id']);
    return $keys+['chs_membership_roles'=>['membership_id','role'],'chs_staff_accounts'=>['staff_id'],'chs_staff_usernames'=>['staff_id'],'chs_visit_units'=>['visit_id']];
}
function dummy_schema(PDO $db):void {
    // Legacy installations of the previous isolated demo feature have no row registry.
    if(table_exists($db,'chs_demo_guard')&&$db->query('SELECT seeded_at FROM chs_demo_guard WHERE id=1')->fetchColumn())
        throw new DomainException('This database contains legacy untracked demo data. Use your original SNCHS database instead.');
    $db->exec("CREATE TABLE IF NOT EXISTS chs_dummy_rows (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL,
        table_name VARCHAR(64) NOT NULL, row_keys VARCHAR(255) NOT NULL,
        UNIQUE KEY dummy_row(society_id,table_name,row_keys)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function dummy_count(PDO $db,int $sid):int {
    return (int)sql($db,'SELECT COUNT(*) FROM chs_dummy_rows WHERE society_id=?',[$sid])->fetchColumn();
}
function dummy_begin(PDO $db,int $sid,int $uid):void {
    $db->beginTransaction();
    if(!sql($db,"SELECT id FROM chs_societies WHERE id=? AND slug=? AND status='active' FOR UPDATE",[$sid,SNCHS_PRIMARY_SLUG])->fetchColumn()||
       !sql($db,"SELECT u.id FROM chs_users u JOIN chs_memberships m ON m.user_id=u.id JOIN chs_membership_roles r ON r.membership_id=m.id WHERE u.id=? AND u.active=1 AND m.society_id=? AND m.status='active' AND r.role='society_admin'",[$uid,$sid])->fetchColumn())
        throw new DomainException('An active SNCHS administrator is required.');
    $actual=$db->query("SELECT table_name,engine FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach(array_merge(array_keys(dummy_keys()),['chs_dummy_rows']) as $table){
        if(($actual[$table]??null)!=='InnoDB')throw new DomainException('Unexpected database schema. No records changed.');
    }
    if((int)$db->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND delete_rule NOT IN ('RESTRICT','NO ACTION')")->fetchColumn()>0)
        throw new DomainException('Unexpected cascading foreign keys. No records changed.');
}
final class DummyWriter {
    public function __construct(private PDO $db,private int $sid){}
    public function insert(string $table,array $values):int {
        $keys=dummy_keys()[$table]??throw new LogicException('Untracked dummy table');
        $fields=implode(',',array_map(fn($k)=>'`'.$k.'`',array_keys($values)));
        sql($this->db,'INSERT INTO `'.$table.'` ('.$fields.') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',array_values($values));
        $id=(int)$this->db->lastInsertId();$row=[];
        foreach($keys as $key)$row[$key]=$key==='id'?$id:$values[$key];
        sql($this->db,'INSERT INTO chs_dummy_rows(society_id,table_name,row_keys) VALUES(?,?,?)',[$this->sid,$table,json_encode($row,JSON_THROW_ON_ERROR)]);
        return $id;
    }
}
function dummy_key():string{return bin2hex(random_bytes(16));}
function dummy_account(DummyWriter $writer,int $sid,string $email,string $hash,?string $role):int {
    $uid= $writer->insert('chs_users',['email'=>$email,'password_hash'=>$hash]);
    if($role!==null){
        $mid= $writer->insert('chs_memberships',['user_id'=>$uid,'society_id'=>$sid,'status'=>'active']);
         $writer->insert('chs_membership_roles',['membership_id'=>$mid,'role'=>$role]);
    }
    return $uid;
}
function dummy_seed(PDO $db,array $society,int $admin):string {
    $sid=(int)$society['id'];$now=time();$today=new DateTimeImmutable('today',new DateTimeZone($society['timezone']));$date=$today->format('Y-m-d');$month=$today->modify('first day of this month');$currency=$society['currency'];
    $password=bin2hex(random_bytes(12));$hash=password_hash($password,PASSWORD_DEFAULT);
    try{
        dummy_begin($db,$sid,$admin);
        if(dummy_count($db,$sid)>0)throw new DomainException('Dummy data already exists. Clear it first.');
        $writer=new DummyWriter($db,$sid);
        $owners=[];
        for($i=1;$i<=40;$i++){
            $n=sprintf('%02d',$i);$wing="DUMMY-".chr(65+intdiv($i-1,10));$flat=(string)(101+($i-1)%10);$approved=$i<=36;
            $unit= $writer->insert('chs_units',['society_id'=>$sid,'wing'=>$wing,'flat_number'=>$flat,'unit_type'=>'flat','occupancy_declaration'=>$approved?($i<=10?'tenant':'owner'):'unknown','created_at'=>$now,'updated_at'=>$now]);
            $email="dummy-owner$n@example.test";$uid=dummy_account($writer,$sid,$email,$hash,$approved?'flat_owner':null);$name="Dummy Owner $n";
            $owner= $writer->insert('chs_flat_owners',['user_id'=>$uid,'society_id'=>$sid,'unit_id'=>$unit,'name'=>$name,'phone'=>'','contact_email'=>$email,'status'=>$approved?'approved':'pending','bike_count'=>1,'car_count'=>$i<=20?1:0,'created_at'=>$now,'reviewed_at'=>$approved?$now:null,'reviewed_by'=>$approved?$admin:null]);
            $owners[]=['id'=>$owner,'unit'=>$unit,'uid'=>$uid,'name'=>$name,'label'=>unit_label(['wing'=>$wing,'flat_number'=>$flat])];
            for($j=1;$j<=($i<=20?3:2);$j++) $writer->insert('chs_owner_family',['owner_id'=>$owner,'name'=>"Dummy Family $n-$j",'relationship'=>$j===1?'Spouse':'Child','created_at'=>$now]);
            if($i<=10) $writer->insert('chs_owner_tenants',['owner_id'=>$owner,'name'=>"Dummy Tenant $n",'phone'=>'','email'=>"dummy-tenant$n@example.test",'start_date'=>$month->format('Y-m-d'),'created_at'=>$now]);
        }
        for($i=1;$i<=8;$i++){
            $staff= $writer->insert('chs_staff',['society_id'=>$sid,'name'=>"Dummy Staff $i",'staff_role'=>$i<=4?'security':'maintenance','shift'=>$i%2?'Day':'Night','created_at'=>$now,'created_by'=>$admin,'updated_at'=>$now,'updated_by'=>$admin]);
            if($i===1){
                $security=dummy_account($writer,$sid,'dummy-security@example.test',$hash,'security');
                 $writer->insert('chs_staff_accounts',['staff_id'=>$staff,'user_id'=>$security,'created_by'=>$admin,'updated_by'=>$admin]);
                 $writer->insert('chs_staff_usernames',['staff_id'=>$staff,'username'=>'dummy-security']);
            }
        }
        for($i=0;$i<50;$i++){
            $o=$owners[$i%40];$in=$now-3600-($i<10?$i*120:intdiv($i,10)*86400+$i*120);$out=$i<10?null:$in+1800;
            $visit= $writer->insert('chs_visits',['society_id'=>$sid,'visitor_name'=>'Dummy Visitor '.($i+1),'destination'=>$o['label'],'purpose'=>['delivery','service','guest','other'][$i%4],'checked_in_at'=>$in,'checked_in_by'=>$security,'checked_out_at'=>$out,'checked_out_by'=>$out===null?null:$security]);
             $writer->insert('chs_visit_units',['visit_id'=>$visit,'society_id'=>$sid,'unit_id'=>$o['unit']]);
        }
        $billIndex=0;
        for($i=2;$i>=0;$i--){
            $period=$month->modify("-$i months");$issued=$period->getTimestamp();
            foreach($owners as $j=>$o){
                $bid=$writer->insert('chs_bills',['society_id'=>$sid,'unit_id'=>$o['unit'],'owner_id'=>$j<36?$o['id']:null,'flat_label'=>$o['label'],'owner_name'=>$j<36?$o['name']:'','period_start'=>$period->format('Y-m-d'),'due_date'=>$period->modify('+9 days')->format('Y-m-d'),'currency'=>$currency,'maintenance_minor'=>150000,'parking_minor'=>0,'sinking_minor'=>20000,'repair_minor'=>10000,'other_minor'=>0,'total_minor'=>180000,'issued_at'=>$issued,'issued_by'=>$admin]);
                if($billIndex%3!==0)$writer->insert('chs_bill_payments',['society_id'=>$sid,'bill_id'=>$bid,'amount_minor'=>$billIndex%3===1?180000:90000,'method'=>'cash','payment_date'=>$date,'request_key'=>dummy_key(),'recorded_at'=>$now,'recorded_by'=>$admin]);
                $billIndex++;
            }
        }
        for($i=0;$i<40;$i++){
            $type=$i<20?'car':'bike';$number=($type==='car'?'DUMMY-C-':'DUMMY-B-').sprintf('%02d',1+$i%20);
            $space= $writer->insert('chs_parking_spaces',['society_id'=>$sid,'vehicle_type'=>$type,'parking_number'=>$number,'created_at'=>$now,'created_by'=>$admin]);
            if($i%2===0){
                $o=$owners[$i%20];$rate=$type==='car'?50000:10000;
                $aid=$writer->insert('chs_parking_assignments',['society_id'=>$sid,'space_id'=>$space,'owner_id'=>$o['id'],'flat_label'=>$o['label'],'assignee_name'=>$o['name'],'billing_cycle'=>'monthly','rate_minor'=>$rate,'currency'=>$currency,'first_period'=>$month->format('Y-m-d'),'assigned_at'=>$now,'assigned_by'=>$admin]);
                $writer->insert('chs_parking_charges',['society_id'=>$sid,'assignment_id'=>$aid,'owner_id'=>$o['id'],'parking_number'=>$number,'vehicle_type'=>$type,'flat_label'=>$o['label'],'assignee_name'=>$o['name'],'billing_cycle'=>'monthly','period_start'=>$month->format('Y-m-d'),'period_end'=>$month->modify('last day of this month')->format('Y-m-d'),'due_date'=>$month->modify('+9 days')->format('Y-m-d'),'total_minor'=>$rate,'currency'=>$currency,'issued_at'=>$now,'issued_by'=>$admin]);
            }
        }
        for($i=0;$i<15;$i++){
            $o=$owners[$i];$category=['plumbing','electrical','cleaning','lift','parking'][$i%5];$status=['open','in_progress','resolved'][$i%3];
            $cid= $writer->insert('chs_complaints',['society_id'=>$sid,'owner_id'=>$o['id'],'unit_id'=>$o['unit'],'flat_label'=>$o['label'],'owner_name'=>$o['name'],'subject'=>'Dummy '.ucfirst($category).' request','description'=>'Synthetic maintenance request for testing.','category'=>$category,'priority'=>$i%4===0?'high':'normal','status'=>$status,'request_key'=>dummy_key(),'created_at'=>$now,'updated_at'=>$now]);
             $writer->insert('chs_complaint_events',['complaint_id'=>$cid,'society_id'=>$sid,'actor_id'=>$o['uid'],'actor_role'=>'owner','event_type'=>'created','status'=>'open','note'=>'Dummy request','created_at'=>$now]);
            if($status!=='open') $writer->insert('chs_complaint_events',['complaint_id'=>$cid,'society_id'=>$sid,'actor_id'=>$admin,'actor_role'=>'management','event_type'=>$status==='resolved'?'resolved':'updated','status'=>$status,'note'=>'Dummy update','created_at'=>$now]);
        }
        foreach(['Water supply','Society meeting','Lift service','Community event','Parking reminder'] as $i=>$title)
             $writer->insert('chs_notices',['society_id'=>$sid,'title'=>"Dummy: $title",'body'=>'Sample announcement for the test dataset.','category'=>'general','status'=>$i===4?'draft':'published','starts_on'=>$date,'request_key'=>dummy_key(),'created_by'=>$admin,'created_at'=>$now,'updated_by'=>$admin,'updated_at'=>$now,'published_by'=>$i===4?null:$admin,'published_at'=>$i===4?null:$now]);
        foreach(['Community hall'=>'hall','Garden'=>'garden'] as $name=>$category){
            $fid= $writer->insert('chs_facilities',['society_id'=>$sid,'name'=>"Dummy $name",'category'=>$category,'capacity'=>50,'opens_at'=>'08:00:00','closes_at'=>'20:00:00','created_at'=>$now,'updated_at'=>$now,'updated_by'=>$admin]);
            for($i=0;$i<2;$i++){$o=$owners[$i]; $writer->insert('chs_facility_bookings',['society_id'=>$sid,'facility_id'=>$fid,'owner_id'=>$o['id'],'unit_id'=>$o['unit'],'owner_name'=>$o['name'],'flat_label'=>$o['label'],'facility_name'=>"Dummy $name",'booking_date'=>$today->modify('+'.($i+1).' days')->format('Y-m-d'),'starts_at'=>'10:00:00','ends_at'=>'12:00:00','attendees'=>10,'purpose'=>'Dummy gathering','status'=>$i?'approved':'pending','request_key'=>dummy_key(),'created_at'=>$now,'updated_at'=>$now]);}
        }
        $vendors=[];
        for($i=1;$i<=10;$i++)$vendors[]= $writer->insert('chs_vendors',['society_id'=>$sid,'name'=>"Dummy Vendor $i",'category'=>['lift','electrical','security','plumbing','housekeeping'][$i%5],'created_at'=>$now,'updated_at'=>$now,'updated_by'=>$admin]);
        for($i=1;$i<=15;$i++) $writer->insert('chs_assets',['society_id'=>$sid,'asset_code'=>sprintf('DUMMY-%03d',$i),'name'=>"Dummy Asset $i",'category'=>'other','location'=>'Common area','vendor_id'=>$vendors[$i%10],'created_at'=>$now,'created_by'=>$admin,'updated_at'=>$now,'updated_by'=>$admin]);
        for($i=1;$i<=5;$i++) $writer->insert('chs_finance_vouchers',['society_id'=>$sid,'kind'=>'expense','debit_account'=>'repairs','credit_account'=>'bank','amount_minor'=>$i*10000,'currency'=>$currency,'entry_date'=>$date,'description'=>"Dummy repair expense $i",'request_key'=>dummy_key(),'recorded_at'=>$now,'recorded_by'=>$admin]);
        $db->commit();return $password;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function dummy_clear(PDO $db,int $sid,int $admin):void {
    try{
        dummy_begin($db,$sid,$admin);
        $rows=sql($db,'SELECT table_name,row_keys FROM chs_dummy_rows WHERE society_id=? ORDER BY id DESC FOR UPDATE',[$sid])->fetchAll();
        // Never remove a sample user who was subsequently promoted to management.
        foreach($rows as $r){
            $table=$r['table_name'];$key=json_decode($r['row_keys'],true,512,JSON_THROW_ON_ERROR);
            if(array_keys($key)!==(dummy_keys()[$table]??null))throw new DomainException('Invalid dummy registry; no records changed.');
            if($table==='chs_users'&&sql($db,"SELECT u.id FROM chs_users u LEFT JOIN chs_memberships m ON m.user_id=u.id LEFT JOIN chs_membership_roles r ON r.membership_id=m.id WHERE u.id=? AND (u.is_platform_admin=1 OR r.role IN ('society_admin','manager'))",[$key['id']])->fetchColumn())
                throw new DomainException('A dummy account now has management privileges. Remove that role before clearing.');
            if(in_array($table,['chs_bills','chs_parking_charges'],true)&&sql($db,'SELECT id FROM chs_tax_output WHERE society_id=? AND source_type=? AND source_id=?',[$sid,$table==='chs_bills'?'maintenance':'parking',$key['id']])->fetchColumn())
                throw new DomainException('A dummy charge has a tax record. Clear its linked test data first.');
        }
        // Reverse creation order removes tracked children first. Untracked linked records block via FK.
        foreach($rows as $r){
            $table=$r['table_name'];$key=json_decode($r['row_keys'],true,512,JSON_THROW_ON_ERROR);
            $where=implode(' AND ',array_map(fn($k)=>'`'.$k.'`=?',array_keys($key)));
            sql($db,'DELETE FROM `'.$table.'` WHERE '.$where,array_values($key));
        }
        sql($db,'DELETE FROM chs_dummy_rows WHERE society_id=?',[$sid]);$db->commit();
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('Some dummy records have additional linked records. Remove those test dependencies first. Nothing was cleared.');
        throw $e;
    }
}
