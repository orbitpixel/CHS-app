<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/module-views.php';
require APP_ROOT.'/app/owners.php';
require APP_ROOT.'/app/owner-views.php';
[$config,$db]=boot();
$user=current_user($db);$society=$user?selected_society($db,$user):null;
if(!$user||!can_access($society,'flat-owners'))fail_page('Access denied.',403);
$sid=(int)$society['id'];$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        if(post_string('action')==='approve'&&post_string('verified')!=='yes')throw new DomainException('Confirm that ownership has been verified.');
        review_owner($db,$sid,(int)$user['id'],id_field('id'),post_string('action'));
        flash('Owner application updated.');redirect_to('flat-owners.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(409);$errors[]='Unable to update application. Check for an existing approved owner.';}
}
$base='SELECT o.*,u.wing,u.floor_no,u.flat_number,usr.email FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id JOIN chs_users usr ON usr.id=o.user_id WHERE o.society_id=?';
$id=isset($_GET['id'])?filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
if(isset($_GET['id'])&&!$id)fail_page('Owner not found.',404);
$detail=$id?sql($db,$base.' AND o.id=?',[$sid,$id])->fetch():null;
if($id&&!$detail)fail_page('Owner not found.',404);
page_header('Flat Owners',application_name($db),$user);
echo '<nav class="d-flex gap-2 mb-4">'.link_button('index.php','← Dashboard','btn-outline-secondary').($id?link_button('flat-owners.php','All flat owners'):'').'</nav><h1 class="h2 fw-bold">Flat Owners</h1><p class="text-secondary">'.esc($society['name']).' · Registration identifier: '.esc($society['slug']).'</p>';
alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>';
if($detail){
    $o=$detail;$oid=(int)$o['id'];
    $html='<h2 class="h5 fw-bold">'.esc($o['name']).'</h2><p>'.esc($o['email']).' · '.esc($o['phone']).'</p><p>Property: <strong>'.esc(unit_option_label($o)).'</strong> · '.esc(ucfirst($o['status'])).'</p>';
    $recorded=sql($db,"SELECT r.name FROM chs_unit_residents a JOIN chs_residents r ON r.id=a.resident_id AND r.society_id=a.society_id WHERE a.unit_id=? AND a.society_id=? AND a.relationship='owner' AND a.ended_at IS NULL",[$o['unit_id'],$sid])->fetchAll(PDO::FETCH_COLUMN);
    if($o['status']==='pending'){
        $html.='<p class="small text-secondary">Recorded property owners: '.esc($recorded?implode(', ',$recorded):'None recorded').'. Verify identity and ownership independently before approval.</p><form method="post" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'approve',$oid).'<div class="form-check mb-3"><input class="form-check-input" id="verified" type="checkbox" name="verified" value="yes" required><label class="form-check-label" for="verified">I have verified this applicant’s identity and ownership of this flat.</label></div>'.submit_button('Approve owner').'</form><form method="post" class="mt-2" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'reject',$oid).submit_button('Reject application','btn-outline-danger').'</form>';
    }elseif($o['status']==='approved'){
        $html.='<form method="post" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'revoke',$oid).submit_button('Revoke owner access','btn-outline-danger').'</form>';
    }
    echo panel_html($html);
    $data=owner_details($db,$oid);
    render_owner_family($o,$data,false);render_owner_vehicles($o,false);render_owner_tenants($o,$data,false);
}else{
    $statuses=['pending'=>'Pending approval','approved'=>'Approved','rejected'=>'Rejected','revoked'=>'Revoked','all'=>'All'];
    $status=is_string($_GET['status']??null)&&isset($statuses[$_GET['status']])?$_GET['status']:'pending';
    $num=max(1,min(100000,(int)($_GET['page']??1)));$params=[$sid];
    if($status!=='all')$params[]=$status;
    $records=sql($db,$base.($status==='all'?'':' AND o.status=?').' ORDER BY o.id DESC LIMIT 26 OFFSET '.(($num-1)*25),$params)->fetchAll();
    $rows='';foreach(array_slice($records,0,25) as $o)$rows.='<tr>'.cell($o['name']).cell($o['email']).cell(unit_option_label($o)).cell(ucfirst($o['status'])).'<td>'.link_button('flat-owners.php?id='.$o['id'],'View / Review').'</td></tr>';
    echo panel_html('<form method="get" class="row g-2 align-items-end"><div class="col-sm-5">'.choose('status','Status',$statuses,$status).'</div><div class="col-sm-3 mb-3">'.submit_button('Filter','btn-outline-primary').'</div></form>'.table_html(['Owner','Email','Property','Status','Action'],$rows).pager('flat-owners.php',$num,count($records)>25,['status'=>$status]));
}
page_footer();
