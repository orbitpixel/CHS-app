<?php
declare(strict_types=1);
require_once __DIR__.'/society-logo.php';

function pending_owner_count(PDO $db,int $sid):int {
    $stmt=$db->prepare("SELECT COUNT(*) FROM chs_flat_owners WHERE society_id=? AND status='pending'");
    $stmt->execute([$sid]);return (int)$stmt->fetchColumn();
}
function admin_workspace(PDO $db,array $user):?array {
    $all=memberships($db,(int)$user['id']);
    $selected=authorized_society($all,(int)($_SESSION['society_id']??0))??(count($all)===1?$all[0]:null);
    $platform=(int)$user['is_platform_admin']===1;
    $management=can_access($selected,'staff');
    $dummyActive=false;
    if($selected&&$management&&table_exists($db,'chs_dummy_rows')){
        $q=$db->prepare('SELECT 1 FROM chs_dummy_rows WHERE society_id=? LIMIT 1');$q->execute([$selected['id']]);$dummyActive=(bool)$q->fetchColumn();
    }
    if(!$selected){foreach($all as $s){if(can_access($s,'staff')){$management=true;break;}}}
    if(!$platform&&!$management)return null;
    return ['selected'=>$selected,'platform'=>$platform,'memberships'=>$all,'dummy_active'=>$dummyActive,'pending_owners'=>can_access($selected,'flat-owners')?pending_owner_count($db,(int)$selected['id']):null];
}
function admin_nav_link(string $route,string $label,string $symbol,string $active,array $matches=[]):void {
    $current=$route===$active||in_array($active,$matches,true);
    echo '<a class="admin-nav-link'.($current?' is-current':'').'" href="'.esc($route).'"'.($current?' aria-current="page"':'').'><span class="admin-nav-icon" aria-hidden="true">'.esc($symbol).'</span><span>'.esc($label).'</span></a>';
}
function admin_header(string $title,string $brand,array $user,array $workspace):void {
    $selected=$workspace['selected'];$active=basename((string)($_SERVER['SCRIPT_NAME']??'index.php'));
    $roles=explode(',',(string)($selected['roles']??''));
    $role=in_array('society_admin',$roles,true)?'Society administrator':(in_array('manager',$roles,true)?'Society manager':($workspace['platform']?'Administrator':'Society member'));
    $pending=$workspace['pending_owners']??null;$approvalAlert='';
    if($pending!==null){
        $approvalAlert='<a class="admin-approval-alert btn btn-outline-secondary btn-sm" id="admin-owner-alert" href="flat-owners.php?status=pending" data-url="owner-approval-alerts.php" data-society-id="'.esc($selected['id']).'" aria-label="Pending owner approvals: '.esc($pending).'" title="Pending owner approvals">'.owner_header_icon('bell').'<span class="admin-approval-count badge text-bg-danger" aria-hidden="true"'.($pending?'':' hidden').'>'.esc($pending>99?'99+':$pending).'</span><span class="visually-hidden" role="status" id="admin-owner-alert-status">'.esc($pending).' pending owner approvals</span></a>';
    }
    echo '<header class="admin-topbar d-print-none"><div class="admin-topbar-left"><button id="admin-menu-toggle" class="admin-menu-toggle btn btn-outline-secondary" type="button" aria-expanded="false" aria-controls="admin-sidebar" hidden>Menu</button><div class="admin-breadcrumb"><a href="index.php">Workspace</a><span aria-hidden="true">/</span><strong>'.esc($title).'</strong></div></div><div class="admin-account">'.$approvalAlert.(!empty($workspace['dummy_active'])?'<span class="badge text-bg-warning">Dummy data active</span>':'').'<span class="admin-avatar" aria-hidden="true">'.esc(strtoupper(substr($user['email'],0,1))).'</span><div class="admin-account-name"><strong>'.esc($user['email']).'</strong><small>'.esc($role).'</small></div><form action="logout.php" method="post"><input type="hidden" name="csrf" value="'.esc(csrf()).'"><button class="btn btn-outline-secondary btn-sm">Sign out</button></form></div></header>';
    echo '<aside class="admin-sidebar d-print-none" id="admin-sidebar"><a class="admin-brand" href="index.php">'.society_logo_mark($selected).'<span>'.esc($brand).'</span></a><div class="admin-society"><span class="admin-society-label">Current society</span><strong>'.esc($selected['name']??'No society selected').'</strong>'.(count($workspace['memberships'])>1||!$selected?'<a href="index.php#society-workspaces">Switch society <span aria-hidden="true">↗</span></a>':'').'</div><nav aria-label="Main navigation">';
    admin_nav_link('index.php','Dashboard','▦',$active);
    if(can_access($selected,'properties'))admin_nav_link('properties.php','Property Management','⌂',$active,['residents.php','property-import.php']);
    if(can_access($selected,'residents')||can_access($selected,'flat-owners')){
        admin_nav_link('flat-owners.php?status=all','Resident Management','◎',$active,['flat-owners.php','tenant-directory.php']);
    }
    if(can_manage_society_logo($selected))admin_nav_link('board-members.php','Board Members','♙',$active);
    if(can_access($selected,'visitors'))admin_nav_link('visitors.php','Visitor Management','↔',$active);
    if(can_access($selected,'parking'))admin_nav_link('parking.php','Parking Management','P',$active);
    if(can_access($selected,'facilities'))admin_nav_link('facilities.php','Facility Booking','◷',$active);
    if(can_access($selected,'notices'))admin_nav_link('notices.php','Notice Board','▣',$active);
    if(can_access($selected,'complaints'))admin_nav_link('complaints.php','Complaint Management','!',$active);
    if(can_access($selected,'assets'))admin_nav_link('asset-register.php','Asset Management','▧',$active);
    if(can_access($selected,'finance'))admin_nav_link('vendors.php','Vendor Management','▧',$active,['vendor-invoice.php']);
    if(can_access($selected,'staff'))admin_nav_link('staff.php','Staff Management','♙',$active,['staff-credentials.php']);
    if(can_access($selected,'billing')){
        echo '<div class="admin-nav-heading">Finance</div>';
        admin_nav_link('billing.php','Maintenance Billing & Payments','▤',$active,['billing-reports.php','billing-settings.php']);
        if(can_access($selected,'finance')){admin_nav_link('finance.php','Financial Reports & Accounting','▥',$active,['finance-voucher.php']);admin_nav_link('tax.php','GST & Taxes','%',$active);}
    }
    if(can_manage_society_logo($selected))admin_nav_link('society-settings.php','Society Settings','⚙',$active);
    if(in_array('society_admin',$roles,true))admin_nav_link('dummy-data.php','Dummy Data Management','▧',$active);
    if($workspace['platform']){
        admin_nav_link('admin.php','User & Role Management','♙',$active);
    }
    echo '</nav></aside><main id="main" class="admin-main">';
}
