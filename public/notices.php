<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/notices.php';
[$config,$db]=boot();
$user=require_page_user($db);
[$society,$owner]=notice_scope($db,$user);$sid=(int)$society['id'];$uid=(int)$user['id'];$today=notice_today($society);$errors=[];
$id=isset($_GET['id'])?filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
if(isset($_GET['id'])&&!$id)fail_page('Notice not found.',404);
$filter=is_string($_GET['status']??null)&&isset(NOTICE_STATUSES[$_GET['status']])?$_GET['status']:'all';
$page=max(1,min(100000,(int)($_GET['page']??1)));
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed. Reload the page.',409);
    try{
        if($owner){
            if($id===null||post_string('action')!=='mark_read')fail_page('Access denied.',403);
            notice_mark_read($db,$society,$owner,$uid,$id);
            flash('Notice acknowledged.');
        }else{$id=notice_manage($db,$society,$uid,$id);flash('Notice saved.');}
        redirect_to('notices.php?id='.$id);
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS notice database error: '.$e->getCode());fail_page('Could not save notice.');}
}
$rows=notice_list($db,$society,$owner,$id,$filter,$page);
if($id!==null&&!$rows)fail_page('Notice not found.',404);
$n=$id!==null?$rows[0]:null;
page_header('Notice Board',application_name($db),$user,false,null,$owner?null:admin_workspace($db,$user),$owner?society_logo_context($db,$sid):null,$owner?owner_header_context($db,$owner,'notices.php'):null);
?>
<nav class="mb-3"><a href="<?= $owner?'owner.php':'index.php' ?>">&lsaquo; Dashboard</a><?php if($id!==null): ?> · <a href="notices.php">All notices</a><?php endif ?></nav>
<h1 class="h2 fw-bold">Notice Board</h1><p class="text-secondary"><?=esc($society['name'])?></p>
<?php alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>'; ?>
<?php if(!$owner&&($n===null||$n['status']==='draft')): ?>
<section class="card panel p-4 mb-4"><h2 class="h4"><?= $n?'Edit draft':'Create announcement' ?></h2>
<p class="text-secondary">Save a draft, review it, then publish. Owners will see published notices only during their visibility dates.</p>
<form method="post" enctype="multipart/form-data" class="row g-3">
<input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="<?= $n?'save':'create' ?>">
<?php if(!$n): ?><input type="hidden" name="request_key" value="<?=esc(bin2hex(random_bytes(16)))?>"><?php endif ?>
<div class="col-12"><label for="title" class="form-label">Title</label><input id="title" name="title" class="form-control" maxlength="150" required value="<?=esc($n['title']??'')?>"></div>
<div class="col-md-6"><label for="category" class="form-label">Category</label><select id="category" name="category" class="form-select"><?php foreach(NOTICE_CATEGORIES as $k=>$v): ?><option value="<?=esc($k)?>" <?=($n['category']??'general')===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?></select></div>
<div class="col-md-6"><label for="priority" class="form-label">Priority</label><select id="priority" name="priority" class="form-select"><?php foreach(NOTICE_PRIORITIES as $k=>$v): ?><option value="<?=esc($k)?>" <?=($n['priority']??'normal')===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?></select></div>
<div class="col-md-6"><label for="starts_on" class="form-label">Visible from</label><input type="date" name="starts_on" id="starts_on" class="form-control" required value="<?=esc($n['starts_on']??$today)?>"></div>
<div class="col-md-6"><label for="expires_on" class="form-label">Visible until (optional)</label><input type="date" name="expires_on" id="expires_on" class="form-control" value="<?=esc($n['expires_on']??'')?>"><div class="form-text">Includes the selected expiry date in society local time.</div></div>
<div class="col-12"><label for="body" class="form-label">Announcement</label><textarea id="body" name="body" class="form-control" rows="5" maxlength="8000" required><?=esc($n['body']??'')?></textarea></div>
<div class="col-12"><label for="attachment" class="form-label">Photo or document (optional)</label><input type="file" name="attachment" id="attachment" class="form-control" accept=".pdf,.jpeg,.jpg,.png"><div class="form-text">PDF, JPEG or PNG, up to 5 MB. A new file replaces the existing attachment.</div><?php if(!empty($n['has_attachment'])): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_attachment" name="remove_attachment" value="yes"><label class="form-check-label" for="remove_attachment">Remove existing attachment</label></div><?php endif ?></div>
<div class="col-12"><button class="btn btn-primary">Save draft</button></div></form></section>
<?php endif ?>
<?php if($n===null): ?>
<section class="card panel p-4"><div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3"><h2 class="h4 mb-0"><?= $owner?'Community announcements':'Notice register' ?></h2>
<?php if(!$owner): ?><form method="get" class="d-flex align-items-end gap-2"><div><label for="status_filter" class="form-label">Status</label><select id="status_filter" name="status" class="form-select"><option value="all">All statuses</option><?php foreach(NOTICE_STATUSES as $k=>$v):?><option value="<?=esc($k)?>" <?=$filter===$k?'selected':''?>><?=esc($v)?></option><?php endforeach ?></select></div><button class="btn btn-outline-primary">Filter</button></form><?php endif ?></div>
<?php $more=count($rows)>25;$rows=array_slice($rows,0,25);if(!$rows): ?><p class="mb-0 text-secondary">No notices available.</p><?php elseif($owner): ?>
<div class="row g-3"><?php foreach($rows as $v): ?><div class="col-lg-6"><article class="notice-card h-100"><div class="d-flex flex-wrap align-items-center gap-2 mb-2"><span class="badge text-bg-light border"><?=esc(NOTICE_CATEGORIES[$v['category']])?></span><?php if($v['priority']!=='normal'): ?><span class="badge <?= $v['priority']==='urgent'?'text-bg-danger':'text-bg-warning' ?>"><?=esc(NOTICE_PRIORITIES[$v['priority']])?></span><?php endif;if(!(int)$v['ack_count']): ?><span class="badge text-bg-primary">Unread</span><?php endif ?></div><h3 class="h5"><a href="notices.php?id=<?=esc($v['id'])?>"><?=esc($v['title'])?></a></h3><p class="text-secondary small mb-2">From <?=esc($v['starts_on'])?><?= $v['expires_on']?' · Until '.esc($v['expires_on']):'' ?></p><?php if($v['has_attachment']): ?><span class="small">Attachment included</span><?php endif ?></article></div><?php endforeach ?></div>
<?php else: ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Announcement</th><th>Category</th><th>Priority</th><th>Visibility</th><th>Status</th><th>Acknowledged</th></tr></thead><tbody><?php foreach($rows as $v): ?><tr><td><a href="notices.php?id=<?=esc($v['id'])?>"><?=esc($v['title'])?></a></td><td><?=esc(NOTICE_CATEGORIES[$v['category']])?></td><td><?=esc(NOTICE_PRIORITIES[$v['priority']])?></td><td><?=esc($v['starts_on'])?> — <?=esc($v['expires_on']??'No expiry')?></td><td><?=esc(notice_state($v,$today))?></td><td><?=esc($v['ack_count'])?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php if($page>1||$more): ?><nav class="d-flex gap-2 mt-3" aria-label="Notice pages"><?php if($page>1):?><a class="btn btn-outline-primary" href="?status=<?=esc($filter)?>&amp;page=<?=esc($page-1)?>">Previous</a><?php endif;if($more):?><a class="btn btn-outline-primary" href="?status=<?=esc($filter)?>&amp;page=<?=esc($page+1)?>">Next</a><?php endif ?></nav><?php endif ?></section>
<?php else: ?>
<section class="card panel p-4 mb-4"><div class="d-flex flex-wrap justify-content-between align-items-start gap-2"><div><p class="text-secondary small mb-1"><?=esc(NOTICE_CATEGORIES[$n['category']])?> · <?=esc(NOTICE_PRIORITIES[$n['priority']])?></p><h2 class="h4 fw-bold text-break"><?=esc($n['title'])?></h2></div><?php if(!$owner): ?><span class="badge text-bg-light border"><?=esc(notice_state($n,$today))?></span><?php endif ?></div>
<p class="small text-secondary">Visible from <?=esc($n['starts_on'])?><?= $n['expires_on']?' until '.esc($n['expires_on']):'' ?></p>
<div class="notice-body text-break"><?=nl2br(esc($n['body']))?></div>
<?php if($n['has_attachment']): ?><p class="mt-3"><a href="notice-attachment.php?id=<?=esc($id)?>">Download attachment</a></p><?php endif ?>
<?php if($owner): if(!(int)$n['ack_count']): ?><form method="post" class="mt-3"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="mark_read"><button class="btn btn-primary">Acknowledge notice</button></form><?php else: ?><p class="text-success mt-3 mb-0">Acknowledged</p><?php endif;else: ?>
<p class="small text-secondary mt-3 mb-0"><?=esc($n['ack_count'])?> owner acknowledgement(s).</p>
<div class="d-flex flex-wrap gap-2 mt-3">
<?php $actions=$n['status']==='draft'?['publish'=>'Publish notice','archive'=>'Archive draft']:($n['status']==='published'?['archive'=>'Archive notice']:['restore'=>'Restore to draft']);foreach($actions as $action=>$label): ?>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="<?=esc($action)?>"><button class="btn <?=$action==='publish'?'btn-primary':'btn-outline-secondary'?>"><?=esc($label)?></button></form><?php endforeach ?></div>
<?php if($n['status']==='published'): ?><p class="form-text mt-3 mb-0">To edit a published notice, archive it first and restore it to draft. Republishing starts a new acknowledgement cycle.</p><?php endif;endif ?></section>
<?php endif;page_footer(); ?>
