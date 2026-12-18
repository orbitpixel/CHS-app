<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/assets.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=asset_scope($db,$user);$sid=(int)$society['id'];
$today=(new DateTimeImmutable('now',new DateTimeZone($society['timezone'])))->format('Y-m-d');
$soon=(new DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d');
$errors=[];
$id=isset($_GET['id'])?filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
if(isset($_GET['id'])&&!$id)fail_page('Asset not found.',404);
$asset=$id!==null?asset_record($db,$sid,$id):null;
if($id!==null&&!$asset)fail_page('Asset not found.',404);
$editing=$asset!==null||($_GET['new']??'')==='1';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    if(!$editing||post_string('action')!=='save')fail_page('Invalid action.',400);
    try{
        $saved=asset_save($db,$sid,(int)$user['id'],$id);
        flash($id===null?'Asset added.':'Asset updated.');
        redirect_to('asset-register.php?id='.$saved);
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){error_log('CHS asset save: '.$e->getCode());http_response_code(400);$errors[]=$e->getCode()==='23000'?'Asset number already exists, or a linked record is invalid.':'Unable to save the asset. Please try again.';}
}
$title=$asset?'Edit asset':($editing?'Add asset':'Asset Management');
page_header($title,application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div>
        <?php if($editing): ?><a class="small text-decoration-none" href="asset-register.php">&lsaquo; All assets</a><?php endif ?>
        <h1 class="h2 fw-bold mb-1"><?=esc($title)?></h1>
        <p class="text-secondary mb-0"><?=esc($asset?$asset['name'].' · '.$asset['asset_code']:$society['name'])?></p>
    </div>
    <?php if(!$editing): ?><a class="btn btn-primary" href="asset-register.php?new=1">+ Add asset</a><?php endif ?>
</div>
<?php alert_list($errors);$message=take_flash();if($message!==''): ?><div class="alert alert-success" role="status"><?=esc($message)?></div><?php endif ?>
<?php if($editing):
    $value=static fn(string $key,string $default=''):string=>$_SERVER['REQUEST_METHOD']==='POST'?post_string($key):(string)($asset[$key]??$default);
    $vendors=sql($db,'SELECT id,name,active FROM chs_vendors WHERE society_id=? ORDER BY active DESC,name',[$sid])->fetchAll();
    $contracts=sql($db,'SELECT c.id,c.title,c.ends_on,c.terminated_at,v.name FROM chs_vendor_contracts c JOIN chs_vendors v ON v.id=c.vendor_id AND v.society_id=c.society_id WHERE c.society_id=? ORDER BY v.name,c.ends_on DESC',[$sid])->fetchAll();
    $action=$id!==null?'asset-register.php?id='.$id:'asset-register.php?new=1';
?>
<form method="post" action="<?=esc($action)?>">
    <input type="hidden" name="csrf" value="<?=esc(csrf())?>">
    <input type="hidden" name="society_id" value="<?=esc($sid)?>">
    <input type="hidden" name="action" value="save">
    <section class="card panel p-3 p-md-4 mb-3">
        <h2 class="h5 fw-bold mb-3">Asset details</h2>
        <div class="row g-3">
            <?php foreach(['asset_code'=>['Asset number',40,'e.g. LIFT-A-01'],'name'=>['Asset name',150,'e.g. Wing A lift'],'location'=>['Location',150,'e.g. Wing A, ground floor']] as $field=>$f): ?>
            <div class="col-md-6"><label class="form-label" for="<?=esc($field)?>"><?=esc($f[0])?> <span class="text-danger">*</span></label><input class="form-control" id="<?=esc($field)?>" name="<?=esc($field)?>" value="<?=esc($value($field))?>" maxlength="<?=esc($f[1])?>" placeholder="<?=esc($f[2])?>" required></div>
            <?php endforeach ?>
            <div class="col-md-6"><label class="form-label" for="category">Category</label><select class="form-select" id="category" name="category"><?php foreach(ASSET_CATEGORIES as $k=>$label): ?><option value="<?=esc($k)?>" <?=$value('category','other')===$k?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div>
            <div class="col-md-6"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach(ASSET_STATES as $k=>$label): ?><option value="<?=esc($k)?>" <?=$value('status','operational')===$k?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select><div class="form-text">Retire equipment instead of deleting its record.</div></div>
        </div>
    </section>
    <section class="card panel p-3 p-md-4 mb-3">
        <h2 class="h5 fw-bold mb-3">Equipment & warranty</h2>
        <div class="row g-3">
            <?php foreach(['manufacturer'=>'Manufacturer','model_no'=>'Model number','serial_no'=>'Serial number'] as $field=>$label): ?>
            <div class="col-md-4"><label class="form-label" for="<?=esc($field)?>"><?=esc($label)?></label><input class="form-control" id="<?=esc($field)?>" name="<?=esc($field)?>" maxlength="100" value="<?=esc($value($field))?>"></div>
            <?php endforeach ?>
            <div class="col-md-6"><label class="form-label" for="purchased_on">Purchase date</label><input class="form-control" id="purchased_on" name="purchased_on" type="date" value="<?=esc($value('purchased_on'))?>"></div>
            <div class="col-md-6"><label class="form-label" for="warranty_until">Warranty expiry date</label><input class="form-control" id="warranty_until" name="warranty_until" type="date" value="<?=esc($value('warranty_until'))?>"></div>
        </div>
    </section>
    <section class="card panel p-3 p-md-4 mb-3">
        <h2 class="h5 fw-bold mb-3">Service provider</h2>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="vendor_id">Vendor (optional)</label><select class="form-select" id="vendor_id" name="vendor_id"><option value="">No vendor selected</option><?php foreach($vendors as $v): ?><option value="<?=esc($v['id'])?>" <?=$value('vendor_id')===(string)$v['id']?'selected':''?>><?=esc($v['name'].(!$v['active']?' (inactive)':''))?></option><?php endforeach ?></select><?php if($asset&&$asset['vendor_id']): ?><a class="small" href="vendors.php?id=<?=esc($asset['vendor_id'])?>">Open vendor profile</a><?php endif ?></div>
            <div class="col-md-6"><label class="form-label" for="contract_id">Service contract / AMC (optional)</label><select class="form-select" id="contract_id" name="contract_id"><option value="">No contract selected</option><?php foreach($contracts as $c): ?><option value="<?=esc($c['id'])?>" <?=$value('contract_id')===(string)$c['id']?'selected':''?>><?=esc($c['name'].' — '.$c['title'].' ('.($c['terminated_at']!==null?'Terminated':($c['ends_on']<$today?'Expired':'Ends '.$c['ends_on'])).')')?></option><?php endforeach ?></select><div class="form-text">Selecting a contract also links its vendor. <a href="vendors.php">Manage contracts</a>.</div></div>
            <div class="col-12"><label class="form-label" for="notes">Notes (optional)</label><input class="form-control" id="notes" name="notes" maxlength="500" value="<?=esc($value('notes'))?>" placeholder="Condition, service instructions or reference"></div>
        </div>
    </section>
    <div class="d-flex gap-2 flex-wrap mb-4"><button class="btn btn-primary">Save asset</button><a class="btn btn-outline-secondary" href="asset-register.php">Cancel</a></div>
</form>
<?php else:
    $metrics=asset_metrics($db,$sid,$today,$soon);
    $q=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,100)):'';
    $status=is_string($_GET['status']??null)&&isset(ASSET_STATES[$_GET['status']])?$_GET['status']:'';
    $category=is_string($_GET['category']??null)&&isset(ASSET_CATEGORIES[$_GET['category']])?$_GET['category']:'';
    $warranty=($_GET['warranty']??'')==='soon'?'soon':'';
    $where=['a.society_id=?'];$params=[$sid];
    if($q!==''){$where[]='(a.asset_code LIKE ? OR a.name LIKE ? OR a.location LIKE ? OR a.serial_no LIKE ?)';array_push($params,...array_fill(0,4,'%'.$q.'%'));}
    if($status!==''){$where[]='a.status=?';$params[]=$status;}
    if($category!==''){$where[]='a.category=?';$params[]=$category;}
    if($warranty!==''){$where[]="a.status<>'retired' AND a.warranty_until BETWEEN ? AND ?";array_push($params,$today,$soon);}
    $where=implode(' AND ',$where);
    $count=(int)sql($db,'SELECT COUNT(*) FROM chs_assets a WHERE '.$where,$params)->fetchColumn();
    $pages=max(1,(int)ceil($count/25));$page=min($pages,max(1,(int)(filter_var($_GET['page']??1,FILTER_VALIDATE_INT)?:1)));$offset=($page-1)*25;
    $rows=sql($db,'SELECT a.*,v.name vendor_name FROM chs_assets a LEFT JOIN chs_vendors v ON v.id=a.vendor_id AND v.society_id=a.society_id WHERE '.$where.' ORDER BY a.name,a.id LIMIT 25 OFFSET '.$offset,$params)->fetchAll();
    $pageUrl=static fn(int $p):string=>'asset-register.php?'.http_build_query(['q'=>$q,'status'=>$status,'category'=>$category,'warranty'=>$warranty,'page'=>$p]);
