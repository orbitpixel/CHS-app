<?php
declare(strict_types=1);
require_once __DIR__.'/owners.php';
require_once __DIR__.'/society-logo.php';

const BOARD_ROLES=['chairperson'=>'Chairperson','vice_chairperson'=>'Vice Chairperson','secretary'=>'Secretary','joint_secretary'=>'Joint Secretary','treasurer'=>'Treasurer','committee_member'=>'Committee Member'];

// Board position is a display responsibility, never an application access role.
function board_scope(PDO $db,array $user):array {
    $owner=owner_by_user($db,(int)$user['id']);
    if($owner){
        if(!owner_ready($owner))fail_page('Owner approval required.',403);
        $society=sql($db,"SELECT id,name,timezone FROM chs_societies WHERE id=? AND status='active'",[$owner['society_id']])->fetch();
        if(!$society)fail_page('Access denied.',403);
        return [$society,$owner,false];
    }
    $society=selected_society($db,$user);
    if(!can_manage_society_logo($society))fail_page('Access denied.',403);
    return [$society,null,true];
}
function board_today(array $society):string {
    return (new DateTimeImmutable('today',new DateTimeZone($society['timezone'])))->format('Y-m-d');
}
// Require an approved owner and a flat declared owner-occupied by management.
// An active tenancy or living tenant record takes precedence over that declaration.
function board_eligibility():string {
    return "o.status='approved' AND u.status='active' AND u.unit_type='flat' AND u.occupancy_declaration='owner'
      AND NOT EXISTS(SELECT 1 FROM chs_owner_tenants t WHERE t.owner_id=o.id AND t.start_date<=? AND (t.end_date IS NULL OR t.end_date>=?))
      AND NOT EXISTS(SELECT 1 FROM chs_unit_residents a WHERE a.society_id=u.society_id AND a.unit_id=u.id AND a.ended_at IS NULL AND a.lives_here=1 AND a.relationship='tenant')";
}
function board_candidates(PDO $db,array $society):array {
    $today=board_today($society);
    return sql($db,"SELECT o.id,o.name,u.wing,u.flat_number FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE ".board_eligibility()." AND o.society_id=? AND NOT EXISTS(SELECT 1 FROM chs_board_members b WHERE b.society_id=o.society_id AND b.owner_id=o.id) ORDER BY u.wing,u.flat_number,o.name",[$today,$today,$society['id']])->fetchAll();
}
function board_members(PDO $db,array $society):array {
    $today=board_today($society);
    return sql($db,"SELECT b.id,b.owner_id,b.role,(b.photo_jpeg IS NOT NULL) AS has_photo,o.name,u.wing,u.flat_number,(".board_eligibility().") AS eligible FROM chs_board_members b JOIN chs_flat_owners o ON o.id=b.owner_id AND o.society_id=b.society_id JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE b.society_id=? ORDER BY FIELD(b.role,'chairperson','vice_chairperson','secretary','treasurer','joint_secretary','committee_member'),o.name,b.id",[$today,$today,$society['id']])->fetchAll();
}
function board_photo_upload(array $file):?string {
    if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
    if(!extension_loaded('gd'))throw new DomainException('Enable the PHP GD extension in XAMPP to upload member photos.');
    try{[, $bytes]=society_logo_upload($file);}catch(DomainException $e){throw new DomainException('Select a valid JPEG or PNG photo up to 2 MB and 2048 × 2048 pixels.');}
    $source=@imagecreatefromstring($bytes);
    if(!$source)throw new DomainException('Could not decode the photo.');
    $w=imagesx($source);$h=imagesy($source);$scale=min(1,640/max($w,$h));
    $nw=max(1,(int)round($w*$scale));$nh=max(1,(int)round($h*$scale));
    $canvas=imagecreatetruecolor($nw,$nh);imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
    imagecopyresampled($canvas,$source,0,0,0,0,$nw,$nh,$w,$h);imagedestroy($source);
    ob_start();
    try{$ok=imagejpeg($canvas,null,85);$jpeg=ob_get_contents();}finally{ob_end_clean();imagedestroy($canvas);}
    if(!$ok||!is_string($jpeg)||$jpeg==='')throw new DomainException('Could not process photo.');
    return $jpeg;
}
function board_authorize_write(PDO $db,int $sid,int $actor):void {
    if(!sql($db,"SELECT id FROM chs_societies WHERE id=? AND status='active' FOR UPDATE",[$sid])->fetchColumn()||
       !sql($db,"SELECT u.id FROM chs_users u JOIN chs_memberships m ON m.user_id=u.id JOIN chs_membership_roles r ON r.membership_id=m.id WHERE u.id=? AND u.active=1 AND m.society_id=? AND m.status='active' AND r.role IN ('society_admin','manager')",[$actor,$sid])->fetchColumn()||
       has_owner_profile($db,$actor))throw new DomainException('An authorized society administrator or manager is required.');
}
function board_save(PDO $db,array $society,int $actor,?int $id,?int $ownerId,string $role,?string $photo,bool $removePhoto=false):void {
    if(!isset(BOARD_ROLES[$role]))throw new DomainException('Select a valid board role.');
    $sid=(int)$society['id'];$today=board_today($society);
    $db->beginTransaction();
    try{
        board_authorize_write($db,$sid,$actor);
        if($id!==null){
            $row=sql($db,'SELECT owner_id FROM chs_board_members WHERE id=? AND society_id=? FOR UPDATE',[$id,$sid])->fetch();
            if(!$row)throw new DomainException('Board assignment not found.');
            $ownerId=(int)$row['owner_id'];
        }
        if($ownerId===null||!sql($db,"SELECT o.id FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE ".board_eligibility()." AND o.society_id=? AND o.id=? FOR UPDATE",[$today,$today,$sid,$ownerId])->fetchColumn())
            throw new DomainException('Select an approved flat owner who currently resides in an owner-occupied flat.');
        if($id===null&&sql($db,'SELECT id FROM chs_board_members WHERE society_id=? AND owner_id=?',[$sid,$ownerId])->fetchColumn())throw new DomainException('This resident already has a board role.');
        if($role!=='committee_member'&&sql($db,'SELECT id FROM chs_board_members WHERE society_id=? AND role=? AND id<>?',[$sid,$role,$id??0])->fetchColumn())throw new DomainException('This board office is already assigned. Remove or change its current assignment first.');
        if($id===null){
            sql($db,'INSERT INTO chs_board_members(society_id,owner_id,role,photo_jpeg,updated_at,updated_by) VALUES(?,?,?,?,?,?)',[$sid,$ownerId,$role,$photo,time(),$actor]);
        }elseif($photo!==null||$removePhoto){
            sql($db,'UPDATE chs_board_members SET role=?,photo_jpeg=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',[$role,$photo,time(),$actor,$id,$sid]);
        }else{
            sql($db,'UPDATE chs_board_members SET role=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',[$role,time(),$actor,$id,$sid]);
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function board_remove(PDO $db,int $sid,int $actor,int $id):void {
    $db->beginTransaction();
    try{
        board_authorize_write($db,$sid,$actor);
        if(!sql($db,'DELETE FROM chs_board_members WHERE id=? AND society_id=?',[$id,$sid])->rowCount())throw new DomainException('Board assignment not found.');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
