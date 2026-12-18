<?php
declare(strict_types=1);
require_once __DIR__.'/owners.php';

const ASSET_CATEGORIES=[
    'lift'=>'Lifts / elevators','water'=>'Water pumps & tanks','electrical'=>'Electrical equipment',
    'power'=>'Generators & backup power','security'=>'CCTV & access control','fire'=>'Fire safety equipment',
    'plumbing'=>'Plumbing','facility'=>'Community facilities','civil'=>'Building & civil infrastructure',
    'office'=>'Office equipment','other'=>'Other'
];
const ASSET_STATES=['operational'=>'Operational','under_repair'=>'Under repair','out_of_service'=>'Out of service','retired'=>'Retired'];

function asset_scope(PDO $db,array $user):array {
    $society=selected_society($db,$user);
    if(owner_by_user($db,(int)$user['id'])||!can_access($society,'assets'))fail_page('Access denied.',403);
    return $society;
}
function asset_record(PDO $db,int $sid,int $id):?array {
    return sql($db,'SELECT a.*,v.name vendor_name,c.title contract_title,c.ends_on contract_end,c.terminated_at contract_terminated FROM chs_assets a LEFT JOIN chs_vendors v ON v.id=a.vendor_id AND v.society_id=a.society_id LEFT JOIN chs_vendor_contracts c ON c.id=a.contract_id AND c.society_id=a.society_id WHERE a.society_id=? AND a.id=?',[$sid,$id])->fetch()?:null;
}
function asset_values():array {
    $code=clean_field('asset_code',40);$name=clean_field('name',150);$category=choice_field('category',array_keys(ASSET_CATEGORIES));
    $location=clean_field('location',150);$manufacturer=clean_field('manufacturer',100,false);
    $model=clean_field('model_no',100,false);$serial=clean_field('serial_no',100,false);
    $purchased=owner_date('purchased_on',true);$warranty=owner_date('warranty_until',true);
    if($purchased&&$warranty&&$warranty<$purchased)throw new DomainException('Warranty expiry cannot precede the purchase date.');
    $status=choice_field('status',array_keys(ASSET_STATES));$notes=clean_field('notes',500,false);
    $vendor=post_string('vendor_id')===''?null:id_field('vendor_id');
    $contract=post_string('contract_id')===''?null:id_field('contract_id');
    return compact('code','name','category','location','manufacturer','model','serial','purchased','warranty','status','notes','vendor','contract');
}
function asset_save(PDO $db,int $sid,int $uid,?int $id):int {
    $v=asset_values();
    $db->beginTransaction();
    try{
        // Serialize asset changes within the society; never accept a foreign vendor or contract.
        sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid]);
        $old=$id!==null?asset_record($db,$sid,$id):null;
        if($id!==null&&!$old)throw new DomainException('Asset not found.');
        if($v['contract']!==null){
            $contract=sql($db,'SELECT vendor_id FROM chs_vendor_contracts WHERE society_id=? AND id=?',[$sid,$v['contract']])->fetch();
            if(!$contract)throw new DomainException('Choose a contract from this society.');
            if($v['vendor']!==null&&$v['vendor']!==(int)$contract['vendor_id'])throw new DomainException('The selected contract belongs to a different vendor.');
            $v['vendor']=(int)$contract['vendor_id'];
        }
        if($v['vendor']!==null&&!sql($db,'SELECT id FROM chs_vendors WHERE society_id=? AND id=?',[$sid,$v['vendor']])->fetchColumn())throw new DomainException('Choose a vendor from this society.');
        $params=[$v['code'],$v['name'],$v['category'],$v['location'],$v['manufacturer'],$v['model'],$v['serial'],$v['purchased'],$v['warranty'],$v['status'],$v['vendor'],$v['contract'],$v['notes']];
        if($id!==null){
            sql($db,'UPDATE chs_assets SET asset_code=?,name=?,category=?,location=?,manufacturer=?,model_no=?,serial_no=?,purchased_on=?,warranty_until=?,status=?,vendor_id=?,contract_id=?,notes=?,updated_at=?,updated_by=? WHERE society_id=? AND id=?',[...$params,time(),$uid,$sid,$id]);
        }else{
            sql($db,'INSERT INTO chs_assets(asset_code,name,category,location,manufacturer,model_no,serial_no,purchased_on,warranty_until,status,vendor_id,contract_id,notes,created_at,created_by,updated_at,updated_by,society_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[...$params,time(),$uid,time(),$uid,$sid]);
            $id=(int)$db->lastInsertId();
        }
        $db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function asset_warranty(?string $until,string $today,string $soon):array {
    if($until===null)return ['Not recorded','secondary'];
    if($until<$today)return ['Expired','danger'];
    if($until<=$soon)return ['Expires soon','warning'];
    return ['Covered','success'];
}
function asset_metrics(PDO $db,int $sid,string $today,string $soon):array {
    return sql($db,"SELECT COUNT(*) total,COALESCE(SUM(status='operational'),0) operational,COALESCE(SUM(status IN ('under_repair','out_of_service')),0) attention,COALESCE(SUM(status<>'retired' AND warranty_until BETWEEN ? AND ?),0) expiring FROM chs_assets WHERE society_id=?",[$today,$soon,$sid])->fetch();
}
