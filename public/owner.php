<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/module-views.php';
require APP_ROOT.'/app/owners.php';
require APP_ROOT.'/app/owner-views.php';
[$config,$db]=boot();
$user=require_page_user($db);$o=owner_by_user($db,(int)$user['id']);
if(!$o)fail_page('Access denied.',403);
$ready=owner_ready($o);$errors=[];
$views=['dashboard'=>'Dashboard','family'=>'Family','vehicles'=>'Vehicles','tenants'=>'Tenants'];
$view=is_string($_GET['view']??null)&&isset($views[$_GET['view']])?$_GET['view']:'dashboard';
if(!$ready&&($view!=='dashboard'||$_SERVER['REQUEST_METHOD']==='POST'))fail_page('Owner approval required.',403);
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{owner_mutation($db,$o);flash('Details saved.');redirect_to('owner.php?view='.$view);}
    catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(400);$errors[]='Unable to save details. Check the information and try again.';}
    $o=owner_by_user($db,(int)$user['id']);$ready=owner_ready($o);
}
page_header($ready?$views[$view]:'Owner registration',application_name($db),$user);
if(!$ready){
    $message=match($o['status']){'pending'=>'Your ownership verification is pending. A society manager or administrator will review your registration.','rejected'=>'Your registration was not approved. Contact your society manager.','revoked'=>'Your owner access has been revoked. Contact your society manager.',default=>'Your owner access is currently unavailable. Contact your society manager.'};
    echo panel_html('<h1 class="h4 fw-bold">Owner registration</h1><p>'.esc(unit_option_label($o)).'</p><p class="mb-0">'.esc($message).'</p>');
    page_footer();exit;
}
echo '<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Flat owner navigation">';
foreach($views as $key=>$label)echo '<a class="btn '.($view===$key?'btn-primary':'btn-outline-primary').'" href="owner.php?view='.$key.'"'.($view===$key?' aria-current="page"':'').'>'.esc($label).'</a>';
echo '<a class="btn btn-outline-primary" href="billing.php">Maintenance bills</a><a class="btn btn-outline-primary" href="complaints.php">Complaints</a><a class="btn btn-outline-primary" href="notices.php">Notice board</a><a class="btn btn-outline-primary" href="facilities.php">Facility booking</a><a class="btn btn-outline-primary" href="parking.php">My parking</a></nav><h1 class="h2 fw-bold">'.esc($views[$view]).'</h1><p class="text-secondary">'.esc($o['society_name']).' · '.esc(unit_option_label($o)).'</p>';
alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>';
if($view==='family')render_owner_family($o,owner_details($db,(int)$o['id']),true);
elseif($view==='vehicles'){
    render_owner_vehicles($o,true);
    echo panel_html('<h2 class="h5 fw-bold">Parking numbers</h2><p>Submit your existing number for management verification.</p><form method="post" action="parking.php">'.tokens((int)$o['society_id'],'claim').'<div class="row g-2">'.col(choose('vehicle_type','Parking type',['car'=>'Open car parking','bike'=>'Common bike parking'],'car')).col(field('parking_number','Parking number','',50,true)).col(field('vehicle_registration','Vehicle registration (optional)','',30,false)).'</div>'.submit_button('Submit parking number').'</form><a class="btn btn-outline-primary mt-2" href="parking.php">View parking assignments and charges</a>');
}
elseif($view==='tenants')render_owner_tenants($o,owner_details($db,(int)$o['id']),true);
page_footer();
