<?php
declare(strict_types=1);
// Run only against the disposable GitHub CI database, never production.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
$rows=$db->query('SELECT v.checked_in_at,p.registered_at,p.timezone,p.watermark_text,p.photo_jpeg FROM chs_visit_photos p JOIN chs_visits v ON v.id=p.visit_id AND v.society_id=p.society_id')->fetchAll();
if(count($rows)!==2)throw new RuntimeException('Expected exactly two photo records.');
foreach($rows as $row){
    $expected='Check-in: '.(new DateTimeImmutable('@'.$row['registered_at']))->setTimezone(new DateTimeZone($row['timezone']))->format('Y-m-d H:i:s P');
    if($row['checked_in_at']!==$row['registered_at']||$row['watermark_text']!==$expected)throw new RuntimeException('Check-in timestamp mismatch.');
    $im=imagecreatefromstring($row['photo_jpeg']);
    if(!$im||imagesy($im)<=240)throw new RuntimeException('Timestamp strip missing.');
    // Ensure bright watermark text appears against the dark strip.
    $white=0;
    for($y=240;$y<imagesy($im);$y++)for($x=0;$x<imagesx($im);$x++){
        $rgb=imagecolorat($im,$x,$y);if((($rgb>>16)&255)>200&&(($rgb>>8)&255)>200&&($rgb&255)>200)$white++;
    }
    imagedestroy($im);if($white<100)throw new RuntimeException('Watermark not rendered.');
}
echo "Visitor photos verified: stored JPEGs, visible timestamp strip and matching database timestamps.\n";
