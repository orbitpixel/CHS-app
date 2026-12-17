<?php
declare(strict_types=1);
// Synthetic attendance fixtures; only run against the disposable CI database.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/modules.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
$id=(int)($argv[2]??0);
$v=sql($db,'SELECT v.*,s.timezone FROM chs_visits v JOIN chs_societies s ON s.id=v.society_id WHERE v.id=? AND v.visitor_name=?',[$id,'Linked Visitor'])->fetch();
if(!$v)exit(1);
if($argv[1]==='seed'){
    [, $start]=visitor_day($v['timezone']);
    $past=$start-7200;$now=time();
    sql($db,'UPDATE chs_visits SET checked_in_at=? WHERE id=?',[$past,$id]);
    foreach([['Overdue Delivery','delivery',$now-7200,null],['Overdue Service','service',$now-3700,null],['Overnight Guest','guest',$past,null],['Fresh Delivery','delivery',$now-10,null],['Departed Service','service',$now-7200,$now-5]] as [$name,$purpose,$in,$out]){
        sql($db,'INSERT INTO chs_visits(society_id,visitor_name,phone,destination,purpose,checked_in_at,checked_in_by,checked_out_at) VALUES(?,?,?,?,?,?,?,?)',[$v['society_id'],$name,'1234567890','Gate',$purpose,$in,$v['checked_in_by'],$out]);
    }
    echo (new DateTimeImmutable('@'.$past))->setTimezone(new DateTimeZone($v['timezone']))->format('Y-m-d');
}elseif($argv[1]==='restore'){
    sql($db,'UPDATE chs_visits v JOIN chs_visit_photos p ON p.visit_id=v.id SET v.checked_in_at=p.registered_at WHERE v.id=?',[$id]);
}else exit(1);
