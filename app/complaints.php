<?php
declare(strict_types=1);
require_once __DIR__.'/owners.php';

const COMPLAINT_CATEGORIES=['plumbing'=>'Plumbing','electrical'=>'Electrical','cleaning'=>'Cleaning','lift'=>'Lift','security'=>'Security','parking'=>'Parking','other'=>'Other'];
const COMPLAINT_PRIORITIES=['low'=>'Low','normal'=>'Normal','high'=>'High','urgent'=>'Urgent'];
const COMPLAINT_STATUSES=['open'=>'Open','in_progress'=>'In progress','resolved'=>'Resolved','closed'=>'Closed'];

function complaint_scope(PDO $db,array $user):array {
    $owner=owner_by_user($db,(int)$user['id']);
    if($owner){
        if(!owner_ready($owner))fail_page('Owner approval required.',403);
        $society=sql($db,'SELECT id,name,timezone FROM chs_societies WHERE id=?',[$owner['society_id']])->fetch();
    }else{
        $society=selected_society($db,$user);
        if(!can_access($society,'complaints'))fail_page('Access denied.',403);
    }
    return [$society,$owner];
}
function complaint_note(string $name,int $max,bool $required=true):string {
    $v=trim(post_string($name));
    if(($required&&$v==='')||strlen($v)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$v))throw new DomainException('Enter valid text within the stated length.');
    return $v;
}
function complaint_event(PDO $db,int $id,int $sid,int $uid,string $role,string $type,string $status,string $note,?int $rating=null):void {
    sql($db,'INSERT INTO chs_complaint_events(complaint_id,society_id,actor_id,actor_role,event_type,status,note,rating,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$sid,$uid,$role,$type,$status,$note,$rating,time()]);
}
function complaint_owner_lock(PDO $db,array $owner,int $uid):void {
    $r=sql($db,"SELECT id FROM chs_flat_owners WHERE id=? AND user_id=? AND status='approved' FOR UPDATE",[$owner['id'],$uid])->fetch();
    if(!$r||!owner_ready(owner_by_user($db,$uid)))throw new DomainException('Owner approval required.');
}
function complaint_create(PDO $db,array $owner,int $uid):int {
    $sid=(int)$owner['society_id'];$subject=clean_field('subject',150);$description=complaint_note('description',4000);
    $category=choice_field('category',array_keys(COMPLAINT_CATEGORIES));$priority=choice_field('priority',array_keys(COMPLAINT_PRIORITIES));
    $key=post_string('request_key');if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new DomainException('Reload the complaint form.');
    $file=null;if(($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$file=owner_upload($_FILES['attachment']);
    $db->beginTransaction();
    try{
        complaint_owner_lock($db,$owner,$uid);
        $existing=sql($db,'SELECT id FROM chs_complaints WHERE owner_id=? AND society_id=? AND request_key=?',[$owner['id'],$sid,$key])->fetchColumn();
        if($existing){$db->commit();return (int)$existing;}
        sql($db,'INSERT INTO chs_complaints(society_id,owner_id,unit_id,flat_label,owner_name,subject,description,category,priority,request_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$owner['id'],$owner['unit_id'],unit_label($owner),$owner['name'],$subject,$description,$category,$priority,$key,time(),time()]);
        $id=(int)$db->lastInsertId();
        if($file){
            $q=$db->prepare('INSERT INTO chs_complaint_attachments(complaint_id,society_id,file_name,mime_type,file_bytes) VALUES(?,?,?,?,?)');
            $q->bindValue(1,$id,PDO::PARAM_INT);$q->bindValue(2,$sid,PDO::PARAM_INT);$q->bindValue(3,$file['name']);$q->bindValue(4,$file['mime']);$q->bindValue(5,$file['bytes'],PDO::PARAM_LOB);$q->execute();
        }
        complaint_event($db,$id,$sid,$uid,'owner','created','open','Complaint submitted.');
        $db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function complaint_update(PDO $db,int $sid,int $uid,?array $owner,int $id):void {
    $action=post_string('action');$db->beginTransaction();
    try{
        if($owner)complaint_owner_lock($db,$owner,$uid);
        $c=sql($db,'SELECT * FROM chs_complaints WHERE id=? AND society_id=?'.($owner?' AND owner_id=?':'').' FOR UPDATE',$owner?[$id,$sid,$owner['id']]:[$id,$sid])->fetch();
        if(!$c)throw new DomainException('Complaint not found.');
        if($c['status']==='closed')throw new DomainException('Closed complaints cannot be changed.');
        if($owner){
            if($c['status']!=='resolved'||!in_array($action,['close','reopen'],true))throw new DomainException('Only resolved complaints can be accepted or reopened.');
            $status=$action==='close'?'closed':'in_progress';$note=complaint_note('note',2000,$action==='reopen');$rating=null;
            if($action==='close'&&post_string('rating')!==''){
                $rating=filter_var(post_string('rating'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]]);
                if($rating===false)throw new DomainException('Choose a rating from 1 to 5.');
            }
            sql($db,'UPDATE chs_complaints SET status=?,updated_at=? WHERE id=? AND society_id=?',[$status,time(),$id,$sid]);
            complaint_event($db,$id,$sid,$uid,'owner',$action==='close'?'closed':'reopened',$status,$note,$rating);
        }else{
            if($action!=='update')throw new DomainException('Invalid action.');
            $status=choice_field('status',['open','in_progress','resolved']);
            $priority=choice_field('priority',array_keys(COMPLAINT_PRIORITIES));$staff=post_string('staff_id')===''?null:id_field('staff_id');
            $assignee=null;
            if($staff!==null){
                $assignee=sql($db,"SELECT id,name FROM chs_staff WHERE id=? AND society_id=? AND staff_role='maintenance' AND status='active' FOR UPDATE",[$staff,$sid])->fetch();
                if(!$assignee)throw new DomainException('Choose an active maintenance staff member.');
            }
            $note=complaint_note('note',2000,$status==='resolved'||$c['status']==='resolved');
            $event=$status==='resolved'?'resolved':($c['status']==='resolved'?'reopened':'updated');
            $audit='Priority: '.COMPLAINT_PRIORITIES[$priority].'; Assigned: '.($assignee['name']??'Unassigned').'.';
            if($note!=='')$audit.="\n".$note;
            sql($db,'UPDATE chs_complaints SET status=?,priority=?,staff_id=?,updated_at=? WHERE id=? AND society_id=?',[$status,$priority,$staff,time(),$id,$sid]);
            complaint_event($db,$id,$sid,$uid,'management',$event,$status,$audit);
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function complaint_query(PDO $db,int $sid,?array $owner,?int $id,string $status='all',int $page=1):array {
    $where='c.society_id=?';$args=[$sid];
    if($owner){$where.=' AND c.owner_id=?';$args[]=$owner['id'];}
    if($id!==null){$where.=' AND c.id=?';$args[]=$id;}elseif($status!=='all'){$where.=' AND c.status=?';$args[]=$status;}
    return sql($db,'SELECT c.*,s.name AS assigned_name,s.status AS assigned_status,EXISTS(SELECT 1 FROM chs_complaint_attachments a WHERE a.complaint_id=c.id AND a.society_id=c.society_id) AS has_attachment FROM chs_complaints c LEFT JOIN chs_staff s ON s.id=c.staff_id AND s.society_id=c.society_id WHERE '.$where.' ORDER BY c.updated_at DESC,c.id DESC LIMIT '.($id!==null?'1':'26 OFFSET '.(($page-1)*25)),$args)->fetchAll();
}
