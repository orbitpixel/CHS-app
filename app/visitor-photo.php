<?php
declare(strict_types=1);
const VISITOR_PHOTO_MAX_BYTES=8*1024*1024;

// Photo input is untrusted; only decoded JPEG/PNG/WebP reaches storage.
function visitor_photo(array $upload,int $timestamp,string $timezone):array {
    if(!extension_loaded('gd'))throw new DomainException('Photo capture requires PHP GD. Enable the gd extension in php.ini and restart Apache.');
    $error=$upload['error']??UPLOAD_ERR_NO_FILE;
    if($error!==UPLOAD_ERR_OK)throw new DomainException($error===UPLOAD_ERR_NO_FILE?'Take or select a visitor photo before check-in.':'Photo upload failed. Check the file size and retry.');
    $tmp=$upload['tmp_name']??'';
    if(!is_string($tmp)||!is_uploaded_file($tmp)||!is_int($upload['size']??null)||$upload['size']<1||$upload['size']>VISITOR_PHOTO_MAX_BYTES)throw new DomainException('Select a photo up to 8 MB.');
    $info=@getimagesize($tmp);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$info[0]<1||$info[1]<1||$info[0]>6000||$info[1]>6000||$info[0]*$info[1]>16000000)throw new DomainException('Use a JPEG, PNG or WebP photo up to 16 megapixels.');
    $bytes=file_get_contents($tmp);
    $src=$bytes!==false?@imagecreatefromstring($bytes):false;
    if(!$src)throw new DomainException('Invalid photo. Capture another image.');
    unset($bytes);
    $scale=min(1,1280/max($info[0],$info[1]));
    $w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));
    $resized=imagecreatetruecolor($w,$h);
    imagefill($resized,0,0,imagecolorallocate($resized,255,255,255));
    imagecopyresampled($resized,$src,0,0,0,0,$w,$h,$info[0],$info[1]);imagedestroy($src);
    // Apply phone EXIF orientation when available, then strip all metadata by re-encoding.
    $orientation=1;
    if($info[2]===IMAGETYPE_JPEG&&function_exists('exif_read_data')){
        $exif=@exif_read_data($tmp);$orientation=(int)($exif['Orientation']??1);
    }
    if(in_array($orientation,[2,4,5,7],true))imageflip($resized,in_array($orientation,[2,5,7],true)?IMG_FLIP_HORIZONTAL:IMG_FLIP_VERTICAL);
    $angle=match($orientation){3=>180,5,8=>90,6,7=>-90,default=>0};
    if($angle!==0){$rotated=imagerotate($resized,$angle,0);if($rotated){imagedestroy($resized);$resized=$rotated;}}
    $w=imagesx($resized);$h=imagesy($resized);
    $stamp=(new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone($timezone))->format('Y-m-d H:i:s P');
    $mark='Check-in: '.$stamp;
    // Add a high-contrast timestamp strip within the saved JPEG, without covering the visitor.
    $font=5;$padding=12;$width=max($w,imagefontwidth($font)*strlen($mark)+2*$padding);$band=imagefontheight($font)+2*$padding;
    $canvas=imagecreatetruecolor($width,$h+$band);
    imagefill($canvas,0,0,imagecolorallocate($canvas,20,32,40));
    imagecopy($canvas,$resized,(int)(($width-$w)/2),0,0,0,$w,$h);imagedestroy($resized);
    imagestring($canvas,$font,$padding,$h+$padding,$mark,imagecolorallocate($canvas,255,255,255));
    ob_start();
    try{$ok=imagejpeg($canvas,null,85);$jpeg=ob_get_contents();}
    finally{ob_end_clean();imagedestroy($canvas);}
    if(!$ok||!is_string($jpeg)||$jpeg===''||strlen($jpeg)>4*1024*1024)throw new DomainException('Could not process photo. Capture a smaller image.');
    return ['jpeg'=>$jpeg,'timestamp'=>$timestamp,'timezone'=>$timezone,'watermark'=>$mark];
}
function save_visitor_photo(PDO $db,int $visitId,int $societyId,array $photo):void {
    $stmt=$db->prepare('INSERT INTO chs_visit_photos(visit_id,society_id,registered_at,timezone,watermark_text,photo_jpeg) VALUES(?,?,?,?,?,?)');
    $stmt->bindValue(1,$visitId,PDO::PARAM_INT);$stmt->bindValue(2,$societyId,PDO::PARAM_INT);
    $stmt->bindValue(3,$photo['timestamp'],PDO::PARAM_INT);$stmt->bindValue(4,$photo['timezone']);
    $stmt->bindValue(5,$photo['watermark']);$stmt->bindValue(6,$photo['jpeg'],PDO::PARAM_LOB);$stmt->execute();
}
