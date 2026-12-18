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
        if(post_string('action')!=='add_tenant')throw new DomainException('Invalid action.');
        $oid=id_field('owner_id');
        $o=sql($db,'SELECT * FROM chs_flat_owners WHERE id=? AND society_id=?',[$oid,$sid])->fetch();
        if(!$o)fail_page('Owner not found.',404);
        owner_mutation($db,$o,$sid);
        flash('Tenant added.');redirect_to('tenant-directory.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(400);$errors[]='Unable to save tenant. Check the details or document size.';}
}
$owners=sql($db,"SELECT o.id,o.name,u.wing,u.floor_no,u.flat_number FROM chs_flat_owners o JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE o.society_id=? AND o.status='approved' AND u.status='active' AND u.unit_type='flat' ORDER BY u.wing,u.floor_no,u.flat_number",[$sid])->fetchAll();
$options=[''=>'Select owner and flat'];foreach($owners as $o)$options[$o['id']]=unit_option_label($o).' · '.$o['name'];
$selectedOwner=$_SERVER['REQUEST_METHOD']==='POST'?post_string('owner_id'):(is_string($_GET['owner_id']??null)?$_GET['owner_id']:'');
if(!isset($options[$selectedOwner]))$selectedOwner='';
$page=max(1,min(100000,(int)($_GET['page']??1)));
$search=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,120):'';
$params=[$sid];$where='o.society_id=?';
if($search!==''){$where.=' AND (LOCATE(LOWER(?),LOWER(t.name))>0 OR LOCATE(LOWER(?),LOWER(o.name))>0 OR LOCATE(LOWER(?),LOWER(u.flat_number))>0)';array_push($params,$search,$search,$search);}
$records=sql($db,'SELECT t.name,t.phone,t.email,t.start_date,t.end_date,o.id AS owner_id,o.name AS owner_name,u.wing,u.floor_no,u.flat_number FROM chs_owner_tenants t JOIN chs_flat_owners o ON o.id=t.owner_id JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE '.$where.' ORDER BY t.id DESC LIMIT 26 OFFSET '.(($page-1)*25),$params)->fetchAll();
page_header('Resident Management · Tenants',application_name($db),$user,false,null,admin_workspace($db,$user));
echo '<h1 class="h2 fw-bold">Resident Management · Tenants</h1><p class="text-secondary">'.esc($society['name']).'</p>'.resident_management_nav($society,'tenant-directory.php');
alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>';
echo '<div id="add-tenant">';
if(count($options)>1)echo panel_html('<h2 class="h5 fw-bold">Add tenant</h2><form method="post" enctype="multipart/form-data">'.tokens($sid,'add_tenant').choose('owner_id','Flat owner',$options,$selectedOwner).tenant_fields().'<div class="mb-3"><label class="form-label" for="document">Rent agreement (optional)</label><input class="form-control" type="file" name="document" id="document" accept=".pdf,.jpg,.jpeg,.png"><p class="form-text">PDF, JPEG or PNG, up to 5 MB.</p></div>'.submit_button('Add tenant').'</form>');
else echo panel_html('<h2 class="h5 fw-bold">Add tenant</h2><p>Add an approved flat owner first.</p>'.link_button('flat-owners.php?status=all','Flat owners'));
echo '</div>';
$rows='';foreach(array_slice($records,0,25) as $t)$rows.='<tr>'.cell($t['name']).cell($t['phone']).cell($t['email']).cell(unit_option_label($t)).cell($t['owner_name']).cell($t['start_date']).cell($t['end_date']??'Ongoing').'<td>'.link_button('flat-owners.php?id='.$t['owner_id'].'#tenants','Manage tenant').'</td></tr>';
echo panel_html('<h2 class="h5 fw-bold">Tenant directory</h2><form method="get" class="row g-2 align-items-end"><div class="col-sm-8">'.field('q','Search tenants, owners or flat numbers',$search,120,false,'search').'</div><div class="col-sm-4 mb-3">'.submit_button('Search','btn-outline-primary').'</div></form>'.table_html(['Tenant','Phone','Email','Property','Owner','Start','End','Action'],$rows).pager('tenant-directory.php',$page,count($records)>25,['q'=>$search]));
page_footer();