?>
<div class="row g-3 mb-4">
    <?php foreach(['total'=>['Total assets','secondary'],'operational'=>['Operational','success'],'attention'=>['Needs attention','danger'],'expiring'=>['Warranty expiring (30 days)','warning']] as $k=>$m): ?>
    <div class="col-6 col-xl-3"><div class="card panel p-3 h-100"><span class="small text-secondary"><?=esc($m[0])?></span><strong class="h3 mb-0 text-<?=esc($m[1])?>"><?=esc(number_format((int)$metrics[$k]))?></strong></div></div>
    <?php endforeach ?>
</div>
<section class="card panel p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Asset register</h2>
    <form method="get" class="row g-2 align-items-end mb-3">
        <div class="col-12 col-xl-4"><label class="form-label" for="q">Search</label><input class="form-control" id="q" name="q" placeholder="Asset, number, location or serial" maxlength="100" value="<?=esc($q)?>"></div>
        <div class="col-6 col-xl"><label class="form-label" for="filter-category">Category</label><select class="form-select" id="filter-category" name="category"><option value="">All categories</option><?php foreach(ASSET_CATEGORIES as $k=>$label): ?><option value="<?=esc($k)?>" <?=$category===$k?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div>
        <div class="col-6 col-xl"><label class="form-label" for="filter-status">Status</label><select class="form-select" id="filter-status" name="status"><option value="">All statuses</option><?php foreach(ASSET_STATES as $k=>$label): ?><option value="<?=esc($k)?>" <?=$status===$k?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div>
        <div class="col-8 col-xl"><label class="form-label" for="filter-warranty">Warranty</label><select class="form-select" id="filter-warranty" name="warranty"><option value="">Any warranty</option><option value="soon" <?=$warranty==='soon'?'selected':''?>>Expiring soon</option></select></div>
        <div class="col-auto d-flex gap-2"><button class="btn btn-outline-primary">Filter</button><a class="btn btn-outline-secondary" href="asset-register.php">Reset</a></div>
    </form>
    <?php if(!$rows): ?>
    <div class="text-center border rounded p-4"><h3 class="h6"><?=$q||$status||$category||$warranty?'No matching assets':'No assets registered yet'?></h3><p class="small text-secondary mb-3"><?=$q||$status||$category||$warranty?'Clear or change the filters.':'Add your first piece of society equipment.'?></p><a class="btn btn-sm btn-outline-primary" href="<?=$q||$status||$category||$warranty?'asset-register.php':'asset-register.php?new=1'?>"><?=$q||$status||$category||$warranty?'Clear filters':'Add asset'?></a></div>
    <?php else: ?>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th scope="col">Asset</th><th scope="col">Category / location</th><th scope="col">Status</th><th scope="col">Warranty</th><th scope="col">Vendor</th><th scope="col">Action</th></tr></thead><tbody>
    <?php foreach($rows as $a): [$wlabel,$wcolor]=asset_warranty($a['warranty_until'],$today,$soon);$color=['operational'=>'success','under_repair'=>'warning','out_of_service'=>'danger','retired'=>'secondary'][$a['status']]; ?>
    <tr><td><strong><?=esc($a['name'])?></strong><div class="small text-secondary"><?=esc($a['asset_code'])?></div></td><td><?=esc(ASSET_CATEGORIES[$a['category']])?><div class="small text-secondary"><?=esc($a['location'])?></div></td><td><span class="badge text-bg-<?=esc($color)?>"><?=esc(ASSET_STATES[$a['status']])?></span></td><td><span class="badge text-bg-<?=esc($wcolor)?>"><?=esc($wlabel)?></span><?php if($a['warranty_until']): ?><div class="small text-secondary"><?=esc($a['warranty_until'])?></div><?php endif ?></td><td><?=esc($a['vendor_name']??'—')?></td><td><a class="btn btn-sm btn-outline-primary" href="asset-register.php?id=<?=esc($a['id'])?>" aria-label="<?=esc('Edit '.$a['name'])?>">Edit</a></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3"><span class="small text-secondary">Showing <?=esc($offset+1)?>–<?=esc(min($offset+25,$count))?> of <?=esc($count)?> assets</span><nav aria-label="Asset pages" class="d-flex align-items-center gap-2"><?php if($page>1): ?><a class="btn btn-sm btn-outline-secondary" href="<?=esc($pageUrl($page-1))?>">Previous</a><?php endif ?><span class="small">Page <?=esc($page)?> of <?=esc($pages)?></span><?php if($page<$pages): ?><a class="btn btn-sm btn-outline-secondary" href="<?=esc($pageUrl($page+1))?>">Next</a><?php endif ?></nav></div>
    <?php endif ?>
</section>
<?php endif;page_footer(); ?>
