<?php
declare(strict_types=1);
require_once __DIR__.'/visitor-photo.php';
function sql(PDO $db,string $query,array $params=[]): PDOStatement {
    $s=$db->prepare($query); $s->execute($params); return $s;
}
function clean_field(string $key,int $max,bool $required=true): string {
    $v=trim(post_string($key));
    if (($required && $v==='') || strlen($v)>$max || preg_match('/[\x00-\x1f\x7f]/',$v)) throw new DomainException('Check required fields and field lengths.');
    return $v;
}
function choice_field(string $key,array $allowed): string {
    $v=post_string($key); if(!in_array($v,$allowed,true)) throw new DomainException('Invalid selection.'); return $v;
}
function id_field(string $key): int {
    $v=filter_var(post_string($key),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$v) throw new DomainException('Invalid record.'); return $v;
}
function phone_field(): string {
    $v=clean_field('phone',32,false);
    if($v!==''&&!preg_match('/^[+0-9() .-]{5,32}$/D',$v)) throw new DomainException('Enter a valid phone number.');
    return $v;
}
function unit_label(array $v): string { return ($v['wing']!==''?$v['wing'].' / ':'').$v['flat_number']; }
function floor_label(mixed $floor): string {
    if($floor===null||$floor==='')return 'Not set';
    $n=(int)$floor;
    return $n===0?'Ground floor':($n<0?'Basement '.abs($n):'Floor '.$n);
}
function unit_option_label(array $v): string {
    return unit_label($v).(($v['floor_no']??null)!==null?' ('.floor_label($v['floor_no']).')':'');
}
// Normalize common wing aliases while keeping custom building names intact.
function property_wing_aliases(string $wing):array {
    if(preg_match('/^(?:wing\s+)?([a-z])(?:\s+wing)?$/iD',$wing,$match)){
        $letter=strtoupper($match[1]);return [$letter,$letter.' Wing','Wing '.$letter];
    }
    return [$wing];
}
function property_lock_society(PDO $db,int $sid):void {
    if(!sql($db,"SELECT id FROM chs_societies WHERE id=? AND status='active' FOR UPDATE",[$sid])->fetchColumn())throw new DomainException('Society unavailable.');
}
function property_matching_units(PDO $db,int $sid,string $wing,string $flat,?int $exclude=null):array {
    $aliases=property_wing_aliases($wing);
    return sql($db,'SELECT id,society_id,wing,floor_no,flat_number,unit_type,status FROM chs_units WHERE society_id=? AND wing IN ('.implode(',',array_fill(0,count($aliases),'?')).') AND flat_number=?'.($exclude!==null?' AND id<>?':'').' ORDER BY id FOR UPDATE',[$sid,...$aliases,$flat,...($exclude!==null?[$exclude]:[])])->fetchAll();
}
function property_floor_field(bool $required): ?int {
    $raw=clean_field('floor_no',4,false);
    if($raw===''&&!$required)return null;
    $floor=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>-99,'max_range'=>999]]);
    if($floor===false)throw new DomainException('Enter a floor number from -99 to 999 (0 for ground; negative for basement).');
    return $floor;
}
function active_units(PDO $db,int $sid): array {
    return sql($db,"SELECT id,wing,floor_no,flat_number FROM chs_units WHERE society_id=? AND status='active' ORDER BY wing,floor_no IS NULL,floor_no,flat_number,id",[$sid])->fetchAll();
}
function status_error(string $message,int $status=409): never { fail_page($message,$status); }
function mutation(PDO $db,string $module,int $sid,int $uid): void {
    if ((string)$sid!==post_string('society_id')) status_error('Society selection changed. Reload the page.');
    $action=post_string('action'); $ts=time();
    if($module==='visitors'){
        if($action==='check_in'){
            $name=clean_field('name',120);$phone=phone_field();if($phone===''||strlen(preg_replace('/\D/','',$phone))<5)throw new DomainException('Enter a valid visitor phone number.');$purpose=choice_field('purpose',['guest','delivery','service','other']);
            $unit=post_string('unit_id')!==''?id_field('unit_id'):null;
            $destination=clean_field('destination',100,$unit===null);
            if($unit!==null&&$destination!=='')throw new DomainException('Choose a property or enter another destination, not both.');
            $timezone=sql($db,'SELECT timezone FROM chs_societies WHERE id=?',[$sid])->fetchColumn();
            if(!$timezone)throw new DomainException('Society unavailable.');
            $upload=$_FILES['visitor_photo']??[];$camera=$_FILES['visitor_camera']??[];
            if(($camera['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
                if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)throw new DomainException('Select or take one photo.');
                $upload=$camera;
            }
            $photo=visitor_photo($upload,$ts,(string)$timezone);
            $db->beginTransaction();
            if($unit!==null){
                $row=sql($db,"SELECT id,wing,flat_number FROM chs_units WHERE id=? AND society_id=? AND status='active' FOR UPDATE",[$unit,$sid])->fetch();
                if(!$row)throw new DomainException('Property not found or inactive.');
                $destination=unit_label($row);
            }
            sql($db,'INSERT INTO chs_visits(society_id,visitor_name,phone,destination,purpose,checked_in_at,checked_in_by) VALUES(?,?,?,?,?,?,?)',[$sid,$name,$phone,$destination,$purpose,$ts,$uid]);
            $vid=$db->lastInsertId();
            save_visitor_photo($db,(int)$vid,$sid,$photo);
            if($unit!==null)sql($db,'INSERT INTO chs_visit_units(visit_id,society_id,unit_id) VALUES(?,?,?)',[$vid,$sid,$unit]);
            $db->commit();
        }elseif($action==='check_out'){
            $r=sql($db,'UPDATE chs_visits SET checked_out_at=?,checked_out_by=? WHERE id=? AND society_id=? AND checked_out_at IS NULL',[$ts,$uid,id_field('id'),$sid]);
            if(!$r->rowCount())status_error('Visitor not found or already checked out.');
        }else throw new DomainException('Invalid action.');
        return;
    }
    $table=['staff'=>'chs_staff','properties'=>'chs_units','residents'=>'chs_residents'][$module];
    if(in_array($action,['create','edit'],true)){
        $id=$action==='edit'?id_field('id'):null;
        if($module==='staff'){
            $fields=['name'=>clean_field('name',120),'phone'=>phone_field(),'staff_role'=>choice_field('staff_role',['security','maintenance']),'shift'=>clean_field('shift',80,false),'updated_at'=>$ts,'updated_by'=>$uid];
            if($id===null)$fields+=['created_at'=>$ts,'created_by'=>$uid];
        }elseif($module==='properties'){
            $area=clean_field('area_sqft',10,false);
            if($area!==''&&(!preg_match('/^\d{1,7}(\.\d{1,2})?$/D',$area)||(float)$area<=0||(float)$area>1000000))throw new DomainException('Enter a positive area up to 1,000,000 sq ft.');
            $type=choice_field('unit_type',['flat','shop','other']);
            $fields=['wing'=>clean_field('wing',40,$type==='flat'),'floor_no'=>property_floor_field($type==='flat'),'flat_number'=>clean_field('flat_number',40),'unit_type'=>$type,'area_sqft'=>$area===''?null:$area,'updated_at'=>$ts];
            if(isset($_POST['occupancy_declaration']))$fields['occupancy_declaration']=choice_field('occupancy_declaration',['unknown','owner','tenant','family','other','vacant']);
            if($id===null)$fields['created_at']=$ts;
        }else{
            $email=strtolower(clean_field('email',254,false));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid email.');
            $fields=['name'=>clean_field('name',120),'phone'=>phone_field(),'email'=>$email,'updated_at'=>$ts];
            if($id===null)$fields['created_at']=$ts;
        }
        if($id===null){
            if($module==='properties'){
                $db->beginTransaction();property_lock_society($db,$sid);
                if(property_matching_units($db,$sid,$fields['wing'],$fields['flat_number']))throw new DomainException('This unit number is already registered in this wing.');
            }
            $fields['society_id']=$sid;
            sql($db,'INSERT INTO '.$table.'('.implode(',',array_keys($fields)).') VALUES('.implode(',',array_fill(0,count($fields),'?')).')',array_values($fields));
            if($module==='properties')$db->commit();
        }else{
            if($module==='staff'){
                $db->beginTransaction();
                $previous=sql($db,'SELECT staff_role FROM chs_staff WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetchColumn();
                if(!$previous)throw new DomainException('Record not found.');
                if($previous!==$fields['staff_role'])sql($db,'UPDATE chs_staff_accounts SET generation=generation+1 WHERE staff_id=?',[$id]);
            }elseif($module==='properties'){
                $db->beginTransaction();property_lock_society($db,$sid);
                $previous=sql($db,'SELECT unit_type,status,wing,flat_number FROM chs_units WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
                if(!$previous){$db->rollBack();status_error('Record not found.',404);}
                if($previous['unit_type']!=='flat'&&$fields['unit_type']==='flat')throw new DomainException('Register new flats through Flat owners.');
                if($fields['unit_type']!=='flat'&&($previous['status']==='pending_registration'||sql($db,"SELECT id FROM chs_flat_owners WHERE society_id=? AND unit_id=? AND status IN ('approved','pending') LIMIT 1 FOR UPDATE",[$sid,$id])->fetchColumn()))throw new DomainException('Resolve the owner registration before changing this flat to another property type.');
                // Existing legacy aliases can remain unchanged, but new conflicting labels cannot be saved.
                if((strcasecmp($previous['wing'],$fields['wing'])!==0||strcasecmp($previous['flat_number'],$fields['flat_number'])!==0)&&property_matching_units($db,$sid,$fields['wing'],$fields['flat_number'],$id))throw new DomainException('This unit number is already registered in this wing.');
            }elseif(!sql($db,'SELECT id FROM '.$table.' WHERE id=? AND society_id=?',[$id,$sid])->fetchColumn())status_error('Record not found.',404);
            sql($db,'UPDATE '.$table.' SET '.implode(',',array_map(fn($x)=>$x.'=?',array_keys($fields))).' WHERE id=? AND society_id=?',[...array_values($fields),$id,$sid]);
            if(in_array($module,['staff','properties'],true))$db->commit();
        }
    }elseif($action==='status'){
        $id=id_field('id');$status=choice_field('record_status',['active','inactive']);
        $db->beginTransaction();
        $previousStatus=sql($db,'SELECT status FROM '.$table.' WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetchColumn();
        if(!$previousStatus)throw new DomainException('Record not found.');
        if($module==='properties'&&$previousStatus==='pending_registration')throw new DomainException('Approve the owner application before activating this property.');
        if($status==='inactive'&&$module!=='staff'){
            if($module==='properties'&&sql($db,"SELECT id FROM chs_flat_owners WHERE society_id=? AND unit_id=? AND status='approved' LIMIT 1 FOR UPDATE",[$sid,$id])->fetchColumn())throw new DomainException('Revoke the approved flat owner before deactivating this property.');
            $field=$module==='properties'?'unit_id':'resident_id';
            if(sql($db,'SELECT id FROM chs_unit_residents WHERE society_id=? AND '.$field.'=? AND ended_at IS NULL LIMIT 1 FOR UPDATE',[$sid,$id])->fetchColumn())throw new DomainException('End current assignments before deactivation.');
        }
        if($module==='staff'){
            sql($db,'UPDATE chs_staff SET status=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',[$status,$ts,$uid,$id,$sid]);
            if($status==='inactive')sql($db,'UPDATE chs_staff_accounts SET generation=generation+1 WHERE staff_id=?',[$id]);
        }
        else sql($db,'UPDATE '.$table.' SET status=?,updated_at=? WHERE id=? AND society_id=?',[$status,$ts,$id,$sid]);
        $db->commit();
    }elseif($module==='residents'&&$action==='assign'){
        $unit=id_field('unit_id');$resident=id_field('resident_id');$relationship=choice_field('relationship',['owner','tenant','family','other']);$lives=choice_field('lives_here',['0','1']);
        $db->beginTransaction();
        if(!sql($db,"SELECT id FROM chs_units WHERE id=? AND society_id=? AND status='active' FOR UPDATE",[$unit,$sid])->fetchColumn()||
           !sql($db,"SELECT id FROM chs_residents WHERE id=? AND society_id=? AND status='active' FOR UPDATE",[$resident,$sid])->fetchColumn())throw new DomainException('Select an active resident and property in this society.');
        sql($db,'INSERT INTO chs_unit_residents(society_id,unit_id,resident_id,relationship,lives_here,started_at,created_by) VALUES(?,?,?,?,?,?,?)',[$sid,$unit,$resident,$relationship,$lives,$ts,$uid]);
        $db->commit();
    }elseif($module==='residents'&&$action==='end_assignment'){
        if(!sql($db,'UPDATE chs_unit_residents SET ended_at=?,ended_by=? WHERE id=? AND society_id=? AND ended_at IS NULL',[$ts,$uid,id_field('id'),$sid])->rowCount())status_error('Assignment not found or already ended.');
    }else throw new DomainException('Invalid action.');
}
function visitor_day(string $timezone,?string $date=null): array {
    $tz=new DateTimeZone($timezone);
    $day=new DateTimeImmutable('today',$tz);
    if($date!==null){
        $candidate=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$tz);
        if($candidate&&$candidate->format('Y-m-d')===$date)$day=$candidate;
    }
    return [$day->format('Y-m-d'),$day->getTimestamp(),$day->modify('+1 day')->getTimestamp()];
}
function visitor_attention(PDO $db,int $sid,string $timezone): array {
    [, $start]=visitor_day($timezone);
    $cutoff=time()-3600;
    return sql($db,"SELECT id,visitor_name,destination,purpose,checked_in_at, (purpose IN ('delivery','service') AND checked_in_at<=?) AS overdue FROM chs_visits WHERE society_id=? AND checked_out_at IS NULL AND (checked_in_at<? OR (purpose IN ('delivery','service') AND checked_in_at<=?)) ORDER BY overdue DESC,checked_in_at,id",[$cutoff,$sid,$start,$cutoff])->fetchAll();
}
function listing(PDO $db,string $module,int $sid,?array $society=null): array {
    $config=[
        'visitors'=>['chs_visits',['visitor_name','phone','destination'],'checked_in_at DESC,id',['all'=>'1=1','inside'=>'checked_out_at IS NULL','departed'=>'checked_out_at IS NOT NULL']],
        'staff'=>['chs_staff',['name','phone','staff_role','shift'],'name,id',['all'=>'1=1','active'=>"status='active'",'inactive'=>"status='inactive'"]],
        'properties'=>['chs_units',['wing','flat_number','unit_type'],'wing,floor_no IS NULL,floor_no,flat_number,id',['all'=>'1=1','active'=>"t.status='active'",'inactive'=>"t.status='inactive'"]],
        'residents'=>['chs_residents',['name','phone','email'],'name,id',['all'=>'1=1','active'=>"status='active'",'inactive'=>"status='inactive'"]]
    ];
    [$table,$fields,$order,$filters]=$config[$module];
    $columns='t.*';
    if($module==='visitors'){
        $columns.=', EXISTS(SELECT 1 FROM chs_visit_photos p WHERE p.visit_id=t.id AND p.society_id=t.society_id) AS has_photo';
        // Preserve attribution even when a staff account is inactive; only names within this society are joined.
        $columns.=", COALESCE((SELECT CONCAT(s.name,IF(n.username IS NULL,'',CONCAT(' (',n.username,')'))) FROM chs_staff_accounts a JOIN chs_staff s ON s.id=a.staff_id AND s.society_id=t.society_id LEFT JOIN chs_staff_usernames n ON n.staff_id=a.staff_id WHERE a.user_id=t.checked_in_by),(SELECT u.email FROM chs_users u WHERE u.id=t.checked_in_by)) AS checked_in_by_label";
    }
    elseif($module==='properties'){
        // A current agreement belongs to an approved owner in the same society;
        // future/ended agreements and pending/revoked owners do not count.
        $today=$db->quote((new DateTimeImmutable('today',new DateTimeZone($society['timezone'])))->format('Y-m-d'));
        $lease="EXISTS(SELECT 1 FROM chs_flat_owners o JOIN chs_owner_tenants te ON te.owner_id=o.id WHERE o.society_id=t.society_id AND o.unit_id=t.id AND o.status='approved' AND te.start_date<=$today AND (te.end_date IS NULL OR te.end_date>=$today))";
        $living=static fn(string $role)=>"EXISTS(SELECT 1 FROM chs_unit_residents a WHERE a.society_id=t.society_id AND a.unit_id=t.id AND a.ended_at IS NULL AND a.lives_here=1 AND a.relationship='".$role."')";
        $occupancy="(CASE WHEN ".$lease." OR ".$living('tenant')." THEN 'tenant' WHEN ".$living('owner')." THEN 'owner' WHEN ".$living('family')." THEN 'family' WHEN ".$living('other')." THEN 'other' ELSE t.occupancy_declaration END)";
        $approvedOwners="(SELECT COUNT(*) FROM chs_flat_owners o WHERE o.society_id=t.society_id AND o.unit_id=t.id AND o.status='approved')";
        $legacyOwners="(SELECT COUNT(*) FROM chs_unit_residents a WHERE a.society_id=t.society_id AND a.unit_id=t.id AND a.ended_at IS NULL AND a.relationship='owner')";
        $columns.=", ".$occupancy." AS occupancy, COALESCE(NULLIF(".$approvedOwners.",0),".$legacyOwners.") AS owners";
        $filters['pending_registration']="t.status='pending_registration'";
        $filters['occupied']="t.status='active' AND ".$occupancy." IN ('owner','tenant','family','other')";
        foreach(['owner_occupied'=>'owner','tenant_occupied'=>'tenant','family_occupied'=>'family','other_occupied'=>'other','vacant'=>'vacant','occupancy_unknown'=>'unknown'] as $key=>$state)$filters[$key]="t.status='active' AND ".$occupancy."='".$state."'";
    }elseif($module==='staff')$columns.=', (SELECT u.email FROM chs_staff_accounts a JOIN chs_users u ON u.id=a.user_id WHERE a.staff_id=t.id) AS login_email, (SELECT n.username FROM chs_staff_usernames n WHERE n.staff_id=t.id) AS login_username';
    elseif($module==='residents')$columns.=', (SELECT COUNT(*) FROM chs_unit_residents a WHERE a.society_id=t.society_id AND a.resident_id=t.id AND a.ended_at IS NULL) AS assignments';
    $filter=is_string($_GET['status']??null)&&array_key_exists($_GET['status'],$filters)?$_GET['status']:'all';
    $search=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,120):'';
    $num=max(1,min(100000,(int)($_GET['page']??1)));$offset=($num-1)*25;
    $where='t.society_id=? AND '.$filters[$filter].' AND ('.implode(' OR ',array_map(fn($x)=>'LOCATE(LOWER(?),LOWER(t.'.$x.'))>0',$fields)).')';
    $params=[$sid,...array_fill(0,count($fields),$search)];$date=null;$daily=null;$wings=[];$floors=[];$wingFilter='';$floorFilter='';
    if($module==='visitors'){
        $requested=is_string($_GET['date']??null)?$_GET['date']:null;
        $restricted=security_only($society);
        if(!$restricted&&($requested==='all'||($requested===''&&isset($_GET['all_dates']))))$date='all';
        else{
            [$date,$start,$end]=visitor_day($society['timezone'],$restricted?null:$requested);
            $where.=' AND t.checked_in_at>=? AND t.checked_in_at<?';
            array_push($params,$start,$end);
            $daily=sql($db,'SELECT COUNT(*) FROM chs_visits WHERE society_id=? AND checked_in_at>=? AND checked_in_at<?',[$sid,$start,$end])->fetchColumn();
        }
    }
    if($module==='properties'){
        $wings=sql($db,"SELECT DISTINCT wing FROM chs_units WHERE society_id=? AND wing<>'' ORDER BY wing",[$sid])->fetchAll(PDO::FETCH_COLUMN);
        $floors=sql($db,'SELECT DISTINCT floor_no FROM chs_units WHERE society_id=? AND floor_no IS NOT NULL ORDER BY floor_no',[$sid])->fetchAll(PDO::FETCH_COLUMN);
        $requestedWing=is_string($_GET['wing_filter']??null)?$_GET['wing_filter']:'';
        if(in_array($requestedWing,$wings,true)){$wingFilter=$requestedWing;$where.=' AND t.wing=?';$params[]=$wingFilter;}
        $requestedFloor=is_string($_GET['floor_filter']??null)?$_GET['floor_filter']:'';
        if($requestedFloor==='unset'){$floorFilter='unset';$where.=' AND t.floor_no IS NULL';}
        elseif($requestedFloor!==''&&in_array($requestedFloor,array_map('strval',$floors),true)){$floorFilter=$requestedFloor;$where.=' AND t.floor_no=?';$params[]=(int)$floorFilter;}
    }
    // Offset is a bounded integer, not direct user input.
    $rows=sql($db,'SELECT '.$columns.' FROM '.$table.' t WHERE '.$where.' ORDER BY '.$order.' LIMIT 26 OFFSET '.$offset,$params)->fetchAll();
    $total=sql($db,'SELECT COUNT(*) FROM '.$table.' WHERE society_id=? AND '.($module==='visitors'?'checked_out_at IS NULL':"status='active'"),[$sid])->fetchColumn();
    $edit=null;
    if($module!=='visitors'&&isset($_GET['edit'])){
        $id=filter_var($_GET['edit'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $edit=$id?sql($db,'SELECT * FROM '.$table.' WHERE id=? AND society_id=?',[$id,$sid])->fetch():false;
        if(!$edit)status_error('Record not found.',404);
    }
    return ['rows'=>array_slice($rows,0,25),'more'=>count($rows)>25,'page'=>$num,'total'=>$total,'filter'=>$filter,'filters'=>array_keys($filters),'search'=>$search,'edit'=>$edit,'date'=>$date,'daily'=>$daily,'wings'=>$wings,'floors'=>$floors,'wing_filter'=>$wingFilter,'floor_filter'=>$floorFilter];
}
