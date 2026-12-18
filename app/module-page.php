<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once APP_ROOT.'/app/auth.php';
require_once APP_ROOT.'/app/layout.php';
require_once APP_ROOT.'/app/modules.php';
require_once APP_ROOT.'/app/module-views.php';
require_once APP_ROOT.'/app/owner-views.php';
[$config,$db]=boot();
$user=require_page_user($db);
$society=selected_society($db,$user);
if($module==='residents'&&!can_access($society,'residents')&&can_access($society,'flat-owners')&&$_SERVER['REQUEST_METHOD']==='GET')redirect_to('flat-owners.php?status=all');
if(!can_access($society,$module))fail_page('Access denied. Select an authorized society.',403);
$sid=(int)$society['id'];$errors=[];$historyUnit=null;
if($module==='residents'&&isset($_GET['unit'])){
    $historyUnit=filter_var($_GET['unit'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$historyUnit||!sql($db,'SELECT id FROM chs_units WHERE id=? AND society_id=?',[$historyUnit,$sid])->fetchColumn())fail_page('Property not found.',404);
}
$security=$module==='visitors'&&security_only($society);
$securityView=$security&&($_GET['view']??null)==='log'?'log':'register';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if($security)$securityView=post_string('action')==='check_out'?'log':'register';
    try{mutation($db,$module,$sid,(int)$user['id']);flash('Changes saved.');redirect_to($module.'.php'.($historyUnit?'?unit='.$historyUnit.'#assignments':($security&&$securityView==='log'?'?view=log':'')));}
    catch(DomainException $e){if($db->inTransaction())$db->rollBack();http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){if($db->inTransaction())$db->rollBack();if($e->getCode()==='23000'){http_response_code(409);$errors[]='Duplicate or invalid record. Check the property number or existing assignment.';}else{error_log('CHS module database error: '.$e->getCode());fail_page('Could not save changes.');}}
}
try{
    $d=listing($db,$module,$sid,$society);if($module==='visitors'&&security_only($society))$d['attention']=visitor_attention($db,$sid,$society['timezone']);$units=in_array($module,['visitors','residents'],true)?active_units($db,$sid):[];
    $profiles=[];$assignments=[];$assignPage=1;$assignMore=false;$residentFilter='';
    if($module==='residents'){
        $d['unit_history']=$historyUnit;
        $profiles=sql($db,"SELECT id,name FROM chs_residents WHERE society_id=? AND status='active' ORDER BY name,id",[$sid])->fetchAll();
        $assignPage=max(1,min(100000,(int)($_GET['assign_page']??1)));
        if(isset($_GET['resident'])){$v=filter_var($_GET['resident'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$v)fail_page('Record not found.',404);$residentFilter=(string)$v;}
        $assignments=sql($db,'SELECT a.id,r.name,u.wing,u.floor_no,u.flat_number,a.relationship,a.lives_here,a.started_at,a.ended_at FROM chs_unit_residents a JOIN chs_residents r ON r.id=a.resident_id AND r.society_id=a.society_id JOIN chs_units u ON u.id=a.unit_id AND u.society_id=a.society_id WHERE a.society_id=?'.($residentFilter!==''?' AND a.resident_id=?':'').($historyUnit?' AND a.unit_id=?':'').' ORDER BY a.ended_at IS NOT NULL,a.started_at DESC,a.id LIMIT 26 OFFSET '.(($assignPage-1)*25),[$sid,...($residentFilter!==''?[$residentFilter]:[]),...($historyUnit?[$historyUnit]:[])])->fetchAll();
        $assignMore=count($assignments)>25;$assignments=array_slice($assignments,0,25);
    }
}catch(Throwable $e){error_log('CHS module query failed');fail_page('Module temporarily unavailable.');}
$labels=['visitors'=>'Visitor Management','staff'=>'Staff Management','properties'=>'Property Management','residents'=>'Resident Management'];
$workspace=$security?null:admin_workspace($db,$user);
$title=$security?($securityView==='log'?"Today's visitor log":'Register visitor'):($module==='residents'?'Occupancy History':$labels[$module]);
page_header($title,application_name($db),$user,$security,$security?['html'=>visitor_attention_html($society,$d['attention']),'count'=>count($d['attention'])]:null,$workspace,$security?$society:null);
render_module($module,$labels,$society,$d,$errors,$units,$profiles,$assignments,$assignPage,$assignMore,$residentFilter,$securityView,$workspace!==null);
page_footer($security);
