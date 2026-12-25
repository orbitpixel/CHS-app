<?php
declare(strict_types=1);
require_once __DIR__.'/parking.php';

// Child tables precede parents. Never disable foreign-key checks.
function demo_tables():array {
    return explode(' ','chs_assets chs_bill_payments chs_billing_schedules chs_complaint_attachments chs_complaint_events chs_facility_events chs_finance_attachments chs_login_attempts chs_notice_attachments chs_notice_reads chs_owner_family chs_parking_claims chs_parking_payments chs_staff_usernames chs_tax_expenses chs_tax_movements chs_tax_output chs_tax_settings chs_tenant_documents chs_unit_residents chs_vendor_contract_docs chs_vendor_invoice_docs chs_vendor_payments chs_visit_photos chs_visit_units chs_bills chs_complaints chs_facility_bookings chs_finance_vouchers chs_notices chs_parking_charges chs_residents chs_staff_accounts chs_vendor_invoices chs_visits chs_facilities chs_parking_assignments chs_staff chs_vendor_contracts chs_owner_tenants chs_parking_spaces chs_vendors chs_flat_owners chs_units');
}
function demo_begin(PDO $db,array $config,int $sid,int $uid):mixed {
    demo_assert_database($db,$config);
    $db->beginTransaction();
    $seeded=$db->query('SELECT seeded_at FROM chs_demo_guard WHERE id=1 FOR UPDATE')->fetchColumn();
    $known=array_merge(demo_tables(),explode(' ','chs_demo_guard chs_installation chs_users chs_societies chs_memberships chs_membership_roles chs_society_logos chs_society_profiles'));
    $actual=$db->query("SELECT table_name,engine FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
    if(array_diff($known,array_keys($actual))||array_diff(array_keys($actual),$known)||array_filter($actual,fn($e)=>$e!=='InnoDB'))
        throw new DomainException('Unexpected database schema. No records changed.');
    if((int)$db->query('SELECT COUNT(*) FROM chs_societies')->fetchColumn()!==1 ||
        !sql($db,"SELECT id FROM chs_societies WHERE id=? AND slug=? AND status='active' FOR UPDATE",[$sid,SNCHS_PRIMARY_SLUG])->fetchColumn() ||
        !sql($db,"SELECT u.id FROM chs_users u JOIN chs_memberships m ON m.user_id=u.id JOIN chs_membership_roles r ON r.membership_id=m.id WHERE u.id=? AND u.active=1 AND m.society_id=? AND m.status='active' AND r.role='society_admin'",[$uid,$sid])->fetchColumn())
        throw new DomainException('An active SNCHS administrator is required.');
    return $seeded;
}
function demo_insert(PDO $db,string $table,array $values):int {
    // All table and column names are code-defined constants, not request values.
    $fields=implode(',',array_map(fn($k)=>'`'.$k.'`',array_keys($values)));
    sql($db,'INSERT INTO `'.$table.'` ('.$fields.') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',array_values($values));
    return (int)$db->lastInsertId();
}
function demo_key():string{return bin2hex(random_bytes(16));}
function demo_account(PDO $db,int $sid,string $email,string $hash,?string $role):int {
    $uid=demo_insert($db,'chs_users',['email'=>$email,'password_hash'=>$hash]);
    if($role!==null){
        $mid=demo_insert($db,'chs_memberships',['user_id'=>$uid,'society_id'=>$sid,'status'=>'active']);
        demo_insert($db,'chs_membership_roles',['membership_id'=>$mid,'role'=>$role]);
    }
    return $uid;
}
function demo_seed(PDO $db,array $config,array $society,int $admin):string {
    $sid=(int)$society['id'];$now=time();$today=new DateTimeImmutable('today',new DateTimeZone($society['timezone']));$date=$today->format('Y-m-d');$month=$today->modify('first day of this month');$currency=$society['currency'];
    $password=bin2hex(random_bytes(12));$hash=password_hash($password,PASSWORD_DEFAULT);
    try{
        if(demo_begin($db,$config,$sid,$admin)!==null)throw new DomainException('Dummy data already exists. Clear it first.');
        foreach(demo_tables() as $table){if($table!=='chs_login_attempts'&&$db->query('SELECT 1 FROM `'.$table.'` LIMIT 1')->fetchColumn())throw new DomainException('Demo database contains operational records. Clear demo data first.');}
        $owners=[];
        for($i=1;$i<=40;$i++){
            $n=sprintf('%02d',$i);$wing=chr(65+intdiv($i-1,10));$flat=(string)(101+($i-1)%10);$approved=$i<=36;
            $unit=demo_insert($db,'chs_units',['society_id'=>$sid,'wing'=>$wing,'flat_number'=>$flat,'unit_type'=>'flat','occupancy_declaration'=>$approved?($i<=10?'tenant':'owner'):'unknown','created_at'=>$now,'updated_at'=>$now]);
            $email="demo-owner$n@example.test";$uid=demo_account($db,$sid,$email,$hash,$approved?'flat_owner':null);$name="Demo Owner $n";
            $owner=demo_insert($db,'chs_flat_owners',['user_id'=>$uid,'society_id'=>$sid,'unit_id'=>$unit,'name'=>$name,'phone'=>'','contact_email'=>$email,'status'=>$approved?'approved':'pending','bike_count'=>1,'car_count'=>$i<=20?1:0,'created_at'=>$now,'reviewed_at'=>$approved?$now:null,'reviewed_by'=>$approved?$admin:null]);
            $owners[]=['id'=>$owner,'unit'=>$unit,'uid'=>$uid,'name'=>$name,'label'=>unit_label(['wing'=>$wing,'flat_number'=>$flat])];
            for($j=1;$j<=($i<=20?3:2);$j++)demo_insert($db,'chs_owner_family',['owner_id'=>$owner,'name'=>"Demo Family $n-$j",'relationship'=>$j===1?'Spouse':'Child','created_at'=>$now]);
            if($i<=10)demo_insert($db,'chs_owner_tenants',['owner_id'=>$owner,'name'=>"Demo Tenant $n",'phone'=>'','email'=>"demo-tenant$n@example.test",'start_date'=>$month->format('Y-m-d'),'created_at'=>$now]);
        }
        for($i=1;$i<=8;$i++){
            $staff=demo_insert($db,'chs_staff',['society_id'=>$sid,'name'=>"Demo Staff $i",'staff_role'=>$i<=4?'security':'maintenance','shift'=>$i%2?'Day':'Night','created_at'=>$now,'created_by'=>$admin,'updated_at'=>$now,'updated_by'=>$admin]);
            if($i===1){
                $security=demo_account($db,$sid,'demo-security@example.test',$hash,'security');
                demo_insert($db,'chs_staff_accounts',['staff_id'=>$staff,'user_id'=>$security,'created_by'=>$admin,'updated_by'=>$admin]);
                demo_insert($db,'chs_staff_usernames',['staff_id'=>$staff,'username'=>'demo-security']);
            }
        }
        for($i=0;$i<50;$i++){
            $o=$owners[$i%40];$in=$now-3600-($i<10?$i*120:intdiv($i,10)*86400+$i*120);$out=$i<10?null:$in+1800;
            $visit=demo_insert($db,'chs_visits',['society_id'=>$sid,'visitor_name'=>'Demo Visitor '.($i+1),'destination'=>$o['label'],'purpose'=>['delivery','service','guest','other'][$i%4],'checked_in_at'=>$in,'checked_in_by'=>$security,'checked_out_at'=>$out,'checked_out_by'=>$out===null?null:$security]);
            demo_insert($db,'chs_visit_units',['visit_id'=>$visit,'society_id'=>$sid,'unit_id'=>$o['unit']]);
        }
        for($i=2;$i>=0;$i--){$period=$month->modify("-$i months");bill_issue_locked($db,$society,$admin,$period->format('Y-m-d'),$period->modify('+9 days')->format('Y-m-d'),null,[150000,0,20000,10000,0],'');}
        foreach(sql($db,'SELECT id,total_minor FROM chs_bills ORDER BY id')->fetchAll() as $i=>$bill){
            if($i%3!==0)demo_insert($db,'chs_bill_payments',['society_id'=>$sid,'bill_id'=>$bill['id'],'amount_minor'=>$i%3===1?(int)$bill['total_minor']:intdiv((int)$bill['total_minor'],2),'method'=>'cash','payment_date'=>$date,'request_key'=>demo_key(),'recorded_at'=>$now,'recorded_by'=>$admin]);
        }
        for($i=0;$i<40;$i++){
            $type=$i<20?'car':'bike';$number=($type==='car'?'C-':'B-').sprintf('%02d',1+$i%20);
            $space=demo_insert($db,'chs_parking_spaces',['society_id'=>$sid,'vehicle_type'=>$type,'parking_number'=>$number,'created_at'=>$now,'created_by'=>$admin]);
            if($i%2===0){$o=$owners[$i%20];demo_insert($db,'chs_parking_assignments',['society_id'=>$sid,'space_id'=>$space,'owner_id'=>$o['id'],'flat_label'=>$o['label'],'assignee_name'=>$o['name'],'billing_cycle'=>'monthly','rate_minor'=>$type==='car'?50000:10000,'currency'=>$currency,'first_period'=>$month->format('Y-m-d'),'assigned_at'=>$now,'assigned_by'=>$admin]);}
        }
        parking_generate_locked($db,$society,$month->format('Y-m-d'),$month->modify('+9 days')->format('Y-m-d'),$admin);
        for($i=0;$i<15;$i++){
            $o=$owners[$i];$category=['plumbing','electrical','cleaning','lift','parking'][$i%5];$status=['open','in_progress','resolved'][$i%3];
            $cid=demo_insert($db,'chs_complaints',['society_id'=>$sid,'owner_id'=>$o['id'],'unit_id'=>$o['unit'],'flat_label'=>$o['label'],'owner_name'=>$o['name'],'subject'=>'Demo '.ucfirst($category).' request','description'=>'Synthetic maintenance request for testing.','category'=>$category,'priority'=>$i%4===0?'high':'normal','status'=>$status,'request_key'=>demo_key(),'created_at'=>$now,'updated_at'=>$now]);
            demo_insert($db,'chs_complaint_events',['complaint_id'=>$cid,'society_id'=>$sid,'actor_id'=>$o['uid'],'actor_role'=>'owner','event_type'=>'created','status'=>'open','note'=>'Demo request','created_at'=>$now]);
            if($status!=='open')demo_insert($db,'chs_complaint_events',['complaint_id'=>$cid,'society_id'=>$sid,'actor_id'=>$admin,'actor_role'=>'management','event_type'=>$status==='resolved'?'resolved':'updated','status'=>$status,'note'=>'Demo update','created_at'=>$now]);
        }
        foreach(['Water supply','Society meeting','Lift service','Community event','Parking reminder'] as $i=>$title)
            demo_insert($db,'chs_notices',['society_id'=>$sid,'title'=>"Demo: $title",'body'=>'Sample announcement for the demo workspace.','category'=>'general','status'=>$i===4?'draft':'published','starts_on'=>$date,'request_key'=>demo_key(),'created_by'=>$admin,'created_at'=>$now,'updated_by'=>$admin,'updated_at'=>$now,'published_by'=>$i===4?null:$admin,'published_at'=>$i===4?null:$now]);
        foreach(['Community hall'=>'hall','Garden'=>'garden'] as $name=>$category){
            $fid=demo_insert($db,'chs_facilities',['society_id'=>$sid,'name'=>"Demo $name",'category'=>$category,'capacity'=>50,'opens_at'=>'08:00:00','closes_at'=>'20:00:00','created_at'=>$now,'updated_at'=>$now,'updated_by'=>$admin]);
            for($i=0;$i<2;$i++){$o=$owners[$i];demo_insert($db,'chs_facility_bookings',['society_id'=>$sid,'facility_id'=>$fid,'owner_id'=>$o['id'],'unit_id'=>$o['unit'],'owner_name'=>$o['name'],'flat_label'=>$o['label'],'facility_name'=>"Demo $name",'booking_date'=>$today->modify('+'.($i+1).' days')->format('Y-m-d'),'starts_at'=>'10:00:00','ends_at'=>'12:00:00','attendees'=>10,'purpose'=>'Demo gathering','status'=>$i?'approved':'pending','request_key'=>demo_key(),'created_at'=>$now,'updated_at'=>$now]);}
        }
        $vendors=[];
        for($i=1;$i<=10;$i++)$vendors[]=demo_insert($db,'chs_vendors',['society_id'=>$sid,'name'=>"Demo Vendor $i",'category'=>['lift','electrical','security','plumbing','housekeeping'][$i%5],'created_at'=>$now,'updated_at'=>$now,'updated_by'=>$admin]);
        for($i=1;$i<=15;$i++)demo_insert($db,'chs_assets',['society_id'=>$sid,'asset_code'=>sprintf('DEMO-%03d',$i),'name'=>"Demo Asset $i",'category'=>'other','location'=>'Common area','vendor_id'=>$vendors[$i%10],'created_at'=>$now,'created_by'=>$admin,'updated_at'=>$now,'updated_by'=>$admin]);
        for($i=1;$i<=5;$i++)demo_insert($db,'chs_finance_vouchers',['society_id'=>$sid,'kind'=>'expense','debit_account'=>'repairs','credit_account'=>'bank','amount_minor'=>$i*10000,'currency'=>$currency,'entry_date'=>$date,'description'=>"Demo repair expense $i",'request_key'=>demo_key(),'recorded_at'=>$now,'recorded_by'=>$admin]);
        sql($db,'UPDATE chs_demo_guard SET seeded_at=? WHERE id=1',[$now]);$db->commit();return $password;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function demo_clear(PDO $db,array $config,int $sid,int $admin):void {
    try{
        demo_begin($db,$config,$sid,$admin);
        $keep=sql($db,"SELECT DISTINCT u.id FROM chs_users u LEFT JOIN chs_memberships m ON m.user_id=u.id LEFT JOIN chs_membership_roles r ON r.membership_id=m.id WHERE u.is_platform_admin=1 OR r.role IN ('society_admin','manager')")->fetchAll(PDO::FETCH_COLUMN);
        if(!in_array($admin,array_map('intval',$keep),true))throw new DomainException('No administrator to preserve.');
        foreach(demo_tables() as $table)$db->exec('DELETE FROM `'.$table.'`');
        $marks=implode(',',array_fill(0,count($keep),'?'));
        sql($db,"DELETE r FROM chs_membership_roles r JOIN chs_memberships m ON m.id=r.membership_id WHERE m.user_id NOT IN ($marks)",$keep);
        sql($db,"DELETE FROM chs_memberships WHERE user_id NOT IN ($marks)",$keep);
        sql($db,"DELETE FROM chs_users WHERE id NOT IN ($marks)",$keep);
        $db->exec('UPDATE chs_demo_guard SET seeded_at=NULL WHERE id=1');$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
