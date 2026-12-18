<?php
declare(strict_types=1);
function owner_form_tokens(int $owner,string $action,?int $id=null,?int $managerSociety=null):string {
    return hidden_field('csrf',csrf()).($managerSociety!==null?hidden_field('society_id',$managerSociety):'').hidden_field('owner_id',$owner).hidden_field('action',$action).($id===null?'':hidden_field('id',$id));
}
// Compact management profile summary. All owner values remain escaped; actions
// keep the same server-side access checks and CSRF-protected forms.
function owner_summary_html(array $o,int $sid):string {
    $oid=(int)$o['id'];
    $status=$o['status'];
    [$label,$tone]=match($status){
        'approved'=>['Approved','approved'],
        'pending'=>['Pending approval','pending'],
        'rejected'=>['Rejected','rejected'],
        default=>['Revoked','neutral'],
    };
    $initials='';
    foreach(array_slice(preg_split('/\s+/u',trim($o['name']),-1,PREG_SPLIT_NO_EMPTY)?:[],0,2) as $word){
        if(preg_match('/^\X/u',$word,$match))$initials.=strtoupper($match[0]);
    }
    $initials=$initials?:'FO';
    $email=(string)($o['email']??'');
    $login=(string)($o['login_email']??'');
    $phone=(string)($o['phone']??'');
    $propertyLabel=match($o['property_status']){
        'pending_registration'=>'Pending registration',
        'active'=>'Active',
        'inactive'=>'Inactive',
        default=>ucfirst($o['property_status']),
    };
    $propertyTone=match($o['property_status']){'active'=>'approved','pending_registration'=>'pending',default=>'neutral'};
    $badge=static fn(string $text,string $color):string=>'<span class="owner-summary-badge owner-summary-badge--'.$color.'">'.esc($text).'</span>';
    $value=static fn(string $v):string=>esc($v!==''?$v:'Not provided');
    $html='<section class="panel owner-summary mb-4" aria-labelledby="owner-summary-name">'
        .'<div class="owner-summary-header"><div class="owner-summary-identity"><span class="owner-summary-avatar" aria-hidden="true">'.esc($initials).'</span><div class="owner-summary-identity-text"><h2 id="owner-summary-name">'.esc($o['name']).'</h2><div class="owner-summary-meta"><span>Flat owner</span>'.$badge($label,$tone).'</div></div></div>';
    if($status==='pending')$html.='<a class="btn btn-primary owner-summary-action" href="#review-owner-application">Review application <span aria-hidden="true">↓</span></a>';
    elseif($status==='approved')$html.='<a class="btn btn-outline-primary owner-summary-action" href="#edit-owner-details">Edit owner details</a>';
    $html.='</div><div class="owner-summary-grid">'
        .'<div class="owner-summary-group"><h3>Contact details</h3><dl><div><dt>Email address</dt><dd>'.$value($email).'</dd></div><div><dt>Phone number</dt><dd>'.$value($phone).'</dd></div></dl></div>'
        .'<div class="owner-summary-group"><h3>Property details</h3><dl><div><dt>Flat / unit</dt><dd class="owner-summary-flat">'.esc(unit_option_label($o)).'</dd></div><div><dt>Property status</dt><dd>'.$badge($propertyLabel,$propertyTone).'</dd></div></dl>';
    if($status==='pending')$html.='<a class="owner-summary-link" href="properties.php?edit='.(int)$o['unit_id'].'">Edit property details <span aria-hidden="true">→</span></a>';
    $html.='</div><div class="owner-summary-group"><h3>Login details</h3><dl><div><dt>Login email</dt><dd>'.($login===''?'Not created':(strcasecmp($login,$email)===0?'Same as contact email':esc($login))).'</dd></div><div><dt>Account status</dt><dd>'.(match($status){
        'pending'=>'Awaiting approval',
        'approved'=>$login!==''?'Approved owner account':'No login created',
        'rejected'=>'Not approved',
        default=>'Access revoked',
    }).'</dd></div></dl></div></div>';
    if($status==='approved')$html.='<div class="owner-summary-footer"><a class="owner-summary-link" href="parking.php?owner_id='.$oid.'">Parking assignments and charges <span aria-hidden="true">→</span></a><form method="post" action="flat-owners.php?id='.$oid.'">'.tokens($sid,'revoke',$oid).submit_button('Revoke owner access','btn-outline-danger btn-sm').'</form></div>';
    return $html.'</section>';
}
function tenant_fields(array $t=[]):string {
    $html='<div class="row g-2">'.col(field('name','Tenant name',$t['name']??'')).col(field('phone','Phone',$t['phone']??'',32,true,'tel')).col(field('email','Email (optional)',$t['email']??'',254,false,'email')).col(field('start_date','Tenancy start date',$t['start_date']??'',10,true,'date')).col(field('end_date','Tenancy end date (optional)',$t['end_date']??'',10,false,'date')).'</div>';
    if(isset($t['id']))foreach(['name','phone','email','start_date','end_date'] as $fieldName){
        $html=str_replace(['id="'.$fieldName.'"','for="'.$fieldName.'"'],['id="'.$fieldName.'_'.$t['id'].'"','for="'.$fieldName.'_'.$t['id'].'"'],$html);
    }
    return $html;
}
function tenant_docs_html(array $documents,int $tenant):string {
    $html='';foreach($documents as $doc)if((int)$doc['tenant_id']===$tenant){
        $html.='<li class="mb-1"><a href="owner-document.php?id='.esc($doc['id']).'">'.esc($doc['file_name']).'</a> <span class="text-secondary small">'.esc($doc['document_type']==='rent_agreement'?'Rent agreement':'Other document').'</span></li>';
    }
    return $html!==''?'<ul class="mb-3">'.$html.'</ul>':'<p class="text-secondary small">No documents uploaded.</p>';
}
function render_owner_family(array $o,array $data,bool $edit,?int $managerSociety=null):void {
    $id=(int)$o['id'];$rows='';$path=$managerSociety===null?'owner.php?view=family':'flat-owners.php?id='.$id;
    foreach($data['family'] as $f)$rows.='<tr>'.cell($f['name']).cell($f['relationship']).($edit?'<td><form method="post" action="'.esc($path).'">'.owner_form_tokens($id,'remove_family',(int)$f['id'],$managerSociety).submit_button('Remove','btn-outline-danger btn-sm').'</form></td>':'').'</tr>';
    echo panel_html('<h2 class="h5 fw-bold">Family members</h2>'.table_html($edit?['Name','Relationship','Action']:['Name','Relationship'],$rows));
    if($edit)echo panel_html('<h2 class="h5 fw-bold">Add family member</h2><form method="post" action="'.esc($path).'">'.owner_form_tokens($id,'add_family',null,$managerSociety).'<div class="row g-2">'.col(field('name','Full name')).col(field('relationship','Relationship','',60)).'</div>'.submit_button('Add member').'</form>');
}
function render_owner_vehicles(array $o,bool $edit,?int $managerSociety=null):void {
    $html='<h2 class="h5 fw-bold">Vehicles</h2>';$path=$managerSociety===null?'owner.php?view=vehicles':'flat-owners.php?id='.(int)$o['id'];
    if($edit)$html.='<form method="post" action="'.esc($path).'">'.owner_form_tokens((int)$o['id'],'vehicles',null,$managerSociety).'<div class="row g-2">'.col(field('bike_count','Number of bikes',$o['bike_count'],3,true,'number','min="0" max="999" step="1"')).col(field('car_count','Number of cars',$o['car_count'],3,true,'number','min="0" max="999" step="1"')).'</div>'.submit_button('Save vehicle counts').'</form>';
    else $html.='<p>Bikes: <strong>'.esc($o['bike_count']).'</strong> &middot; Cars: <strong>'.esc($o['car_count']).'</strong></p>';
    echo panel_html($html);
}
function render_owner_tenants(array $o,array $data,bool $edit,?int $managerSociety=null):void {
    $owner=(int)$o['id'];$path=$managerSociety===null?'owner.php?view=tenants':'flat-owners.php?id='.$owner;
    if($edit&&$managerSociety!==null){
        echo '<p>'.link_button('tenant-directory.php?owner_id='.$owner.'#add-tenant','Add tenant','btn-outline-primary').'</p>';
    }elseif($edit){
        echo panel_html('<h2 class="h5 fw-bold">Add tenant</h2><form method="post" enctype="multipart/form-data" action="'.esc($path).'">'.owner_form_tokens($owner,'add_tenant',null,$managerSociety).tenant_fields().'<div class="mb-3"><label class="form-label" for="rent_agreement">Rent agreement (optional)</label><input class="form-control" id="rent_agreement" name="document" type="file" accept=".pdf,.jpg,.jpeg,.png"><div class="form-text">PDF, JPEG or PNG, up to 5 MB per document. Upload only documents you are authorised to share with society management.</div></div>'.submit_button('Add tenant').'</form>');
    }
    echo '<h2 class="h5 fw-bold mb-3">Tenant records</h2>';
    if(!$data['tenants'])echo '<p class="text-secondary">No tenants recorded.</p>';
    foreach($data['tenants'] as $t){
        $tid=(int)$t['id'];
        $html='<h3 class="h6 fw-bold">'.esc($t['name']).'</h3><p class="mb-1">'.esc($t['phone']).($t['email']!==''?' · '.esc($t['email']):'').'</p><p class="small text-secondary">Tenancy: '.esc($t['start_date']).' to '.esc($t['end_date']??'Ongoing').'</p><h4 class="h6">Documents</h4>'.tenant_docs_html($data['documents'],$tid);
        if($edit){
            $html.='<details class="mb-3"><summary class="text-primary mb-2">Edit tenant details</summary><form method="post" action="'.esc($path).'">'.owner_form_tokens($owner,'edit_tenant',$tid,$managerSociety).tenant_fields($t).submit_button('Save tenant').'</form></details>';
            $html.='<form method="post" enctype="multipart/form-data" action="'.esc($path).'">'.owner_form_tokens($owner,'upload_document',$tid,$managerSociety).'<div class="mb-2"><label class="form-label" for="document_type_'.$tid.'">Document type</label><select class="form-select" id="document_type_'.$tid.'" name="document_type"><option value="rent_agreement">Rent agreement</option><option value="other">Other document</option></select></div><div class="mb-2"><label class="form-label" for="document_'.$tid.'">Upload document</label><input id="document_'.$tid.'" name="document" type="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required></div>'.submit_button('Upload','btn-outline-primary').'</form>';
        }
        echo panel_html($html);
    }
}

