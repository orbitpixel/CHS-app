<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/complaints.php';
[$config,$db]=boot();
$user=require_page_user($db);
[$society,$owner]=complaint_scope($db,$user);$sid=(int)$society['id'];$uid=(int)$user['id'];$errors=[];
$id=isset($_GET['id'])?filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
if(isset($_GET['id'])&&!$id)fail_page('Complaint not found.',404);
$status=is_string($_GET['status']??null)&&isset(COMPLAINT_STATUSES[$_GET['status']])?$_GET['status']:'all';
$page=max(1,min(100000,(int)($_GET['page']??1)));
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed. Reload the page.',409);
    try{
        if($id===null&&$owner&&post_string('action')==='create')$id=complaint_create($db,$owner,$uid);
        elseif($id!==null)complaint_update($db,$sid,$uid,$owner,$id);
        else throw new DomainException('Invalid complaint action.');
        flash('Complaint saved.');redirect_to('complaints.php?id='.$id);
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS complaint database error: '.$e->getCode());fail_page('Could not save complaint.');}
}
$rows=complaint_query($db,$sid,$owner,$id,$status,$page);
if($id!==null&&!$rows)fail_page('Complaint not found.',404);
$zone=new DateTimeZone($society['timezone']);
$when=static fn($time)=>(new DateTimeImmutable('@'.$time))->setTimezone($zone)->format('d M Y, g:i A');
page_header('Complaint Management',application_name($db),$user,false,null,$owner?null:admin_workspace($db,$user),$owner?society_logo_context($db,$sid):null,$owner?owner_header_context($db,$owner,'complaints.php'):null);
?>
<nav class="mb-3"><a href="<?= $owner?'owner.php':'index.php' ?>">&lsaquo; Dashboard</a><?php if($id!==null): ?> · <a href="complaints.php">All complaints</a><?php endif ?></nav>
<h1 class="h2 fw-bold"><?= $owner?'My complaints':'Complaint Management' ?></h1><p class="text-secondary"><?=esc($society['name'])?></p>
<?php alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>'; ?>
<?php if($id===null): ?>
<?php if($owner): ?>
<section class="card panel p-4 mb-4"><h2 class="h4">Register complaint</h2>
<form method="post" enctype="multipart/form-data" class="row g-3">
<input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="create"><input type="hidden" name="request_key" value="<?=esc(bin2hex(random_bytes(16)))?>">
<div class="col-12"><label for="subject" class="form-label">Subject</label><input id="subject" name="subject" class="form-control" maxlength="150" required></div>
<div class="col-md-6"><label for="category" class="form-label">Category</label><select id="category" name="category" class="form-select" required><?php foreach(COMPLAINT_CATEGORIES as $k=>$v):?><option value="<?=esc($k)?>"><?=esc($v)?></option><?php endforeach ?></select></div>
<div class="col-md-6"><label for="priority" class="form-label">Priority</label><select id="priority" name="priority" class="form-select" required><?php foreach(COMPLAINT_PRIORITIES as $k=>$v):?><option value="<?=esc($k)?>" <?= $k==='normal'?'selected':'' ?>><?=esc($v)?></option><?php endforeach ?></select></div>
<div class="col-12"><label for="description" class="form-label">Description</label><textarea id="description" name="description" class="form-control" maxlength="4000" rows="4" required></textarea></div>
<div class="col-12"><label for="attachment" class="form-label">Attach photo or document (optional)</label><input id="attachment" name="attachment" class="form-control" type="file" accept=".pdf,.jpeg,.jpg,.png"><div class="form-text">PDF, JPEG or PNG, up to 5 MB.</div></div>
<div class="col-12"><button class="btn btn-primary">Submit complaint</button></div></form></section>
<?php endif ?>
<section class="card panel p-4"><div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><h2 class="h4 mb-0">Complaint register</h2><form method="get" class="d-flex gap-2 align-items-end"><div><label for="status_filter" class="form-label">Status</label><select id="status_filter" name="status" class="form-select"><option value="all">All statuses</option><?php foreach(COMPLAINT_STATUSES as $k=>$v): ?><option value="<?=esc($k)?>" <?=$status===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?></select></div><button class="btn btn-outline-primary">Filter</button></form></div>
<?php $more=count($rows)>25;$rows=array_slice($rows,0,25);if(!$rows): ?><p class="text-secondary mb-0">No complaints found.</p><?php else: ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Complaint</th><?php if(!$owner): ?><th>Flat / owner</th><?php endif ?><th>Category</th><th>Priority</th><th>Status</th><th>Assigned to</th><th>Updated</th></tr></thead><tbody>
<?php foreach($rows as $c): ?><tr><td><a href="complaints.php?id=<?=esc($c['id'])?>">CMP-<?=esc($c['id'])?> · <?=esc($c['subject'])?></a></td><?php if(!$owner): ?><td><?=esc($c['flat_label'])?><br><small><?=esc($c['owner_name'])?></small></td><?php endif ?><td><?=esc(COMPLAINT_CATEGORIES[$c['category']])?></td><td><?=esc(COMPLAINT_PRIORITIES[$c['priority']])?></td><td><span class="badge text-bg-light border"><?=esc(COMPLAINT_STATUSES[$c['status']])?></span></td><td><?=esc($c['assigned_name']??'Unassigned')?></td><td><?=esc($when($c['updated_at']))?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif;if($page>1||$more): ?><nav class="d-flex gap-2" aria-label="Complaint pages"><?php if($page>1):?><a class="btn btn-outline-primary" href="?status=<?=esc($status)?>&amp;page=<?=esc($page-1)?>">Previous</a><?php endif;if($more):?><a class="btn btn-outline-primary" href="?status=<?=esc($status)?>&amp;page=<?=esc($page+1)?>">Next</a><?php endif ?></nav><?php endif ?></section>
<?php else: $c=$rows[0]; ?>
<section class="card panel p-4 mb-4"><div class="d-flex flex-wrap align-items-start justify-content-between gap-2"><div><p class="text-secondary mb-1">CMP-<?=esc($id)?> · <?=esc($when($c['created_at']))?></p><h2 class="h4 fw-bold"><?=esc($c['subject'])?></h2></div><span class="badge text-bg-light border"><?=esc(COMPLAINT_STATUSES[$c['status']])?></span></div>
<dl class="row mt-3"><dt class="col-sm-3">Flat</dt><dd class="col-sm-9"><?=esc($c['flat_label'])?></dd><dt class="col-sm-3">Owner</dt><dd class="col-sm-9"><?=esc($c['owner_name'])?></dd><dt class="col-sm-3">Category / priority</dt><dd class="col-sm-9"><?=esc(COMPLAINT_CATEGORIES[$c['category']].' · '.COMPLAINT_PRIORITIES[$c['priority']])?></dd><dt class="col-sm-3">Assigned staff</dt><dd class="col-sm-9"><?=esc($c['assigned_name']??'Unassigned')?><?= $c['assigned_status']==='inactive'?' (inactive)':'' ?></dd></dl>
<p class="text-break"><?=nl2br(esc($c['description']))?></p>
<?php if($c['has_attachment']): ?><a href="complaint-attachment.php?id=<?=esc($id)?>">Download attachment</a><?php endif ?></section>
<?php if(!$owner&&$c['status']!=='closed'): $staff=sql($db,"SELECT id,name FROM chs_staff WHERE society_id=? AND status='active' AND staff_role='maintenance' ORDER BY name,id",[$sid])->fetchAll(); ?>
<section class="card panel p-4 mb-4"><h2 class="h4">Manage complaint</h2><form method="post" class="row g-3"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="update">
<div class="col-md-4"><label for="assigned_staff" class="form-label">Assign maintenance staff</label><select id="assigned_staff" name="staff_id" class="form-select"><option value="">Unassigned</option><?php foreach($staff as $s): ?><option value="<?=esc($s['id'])?>" <?= (int)$c['staff_id']===(int)$s['id']?'selected':'' ?>><?=esc($s['name'])?></option><?php endforeach ?></select></div>
<div class="col-md-4"><label for="status" class="form-label">Status</label><select id="status" name="status" class="form-select"><?php foreach(COMPLAINT_STATUSES as $k=>$v): if($k==='closed')continue;?><option value="<?=esc($k)?>" <?=$c['status']===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?></select></div>
<div class="col-md-4"><label for="priority" class="form-label">Priority</label><select id="priority" name="priority" class="form-select"><?php foreach(COMPLAINT_PRIORITIES as $k=>$v):?><option value="<?=esc($k)?>" <?=$c['priority']===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?></select></div>
<div class="col-12"><label for="note" class="form-label">Update / resolution note (visible to owner)</label><textarea id="note" name="note" class="form-control" maxlength="2000" rows="3"></textarea><div class="form-text">Required when resolving or reopening a resolved complaint.</div></div><div class="col-12"><button class="btn btn-primary">Save update</button></div></form></section>
<?php elseif($owner&&$c['status']==='resolved'): ?>
<section class="card panel p-4 mb-4"><h2 class="h4">Review resolution</h2><form method="post" class="row g-3"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>">
<div class="col-md-5"><label for="action" class="form-label">Resolution decision</label><select id="action" name="action" class="form-select"><option value="close">Accept and close</option><option value="reopen">Reopen complaint</option></select></div><div class="col-md-5"><label for="rating" class="form-label">Rating (optional when closing)</label><select id="rating" name="rating" class="form-select"><option value="">No rating</option><?php for($i=1;$i<=5;$i++): ?><option value="<?=$i?>"><?=$i?> / 5</option><?php endfor ?></select></div>
<div class="col-12"><label for="note" class="form-label">Feedback / reason to reopen</label><textarea id="note" name="note" class="form-control" maxlength="2000" rows="3"></textarea><div class="form-text">Required for reopening.</div></div><div class="col-12"><button class="btn btn-primary">Submit decision</button></div></form></section>
<?php endif ?>
<section class="card panel p-4"><h2 class="h4">Complaint history</h2>
<?php $events=sql($db,'SELECT actor_role,event_type,status,note,rating,created_at FROM chs_complaint_events WHERE complaint_id=? AND society_id=? ORDER BY id DESC',[$id,$sid])->fetchAll();foreach($events as $e): ?>
<article class="border-bottom py-3"><div class="d-flex justify-content-between flex-wrap gap-2"><strong><?=esc(ucfirst($e['event_type']).' · '.COMPLAINT_STATUSES[$e['status']])?></strong><small class="text-secondary"><?=esc($when($e['created_at']).' · '.($e['actor_role']==='owner'?'Flat owner':'Society management'))?></small></div><?php if($e['note']!==''): ?><p class="mt-2 mb-0 text-break"><?=nl2br(esc($e['note']))?></p><?php endif;if($e['rating']!==null): ?><p class="mt-2 mb-0">Rating: <?=esc($e['rating'])?> / 5</p><?php endif ?></article>
<?php endforeach ?></section>
<?php endif;page_footer(); ?>
