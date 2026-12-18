<?php
declare(strict_types=1);
function hidden_field(string $key,mixed $v): string{return '<input type="hidden" name="'.esc($key).'" value="'.esc($v).'">';}
function tokens(int $sid,string $action,mixed $id=null): string{return hidden_field('csrf',csrf()).hidden_field('society_id',$sid).hidden_field('action',$action).($id===null?'':hidden_field('id',$id));}
function field(string $name,string $label,mixed $value='',int $max=120,bool $required=true,string $type='text',string $attrs=''): string {
 return '<div class="mb-3"><label class="form-label" for="'.$name.'">'.esc($label).'</label><input class="form-control" id="'.$name.'" name="'.$name.'" type="'.$type.'" value="'.esc($value).'" maxlength="'.$max.'"'.($required?' required':'').' '.$attrs.'></div>';
}
function choose(string $name,string $label,array $values,mixed $selected='',bool $required=true): string {
 $html='<div class="mb-3"><label class="form-label" for="'.$name.'">'.esc($label).'</label><select class="form-select" name="'.$name.'" id="'.$name.'"'.($required?' required':'').'>';
 foreach($values as $key=>$text)$html.='<option value="'.esc($key).'"'.((string)$key===(string)$selected?' selected':'').'>'.esc($text).'</option>';
 return $html.'</select></div>';
}
function property_select(array $units,string $emptyLabel,bool $required=false):string {
 $html='<div class="mb-3"><label class="form-label" for="unit_id">Property</label><select class="form-select" name="unit_id" id="unit_id"'.($required?' required':'').'><option value="">'.esc($emptyLabel).'</option>';
 $groups=[];foreach($units as $u)$groups[$u['wing']][]=$u;
 foreach($groups as $wing=>$options){
    $html.='<optgroup label="'.esc((string)$wing!==''?(string)$wing:'No wing').'">';
    foreach($options as $u)$html.='<option value="'.esc($u['id']).'">'.esc(unit_option_label($u)).'</option>';
    $html.='</optgroup>';
 }
 return $html.'</select></div>';
}
function choices(array $items):array{return array_combine($items,array_map(fn($v)=>ucfirst(str_replace('_',' ',$v)),$items));}
function col(string $html):string{return '<div class="col-md-6 col-lg-3">'.$html.'</div>';}
function submit_button(string $label,string $style='btn-primary'):string{return '<button type="submit" class="btn '.$style.'">'.esc($label).'</button>';}
function link_button(string $href,string $label,string $style='btn-outline-primary'):string{return '<a class="btn btn-sm '.$style.'" href="'.esc($href).'">'.esc($label).'</a>';}
function badge_html(string $text,bool $active):string{return '<span class="badge '.($active?'text-bg-success':'text-bg-secondary').'">'.esc($text).'</span>';}
function cell(mixed $v):string{return '<td>'.esc($v===null||$v===''?'—':$v).'</td>';}
function table_html(array $headers,string $rows):string {
 if($rows==='')return '<p class="text-secondary mb-0">No matching records.</p>';
 return '<div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr>'.implode('',array_map(fn($h)=>'<th scope="col">'.esc($h).'</th>',$headers)).'</tr></thead><tbody>'.$rows.'</tbody></table></div>';
}
function panel_html(string $html):string{return '<section class="panel p-4 mb-4">'.$html.'</section>';}
function time_label(?int $timestamp,string $timezone,bool $dateOnly=false):string{
 if($timestamp===null)return '—';
 return (new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone($timezone))->format($dateOnly?'d M Y':'d M Y, g:i A');
}
function pager(string $path,int $num,bool $more,array $query=[],string $key='page',string $fragment=''):string{
 $link=fn($n)=>$path.'?'.http_build_query(array_replace($query,[$key=>$n])).$fragment;
 return '<nav class="d-flex justify-content-between align-items-center mt-3" aria-label="Pagination"><span class="small text-secondary">Page '.$num.'</span><div class="d-flex gap-2">'.($num>1?link_button($link($num-1),'Previous'):'').($more?link_button($link($num+1),'Next'):'').'</div></nav>';
}
function visitor_attention_html(array $society,array $items):string {
 $overdue=0;foreach($items as $item)if($item['overdue'])$overdue++;
 $html='<section class="panel p-3 mb-4 visitor-attention"><h2 class="h5 fw-bold mb-2">Notifications <span class="badge '.($overdue?'text-bg-warning':'text-bg-secondary').'">'.($overdue).'</span></h2><p class="small mb-2" role="status">'.($overdue?esc($overdue).' delivery or service visit(s) not checked out after 1 hour.':'No overdue delivery or service visits.').'</p>';
 foreach($items as $x){
    $html.='<article class="visitor-attention-item"><div><strong>'.esc($x['visitor_name']).'</strong><div>'.esc($x['destination']).' · '.esc(ucfirst($x['purpose'])).'</div><div class="small text-secondary">'.esc(time_label((int)$x['checked_in_at'],$society['timezone'])).' · '.($x['overdue']?'Overdue':'Pending from earlier date').'</div></div><form method="post" action="visitors.php?view=log">'.tokens((int)$society['id'],'check_out',$x['id']).submit_button('Check out','btn-outline-primary btn-sm').'</form></article>';
 }
 return $html.'</section>';
}
function occupancy_labels():array {
    return ['unknown'=>'Not recorded','owner'=>'Owner occupied','tenant'=>'Tenant occupied','family'=>'Family occupied','other'=>'Other occupied','vacant'=>'Vacant'];
}
function render_module(string $module,array $labels,array $society,array $d,array $errors,array $units,array $profiles,array $assignments,int $assignPage,bool $assignMore,string $residentFilter,string $securityView='register',bool $hasSidebar=false):void{
 $path=$module.'.php';$sid=(int)$society['id'];$r=$d['edit']?:[];$editing=!!$r;$mobile=$module==='visitors'&&security_only($society);
 if($mobile){
    echo '<nav class="security-nav mb-4" aria-label="Security navigation"><a href="visitors.php" class="btn '.($securityView==='register'?'btn-primary':'btn-outline-primary').'"'.($securityView==='register'?' aria-current="page"':'').'>Register visitor</a><a href="visitors.php?view=log" class="btn '.($securityView==='log'?'btn-primary':'btn-outline-primary').'"'.($securityView==='log'?' aria-current="page"':'').'>Today’s visitor log</a></nav>';
 }else{
 if(!$hasSidebar){
 echo '<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Society navigation">'.link_button('index.php','← Dashboard','btn-outline-secondary');
 foreach($labels as $route=>$label)if(can_access($society,$route)||($route==='residents'&&can_access($society,'flat-owners')))echo link_button($route.'.php',$label,$route===$module?'btn-primary':'btn-outline-primary');
 echo '</nav>';
 }
 echo '<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><p class="text-secondary mb-1">'.esc($society['name']).'</p><h1 class="h2 fw-bold">'.esc($module==='residents'?'Property Management · Occupancy History':$labels[$module]).'</h1></div><div class="panel px-4 py-3"><span class="text-secondary small d-block">'.($module==='visitors'?'On premises':'Active records').'</span><strong class="fs-3">'.esc($d['total']).'</strong></div></div>';
 }
 if($module==='residents')echo '<p>'.link_button('properties.php','Back to Property Management','btn-outline-secondary').'</p><p class="text-secondary small">Existing occupancy assignments and history. New occupancy confirmations are managed directly in Property Management; owners and tenants remain in Resident Management.</p>';
 alert_list($errors);$notice=take_flash();if($notice!=='')echo '<div class="alert alert-success" role="status">'.esc($notice).'</div>';
 $form='';$rows='';$headers=[];$cards='';
 if($module==='visitors'){
    $form=($mobile?'<h1 class="h4 fw-bold">Register visitor</h1>':'<h2 class="h5 fw-bold">Register visitor</h2>').'<form method="post" enctype="multipart/form-data" action="'.$path.'">'.tokens($sid,'check_in').'<div class="row g-2">'.col(field('name','Visitor name')).col(field('phone','Phone','',32,true,'tel')).col(property_select($units,'Other destination / common area')).col(field('destination','Specify other destination','',100,false)).col(choose('purpose','Purpose',choices(['guest','delivery','service','other']),'guest')).'</div><div class="visitor-capture mb-3"><label for="visitor_photo" class="form-label">Attach a photo</label><input id="visitor_photo" class="form-control" type="file" name="visitor_photo" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-help"><label for="visitor_camera" class="form-label mt-2">Or take a photo</label><input id="visitor_camera" class="form-control" type="file" name="visitor_camera" accept="image/jpeg,image/png,image/webp" capture="environment" aria-describedby="photo-help"><p id="photo-help" class="form-text">With the visitor’s knowledge, take a photo or select an image (JPEG, PNG, WebP; up to 8 MB). The server adds the check-in date and time.</p><img id="visitor-photo-preview" class="visitor-preview" alt="Selected visitor photo preview" hidden></div>'.submit_button('Check in','btn-primary checkin-submit').'</form>';
    $headers=['Visitor','Phone','Destination','Purpose','Photo','Check-in','Checked in by','Check-out','Status','Action'];
    foreach($d['rows'] as $x){
        $open=$x['checked_out_at']===null;
        $photoUrl='visitor-photo.php?id='.(int)$x['id'];
        $photo=$x['has_photo']?'<a href="'.esc($photoUrl).'" class="visitor-photo-link" aria-haspopup="dialog" aria-controls="visitor-photo-dialog" data-visitor-name="'.esc($x['visitor_name']).'" target="_blank" rel="noopener"><img loading="lazy" src="'.esc($photoUrl).'" class="visitor-thumb" alt="Visitor check-in photo"><span>View photo</span></a>':'<span class="text-secondary">No photo</span>';
        $action=$open?'<form method="post">'.tokens($sid,'check_out',$x['id']).submit_button('Check out','btn-outline-primary btn-sm').'</form>':'';
        if($mobile){
            $cards.='<article class="visitor-card"><div class="visitor-card-top"><div class="visitor-card-info"><h3 class="h6 fw-bold mb-1">'.esc($x['visitor_name']).'</h3><p class="mb-1">'.esc($x['destination']).' · '.esc(ucfirst($x['purpose'])).'</p><p class="small text-secondary mb-0">'.esc($x['phone']?:'No phone recorded').'</p></div>'.($x['has_photo']?$photo:'').'</div><p class="small text-secondary mt-2 mb-0">Checked in by: <strong>'.esc($x['checked_in_by_label']??'—').'</strong></p><div class="visitor-card-times"><div><span>Check-in</span><strong>'.esc(time_label((int)$x['checked_in_at'],$society['timezone'])).'</strong></div><div><span>Check-out</span><strong>'.esc(time_label($open?null:(int)$x['checked_out_at'],$society['timezone'])).'</strong></div></div><div class="visitor-card-bottom">'.badge_html($open?'On premises':'Checked out',$open).$action.'</div></article>';
        }
        $rows.='<tr>'.cell($x['visitor_name']).cell($x['phone']).cell($x['destination']).cell(ucfirst($x['purpose'])).'<td>'.$photo.'</td>'.cell(time_label((int)$x['checked_in_at'],$society['timezone'])).cell($x['checked_in_by_label']).cell(time_label($open?null:(int)$x['checked_out_at'],$society['timezone'])).'<td>'.badge_html($open?'On premises':'Checked out',$open).'</td><td>'.($open?'<form method="post">'.tokens($sid,'check_out',$x['id']).submit_button('Check out','btn-outline-primary btn-sm').'</form>':'—').'</td></tr>';
    }
 }else{
    $noun=['staff'=>'staff member','properties'=>'property','residents'=>'resident'][$module];
    $fields='';
    if($module==='properties'){
        $wingList='<datalist id="property-wings">';foreach($d['wings'] as $wing)$wingList.='<option value="'.esc($wing).'"></option>';$wingList.='</datalist>';
        $isFlat=!$editing||($r['unit_type']??'')==='flat';
        $typeField=col(choose('unit_type','Type',(!$editing||$isFlat?['flat'=>'Flat']:[])+['shop'=>'Shop','other'=>'Others'],$r['unit_type']??'flat'));
        $fields=col(field('wing','Wing / building',$r['wing']??'',40,$isFlat,'text','list="property-wings" placeholder="A, B, C..."').$wingList).col(field('floor_no','Floor number',$r['floor_no']??'',4,$isFlat,'number','min="-99" max="999" step="1" aria-describedby="floor-help"').'<p id="floor-help" class="form-text mt-n2">0 = ground floor, -1 = basement 1. Required for flats.</p>').col(field('flat_number','Flat / unit number',$r['flat_number']??'',40)).col(field('area_sqft','Area (sq ft, optional)',$r['area_sqft']??'',10,false,'number','min="0.01" max="1000000" step="0.01"'));
        $fields.=col(choose('occupancy_declaration','Occupancy confirmation',occupancy_labels(),$r['occupancy_declaration']??'unknown').'<p class="form-text mt-n2">Current tenant agreements and living assignments take priority automatically.</p>');
        $headers=['Wing','Floor','Flat / unit no.','Type','Area (sq ft)','Owners','Occupancy','Status','Actions'];
    }elseif($module==='staff'){
        $fields=col(field('name','Full name',$r['name']??'')).col(field('phone','Phone (optional)',$r['phone']??'',32,false,'tel')).col(choose('staff_role','Department',choices(['security','maintenance']),$r['staff_role']??'security')).col(field('shift','Shift (optional)',$r['shift']??'',80,false));
        $headers=['Name','Phone','Department','Shift','Login account','Status','Actions'];
    }else{
        $fields=col(field('name','Full name',$r['name']??'')).col(field('phone','Phone (optional)',$r['phone']??'',32,false,'tel')).col(field('email','Email (optional)',$r['email']??'',254,false,'email'));
        $headers=['Resident','Phone','Email','Current assignments','Status','Actions'];
    }
    if($module==='properties')$fields=$typeField.$fields;
    $form='<h2 class="h5 fw-bold">'.($editing?'Edit ':'Add ').$noun.'</h2><form method="post" action="'.$path.'">'.tokens($sid,$editing?'edit':'create',$r['id']??null).'<div class="row g-2">'.$fields.'</div>'.submit_button($editing?'Save changes':'Add '.$noun).($editing?' '.link_button($path,'Cancel','btn-outline-secondary'):'').'</form>';
    if($module==='properties'&&!$editing)$form='<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3"><p class="text-secondary mb-0">Add each flat with its wing, floor and flat number. Residents can select active flats from this list when registering.</p>'.link_button('property-import.php','Import CSV','btn-outline-primary').'</div>'.$form;
    foreach($d['rows'] as $x){
        $active=$x['status']==='active';$pending=$module==='properties'&&$x['status']==='pending_registration';
        $rows.='<tr>';
        if($module==='properties')$rows.=cell($x['wing']).cell(floor_label($x['floor_no'])).cell($x['flat_number']).cell($x['unit_type']==='other'?'Others':ucfirst($x['unit_type'])).cell($x['area_sqft']).cell($x['owners']).'<td>'.(!$active?'—':badge_html(occupancy_labels()[$x['occupancy']],in_array($x['occupancy'],['owner','tenant','family','other'],true))).'</td>';
        elseif($module==='staff')$rows.=cell($x['name']).cell($x['phone']).cell(ucfirst($x['staff_role'])).cell($x['shift']).'<td>'.esc($x['login_email']??'Not created').(!empty($x['login_email'])?'<div class="small text-secondary">'.esc($x['login_username']??'Username not set').'</div>':'').'</td>';
        else $rows.=cell($x['name']).cell($x['phone']).cell($x['email']).cell($x['assignments']);
        $rows.='<td>'.badge_html($pending?'Pending registration':ucfirst($x['status']),$active).'</td><td><div class="d-flex gap-2 flex-wrap">'.link_button($path.'?edit='.$x['id'],'Edit').($pending?link_button('flat-owners.php?status=pending','Review applications'):'<form method="post" action="'.$path.'">'.tokens($sid,'status',$x['id']).hidden_field('record_status',$active?'inactive':'active').submit_button($active?'Deactivate':'Reactivate','btn-outline-secondary btn-sm').'</form>').($module==='residents'?link_button($path.'?resident='.$x['id'].'#assignments','Assignments'):'').($module==='properties'&&can_access($society,'residents')?link_button('residents.php?unit='.$x['id'].'#assignments','History','btn-outline-secondary'):'').($module==='staff'&&$active&&$x['staff_role']==='security'?link_button('staff-credentials.php?id='.$x['id'],empty($x['login_email'])?'Create login':'Manage login'):'').'</div></td></tr>';
    }
 }
 if((!$mobile||$securityView==='register')&&empty($d['unit_history']))echo panel_html($form);
 if($mobile&&$securityView==='register')return;
 $statusLabels=choices($d['filters']);if($module==='properties'){$statusLabels['pending_registration']='Pending registration';$statusLabels['occupancy_unknown']='Occupancy not recorded';}if($module==='visitors'){$statusLabels['inside']='On premises';$statusLabels['departed']='Checked out';}
 $dateControls='';$dateQuery=[];$logTitle='Directory';
 if($module==='visitors'){
    $date=$d['date'];$dateQuery=$mobile?['view'=>'log']:['date'=>$date];
    $logTitle=$mobile?"Today's visitor log":'Visitor log';
    $dateControls='<p class="small text-secondary">'.($date==='all'?'All dates':esc($date).' · '.esc($d['daily']).' visit(s)').'</p>';
    if(!$mobile)$dateControls.='<div class="d-flex flex-wrap gap-2 mb-2">'.link_button($path,'Today').link_button($path.'?date=all','All dates').'</div>';
 }
 $dateField=$module==='visitors'&&!$mobile?'<div class="col-sm-4">'.field('date','Visit date',$d['date']==='all'?'':$d['date'],10,false,'date').'</div>':'';
 if($module==='properties'){
    $wingChoices=[''=>'All wings'];foreach($d['wings'] as $wing)$wingChoices[$wing]=$wing;
    $floorChoices=[''=>'All floors','unset'=>'Not set'];foreach($d['floors'] as $floor)$floorChoices[(string)$floor]=floor_label($floor);
    $dateField='<div class="col-sm-4">'.choose('wing_filter','Wing',$wingChoices,$d['wing_filter'],false).'</div><div class="col-sm-4">'.choose('floor_filter','Floor',$floorChoices,$d['floor_filter'],false).'</div>';
    $dateQuery=['wing_filter'=>$d['wing_filter'],'floor_filter'=>$d['floor_filter']];
 }
 if($module==='visitors'&&!$mobile&&$d['date']==='all')$dateField.='<input type="hidden" name="all_dates" value="1">';
 if($mobile)echo '<div id="security-visitor-log" data-date="'.esc($d['date']).'">';
 if(empty($d['unit_history']))echo panel_html(($mobile?'<h1 class="h4 fw-bold">':'<h2 class="h5 fw-bold">').esc($logTitle).($mobile?'</h1>':'</h2>').$dateControls.'<form method="get" action="'.$path.'" class="row g-2 align-items-end">'.($mobile?hidden_field('view','log'):'').$dateField.'<div class="col-sm-7">'.field('q','Search',$d['search'],120,false,'search').'</div><div class="col-sm-3">'.choose('status','Status',$statusLabels,$d['filter']).'</div><div class="col-sm-2 mb-3 d-grid">'.submit_button('Filter','btn-outline-primary').'</div></form>'.($mobile?($cards!==''?'<div class="visitor-card-list">'.$cards.'</div>':'<p class="text-secondary">No matching records.</p>'):table_html($headers,$rows)).pager($path,$d['page'],$d['more'],['q'=>$d['search'],'status'=>$d['filter']]+$dateQuery));
 if($mobile)echo '</div><p id="visitor-day-changed" class="alert alert-info" hidden>A new day has started. <a href="visitors.php?view=log">Refresh today’s visitor log</a>.</p>';
 if($module==='visitors')require __DIR__.'/visitor-photo-dialog.html';
 if($module==='residents'){
    $residentOptions=[''=>'Select resident'];foreach($profiles as $p)$residentOptions[$p['id']]=$p['name'];
    $form='<h2 class="h5 fw-bold">Assign resident to property</h2>';
    if(!$units||!$profiles)$form.='<p class="text-secondary">Add an active resident and property first.</p>';
    else $form.='<form method="post">'.tokens($sid,'assign').'<div class="row g-2">'.col(choose('resident_id','Resident',$residentOptions)).col(property_select($units,'Select property',true)).col(choose('relationship','Relationship',choices(['owner','tenant','family','other']),'owner')).col(choose('lives_here','Lives at property?',['1'=>'Yes','0'=>'No'],'1')).'</div>'.submit_button('Assign resident').'</form>';
    if(empty($d['unit_history']))echo panel_html($form);
    $rows='';foreach($assignments as $a){
        $current=$a['ended_at']===null;
        $rows.='<tr>'.cell($a['name']).cell(unit_option_label($a)).cell(ucfirst($a['relationship'])).cell($a['lives_here']?'Yes':'No').cell(time_label((int)$a['started_at'],$society['timezone'],true)).cell(time_label($current?null:(int)$a['ended_at'],$society['timezone'],true)).'<td>'.badge_html($current?'Current':'Ended',$current).'</td><td>'.($current?'<form method="post"'.(!empty($d['unit_history'])?' action="residents.php?unit='.(int)$d['unit_history'].'#assignments"':'').'>'.tokens($sid,'end_assignment',$a['id']).submit_button('End assignment','btn-outline-secondary btn-sm').'</form>':'—').'</td></tr>';
    }
    echo '<section class="panel p-4 mb-4" id="assignments"><h2 class="h5 fw-bold">Ownership and occupancy history</h2>'.($residentFilter!==''?link_button($path.'#assignments','Show all'):'').table_html(['Resident','Property','Relationship','Occupies','Start','End','Status','Action'],$rows).pager($path,$assignPage,$assignMore,(!empty($d['unit_history'])?['unit'=>$d['unit_history']]:($residentFilter!==''?['resident'=>$residentFilter]:[])),'assign_page','#assignments').'</section>';
 }
}
