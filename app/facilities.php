<?php
declare(strict_types=1);
require_once __DIR__.'/owners.php';
const FACILITY_CATEGORIES=['hall'=>'Community hall','clubhouse'=>'Clubhouse','gym'=>'Gym','sports'=>'Sports court','garden'=>'Garden','other'=>'Other'];
const BOOKING_STATUSES=['pending'=>'Pending approval','approved'=>'Approved','rejected'=>'Rejected','cancelled'=>'Cancelled'];

function facility_scope(PDO $db,array $user):array {
    $owner=owner_by_user($db,(int)$user['id']);
    if($owner){
        if(!owner_ready($owner))fail_page('Owner approval required.',403);
        $society=sql($db,'SELECT id,name,timezone FROM chs_societies WHERE id=?',[$owner['society_id']])->fetch();
    }else{
        $society=selected_society($db,$user);
        if(!can_access($society,'facilities'))fail_page('Access denied.',403);
    }
    return [$society,$owner];
}
function facility_now(array $society):DateTimeImmutable {
    return new DateTimeImmutable('now',new DateTimeZone($society['timezone']));
}
function facility_time(string $v):string {
    if(!preg_match('/^(?:[01]\d|2[0-3]):(?:00|30)$/D',$v))throw new DomainException('Choose a time in 30-minute increments.');
    return $v.':00';
}
function facility_capacity(string $field):int {
    $v=filter_var(post_string($field),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]]);
    if($v===false)throw new DomainException('Enter a number from 1 to 1000.');return $v;
}
function facility_date(string $v,array $society,bool $future=true):string {
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new DomainException('Choose a valid date.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone($society['timezone']));
    if(!$d||$d->format('Y-m-d')!==$v||$v<'2000-01-01'||$v>'2099-12-31')throw new DomainException('Choose a valid date.');
    $today=facility_now($society)->format('Y-m-d');$max=facility_now($society)->modify('+90 days')->format('Y-m-d');
    if($future&&($v<$today||$v>$max))throw new DomainException('Choose a booking date within the next 90 days.');
    return $v;
}
function facility_has_future(array $b,array $society):bool {
    return $b['booking_date'].' '.$b['starts_at']>facility_now($society)->format('Y-m-d H:i:s');
}
function facility_booking_state(array $b,array $society):string {
    if($b['status']==='pending'&&!facility_has_future($b,$society))return 'Expired request';
    if($b['status']==='approved'&&$b['booking_date'].' '.$b['ends_at']<=facility_now($society)->format('Y-m-d H:i:s'))return 'Completed';
    return BOOKING_STATUSES[$b['status']];
}
function facility_save(PDO $db,array $society,int $uid,?int $id):void {
    $sid=(int)$society['id'];$name=clean_field('name',100);$category=choice_field('category',array_keys(FACILITY_CATEGORIES));
    $description=clean_field('description',1000,false);$capacity=facility_capacity('capacity');$open=facility_time(post_string('opens_at'));$close=facility_time(post_string('closes_at'));$active=choice_field('active',['0','1']);
    if($open>=$close)throw new DomainException('Closing time must be later than opening time on the same day.');
    $db->beginTransaction();
    try{
        if($id===null){
            sql($db,'INSERT INTO chs_facilities(society_id,name,category,description,capacity,opens_at,closes_at,active,created_at,updated_at,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$sid,$name,$category,$description,$capacity,$open,$close,$active,time(),time(),$uid]);
        }else{
            $f=sql($db,'SELECT * FROM chs_facilities WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
            if(!$f)throw new DomainException('Facility not found.');
            if($f['opens_at']!==$open||$f['closes_at']!==$close||(int)$f['capacity']!==$capacity||((int)$f['active']===1&&$active==='0')){
                $now=facility_now($society);$day=$now->format('Y-m-d');$time=$now->format('H:i:s');
                if(sql($db,"SELECT id FROM chs_facility_bookings WHERE facility_id=? AND society_id=? AND status IN ('pending','approved') AND (booking_date>? OR (booking_date=? AND ends_at>?)) LIMIT 1 FOR UPDATE",[$id,$sid,$day,$day,$time])->fetchColumn())throw new DomainException('Cancel or complete upcoming bookings before changing operating hours, capacity or availability.');
            }
            sql($db,'UPDATE chs_facilities SET name=?,category=?,description=?,capacity=?,opens_at=?,closes_at=?,active=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',[$name,$category,$description,$capacity,$open,$close,$active,time(),$uid,$id,$sid]);
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function facility_event(PDO $db,int $sid,int $id,int $uid,string $role,string $status,string $note):void {
    sql($db,'INSERT INTO chs_facility_events(society_id,booking_id,actor_id,actor_role,status,note,created_at) VALUES(?,?,?,?,?,?,?)',[$sid,$id,$uid,$role,$status,$note,time()]);
}
function facility_owner_lock(PDO $db,array $owner,int $uid):void {
    $r=sql($db,"SELECT id FROM chs_flat_owners WHERE id=? AND user_id=? AND status='approved' FOR UPDATE",[$owner['id'],$uid])->fetch();
    if(!$r||!owner_ready(owner_by_user($db,$uid)))throw new DomainException('Owner approval required.');
}
function facility_request(PDO $db,array $society,array $owner,int $uid):int {
    $sid=(int)$society['id'];$fid=id_field('facility_id');$date=facility_date(post_string('booking_date'),$society);
    $start=facility_time(post_string('starts_at'));$end=facility_time(post_string('ends_at'));$attendees=facility_capacity('attendees');$purpose=clean_field('purpose',250);
    if($start>=$end)throw new DomainException('End time must be after start time.');
    $key=post_string('request_key');if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new DomainException('Reload the booking form.');
    $db->beginTransaction();
    try{
        facility_owner_lock($db,$owner,$uid);
        // Every reservation and review takes the same facility row lock. Interval checks
        // run after acquiring it, so concurrent requests cannot reserve the same slot.
        $f=sql($db,'SELECT * FROM chs_facilities WHERE id=? AND society_id=? FOR UPDATE',[$fid,$sid])->fetch();
        if(!$f||!(int)$f['active'])throw new DomainException('Facility unavailable.');
        $existing=sql($db,'SELECT id FROM chs_facility_bookings WHERE owner_id=? AND society_id=? AND request_key=?',[$owner['id'],$sid,$key])->fetchColumn();
        if($existing){$db->commit();return (int)$existing;}
        if($date.' '.$start<=facility_now($society)->format('Y-m-d H:i:s'))throw new DomainException('Choose a future booking time.');
        if($start<$f['opens_at']||$end>$f['closes_at']||$attendees>(int)$f['capacity'])throw new DomainException('Choose a time within operating hours and attendees within capacity.');
        if(sql($db,"SELECT id FROM chs_facility_bookings WHERE facility_id=? AND society_id=? AND booking_date=? AND status IN ('pending','approved') AND starts_at<? AND ends_at>? LIMIT 1 FOR UPDATE",[$fid,$sid,$date,$end,$start])->fetchColumn())throw new DomainException('This time overlaps an existing booking. Choose another slot.');
        sql($db,'INSERT INTO chs_facility_bookings(society_id,facility_id,owner_id,unit_id,owner_name,flat_label,facility_name,booking_date,starts_at,ends_at,attendees,purpose,request_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$fid,$owner['id'],$owner['unit_id'],$owner['name'],unit_label($owner),$f['name'],$date,$start,$end,$attendees,$purpose,$key,time(),time()]);
        $id=(int)$db->lastInsertId();facility_event($db,$sid,$id,$uid,'owner','pending','Booking requested.');
        $db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function facility_review(PDO $db,array $society,?array $owner,int $uid,int $id):void {
    $sid=(int)$society['id'];$action=choice_field('action',['approve','reject','cancel']);
    if($owner&&$action!=='cancel')throw new DomainException('Only management can review bookings.');
    $note=clean_field('note',500,$action!=='approve');$db->beginTransaction();
    try{
        if($owner)facility_owner_lock($db,$owner,$uid);
        $args=$owner?[$id,$sid,$owner['id']]:[$id,$sid];$where='id=? AND society_id=?'.($owner?' AND owner_id=?':'');
        $fid=sql($db,'SELECT facility_id FROM chs_facility_bookings WHERE '.$where,$args)->fetchColumn();
        if(!$fid)throw new DomainException('Booking not found.');
        $f=sql($db,'SELECT * FROM chs_facilities WHERE id=? AND society_id=? FOR UPDATE',[$fid,$sid])->fetch();
        $b=sql($db,'SELECT * FROM chs_facility_bookings WHERE '.$where.' FOR UPDATE',$args)->fetch();
        if(!$b||!facility_has_future($b,$society))throw new DomainException('Booking has already started or passed.');
        if($action==='cancel'&&!in_array($b['status'],['pending','approved'],true)||$action!=='cancel'&&$b['status']!=='pending')throw new DomainException('Booking status has changed.');
        if($action==='approve'){
            if(!$f||!(int)$f['active'])throw new DomainException('Facility unavailable.');
            $eligible=sql($db,"SELECT o.id FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id JOIN chs_users usr ON usr.id=o.user_id AND usr.active=1 JOIN chs_memberships m ON m.user_id=o.user_id AND m.society_id=o.society_id AND m.status='active' JOIN chs_membership_roles r ON r.membership_id=m.id AND r.role='flat_owner' WHERE o.id=? AND o.society_id=? AND o.status='approved' AND u.status='active' AND u.unit_type='flat'",[$b['owner_id'],$sid])->fetchColumn();
            if(!$eligible)throw new DomainException('Owner is no longer eligible; reject the request.');
        }
        $status=['approve'=>'approved','reject'=>'rejected','cancel'=>'cancelled'][$action];
        sql($db,'UPDATE chs_facility_bookings SET status=?,updated_at=? WHERE id=? AND society_id=?',[$status,time(),$id,$sid]);facility_event($db,$sid,$id,$uid,$owner?'owner':'management',$status,$note);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function facility_bookings(PDO $db,int $sid,?array $owner,?int $id,string $status='all',int $page=1):array {
    $args=[$sid];$where='society_id=?';if($owner){$where.=' AND owner_id=?';$args[]=$owner['id'];}
    if($id!==null){$where.=' AND id=?';$args[]=$id;}elseif($status!=='all'){$where.=' AND status=?';$args[]=$status;}
    return sql($db,'SELECT * FROM chs_facility_bookings WHERE '.$where.' ORDER BY booking_date DESC,starts_at DESC,id DESC LIMIT '.($id!==null?'1':'26 OFFSET '.(($page-1)*25)),$args)->fetchAll();
}
function facility_minutes(string $v):int {return (int)substr($v,0,2)*60+(int)substr($v,3,2);}
function facility_clock(int $minutes):string {return sprintf('%02d:%02d',intdiv($minutes,60),$minutes%60);}
function facility_slots(PDO $db,array $society,array $f,string $date):array {
    $bookings=sql($db,"SELECT starts_at,ends_at FROM chs_facility_bookings WHERE society_id=? AND facility_id=? AND booking_date=? AND status IN ('pending','approved')",[$society['id'],$f['id'],$date])->fetchAll();
    $slots=[];$now=facility_now($society)->format('Y-m-d H:i:s');
    for($m=facility_minutes($f['opens_at']);$m<facility_minutes($f['closes_at']);$m+=30){
        $start=facility_clock($m);$end=facility_clock($m+30);$state=$date.' '.$start.':00'<=$now?'Past':'Available';
        if(!(int)$f['active'])$state='Unavailable';
        elseif($state==='Available')foreach($bookings as $b){if($b['starts_at']<$end.':00'&&$b['ends_at']>$start.':00'){$state='Reserved';break;}}
        $slots[]=compact('start','end','state');
    }
    return $slots;
}
