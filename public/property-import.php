<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/layout.php';
require APP_ROOT.'/app/modules.php';
require APP_ROOT.'/app/module-views.php';
require APP_ROOT.'/app/property-import.php';
[$config,$db]=boot();
$user=require_page_user($db);$society=selected_society($db,$user);
if(!can_access($society,'properties')||has_owner_profile($db,(int)$user['id']))fail_page('Access denied.',403);
$sid=(int)$society['id'];$uid=(int)$user['id'];
if($_SERVER['REQUEST_METHOD']==='GET'&&($_GET['template']??null)==='1'){
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="SNCHS-property-template.csv"');
    echo implode(',',property_csv_headers())."\r\n";
    exit;
}
$errors=[];$preview=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(post_string('society_id')!==(string)$sid)fail_page('Society selection changed.',409);
    try{
        $action=post_string('action');
        if($action==='preview'){
            unset($_SESSION['property_csv_preview']);
            $result=property_csv_read($db,$sid,is_array($_FILES['csv_file']??null)?$_FILES['csv_file']:[]);
            if($result['errors']){
                http_response_code(400);
                $errors=array_slice($result['errors'],0,30);
                if(count($result['errors'])>30)$errors[]='Additional invalid rows: '.(count($result['errors'])-30).'.';
                $errors[]='Correct the CSV and upload again. No properties were imported.';
            }else{
                $preview=['token'=>bin2hex(random_bytes(24)),'sid'=>$sid,'uid'=>$uid,'expires'=>time()+900,'rows'=>$result['rows']];
                $_SESSION['property_csv_preview']=$preview;
            }
        }elseif($action==='import'){
            $saved=$_SESSION['property_csv_preview']??null;
            if(!is_array($saved)||$saved['sid']!==$sid||$saved['uid']!==$uid||$saved['expires']<time()||!hash_equals($saved['token'],post_string('import_token')))throw new DomainException('Preview expired or unavailable. Upload your CSV again.');
            unset($_SESSION['property_csv_preview']);
            $count=property_csv_insert($db,$sid,$saved['rows']);
            flash($count.' properties imported successfully.');redirect_to('properties.php');
        }else throw new DomainException('Invalid import action.');
    }catch(DomainException $e){http_response_code(400);$errors[]=$e->getMessage();}
    catch(PDOException $e){http_response_code(409);$errors[]='Unable to import properties. No rows were saved. Check for duplicate records and try again.';error_log('CHS property CSV import: '.$e->getCode());}
}
page_header('Import Properties',application_name($db),$user,false,null,admin_workspace($db,$user));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4"><div><h1 class="h2 fw-bold mb-1">Import properties</h1><p class="text-secondary mb-0"><?=esc($society['name'])?></p></div><a class="btn btn-outline-secondary" href="properties.php">Back to Property Management</a></div>
<?php alert_list($errors); ?>
<section class="panel p-4 mb-4"><h2 class="h5 fw-bold">Upload CSV</h2>
<p class="text-secondary">Download the template, fill in the property details in Excel or a spreadsheet, then save as CSV (UTF-8).</p>
<a href="property-import.php?template=1" class="btn btn-outline-primary mb-3">Download CSV template</a>
<?=table_html(['wing','floor_no','flat_number','unit_type','area_sqft','occupancy_declaration'], '<tr><td>A</td><td>1</td><td>101</td><td>flat</td><td>800</td><td>unknown</td></tr><tr><td>B</td><td>0</td><td>G01</td><td>flat</td><td></td><td>vacant</td></tr>')?>
<p class="form-text mt-2">Example only. Type: flat, shop or other. Floor 0 = ground; -1 = basement. Area and occupancy are optional; occupancy defaults to unknown. Maximum 1,000 rows or 1 MB. Existing properties are never overwritten.</p>
<form method="post" enctype="multipart/form-data"><?=tokens($sid,'preview')?><div class="mb-3"><label for="csv-file" class="form-label">CSV file</label><input id="csv-file" name="csv_file" type="file" accept=".csv,text/csv" required class="form-control"></div><?=submit_button('Validate & preview')?></form>
</section>
<?php if($preview): ?>
<section class="panel p-4 mb-4"><h2 class="h5 fw-bold">Review <?=count($preview['rows'])?> properties</h2><p class="text-success" role="status">Validation passed. No properties have been saved yet.</p>
<?php $rows='';foreach(array_slice($preview['rows'],0,50) as $entry){$r=$entry['fields'];$rows.='<tr>'.cell($entry['row']).cell($r['wing']).cell(floor_label($r['floor_no'])).cell($r['flat_number']).cell(ucfirst($r['unit_type'])).cell($r['area_sqft']).cell(occupancy_labels()[$r['occupancy_declaration']]).'</tr>';}echo table_html(['CSV row','Wing','Floor','Flat / unit number','Type','Area (sq ft)','Occupancy'],$rows); ?>
<?php if(count($preview['rows'])>50): ?><p class="form-text">Showing the first 50 validated rows. All <?=count($preview['rows'])?> rows will be imported.</p><?php endif ?>
<form method="post" class="mt-3"><?=tokens($sid,'import')?><?=hidden_field('import_token',$preview['token'])?><?=submit_button('Import '.count($preview['rows']).' properties')?> <a class="btn btn-outline-secondary" href="properties.php">Cancel</a></form>
</section>
<?php endif; page_footer(); ?>
