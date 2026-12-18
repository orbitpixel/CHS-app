<?php
declare(strict_types=1);
require_once __DIR__.'/modules.php';

function owner_by_user(PDO $db,int $uid): ?array {
    $row=sql($db,"SELECT o.*,u.wing,u.flat_number,u.floor_no,u.status AS unit_status,u.unit_type,s.name AS society_name,s.status AS society_status,
        EXISTS(SELECT 1 FROM chs_memberships m JOIN chs_membership_roles r ON r.membership_id=m.id WHERE m.user_id=o.user_id AND m.society_id=o.society_id AND m.status='active' AND r.role='flat_owner') AS member_active
        FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id JOIN chs_societies s ON s.id=o.society_id WHERE o.user_id=?",[$uid])->fetch();
    return $row?:null;
}
function owner_ready(?array $o): bool {
    return $o && $o['status']==='approved' && $o['unit_status']==='active' && $o['unit_type']==='flat' && $o['society_status']==='active' && (bool)$o['member_active'];
}
function owner_phone(): string {
    $v=phone_field();if(strlen(preg_replace('/\D/','',$v))<5)throw new DomainException('Enter a valid phone number.');return $v;
}
function owner_email(bool $required=true):string {
    $email=strtolower(clean_field('email',254,$required));
    if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid email address.');
    return $email;
}
function register_owner(PDO $db):void {
    $name=clean_field('name',120);$phone=owner_phone();$email=owner_email();
    $slug=strtolower(clean_field('society_code',50));$wing=clean_field('wing',40,false);$flat=clean_field('flat_number',40);
    $password=post_string('password');
    if(strlen($password)<12||strlen($password)>72||str_contains($password,"\0")||$password!==post_string('confirm_password'))throw new DomainException('Use matching passwords of 12–72 bytes.');
    $hash=password_hash($password,PASSWORD_DEFAULT);
    $db->beginTransaction();
    try{
        $unit=sql($db,"SELECT u.id,u.society_id FROM chs_units u JOIN chs_societies s ON s.id=u.society_id WHERE s.slug=? AND s.status='active' AND u.wing=? AND u.flat_number=? AND u.status='active' AND u.unit_type='flat' FOR UPDATE",[$slug,$wing,$flat])->fetch();
        // Prefer the exact property label. Accept common single-letter wing formats
        // only if the fallback identifies exactly one active flat in this society.
        if(!$unit&&preg_match('/^(?:wing\s+)?([a-z])(?:\s+wing)?$/iD',$wing,$match)){
            $letter=strtoupper($match[1]);
            $units=sql($db,"SELECT u.id,u.society_id FROM chs_units u JOIN chs_societies s ON s.id=u.society_id WHERE s.slug=? AND s.status='active' AND u.wing IN (?,?,?) AND u.flat_number=? AND u.status='active' AND u.unit_type='flat' LIMIT 2 FOR UPDATE",[$slug,$letter,$letter.' Wing','Wing '.$letter,$flat])->fetchAll();
            if(count($units)===1)$unit=$units[0];
        }
        if(!$unit)throw new DomainException('No matching active flat found. Check the society identifier, wing and flat number against Property Management, or ask your society manager.');
        if(sql($db,'SELECT id FROM chs_users WHERE email=?',[$email])->fetchColumn())throw new DomainException('Unable to create a new login. If you have an existing account or pending registration, sign in instead. Otherwise contact your society manager.');
        try{
            sql($db,'INSERT INTO chs_users(email,password_hash) VALUES(?,?)',[$email,$hash]);
        }catch(PDOException $e){
            // Another request may have created the same email after the check.
            if((int)($e->errorInfo[1]??0)===1062)throw new DomainException('Unable to create a new login. If you have an existing account or pending registration, sign in instead. Otherwise contact your society manager.');
            throw $e;
        }
        $uid=(int)$db->lastInsertId();
        sql($db,'INSERT INTO chs_flat_owners(user_id,society_id,unit_id,name,phone,contact_email,created_at) VALUES(?,?,?,?,?,?,?)',[$uid,$unit['society_id'],$unit['id'],$name,$phone,$email,time()]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function review_owner(PDO $db,int $sid,int $reviewer,int $id,string $action,bool $linkExisting=false):void {
    if(!in_array($action,['approve','reject','revoke'],true))throw new DomainException('Invalid action.');
    $db->beginTransaction();
    try{
        // Lock the flat first, consistently with property deactivation and owner creation.
        $unit=sql($db,'SELECT u.id,u.status,u.unit_type FROM chs_units u JOIN chs_flat_owners o ON o.unit_id=u.id AND o.society_id=u.society_id WHERE o.id=? AND o.society_id=? FOR UPDATE',[$id,$sid])->fetch();
        if(!$unit)throw new DomainException('Owner application unavailable.');
        $o=sql($db,'SELECT * FROM chs_flat_owners WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
        if(!$o||($action==='revoke'?$o['status']!=='approved':$o['status']!=='pending'))throw new DomainException('Application status changed. Reload the page.');
        if($action==='approve'){
            if($unit['status']!=='active'||$unit['unit_type']!=='flat')throw new DomainException('The requested flat is no longer active.');
            $existing=sql($db,"SELECT id,user_id,contact_email FROM chs_flat_owners WHERE society_id=? AND unit_id=? AND status='approved' FOR UPDATE",[$sid,$unit['id']])->fetch();
            if($existing){
                if($existing['user_id']!==null||!$linkExisting)throw new DomainException('This flat already has an approved owner record. Confirm linking if it has no login.');
                $email=sql($db,'SELECT email FROM chs_users WHERE id=?',[$o['user_id']])->fetchColumn();
                if($existing['contact_email']!==''&&strcasecmp($existing['contact_email'],(string)$email)!==0)throw new DomainException('The applicant email does not match the existing owner record. Verify the details before linking.');
                // A pending applicant has no household data. Preserve the existing owner record and its data.
                sql($db,"DELETE FROM chs_flat_owners WHERE id=? AND society_id=? AND status='pending'",[$id,$sid]);
                sql($db,'UPDATE chs_flat_owners SET user_id=?,contact_email=?,reviewed_by=?,reviewed_at=? WHERE id=? AND society_id=?',[$o['user_id'],$email,$reviewer,time(),$existing['id'],$sid]);
                $id=(int)$existing['id'];
            }
            sql($db,"INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active')",[$o['user_id'],$sid]);
            $mid=(int)$db->lastInsertId();
            sql($db,"INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,'flat_owner')",[$mid]);
        }elseif($action==='revoke'){
            sql($db,"UPDATE chs_memberships SET status='inactive' WHERE user_id=? AND society_id=?",[$o['user_id'],$sid]);
        }
        $status=['approve'=>'approved','reject'=>'rejected','revoke'=>'revoked'][$action];
        sql($db,'UPDATE chs_flat_owners SET status=?,reviewed_at=?,reviewed_by=? WHERE id=? AND society_id=?',[$status,time(),$reviewer,$id,$sid]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function owner_count(string $name):int {
    $v=filter_var(post_string($name),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999]]);
    if($v===false)throw new DomainException('Enter a vehicle count from 0 to 999.');return $v;
}
function owner_date(string $name,bool $optional=false):?string {
    $v=post_string($name);if($v===''&&$optional)return null;
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new DomainException('Enter a valid date.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    if(!$d||$d->format('Y-m-d')!==$v||$v<'1900-01-01'||$v>'9999-12-31')throw new DomainException('Enter a valid date.');
    return $v;
}
function owner_upload(array $file):array {
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||!is_int($file['size']??null)||$file['size']<1||$file['size']>5*1024*1024)throw new DomainException('Select a PDF, JPEG or PNG document up to 5 MB.');
    $tmp=$file['tmp_name'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if(!in_array($mime,['application/pdf','image/jpeg','image/png'],true))throw new DomainException('Only PDF, JPEG and PNG documents are accepted.');
    if($mime!=='application/pdf'&&!@getimagesize($tmp))throw new DomainException('Invalid image document.');
    $bytes=file_get_contents($tmp);if($bytes===false)throw new DomainException('Unable to read document.');
    $filename=basename(str_replace('\\','/',is_string($file['name']??null)?$file['name']:''));
    $filename=preg_replace('/[^a-zA-Z0-9._ -]/','_',$filename);$filename=substr($filename?:'document',0,180);
    return ['mime'=>$mime,'bytes'=>$bytes,'name'=>$filename];
}
function save_owner_document(PDO $db,int $tenant,string $type,array $file):void {
    $stmt=$db->prepare('INSERT INTO chs_tenant_documents(tenant_id,document_type,file_name,mime_type,file_bytes,uploaded_at) VALUES(?,?,?,?,?,?)');
    $stmt->bindValue(1,$tenant,PDO::PARAM_INT);$stmt->bindValue(2,$type);$stmt->bindValue(3,$file['name']);$stmt->bindValue(4,$file['mime']);$stmt->bindValue(5,$file['bytes'],PDO::PARAM_LOB);$stmt->bindValue(6,time(),PDO::PARAM_INT);$stmt->execute();
}
function owner_mutation(PDO $db,array $o,?int $managerSociety=null):void {
    $id=(int)$o['id'];$action=post_string('action');
    if(post_string('owner_id')!==(string)$id)throw new DomainException('Account changed. Reload the page.');
    $db->beginTransaction();
    try{
        // Revocation is serialized with all writes to an owner profile.
        $current=sql($db,"SELECT * FROM chs_flat_owners WHERE id=? AND status='approved' FOR UPDATE",[$id])->fetch();
        if(!$current)throw new DomainException('Owner approval is no longer active.');
        if($managerSociety!==null){
            if((int)$current['society_id']!==$managerSociety)throw new DomainException('Access denied.');
        }elseif(!owner_ready(owner_by_user($db,(int)$o['user_id'])))throw new DomainException('Owner approval is no longer active.');
        if($action==='edit_profile'&&$managerSociety!==null){
            sql($db,'UPDATE chs_flat_owners SET name=?,phone=?,contact_email=? WHERE id=?',[clean_field('name',120),owner_phone(),owner_email(false),$id]);
        }elseif($action==='vehicles'){
            sql($db,'UPDATE chs_flat_owners SET bike_count=?,car_count=? WHERE id=?',[owner_count('bike_count'),owner_count('car_count'),$id]);
        }elseif($action==='add_family'){
            sql($db,'INSERT INTO chs_owner_family(owner_id,name,relationship,created_at) VALUES(?,?,?,?)',[$id,clean_field('name',120),clean_field('relationship',60),time()]);
        }elseif($action==='remove_family'){
            if(!sql($db,'DELETE FROM chs_owner_family WHERE id=? AND owner_id=?',[id_field('id'),$id])->rowCount())throw new DomainException('Family record not found.');
        }elseif($action==='add_tenant'){
            $start=owner_date('start_date');$end=owner_date('end_date',true);
            if($end!==null&&$end<$start)throw new DomainException('End date must not precede start date.');
            sql($db,'INSERT INTO chs_owner_tenants(owner_id,name,phone,email,start_date,end_date,created_at) VALUES(?,?,?,?,?,?,?)',[$id,clean_field('name',120),owner_phone(),owner_email(false),$start,$end,time()]);
            $tenant=(int)$db->lastInsertId();
            if(($_FILES['document']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)save_owner_document($db,$tenant,'rent_agreement',owner_upload($_FILES['document']));
        }elseif($action==='upload_document'){
            $tenant=id_field('id');
            if(!sql($db,'SELECT id FROM chs_owner_tenants WHERE id=? AND owner_id=?',[$tenant,$id])->fetchColumn())throw new DomainException('Tenant record not found.');
            save_owner_document($db,$tenant,choice_field('document_type',['rent_agreement','other']),owner_upload($_FILES['document']??[]));
        }elseif($action==='edit_tenant'){
            $tenant=id_field('id');$start=owner_date('start_date');$end=owner_date('end_date',true);
            if($end!==null&&$end<$start)throw new DomainException('End date must not precede start date.');
            if(!sql($db,'SELECT id FROM chs_owner_tenants WHERE id=? AND owner_id=?',[$tenant,$id])->fetchColumn())throw new DomainException('Tenant record not found.');
            sql($db,'UPDATE chs_owner_tenants SET name=?,phone=?,email=?,start_date=?,end_date=? WHERE id=? AND owner_id=?',[clean_field('name',120),owner_phone(),owner_email(false),$start,$end,$tenant,$id]);
        }else throw new DomainException('Invalid action.');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function owner_details(PDO $db,int $id):array {
    return [
        'family'=>sql($db,'SELECT id,name,relationship FROM chs_owner_family WHERE owner_id=? ORDER BY id',[$id])->fetchAll(),
        'tenants'=>sql($db,'SELECT id,name,phone,email,start_date,end_date FROM chs_owner_tenants WHERE owner_id=? ORDER BY id DESC',[$id])->fetchAll(),
        'documents'=>sql($db,'SELECT d.id,d.tenant_id,d.document_type,d.file_name,d.uploaded_at FROM chs_tenant_documents d JOIN chs_owner_tenants t ON t.id=d.tenant_id WHERE t.owner_id=? ORDER BY d.id DESC',[$id])->fetchAll()
    ];
}

function create_managed_owner(PDO $db,int $sid,int $reviewer):int {
    $name=clean_field('name',120);$phone=owner_phone();$email=owner_email(false);$unitId=id_field('unit_id');
    $password=post_string('password');$hash=null;
    if($password!==''||post_string('confirm_password')!==''){
        if($email===''||strlen($password)<12||strlen($password)>72||str_contains($password,"\0")||$password!==post_string('confirm_password'))throw new DomainException('Provide a unique email and matching passwords of 12–72 bytes to create a login.');
        $hash=password_hash($password,PASSWORD_DEFAULT);
    }
    $db->beginTransaction();
    try{
        if(!sql($db,"SELECT id FROM chs_units WHERE id=? AND society_id=? AND status='active' AND unit_type='flat' FOR UPDATE",[$unitId,$sid])->fetchColumn())throw new DomainException('Select an active flat in this society.');
        if(sql($db,"SELECT id FROM chs_flat_owners WHERE society_id=? AND unit_id=? AND status IN ('approved','pending') FOR UPDATE",[$sid,$unitId])->fetchColumn())throw new DomainException('This flat already has an owner record or pending application. Review the existing record first.');
        $uid=null;
        if($hash!==null){
            if(sql($db,'SELECT id FROM chs_users WHERE email=?',[$email])->fetchColumn())throw new DomainException('This email already belongs to an account.');
            sql($db,'INSERT INTO chs_users(email,password_hash) VALUES(?,?)',[$email,$hash]);$uid=(int)$db->lastInsertId();
            sql($db,"INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active')",[$uid,$sid]);$mid=(int)$db->lastInsertId();
            sql($db,"INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,'flat_owner')",[$mid]);
        }
        sql($db,"INSERT INTO chs_flat_owners(user_id,society_id,unit_id,name,phone,contact_email,status,bike_count,car_count,created_at,reviewed_at,reviewed_by) VALUES(?,?,?,?,?,?,'approved',?,?,?,?,?)",[$uid,$sid,$unitId,$name,$phone,$email,owner_count('bike_count'),owner_count('car_count'),time(),time(),$reviewer]);
        $id=(int)$db->lastInsertId();$db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