function resident_management_nav(array $society,string $current):string {
 $links=['flat-owners.php?status=all'=>'Flat owners','tenant-directory.php'=>'Tenants'];
 return module_navigation_tabs($links,$current,'Resident Management','resident-tabs');
}

// Shared self-service and management registration fields. Optional rows are
// progressively enhanced; one row of each type works without JavaScript.
function registration_row(string $kind,string $i):string {
    $f=static fn(string $key,string $label,int $len=120,string $type='text')=>field($kind.'_'.$key.'_'.$i,$label,post_string($kind.'_'.$key.'_'.$i),$len,false,$type);
    $html=match($kind){
        'family'=>$f('name','Full name').$f('relationship','Relationship',60),
        'tenant'=>$f('name','Tenant name').$f('phone','Phone',32,'tel').$f('email','Email (optional)',254,'email').$f('start_date','Tenancy start date',10,'date').$f('end_date','Tenancy end date (optional)',10,'date').'<div class="mb-3"><label class="form-label" for="tenant_document_'.$i.'">Rent agreement (optional)</label><input class="form-control" type="file" id="tenant_document_'.$i.'" name="tenant_document_'.$i.'" accept=".pdf,.jpg,.jpeg,.png"></div>',
        'parking'=>choose('parking_type_'.$i,'Parking type',['car'=>'Open car parking','bike'=>'Common bike parking'],post_string('parking_type_'.$i)?:'car').$f('number','Parking number',50).$f('registration','Vehicle registration (optional)',30),
    };
    // Place each existing field in a responsive grid.
    $html=str_replace('class="mb-3"','class="mb-3 col-md-6"',$html);
    return '<div class="border rounded p-3 mb-2" data-registration-row="'.$i.'"><div class="row">'.$html.'</div><button type="button" class="btn btn-sm btn-outline-secondary" data-remove-registration-row>Clear / remove</button></div>';
}
function registration_section(string $kind,string $title,string $hint,bool $accordion=false):string {
    $entered=registration_rows($kind);$rows=$entered?:[0];
    $body='<p class="form-text mt-0">'.esc($hint).'</p><div data-registration-rows>';
    foreach($rows as $i)$body.=registration_row($kind,(string)$i);
    $body.='</div><template data-registration-template>'.registration_row($kind,'__INDEX__').'</template><button type="button" class="btn btn-sm btn-outline-primary" data-add-registration-row>Add another</button>';
    if(!$accordion)return '<fieldset class="mb-4" data-registration-section><legend class="h6 fw-bold">'.esc($title).'</legend>'.$body.'</fieldset>';
    $id='registration-'.$kind;
    // All sections remain visible without JavaScript. The local accordion
    // enhancement collapses empty sections and leaves submitted data visible.
    return '<div class="accordion-item" data-registration-section data-registration-expanded="'.($entered?'true':'false').'"><h2 class="accordion-header" id="'.$id.'-heading"><button class="accordion-button" type="button" aria-expanded="true" aria-controls="'.$id.'-panel" data-registration-toggle disabled>'.esc($title).'</button></h2><div id="'.$id.'-panel" class="accordion-collapse collapse show" aria-labelledby="'.$id.'-heading"><div class="accordion-body"><fieldset aria-labelledby="'.$id.'-heading">'.$body.'</fieldset></div></div></div>';
}
function registration_household_fields(bool $accordion=false):string {
    $vehicles='<fieldset class="mb-4"><legend class="h6 fw-bold">Vehicles</legend><div class="row"><div class="col-md-6">'.field('bike_count','Number of bikes',post_string('bike_count')?:'0',3,true,'number','min="0" max="999" step="1"').'</div><div class="col-md-6">'.field('car_count','Number of cars',post_string('car_count')?:'0',3,true,'number','min="0" max="999" step="1"').'</div></div></fieldset>';
    $sections=registration_section('family','Family members (optional)','Enter each family member’s name and relationship. Leave blank if none.',$accordion).
        registration_section('parking','Parking numbers (optional)','Submit existing parking numbers for separate review; no parking is assigned automatically.',$accordion).
        registration_section('tenant','Tenant details (optional)','If the flat is rented, enter the tenant details and upload a rent agreement, if available. PDF, JPEG or PNG, up to 5 MB each. Only share documents you are authorised to provide. Reattach files if the form returns an error.',$accordion);
    return $vehicles.($accordion?'<div class="accordion mb-4" id="registration-household" data-registration-accordion>'.$sections.'</div>':$sections);
}
function render_registration_parking(PDO $db,int $sid,int $owner):void {
    $rows='';
    foreach(sql($db,'SELECT vehicle_type,parking_number,vehicle_registration,status FROM chs_parking_claims WHERE owner_id=? AND society_id=? ORDER BY id',[$owner,$sid])->fetchAll() as $p)
        $rows.='<tr>'.cell($p['vehicle_type']==='car'?'Open car parking':'Common bike parking').cell($p['parking_number']).cell($p['vehicle_registration']).cell(ucfirst($p['status'])).'</tr>';
    echo panel_html('<h2 class="h5 fw-bold">Submitted parking numbers</h2>'.table_html(['Type','Parking number','Vehicle registration','Status'],$rows));
}
