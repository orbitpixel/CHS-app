<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/board-members.php';
[$config,$db]=boot();
$user=require_page_user($db);
[$society,$owner,$manage]=board_scope($db,$user);
$sid=(int)$society['id'];$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!$manage)fail_page('Access denied.',403);
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        $action=post_string('action');
        if($action==='remove'){
            board_remove($db,$sid,(int)$user['id'],id_field('id'));flash('Board assignment removed. The resident record has been preserved.');
        }elseif(in_array($action,['add','edit'],true)){
            $photo=board_photo_upload(is_array($_FILES['photo']??null)?$_FILES['photo']:[]);
            board_save($db,$society,(int)$user['id'],$action==='edit'?id_field('id'):null,$action==='add'?id_field('owner_id'):null,post_string('role'),$photo,post_string('remove_photo')==='1');
            flash('Board member saved.');
        }else throw new DomainException('Invalid action.');
        redirect_to('board-members.php');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(409);$errors[]='Unable to save the assignment. Check that the resident and role are available.';}
}
$members=board_members($db,$society);$byRole=array_fill_keys(array_keys(BOARD_ROLES),[]);
foreach($members as $m)if($m['eligible'])$byRole[$m['role']][]=$m;
$edit=null;
if($manage&&isset($_GET['edit'])){
    $id=filter_var($_GET['edit'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    foreach($members as $m)if($id&&(int)$m['id']===$id)$edit=$m;
    if(!$edit)fail_page('Board assignment not found.',404);
}
$candidates=$manage?board_candidates($db,$society):[];
function board_card(string $role,?array $member):void {
    ?>
    <article class="board-card<?=$member?'':' board-vacant'?>">
        <span class="board-role"><?=esc(BOARD_ROLES[$role])?></span>
        <?php if($member): ?>
            <?php if($member['has_photo']): ?><img class="board-photo" src="board-photo.php?id=<?=esc($member['id'])?>" alt="<?=esc($member['name'])?>" width="88" height="88" loading="lazy">
            <?php else: ?><span class="board-photo board-photo-placeholder" aria-label="Photo not available"><?=esc(preg_match('/^./u',$member['name'],$first)?$first[0]:'?')?></span><?php endif ?>
            <h3 class="board-name"><?=esc($member['name'])?></h3>
            <p class="board-flat">Flat <?=esc(unit_label($member))?></p>
        <?php else: ?>
            <span class="board-photo board-photo-placeholder" aria-hidden="true">—</span>
            <p class="board-name">Vacant</p>
        <?php endif ?>
    </article>
    <?php
}
page_header('Board Members',application_name($db),$user,false,null,$manage?admin_workspace($db,$user):null,$owner?society_logo_context($db,$sid):null,$owner?owner_header_context($db,$owner,'board-members.php'):null);
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div><h1 class="h2 fw-bold mb-1">Board Members</h1><p class="text-secondary mb-0"><?=esc($society['name'])?></p></div>
    <?php if($manage): ?><a href="#board-management" class="btn btn-primary">Manage board</a><?php endif ?>
</div>
<?php alert_list($errors);$message=take_flash();if($message!==''): ?><div class="alert alert-success" role="status"><?=esc($message)?></div><?php endif ?>
<section class="panel p-3 p-md-4 mb-4" aria-label="Board hierarchy">
    <div class="board-tree">
        <div class="board-level board-level-lead"><?php board_card('chairperson',$byRole['chairperson'][0]??null); ?></div>
        <div class="board-tree-connector" aria-hidden="true"></div>
        <div class="board-level board-level-vice"><?php board_card('vice_chairperson',$byRole['vice_chairperson'][0]??null); ?></div>
        <div class="board-tree-connector" aria-hidden="true"></div>
        <div class="board-level board-level-officers">
            <?php foreach(['secretary','joint_secretary','treasurer'] as $role)board_card($role,$byRole[$role][0]??null); ?>
        </div>
        <div class="board-tree-connector" aria-hidden="true"></div>
        <div class="board-committee">
            <h2 class="h5 fw-bold text-center mb-3">Committee members</h2>
            <?php if($byRole['committee_member']): ?>
                <div class="board-level board-level-members"><?php foreach($byRole['committee_member'] as $m)board_card('committee_member',$m); ?></div>
            <?php else: ?><p class="text-secondary text-center mb-0">No committee members assigned.</p><?php endif ?>
        </div>
    </div>
</section>
<?php if($manage): ?>
<section class="panel p-3 p-md-4 mb-4" id="board-management">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 fw-bold mb-0"><?=$edit?'Edit board assignment':'Add board member'?></h2>
        <?php if($edit): ?><a href="board-members.php#board-management" class="btn btn-outline-secondary btn-sm">Cancel edit</a><?php endif ?>
    </div>
    <p class="text-secondary">Select an approved flat owner whose property is marked Owner occupied and has no current tenant. Update occupancy in Property Management if needed. Board assignments do not grant application permissions.</p>
    <?php if($edit&&!$edit['eligible']): ?>
        <div class="alert alert-warning">This resident is no longer eligible and is hidden from the board hierarchy. Remove the assignment or correct the resident's occupancy or verification record first.</div>
    <?php elseif(!$edit&&!$candidates): ?>
        <p class="mb-0 text-secondary">No eligible unassigned residents. Verify flat owners and their current occupancy first.</p>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data" action="board-members.php<?=$edit?'?edit='.esc($edit['id']):''?>#board-management" class="row g-3 align-items-end">
            <input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="<?=$edit?'edit':'add'?>">
            <div class="col-md-5">
                <label for="board-owner" class="form-label">Resident / flat</label>
                <?php if($edit): ?>
                    <input type="hidden" name="id" value="<?=esc($edit['id'])?>"><input id="board-owner" class="form-control" value="<?=esc($edit['name'].' · '.unit_label($edit))?>" readonly>
                <?php else: ?>
                    <select name="owner_id" id="board-owner" class="form-select" required><option value="">Select a resident</option><?php foreach($candidates as $candidate): ?><option value="<?=esc($candidate['id'])?>" <?=post_string('owner_id')===(string)$candidate['id']?'selected':''?>><?=esc($candidate['name'].' · '.unit_label($candidate))?></option><?php endforeach ?></select>
                <?php endif ?>
            </div>
            <div class="col-md-3"><label for="board-role" class="form-label">Board role</label><select id="board-role" name="role" class="form-select" required><option value="">Select role</option><?php foreach(BOARD_ROLES as $key=>$label): ?><option value="<?=esc($key)?>" <?=(post_string('role')?:($edit['role']??''))===$key?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div>
            <div class="col-md-4"><label for="board-photo" class="form-label">Member photo (optional)</label><input id="board-photo" type="file" name="photo" class="form-control" accept="image/jpeg,image/png" aria-describedby="board-photo-help"><div id="board-photo-help" class="form-text">JPEG or PNG, up to 2 MB. Visible to signed-in residents.</div></div>
            <?php if($edit&&$edit['has_photo']): ?><div class="col-12"><label class="form-check-label"><input name="remove_photo" value="1" type="checkbox" class="form-check-input me-2">Remove current photo (unless replacing it).</label></div><?php endif ?>
            <div class="col-12"><button class="btn btn-primary"><?=$edit?'Save changes':'Add board member'?></button></div>
        </form>
    <?php endif ?>
</section>
<section class="panel p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Current assignments</h2>
    <?php if(!$members): ?><p class="text-secondary mb-0">No board roles assigned yet.</p><?php else: ?>
    <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th scope="col">Resident</th><th scope="col">Flat</th><th scope="col">Role</th><th scope="col">Eligibility</th><th scope="col">Actions</th></tr></thead>
    <tbody><?php foreach($members as $m): ?><tr>
        <td><?=esc($m['name'])?></td><td><?=esc(unit_label($m))?></td><td><?=esc(BOARD_ROLES[$m['role']])?></td><td><span class="badge <?=$m['eligible']?'text-bg-success':'text-bg-warning'?>"><?=$m['eligible']?'Eligible':'Review required'?></span></td>
        <td><div class="d-flex gap-2 flex-wrap">
            <?php if($m['eligible']): ?><a class="btn btn-outline-primary btn-sm" href="board-members.php?edit=<?=esc($m['id'])?>#board-management">Edit</a><?php endif ?>
            <form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="society_id" value="<?=esc($sid)?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?=esc($m['id'])?>"><button class="btn btn-outline-danger btn-sm" aria-label="Remove board assignment for <?=esc($m['name'])?>">Remove</button></form>
        </div></td></tr><?php endforeach ?></tbody></table></div>
    <?php endif ?>
</section>
<?php endif;page_footer(); ?>
