<?php
declare(strict_types=1);

const SOCIETY_LOGO_MAX_BYTES=2*1024*1024;
const SOCIETY_LOGO_MAX_DIMENSION=2048;

function can_manage_society_logo(?array $society):bool {
    return $society!==null && count(array_intersect(['society_admin','manager'],explode(',',(string)($society['roles']??''))))>0;
}
function society_logo_upload(array $file):array {
    $tmp=$file['tmp_name']??null;
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($tmp)||!is_uploaded_file($tmp)){
        throw new DomainException('Select a PNG or JPEG logo up to 2 MB.');
    }
    $size=filesize($tmp);
    if($size===false||$size<1||$size>SOCIETY_LOGO_MAX_BYTES)throw new DomainException('The logo must be no larger than 2 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $image=@getimagesize($tmp);
    if(!in_array($mime,['image/png','image/jpeg'],true)||!$image||($image['mime']??null)!==$mime
        ||$image[0]<1||$image[1]<1||$image[0]>SOCIETY_LOGO_MAX_DIMENSION||$image[1]>SOCIETY_LOGO_MAX_DIMENSION){
        throw new DomainException('Upload a valid PNG or JPEG, no larger than 2048 × 2048 pixels.');
    }
    $bytes=file_get_contents($tmp);
    if($bytes===false||strlen($bytes)!==$size)throw new DomainException('Could not read the logo. Please try again.');
    return [$mime,$bytes];
}
function society_logo_save(PDO $db,int $sid,int $uid,array $file):void {
    [$mime,$bytes]=society_logo_upload($file);
    $stmt=$db->prepare('INSERT INTO chs_society_logos(society_id,mime_type,file_bytes,updated_at,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE mime_type=VALUES(mime_type),file_bytes=VALUES(file_bytes),updated_at=VALUES(updated_at),updated_by=VALUES(updated_by)');
    $stmt->execute([$sid,$mime,$bytes,time(),$uid]);
}
function society_logo_remove(PDO $db,int $sid):void {
    $stmt=$db->prepare('DELETE FROM chs_society_logos WHERE society_id=?');$stmt->execute([$sid]);
}
function society_logo_context(PDO $db,int $sid):array {
    $stmt=$db->prepare('SELECT s.id,s.name,(l.society_id IS NOT NULL) has_logo FROM chs_societies s LEFT JOIN chs_society_logos l ON l.society_id=s.id WHERE s.id=? AND s.status=\'active\'');
    $stmt->execute([$sid]);return $stmt->fetch()?:[];
}
function society_logo_mark(?array $society):string {
    if(!empty($society['has_logo'])&&!empty($society['id'])){
        return '<img class="society-brand-logo" src="society-logo.php?id='.esc($society['id']).'" alt="" width="44" height="44">';
    }
    return '<span class="brand-mark" aria-hidden="true">⌂</span>';
}
