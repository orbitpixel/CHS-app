<?php
declare(strict_types=1);
require_once __DIR__.'/owners.php';
const NOTICE_CATEGORIES=['general'=>'General','maintenance'=>'Maintenance','meeting'=>'Meeting','event'=>'Community event','emergency'=>'Emergency'];
const NOTICE_PRIORITIES=['normal'=>'Normal','important'=>'Important','urgent'=>'Urgent'];
const NOTICE_STATUSES=['draft'=>'Draft','published'=>'Published','archived'=>'Archived'];

function notice_scope(PDO $db,array $user):array {
    $owner=owner_by_user($db,(int)$user['id']);
    if($owner){
        if(!owner_ready($owner))fail_page('Owner approval required.',403);
        $society=sql($db,'SELECT id,name,timezone FROM chs_societies WHERE id=?',[$owner['society_id']])->fetch();
    }else{
        $society=selected_society($db,$user);
        if(!can_access($society,'notices'))fail_page('Access denied.',403);
    }
    return [$society,$owner];
}
function notice_today(array $society):string {
    return (new DateTimeImmutable('today',new DateTimeZone($society['timezone'])))->format('Y-m-d');
}
function notice_visible(array $n,string $today):bool {
    return $n['status']==='published'&&$n['starts_on']<=$today&&($n['expires_on']===null||$n['expires_on']>=$today);
}
function notice_state(array $n,string $today):string {
    if($n['status']!=='published')return NOTICE_STATUSES[$n['status']];
    if($n['starts_on']>$today)return 'Scheduled';
    if($n['expires_on']!==null&&$n['expires_on']<$today)return 'Expired';
    return 'Published';
}
function notice_fields():array {
    $title=clean_field('title',150);$body=trim(post_string('body'));
    if($body===''||strlen($body)>8000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$body))throw new DomainException('Enter notice content up to 8,000 bytes.');
    $category=choice_field('category',array_keys(NOTICE_CATEGORIES));$priority=choice_field('priority',array_keys(NOTICE_PRIORITIES));
    $start=owner_date('starts_on');$expiry=owner_date('expires_on',true);
    if($expiry!==null&&$expiry<$start)throw new DomainException('Expiry date must not be before the start date.');
    return [$title,$body,$category,$priority,$start,$expiry];
}
function notice_attachment_save(PDO $db,int $sid,int $id,array $file):void {
    $q=$db->prepare('INSERT INTO chs_notice_attachments(notice_id,society_id,file_name,mime_type,file_bytes) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE file_name=VALUES(file_name),mime_type=VALUES(mime_type),file_bytes=VALUES(file_bytes)');
    $q->bindValue(1,$id,PDO::PARAM_INT);$q->bindValue(2,$sid,PDO::PARAM_INT);$q->bindValue(3,$file['name']);$q->bindValue(4,$file['mime']);$q->bindValue(5,$file['bytes'],PDO::PARAM_LOB);$q->execute();
}
function notice_manage(PDO $db,array $society,int $uid,?int $id):int {
    $sid=(int)$society['id'];$action=post_string('action');$today=notice_today($society);
    $file=null;$fields=null;$key='';
    if(in_array($action,['create','save'],true)){
        $fields=notice_fields();
        if(($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$file=owner_upload($_FILES['attachment']);
        if($file&&post_string('remove_attachment')==='yes')throw new DomainException('Choose either remove or replace the attachment.');
    }
    if($action==='create'){
        $key=post_string('request_key');if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new DomainException('Reload the notice form.');
    }
    $db->beginTransaction();
    try{
        // Serializes duplicate creates and edits in this society.
        sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        if($id===null&&$action==='create'){
            $existing=sql($db,'SELECT id FROM chs_notices WHERE society_id=? AND created_by=? AND request_key=?',[$sid,$uid,$key])->fetchColumn();
            if($existing){$db->commit();return (int)$existing;}
            sql($db,'INSERT INTO chs_notices(society_id,title,body,category,priority,starts_on,expires_on,request_key,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',array_merge([$sid],$fields,[$key,$uid,time(),$uid,time()]));
            $id=(int)$db->lastInsertId();
            if($file)notice_attachment_save($db,$sid,$id,$file);
        }elseif($id!==null){
            $n=sql($db,'SELECT * FROM chs_notices WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
            if(!$n)throw new DomainException('Notice not found.');
            if($action==='save'&&$n['status']==='draft'){
                sql($db,'UPDATE chs_notices SET title=?,body=?,category=?,priority=?,starts_on=?,expires_on=?,updated_by=?,updated_at=? WHERE id=? AND society_id=?',array_merge($fields,[$uid,time(),$id,$sid]));
                if($file)notice_attachment_save($db,$sid,$id,$file);
                elseif(post_string('remove_attachment')==='yes')sql($db,'DELETE FROM chs_notice_attachments WHERE notice_id=? AND society_id=?',[$id,$sid]);
            }elseif($action==='publish'&&$n['status']==='draft'){
                if($n['expires_on']!==null&&$n['expires_on']<$today)throw new DomainException('Update the expired visibility dates before publishing.');
                sql($db,"UPDATE chs_notices SET status='published',published_by=?,published_at=?,updated_by=?,updated_at=? WHERE id=? AND society_id=?",[$uid,time(),$uid,time(),$id,$sid]);
            }elseif($action==='archive'&&$n['status']!=='archived'){
                sql($db,"UPDATE chs_notices SET status='archived',updated_by=?,updated_at=? WHERE id=? AND society_id=?",[$uid,time(),$id,$sid]);
            }elseif($action==='restore'&&$n['status']==='archived'){
                // Restored content goes to draft. A new read cycle starts on the next publication.
                sql($db,"UPDATE chs_notices SET status='draft',published_by=NULL,published_at=NULL,updated_by=?,updated_at=? WHERE id=? AND society_id=?",[$uid,time(),$id,$sid]);
                sql($db,'DELETE FROM chs_notice_reads WHERE notice_id=? AND society_id=?',[$id,$sid]);
            }else throw new DomainException('Invalid notice action for this status.');
        }else throw new DomainException('Invalid notice action.');
        $db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function notice_list(PDO $db,array $society,?array $owner,?int $id,string $filter='all',int $page=1):array {
    $sid=(int)$society['id'];$today=notice_today($society);
    $args=[];$read=$owner?'EXISTS(SELECT 1 FROM chs_notice_reads r WHERE r.notice_id=n.id AND r.society_id=n.society_id AND r.owner_id=?)':'(SELECT COUNT(*) FROM chs_notice_reads r WHERE r.notice_id=n.id AND r.society_id=n.society_id)';
    if($owner)$args[]=$owner['id'];
    $where='n.society_id=?';$args[]=$sid;
    if($owner){$where.=" AND n.status='published' AND n.starts_on<=? AND (n.expires_on IS NULL OR n.expires_on>=?)";array_push($args,$today,$today);}
    if($id!==null){$where.=' AND n.id=?';$args[]=$id;}
    elseif(!$owner&&$filter!=='all'){$where.=' AND n.status=?';$args[]=$filter;}
    return sql($db,'SELECT n.*,'.$read.' AS ack_count,EXISTS(SELECT 1 FROM chs_notice_attachments a WHERE a.notice_id=n.id AND a.society_id=n.society_id) AS has_attachment FROM chs_notices n WHERE '.$where.' ORDER BY FIELD(n.priority,\'urgent\',\'important\',\'normal\'),n.starts_on DESC,n.id DESC LIMIT '.($id!==null?'1':'26 OFFSET '.(($page-1)*25)),$args)->fetchAll();
}
function notice_mark_read(PDO $db,array $society,array $owner,int $uid,int $id):void {
    $sid=(int)$society['id'];$db->beginTransaction();
    try{
        $o=sql($db,"SELECT id FROM chs_flat_owners WHERE id=? AND user_id=? AND status='approved' FOR UPDATE",[$owner['id'],$uid])->fetch();
        if(!$o||!owner_ready(owner_by_user($db,$uid)))throw new DomainException('Owner approval required.');
        $n=sql($db,'SELECT * FROM chs_notices WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
        if(!$n||!notice_visible($n,notice_today($society)))throw new DomainException('Notice unavailable.');
        sql($db,'INSERT INTO chs_notice_reads(notice_id,society_id,owner_id,read_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE read_at=read_at',[$id,$sid,$owner['id'],time()]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
