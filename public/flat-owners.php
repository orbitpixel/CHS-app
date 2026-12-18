<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/module-views.php';
require APP_ROOT.'/app/owners.php';
require APP_ROOT.'/app/owner-views.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=selected_society($db,$user);
if(!can_access($society,'flat-owners'))fail_page('Access denied.',403);
$sid=(int)$society['id'];$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        $action=post_string('action');
        if($action==='create_owner'){
            if(post_string('verified')!=='yes')throw new DomainException('Confirm that ownership has been verified.');
            $created=create_managed_owner($db,$sid,(int)$user['id']);
            flash('Verified flat owner added directly as approved.');redirect_to('flat-owners.php?id='.$created);
        }
        if(in_array($action,['approve','reject','revoke'],true)){
            if($action==='approve'&&post_string('verified')!=='yes')throw new DomainException('Confirm that ownership has been verified.');
            review_owner($db,$sid,(int)$user['id'],id_field('id'),$action,post_string('link_existing')==='yes',post_string('use_applicant_counts')==='yes');
            flash(match($action){'approve'=>'Owner approved. The owner can now sign in to the dashboard.','reject'=>'Owner application rejected.','revoke'=>'Owner access revoked.'});redirect_to('flat-owners.php?status=pending');
        }
        $oid=id_field('owner_id');
        $target=sql($db,'SELECT * FROM chs_flat_owners WHERE id=? AND society_id=?',[$oid,$sid])->fetch();
        if(!$target)fail_page('Owner not found.',404);
        owner_mutation($db,$target,$sid);
        flash('Owner details saved.');redirect_to('flat-owners.php?id='.$oid);
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(409);$errors[]='Unable to update application. Check for an existing approved owner.';}
}
$base="SELECT o.*,u.wing,u.floor_no,u.flat_number,u.status AS property_status,COALESCE(NULLIF(o.contact_email,''),usr.email,'') AS email,usr.email AS login_email FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id LEFT JOIN chs_users usr ON usr.id=o.user_id WHERE o.society_id=?";
$id=isset($_GET['id'])?filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
if(isset($_GET['id'])&&!$id)fail_page('Owner not found.',404);
$detail=$id?sql($db,$base.' AND o.id=?',[$sid,$id])->fetch():null;
if($id&&!$detail)fail_page('Owner not found.',404);
page_header('Flat Owners',application_name($db),$user,false,null,admin_workspace($db,$user));
echo '<h1 class="h2 fw-bold">Resident Management · Flat Owners</h1><p class="text-secondary">'.esc($society['name']).' · Registration identifier: '.esc($society['slug']).'</p>';
echo resident_management_nav($society,'flat-owners.php?status=all');
alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>';
if($detail){
    $o=$detail;$oid=(int)$o['id'];$reviewHtml='';
    echo '<p><a href="flat-owners.php?status=pending">Back to owner approvals</a></p>';
    $html='<h2 class="h5 fw-bold">'.esc($o['name']).'</h2><p>'.esc($o['email']).' · '.esc($o['phone']).'</p><p>Property: <strong>'.esc(unit_option_label($o)).'</strong> · '.esc(ucfirst($o['status'])).'</p>';
    if($o['status']==='pending')$html.='<p class="mb-2">Property status: '.esc($o['property_status']==='pending_registration'?'Pending registration':ucfirst($o['property_status'])).'</p><p>'.link_button('properties.php?edit='.(int)$o['unit_id'],'Edit property details').'</p>';
    $recorded=sql($db,"SELECT r.name FROM chs_unit_residents a JOIN chs_residents r ON r.id=a.resident_id AND r.society_id=a.society_id WHERE a.unit_id=? AND a.society_id=? AND a.relationship='owner' AND a.ended_at IS NULL",[$o['unit_id'],$sid])->fetchAll(PDO::FETCH_COLUMN);
    if($o['status']==='pending'){
        $existing=sql($db,"SELECT id,name,contact_email,user_id FROM chs_flat_owners WHERE society_id=? AND unit_id=? AND status='approved'",[$sid,$o['unit_id']])->fetch();
        $linkNotice=$existing&&$existing['user_id']===null?'<div class="alert alert-info">Existing owner without login: '.esc($existing['name']).' ('.esc($existing['contact_email']).'). Approve only if the applicant is the same verified owner.</div><div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="link_existing" name="link_existing" value="yes" required><label class="form-check-label" for="link_existing">Link this applicant to the existing owner record and merge submitted household details.</label></div><div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="use_applicant_counts" name="use_applicant_counts" value="yes"><label class="form-check-label" for="use_applicant_counts">Replace existing vehicle counts with the applicant’s counts (otherwise retain existing counts).</label></div>':'';

        $reviewHtml='<h2 class="h5 fw-bold">Review application</h2><p class="small text-secondary">Recorded property owners: '.esc($recorded?implode(', ',$recorded):'None recorded').'. Verify identity and ownership independently before approval.</p><form method="post" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'approve',$oid).$linkNotice.'<div class="form-check mb-3"><input class="form-check-input" id="verified" type="checkbox" name="verified" value="yes" required><label class="form-check-label" for="verified">I have verified this applicant’s identity and ownership of this flat.</label></div>'.submit_button('Approve owner').'</form><form method="post" class="mt-2" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'reject',$oid).submit_button('Reject application','btn-outline-danger').'</form>';
    }elseif($o['status']==='approved'){
        $html.='<form method="post" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'revoke',$oid).submit_button('Revoke owner access','btn-outline-danger').'</form>';
    }
    $editable=$o['status']==='approved';
    if($editable)$html.='<p><a href="parking.php?owner_id='.$oid.'">Parking assignments and charges</a></p>';
    $html.='<p class="mt-3">Login: '.esc($o['login_email']??'Not created').'</p>';
    echo panel_html($html);
    if($editable)echo panel_html('<h2 class="h5 fw-bold">Edit owner details</h2><form method="post" action="flat-owners.php?id='.$oid.'">'.owner_form_tokens($oid,'edit_profile',null,$sid).'<div class="row g-2">'.col(field('name','Owner name',$o['name'])).col(field('phone','Phone',$o['phone'],32,true,'tel')).col(field('email','Contact email (optional)',$o['email'],254,false,'email')).'</div>'.submit_button('Save owner details').'</form>');
    $data=owner_details($db,$oid);
    render_owner_family($o,$data,$editable,$sid);render_owner_vehicles($o,$editable,$sid);render_registration_parking($db,$sid,$oid);echo '<div id="tenants">';render_owner_tenants($o,$data,$editable,$sid);echo '</div>';if($reviewHtml!=='')echo panel_html($reviewHtml);
}else{
    $units=sql($db,"SELECT u.id,u.wing,u.floor_no,u.flat_number FROM chs_units u WHERE u.society_id=? AND u.status='active' AND u.unit_type='flat' AND NOT EXISTS(SELECT 1 FROM chs_flat_owners o WHERE o.unit_id=u.id AND o.society_id=u.society_id AND o.status IN ('approved','pending')) ORDER BY u.wing,u.floor_no,u.flat_number",[$sid])->fetchAll();
    $create='<details'.($errors?' open':'').'><summary class="h5 fw-bold mb-2">Add verified flat owner</summary><p class="text-secondary">Use this form only after verifying ownership. Management-created owners are approved immediately; self-registered owners appear under Pending approval.</p>';
    $create.='<form method="post" enctype="multipart/form-data" action="flat-owners.php?status=all">'.tokens($sid,'create_owner').'<div class="row g-2">'.col(field('name','Owner name',post_string('name'))).col(field('phone','Phone',post_string('phone'),32,true,'tel')).col(field('email','Contact email (optional)',post_string('email'),254,false,'email')).col(str_replace('<option value="'.esc(post_string('unit_id')).'">','<option value="'.esc(post_string('unit_id')).'" selected>',property_select($units,'Select existing flat (optional)',false))).'</div><fieldset class="mb-3"><legend class="h6 fw-bold">New flat registration</legend><p class="form-text">If the flat is not already listed, leave the existing property selection blank and enter the verified property details below.</p><div class="row g-2">'.col(field('wing','Wing',post_string('wing'),40,false)).col(field('floor_no','Floor number',post_string('floor_no'),4,false,'number','min="-99" max="999" step="1"')).col(field('flat_number','Flat / unit number',post_string('flat_number'),40,false)).'</div></fieldset>'.registration_household_fields().'<details class="mb-3"><summary>Optional login credentials</summary><p class="small text-secondary">Provide a unique email above and password to enable owner login immediately, or leave both password fields empty.</p><div class="row g-2">'.col(field('password','Password','',72,false,'password','minlength="12" autocomplete="new-password"')).col(field('confirm_password','Confirm password','',72,false,'password','minlength="12" autocomplete="new-password"')).'</div></details><div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="verified" id="verified" value="yes" required><label class="form-check-label" for="verified">I have verified this owner and flat.</label></div>'.submit_button('Add flat owner').'</form>';
    $statuses=['pending'=>'Pending approval','approved'=>'Approved','rejected'=>'Rejected','revoked'=>'Revoked','all'=>'All'];
    $status=is_string($_GET['status']??null)&&isset($statuses[$_GET['status']])?$_GET['status']:'pending';
    $counts=array_fill_keys(array_keys($statuses),0);
    foreach(sql($db,'SELECT status,COUNT(*) AS total FROM chs_flat_owners WHERE society_id=? GROUP BY status',[$sid])->fetchAll() as $count){
        if(isset($counts[$count['status']])){$counts[$count['status']]=(int)$count['total'];$counts['all']+=(int)$count['total'];}
    }
    $q=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,254)):'';
    $tabs='<nav class="nav nav-tabs flex-wrap mb-3" aria-label="Owner approval status">';
    foreach($statuses as $key=>$label){
        $href='flat-owners.php?'.http_build_query(array_filter(['status'=>$key,'q'=>$q],static fn($v)=>$v!==''));
        $tabs.='<a class="nav-link'.($status===$key?' active':'').'" href="'.esc($href).'"'.($status===$key?' aria-current="page"':'').'>'.esc($label).' <span class="badge '.($key==='pending'&&$counts[$key]?'text-bg-warning':'text-bg-light border').'">'.esc($counts[$key]).'</span></a>';
    }
    $tabs.='</nav>';
    $num=max(1,min(100000,(int)($_GET['page']??1)));$params=[$sid];$where='';
    if($status!=='all'){$where.=' AND o.status=?';$params[]=$status;}
    if($q!==''){
        $where.=" AND (LOCATE(?,o.name)>0 OR LOCATE(?,o.contact_email)>0 OR LOCATE(?,usr.email)>0 OR LOCATE(?,o.phone)>0 OR LOCATE(?,CONCAT(u.wing,' / ',u.flat_number))>0 OR LOCATE(?,u.flat_number)>0)";
        array_push($params,$q,$q,$q,$q,$q,$q);
    }
    $records=sql($db,$base.$where." ORDER BY (o.status='pending') DESC,o.id DESC LIMIT 26 OFFSET ".(($num-1)*25),$params)->fetchAll();
    $rows='';foreach(array_slice($records,0,25) as $o){
        $color=match($o['status']){'pending'=>'warning','approved'=>'success','rejected'=>'danger',default=>'secondary'};
        $rows.='<tr>'.cell($o['name']).cell($o['email']).cell(unit_option_label($o)).'<td><span class="badge text-bg-'.$color.'">'.esc($statuses[$o['status']]).'</span></td><td>'.link_button('flat-owners.php?id='.$o['id'],'View / Review').'</td></tr>';
    }
    $search='<form method="get" class="row g-2 align-items-end">'.hidden_field('status',$status).'<div class="col-md-7">'.field('q','Search owners by name, email, phone or flat',$q,254,false,'search').'</div><div class="col-auto mb-3">'.submit_button('Search','btn-outline-primary').'</div>'.($q!==''?'<div class="col-auto mb-3">'.link_button('flat-owners.php?status='.$status,'Clear search').'</div>':'').'</form>';
    $empty=$status==='pending'&&$q===''?'No registrations are waiting for approval. Owners added by management or already verified are listed under Approved.':'No owners match this status or search.';
    echo panel_html('<h2 class="h5 fw-bold">Owner registrations</h2><p class="text-secondary">Review self-registrations in Pending approval. Select All to find an owner regardless of their approval status.</p>'.$tabs.$search.($rows===''?'<p class="text-secondary mb-0">'.esc($empty).'</p>':table_html(['Owner','Email','Property','Status','Action'],$rows)).pager('flat-owners.php',$num,count($records)>25,['status'=>$status,'q'=>$q]));
    echo panel_html($create.'</details>');
}
page_footer();
