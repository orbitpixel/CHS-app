<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/facilities.php';
[$config,$db]=boot();
$user=require_page_user($db);
[$society,$owner]=facility_scope($db,$user);$sid=(int)$society['id'];$uid=(int)$user['id'];
$now=facility_now($society);$today=$now->format('Y-m-d');$max=$now->modify('+90 days')->format('Y-m-d');$errors=[];
$positive=static function(string $key):?int {
    if(!isset($_GET[$key]))return null;
    $id=filter_var($_GET[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$id)fail_page('Record not found.',404);return $id;
};
$id=$positive('booking');$edit=$positive('edit');$fid=$positive('facility_id');
if($owner&&$edit!==null)fail_page('Access denied.',403);
$filter=is_string($_GET['status']??null)&&isset(BOOKING_STATUSES[$_GET['status']])?$_GET['status']:'all';
$page=max(1,min(100000,(int)($_GET['page']??1)));
try{$date=facility_date(is_string($_GET['date']??null)?$_GET['date']:$today,$society);}
catch(DomainException $e){fail_page($e->getMessage(),400);}
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed. Reload the page.',409);
    $action=post_string('action');
    try{
        if($action==='save_facility'&&!$owner&&$id===null){facility_save($db,$society,$uid,$edit);flash('Facility saved.');redirect_to('facilities.php');}
        elseif($action==='request'&&$owner&&$id===null){$id=facility_request($db,$society,$owner,$uid);flash('Booking requested. Awaiting management approval.');redirect_to('facilities.php?booking='.$id);}
        elseif($id!==null&&in_array($action,$owner?['cancel']:['approve','reject','cancel'],true)){
            if(!facility_bookings($db,$sid,$owner,$id))fail_page('Booking not found.',404);
            facility_review($db,$society,$owner,$uid,$id);flash('Booking updated.');redirect_to('facilities.php?booking='.$id);
        }else fail_page('Access denied.',403);
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062){http_response_code(400);$errors[]='A record with those details already exists.';}else{error_log('CHS facility database error: '.$e->getCode());fail_page('Could not save booking.');}}
}
$facilities=sql($db,'SELECT * FROM chs_facilities WHERE society_id=?'.($owner?' AND active=1':'').' ORDER BY name',[$sid])->fetchAll();
$byId=array_column($facilities,null,'id');
if($edit!==null&&!isset($byId[$edit]))fail_page('Facility not found.',404);
if($fid!==null&&!isset($byId[$fid]))fail_page('Facility not found.',404);
$f=$fid!==null?$byId[$fid]:($facilities[0]??null);$editing=$edit!==null?$byId[$edit]:null;
$rows=facility_bookings($db,$sid,$owner,$id,$filter,$page);
if($id!==null&&!$rows)fail_page('Booking not found.',404);
$b=$id!==null?$rows[0]:null;
$hidden=static function(string $action)use($sid):void{?>
<input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="<?=esc($action)?>">
<?php };
page_header('Facility Booking',application_name($db),$user,false,null,$owner?null:admin_workspace($db,$user),$owner?society_logo_context($db,$sid):null,$owner?owner_header_context($db,$owner,'facilities.php'):null);
?>
<nav class="mb-3"><a href="<?=$owner?'owner.php':'index.php'?>">&lsaquo; Dashboard</a><?php if($b||$editing): ?> · <a href="facilities.php">All facilities</a><?php endif ?></nav>
<h1 class="h2 fw-bold">Facility Booking</h1><p class="text-secondary"><?=esc($society['name'])?></p>
<?php alert_list($errors);$flash=take_flash();if($flash!==''): ?><div class="alert alert-success" role="status"><?=esc($flash)?></div><?php endif ?>
<?php if($b): ?>
<section class="card panel p-4 mb-4"><div class="d-flex justify-content-between gap-2"><h2 class="h4"><?=esc($b['facility_name'])?></h2><span class="badge text-bg-light border align-self-start"><?=esc(facility_booking_state($b,$society))?></span></div>
<dl class="row mb-1"><dt class="col-sm-4">Date and time</dt><dd class="col-sm-8"><?=esc($b['booking_date'].' · '.substr($b['starts_at'],0,5).' – '.substr($b['ends_at'],0,5))?></dd><dt class="col-sm-4">Attendees</dt><dd class="col-sm-8"><?=esc($b['attendees'])?></dd><dt class="col-sm-4">Purpose</dt><dd class="col-sm-8 text-break"><?=esc($b['purpose'])?></dd><?php if(!$owner): ?><dt class="col-sm-4">Flat owner</dt><dd class="col-sm-8"><?=esc($b['owner_name'].' · '.$b['flat_label'])?></dd><?php endif ?></dl>
<?php if(facility_has_future($b,$society)&&in_array($b['status'],['pending','approved'],true)): ?>
<form method="post" class="row g-3 mt-2"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><div class="col-md-8"><label for="review_note" class="form-label">Note (required for rejection or cancellation)</label><input id="review_note" name="note" class="form-control" maxlength="500"></div><div class="col-12 d-flex flex-wrap gap-2"><?php if(!$owner&&$b['status']==='pending'): ?><button class="btn btn-primary" name="action" value="approve">Approve</button><button class="btn btn-outline-danger" name="action" value="reject">Reject</button><?php endif ?><button class="btn btn-outline-secondary" name="action" value="cancel">Cancel booking</button></div></form>
<?php endif ?></section>
<section class="card panel p-4"><h2 class="h4">Booking history</h2><ul class="list-group list-group-flush"><?php foreach(sql($db,'SELECT * FROM chs_facility_events WHERE society_id=? AND booking_id=? ORDER BY id',[$sid,$id])->fetchAll() as $e): ?><li class="list-group-item px-0"><strong><?=esc(BOOKING_STATUSES[$e['status']])?></strong> · <?=esc(ucfirst($e['actor_role']))?><div class="small text-secondary"><?=esc((new DateTimeImmutable('@'.$e['created_at']))->setTimezone($now->getTimezone())->format('d M Y, H:i'))?></div><div class="text-break"><?=esc($e['note'])?></div></li><?php endforeach ?></ul></section>
<?php else: ?>
<?php if(!$owner): ?>
<section class="card panel p-4 mb-4"><h2 class="h4"><?=$editing?'Edit facility':'Add facility'?></h2><form method="post" class="row g-3"><?php $hidden('save_facility'); ?>
<div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" maxlength="100" required value="<?=esc($editing['name']??'')?>"></div>
<div class="col-md-6"><label class="form-label" for="category">Category</label><select class="form-select" name="category" id="category"><?php foreach(FACILITY_CATEGORIES as $k=>$label): ?><option value="<?=esc($k)?>" <?=($editing['category']??'hall')===$k?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div>
<div class="col-12"><label class="form-label" for="description">Description (optional)</label><input class="form-control" id="description" name="description" maxlength="1000" value="<?=esc($editing['description']??'')?>"></div>
<div class="col-md-3"><label class="form-label" for="capacity">Capacity</label><input class="form-control" type="number" min="1" max="1000" required id="capacity" name="capacity" value="<?=esc($editing['capacity']??20)?>"></div>
<div class="col-md-3"><label class="form-label" for="opens_at">Opens at</label><input class="form-control" type="time" step="1800" required id="opens_at" name="opens_at" value="<?=esc(substr($editing['opens_at']??'08:00',0,5))?>"></div>
<div class="col-md-3"><label class="form-label" for="closes_at">Closes at</label><input class="form-control" type="time" step="1800" required id="closes_at" name="closes_at" value="<?=esc(substr($editing['closes_at']??'20:00',0,5))?>"></div>
<div class="col-md-3"><label class="form-label" for="active">Availability</label><select class="form-select" name="active" id="active"><option value="1" <?=($editing['active']??1)==1?'selected':''?>>Active</option><option value="0" <?=($editing['active']??1)==0?'selected':''?>>Inactive</option></select></div><div class="col-12"><button class="btn btn-primary">Save facility</button></div></form>
<?php if($facilities): ?><div class="table-responsive mt-3"><table class="table align-middle"><thead><tr><th>Facility</th><th>Capacity</th><th>Hours</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($facilities as $v): ?><tr><td><?=esc($v['name'])?></td><td><?=esc($v['capacity'])?></td><td><?=esc(substr($v['opens_at'],0,5).' – '.substr($v['closes_at'],0,5))?></td><td><?=$v['active']?'Active':'Inactive'?></td><td><a href="facilities.php?edit=<?=esc($v['id'])?>">Edit</a></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<?php endif ?>
<section class="card panel p-4 mb-4"><h2 class="h4">Availability calendar</h2>
<?php if(!$f): ?><p class="text-secondary mb-0">No facilities available yet.</p><?php else: ?>
<form method="get" class="row g-3 align-items-end mb-3"><div class="col-md-6"><label for="facility_id" class="form-label">Facility</label><select id="facility_id" name="facility_id" class="form-select"><?php foreach($facilities as $v): ?><option value="<?=esc($v['id'])?>" <?=$v['id']===$f['id']?'selected':''?>><?=esc($v['name'])?></option><?php endforeach ?></select></div><div class="col-md-4"><label for="date" class="form-label">Date</label><input class="form-control" id="date" name="date" type="date" required min="<?=esc($today)?>" max="<?=esc($max)?>" value="<?=esc($date)?>"></div><div class="col-md-2"><button class="btn btn-outline-primary">View slots</button></div></form>
<h3 class="h5"><?=esc($f['name'])?></h3><p class="text-secondary"><?=esc(FACILITY_CATEGORIES[$f['category']].' · Capacity '.$f['capacity'].' · '.$f['description'])?></p>
<div class="facility-slots mb-3"><?php foreach(facility_slots($db,$society,$f,$date) as $slot): ?><div class="facility-slot facility-<?=esc(strtolower($slot['state']))?>"><strong><?=esc($slot['start'].' – '.$slot['end'])?></strong><small><?=esc($slot['state'])?></small></div><?php endforeach ?></div>
<?php if($owner&&$f['active']): ?>
<h3 class="h5">Request booking</h3><p class="text-secondary">Pending requests reserve the selected time until approved, rejected or cancelled. Management approval is required.</p>
<form method="post" action="facilities.php?facility_id=<?=esc($f['id'])?>&amp;date=<?=esc($date)?>" class="row g-3"><?php $hidden('request'); ?><input type="hidden" name="facility_id" value="<?=esc($f['id'])?>"><input type="hidden" name="booking_date" value="<?=esc($date)?>"><input type="hidden" name="request_key" value="<?=esc(bin2hex(random_bytes(16)))?>">
<div class="col-md-4"><label class="form-label" for="starts_at">Start time</label><input class="form-control" id="starts_at" name="starts_at" type="time" step="1800" required min="<?=esc(substr($f['opens_at'],0,5))?>" max="<?=esc(substr($f['closes_at'],0,5))?>"></div><div class="col-md-4"><label class="form-label" for="ends_at">End time</label><input class="form-control" id="ends_at" name="ends_at" type="time" step="1800" required min="<?=esc(substr($f['opens_at'],0,5))?>" max="<?=esc(substr($f['closes_at'],0,5))?>"></div><div class="col-md-4"><label class="form-label" for="attendees">Attendees</label><input class="form-control" id="attendees" name="attendees" type="number" min="1" max="<?=esc($f['capacity'])?>" required value="1"></div><div class="col-12"><label class="form-label" for="purpose">Purpose</label><input class="form-control" id="purpose" name="purpose" maxlength="250" required></div><div class="col-12"><button class="btn btn-primary">Request booking</button></div></form>
<?php endif;endif ?></section>
<section class="card panel p-4"><div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><h2 class="h4 mb-0"><?=$owner?'My bookings':'Booking register'?></h2><form class="d-flex align-items-end gap-2" method="get"><div><label for="status" class="form-label">Status</label><select class="form-select" name="status" id="status"><option value="all">All statuses</option><?php foreach(BOOKING_STATUSES as $k=>$label): ?><option value="<?=esc($k)?>" <?=$filter===$k?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div><button class="btn btn-outline-primary">Filter</button></form></div>
<?php $more=count($rows)>25;$rows=array_slice($rows,0,25);if(!$rows): ?><p class="text-secondary mb-0">No bookings found.</p><?php else: ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Facility</th><?php if(!$owner): ?><th>Flat owner</th><?php endif ?><th>Date</th><th>Time</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $v): ?><tr><td><?=esc($v['facility_name'])?></td><?php if(!$owner): ?><td><?=esc($v['owner_name'].' · '.$v['flat_label'])?></td><?php endif ?><td><?=esc($v['booking_date'])?></td><td><?=esc(substr($v['starts_at'],0,5).' – '.substr($v['ends_at'],0,5))?></td><td><?=esc(facility_booking_state($v,$society))?></td><td><a href="facilities.php?booking=<?=esc($v['id'])?>">View booking</a></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php if($page>1||$more): ?><nav class="d-flex gap-2" aria-label="Booking pages"><?php if($page>1): ?><a class="btn btn-outline-primary" href="?status=<?=esc($filter)?>&amp;page=<?=esc($page-1)?>">Previous</a><?php endif;if($more): ?><a class="btn btn-outline-primary" href="?status=<?=esc($filter)?>&amp;page=<?=esc($page+1)?>">Next</a><?php endif ?></nav><?php endif ?></section>
<?php endif;page_footer(); ?>
