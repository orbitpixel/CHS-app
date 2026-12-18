<?php
declare(strict_types=1);
require_once __DIR__.'/modules.php';
const TAX_RATE_FIELDS=['maintenance'=>'Maintenance','bill_parking'=>'Parking on maintenance bill','sinking'=>'Sinking fund','repair'=>'Repair fund','other'=>'Other billed charge','parking'=>'Separate parking charge'];
const TAX_HEADS=['cgst'=>'CGST','sgst'=>'SGST','igst'=>'IGST','tds'=>'TDS'];
function tax_settings(PDO $db,int $sid):?array {$s=sql($db,'SELECT * FROM chs_tax_settings WHERE society_id=?',[$sid])->fetch();return $s?:null;}
function tax_gstin(string $raw,bool $required=false):string {
    $v=strtoupper(trim($raw));if($v===''&&!$required)return '';
    if(!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/D',$v))throw new DomainException('Enter a valid-format 15-character GSTIN.');
    return $v;
}
function tax_setting_save(PDO $db,array $society,int $uid):void {
    $sid=(int)$society['id'];$enabled=choice_field('enabled',['0','1']);$gstin=tax_gstin(post_string('gstin'),$enabled==='1');
    $legal=clean_field('legal_name',180,$enabled==='1');$address=clean_field('address',500,$enabled==='1');$state=clean_field('state_code',2,$enabled==='1');$sac=clean_field('sac',8,$enabled==='1');
    if($enabled==='1'&&($society['currency']!=='INR'||!preg_match('/^[0-9]{2}$/D',$state)||substr($gstin,0,2)!==$state||!preg_match('/^[0-9]{4,8}$/D',$sac)))throw new DomainException('INR, matching GSTIN state code and service accounting code are required.');
    if($enabled==='1'&&post_string('confirmed')!=='yes')throw new DomainException('Confirm that your accountant approved the GST settings.');
    $gate=choice_field('maintenance_gate',['none','threshold']);$threshold=bill_minor(post_string('threshold'));if($gate==='threshold'&&$threshold<=0)throw new DomainException('Enter the approved invoice threshold.');
    $rates=[];foreach(TAX_RATE_FIELDS as $key=>$label){$n=bill_minor(post_string('rate_'.$key));if($n>10000||$n%2!==0)throw new DomainException('Choose a GST percentage up to 100%, with an even split between CGST and SGST.');$rates[$key]=$n;}
    $db->beginTransaction();
    try{sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        sql($db,'INSERT INTO chs_tax_settings(society_id,enabled,gstin,legal_name,address,state_code,sac,maintenance_gate,threshold_minor,rates_json,updated_at,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),gstin=VALUES(gstin),legal_name=VALUES(legal_name),address=VALUES(address),state_code=VALUES(state_code),sac=VALUES(sac),maintenance_gate=VALUES(maintenance_gate),threshold_minor=VALUES(threshold_minor),rates_json=VALUES(rates_json),updated_at=VALUES(updated_at),updated_by=VALUES(updated_by)',[$sid,$enabled,$gstin,$legal,$address,$state,$sac,$gate,$threshold,json_encode($rates,JSON_THROW_ON_ERROR),time(),$uid]);$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
// Integer minor units; each half of a configured rate is rounded independently.
function tax_calculate(array $settings,string $type,array $amounts):?array {
    if(!(int)$settings['enabled'])return null;
    $rates=json_decode($settings['rates_json'],true,512,JSON_THROW_ON_ERROR);$base=array_sum($amounts);$taxable=0;$total=0;$lines=[];
    $apply=$type!=='maintenance'||$settings['maintenance_gate']!=='threshold'||$base>(int)$settings['threshold_minor'];
    foreach($amounts as $key=>$amount){$rate=$apply?(int)($rates[$key]??0):0;$half=intdiv($amount*$rate+10000,20000);if($rate>0&&$amount>0)$taxable+=$amount;$total+=$half;$lines[]=['key'=>$key,'base_minor'=>$amount,'rate_bps'=>$rate,'cgst_minor'=>$half,'sgst_minor'=>$half];}
    return ['base_minor'=>$base,'taxable_minor'=>$taxable,'cgst_minor'=>$total,'sgst_minor'=>$total,'lines'=>$lines,'settings'=>$settings];
}
function tax_quote(PDO $db,array $society,string $type,array $amounts):?array {
    $s=tax_settings($db,(int)$society['id']);if(!$s||!(int)$s['enabled'])return null;
    if($society['currency']!=='INR')throw new DomainException('GST settings require INR. Review settings before issuing bills.');
    return tax_calculate($s,$type,$amounts);
}
function tax_total(?array $quote):int{return $quote?(int)$quote['cgst_minor']+(int)$quote['sgst_minor']:0;}
function tax_snapshot(PDO $db,int $sid,string $type,int $id,?array $q,int $issued):void {
    if(!$q)return;$s=$q['settings'];
    sql($db,'INSERT INTO chs_tax_output(society_id,source_type,source_id,gstin,legal_name,address,state_code,sac,lines_json,base_minor,taxable_minor,cgst_minor,sgst_minor,issued_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$type,$id,$s['gstin'],$s['legal_name'],$s['address'],$s['state_code'],$s['sac'],json_encode($q['lines'],JSON_THROW_ON_ERROR),$q['base_minor'],$q['taxable_minor'],$q['cgst_minor'],$q['sgst_minor'],$issued]);
}
function tax_invoice(PDO $db,int $sid,string $type,int $id):?array {$r=sql($db,'SELECT * FROM chs_tax_output WHERE society_id=? AND source_type=? AND source_id=?',[$sid,$type,$id])->fetch();return $r?:null;}
function tax_expense_fields(PDO $db,int $sid,int $gross,?string $invoiceRef=null):?array {
    $data=[];foreach(['cgst','sgst','igst','itc_cgst','itc_sgst','itc_igst','tds'] as $k)$data[$k]=bill_minor(post_string($k)===''?'0':post_string($k));
    $gst=$data['cgst']+$data['sgst']+$data['igst'];$itc=$data['itc_cgst']+$data['itc_sgst']+$data['itc_igst'];
    if($gst+$data['tds']>$gross||$data['itc_cgst']>$data['cgst']||$data['itc_sgst']>$data['sgst']||$data['itc_igst']>$data['igst']||($data['igst']>0&&($data['cgst']>0||$data['sgst']>0)))throw new DomainException('GST/TDS amounts and eligible credits must be within the gross expense; do not mix IGST with CGST/SGST.');
    if($gst===0&&$data['tds']===0)return null;
    $data['supplier_gstin']=tax_gstin(post_string('supplier_gstin'),$gst>0);
    $data['tax_reference']=$invoiceRef??clean_field('tax_reference',100,true);$data['tds_section']=clean_field('tds_section',30,$data['tds']>0);
    if($itc>0&&!(int)(tax_settings($db,$sid)['enabled']??0))throw new DomainException('Enable accountant-approved GST registration settings before recording eligible input credit.');
    if(post_string('tax_confirmed')!=='yes')throw new DomainException('Confirm the accountant-reviewed tax amounts.');
    return $data;
}
function tax_store_expense(PDO $db,int $sid,int $id,?array $t):void {
    if(!$t)return;
    sql($db,'INSERT INTO chs_tax_expenses(voucher_id,society_id,supplier_gstin,tax_reference,cgst_minor,sgst_minor,igst_minor,itc_cgst_minor,itc_sgst_minor,itc_igst_minor,tds_minor,tds_section) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$sid,$t['supplier_gstin'],$t['tax_reference'],$t['cgst'],$t['sgst'],$t['igst'],$t['itc_cgst'],$t['itc_sgst'],$t['itc_igst'],$t['tds'],$t['tds_section']]);
}
function tax_movement(PDO $db,array $society,int $uid):void {
    $sid=(int)$society['id'];$action=post_string('action');$db->beginTransaction();
    try{sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        if($action==='reverse_movement'){
            $r=sql($db,'UPDATE chs_tax_movements SET reversed_at=?,reversed_by=?,reversal_reason=? WHERE id=? AND society_id=? AND reversed_at IS NULL',[time(),$uid,clean_field('reason',200),id_field('movement_id'),$sid]);if(!$r->rowCount())throw new DomainException('Movement not found or already reversed.');
        }elseif($action==='movement'){
            $kind=choice_field('kind',['remittance','offset']);$head=choice_field('tax_head',array_keys(TAX_HEADS));$amount=bill_minor(post_string('amount'));$date=owner_date('entry_date');$ref=clean_field('reference_no',100,true);$key=post_string('request_key');
            if($society['currency']!=='INR'||$amount<=0||$date<'2000-01-01'||$date>bill_today($society)||!preg_match('/^[a-f0-9]{32}$/D',$key)||($kind==='offset'&&$head==='tds')||post_string('confirmed')!=='yes')throw new DomainException('Review and confirm the tax movement details.');
            if(!sql($db,'SELECT id FROM chs_tax_movements WHERE society_id=? AND request_key=?',[$sid,$key])->fetchColumn())sql($db,'INSERT INTO chs_tax_movements(society_id,kind,tax_head,amount_minor,entry_date,reference_no,request_key,recorded_at,recorded_by) VALUES(?,?,?,?,?,?,?,?,?)',[$sid,$kind,$head,$amount,$date,$ref,$key,time(),$uid]);
        }else throw new DomainException('Invalid tax action.');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function tax_invoice_header(?array $tax):void {
    if(!$tax)return;
    echo '<div class="border rounded p-3 mb-3"><strong>'.esc($tax['legal_name']).'</strong><div>'.esc($tax['address']).'</div><div>GSTIN: '.esc($tax['gstin']).' · State / place of supply: '.esc($tax['state_code']).' · SAC: '.esc($tax['sac']).'</div><small class="text-secondary">GST breakdown · intra-state supply · no reverse charge recorded</small><ul class="small mb-0">';foreach(json_decode($tax['lines_json'],true) as $line){if((int)$line['base_minor']>0)echo '<li>'.esc(TAX_RATE_FIELDS[$line['key']]).': '.esc(bill_money($line['base_minor'],'INR')).' at '.esc(number_format((int)$line['rate_bps']/100,2,'.','')).'% GST</li>';}echo '</ul></div>';
}
function tax_invoice_rows(?array $tax,string $currency):void {
    if(!$tax)return;
    echo '<tr><td>Taxable value</td><td class="text-end">'.esc(bill_money($tax['taxable_minor'],$currency)).'</td></tr>';
    foreach(['cgst','sgst'] as $h)echo '<tr><td>'.strtoupper($h).'</td><td class="text-end">'.esc(bill_money($tax[$h.'_minor'],$currency)).'</td></tr>';
}
