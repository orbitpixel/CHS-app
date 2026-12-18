<?php
declare(strict_types=1);
require_once __DIR__.'/finance.php';
const VENDOR_CATEGORIES=['security'=>'Security','housekeeping'=>'Housekeeping','lift'=>'Lift / elevator','plumbing'=>'Plumbing','electrical'=>'Electrical','water'=>'Water supply','repairs'=>'Repairs & civil work','gardening'=>'Gardening','pest'=>'Pest control','professional'=>'Professional services','other'=>'Other'];
const VENDOR_CONTRACTS=['service'=>'Service contract','amc'=>'Annual maintenance contract','other'=>'Other'];
function vendor_lock(PDO $db,int $sid):void {
    if(!sql($db,"SELECT id FROM chs_societies WHERE id=? AND status='active' FOR UPDATE",[$sid])->fetchColumn())throw new DomainException('Society unavailable.');
}
function vendor_profile(PDO $db,int $sid,int $id):?array {
    $v=sql($db,'SELECT * FROM chs_vendors WHERE id=? AND society_id=?',[$id,$sid])->fetch();return $v?:null;
}
function vendor_pan(string $raw):string {
    $v=strtoupper(trim($raw));if($v!==''&&!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/D',$v))throw new DomainException('Enter a valid-format PAN.');return $v;
}
function vendor_key():string {
    $key=post_string('request_key');if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new DomainException('Reload the form.');return $key;
}
function vendor_save(PDO $db,int $sid,int $uid,?int $id):int {
    $name=clean_field('name',180);$category=choice_field('category',array_keys(VENDOR_CATEGORIES));$contact=clean_field('contact_name',120,false);$phone=phone_field();$email=owner_email(false);$address=clean_field('address',500,false);$gstin=tax_gstin(post_string('gstin'));$pan=vendor_pan(post_string('pan'));
    if($gstin!==''&&$pan!==''&&substr($gstin,2,10)!==$pan)throw new DomainException('PAN and GSTIN do not match.');
    $active=choice_field('active',['0','1']);$db->beginTransaction();
    try{
        vendor_lock($db,$sid);
        if($id!==null){if(!vendor_profile($db,$sid,$id))throw new DomainException('Vendor not found.');
            sql($db,'UPDATE chs_vendors SET name=?,category=?,contact_name=?,phone=?,email=?,address=?,gstin=?,pan=?,active=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',[$name,$category,$contact,$phone,$email,$address,$gstin,$pan,$active,time(),$uid,$id,$sid]);}
        else{sql($db,'INSERT INTO chs_vendors(society_id,name,category,contact_name,phone,email,address,gstin,pan,active,created_at,updated_at,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$name,$category,$contact,$phone,$email,$address,$gstin,$pan,$active,time(),time(),$uid]);$id=(int)$db->lastInsertId();}
        $db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function vendor_upload():?array {
    if(!isset($_FILES['attachment'])||($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
    return owner_upload($_FILES['attachment']);
}
function vendor_document(PDO $db,int $sid,int $id,string $type,?array $file):void {
    if(!$file)return;
    $table=$type==='contract'?'chs_vendor_contract_docs':'chs_vendor_invoice_docs';$key=$type==='contract'?'contract_id':'invoice_id';
    $s=$db->prepare("INSERT INTO $table($key,society_id,mime_type,file_name,file_bytes) VALUES(?,?,?,?,?)");
    $s->bindValue(1,$id,PDO::PARAM_INT);$s->bindValue(2,$sid,PDO::PARAM_INT);$s->bindValue(3,$file['mime']);$s->bindValue(4,$file['name']);$s->bindValue(5,$file['bytes'],PDO::PARAM_LOB);$s->execute();
}
function vendor_contract_state(array $c,string $today):string {
    return $c['terminated_at']!==null?'Terminated':($c['ends_on']<$today?'Expired':($c['starts_on']>$today?'Upcoming':'Active'));
}
function vendor_contract_create(PDO $db,array $society,int $uid,int $vendor):int {
    $sid=(int)$society['id'];$kind=choice_field('kind',array_keys(VENDOR_CONTRACTS));$title=clean_field('title',180);$ref=clean_field('reference_no',100,false);$start=owner_date('starts_on');$end=owner_date('ends_on');$value=bill_minor(post_string('value'));$notes=clean_field('notes',500,false);$key=vendor_key();$file=vendor_upload();
    if($start<'2000-01-01'||$end<$start)throw new DomainException('Choose a valid contract date range.');
    $db->beginTransaction();
    try{vendor_lock($db,$sid);$v=vendor_profile($db,$sid,$vendor);if(!$v||!$v['active'])throw new DomainException('Choose an active vendor.');
        $old=sql($db,'SELECT id,vendor_id FROM chs_vendor_contracts WHERE society_id=? AND request_key=?',[$sid,$key])->fetch();
        if($old){if((int)$old['vendor_id']!==$vendor)throw new DomainException('Reload the contract form.');$db->commit();return (int)$old['id'];}
        sql($db,'INSERT INTO chs_vendor_contracts(society_id,vendor_id,kind,title,reference_no,starts_on,ends_on,value_minor,currency,notes,request_key,created_at,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$vendor,$kind,$title,$ref,$start,$end,$value,$society['currency'],$notes,$key,time(),$uid]);
        $id=(int)$db->lastInsertId();vendor_document($db,$sid,$id,'contract',$file);$db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function vendor_contract_terminate(PDO $db,int $sid,int $uid,int $vendor):void {
    $id=id_field('contract_id');$reason=clean_field('reason',200);$db->beginTransaction();
    try{vendor_lock($db,$sid);$r=sql($db,'UPDATE chs_vendor_contracts SET terminated_at=?,terminated_by=?,termination_reason=? WHERE id=? AND society_id=? AND vendor_id=? AND terminated_at IS NULL',[time(),$uid,$reason,$id,$sid,$vendor]);if(!$r->rowCount())throw new DomainException('Contract not found or already terminated.');$db->commit();}
    catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function vendor_invoice(PDO $db,int $sid,int $id):?array {
    $r=sql($db,'SELECT i.*,COALESCE((SELECT SUM(p.amount_minor) FROM chs_vendor_payments p WHERE p.invoice_id=i.id AND p.society_id=i.society_id AND p.reversed_at IS NULL),0) paid_minor,EXISTS(SELECT 1 FROM chs_vendor_invoice_docs d WHERE d.invoice_id=i.id AND d.society_id=i.society_id) has_attachment FROM chs_vendor_invoices i WHERE i.id=? AND i.society_id=?',[$id,$sid])->fetch();return $r?:null;
}
function vendor_balance(array $i):int{return $i['reversed_at']!==null?0:(int)$i['gross_minor']-(int)$i['tds_minor']-(int)$i['paid_minor'];}
function vendor_invoice_status(array $i,string $today):string {
    if($i['reversed_at']!==null)return 'Reversed';if(vendor_balance($i)===0)return 'Paid';if($i['due_date']<$today)return 'Overdue';return (int)$i['paid_minor']>0?'Part paid':'Unpaid';
}
function vendor_invoice_create(PDO $db,array $society,int $uid,int $vid):int {
    $sid=(int)$society['id'];$number=clean_field('invoice_no',100);$date=owner_date('invoice_date');$due=owner_date('due_date');$account=choice_field('expense_account',array_keys(finance_account_options('expense')));$desc=clean_field('description',250);$base=bill_minor(post_string('base_amount'));$key=vendor_key();$file=vendor_upload();
    if($base<=0||$date<'2000-01-01'||$date>bill_today($society)||$due<$date)throw new DomainException('Choose a positive base amount and valid invoice and due dates.');
    $contract=post_string('contract_id')===''?null:id_field('contract_id');
    $db->beginTransaction();
    try{
        vendor_lock($db,$sid);$v=vendor_profile($db,$sid,$vid);if(!$v||!$v['active'])throw new DomainException('Choose an active vendor.');
        $old=sql($db,'SELECT id,vendor_id FROM chs_vendor_invoices WHERE society_id=? AND request_key=?',[$sid,$key])->fetch();if($old){if((int)$old['vendor_id']!==$vid)throw new DomainException('Reload the invoice form.');$db->commit();return (int)$old['id'];}
        if($contract!==null&&!sql($db,'SELECT id FROM chs_vendor_contracts WHERE id=? AND society_id=? AND vendor_id=?',[$contract,$sid,$vid])->fetchColumn())throw new DomainException('The contract must belong to this vendor.');
        $gst=0;foreach(['cgst','sgst','igst'] as $head)$gst+=bill_minor(post_string($head)===''?'0':post_string($head));
        $gross=$base+$gst;$t=tax_expense_fields($db,$sid,$gross,$number);
        if($t&&$society['currency']!=='INR')throw new DomainException('Indian tax recording requires INR.');
        if($t&&$t['supplier_gstin']!==''&&$v['gstin']!==''&&$t['supplier_gstin']!==$v['gstin'])throw new DomainException('Invoice GSTIN does not match the vendor profile.');
        $tax=$t??array_fill_keys(['cgst','sgst','igst','itc_cgst','itc_sgst','itc_igst','tds'],0);$gstin=$t['supplier_gstin']??$v['gstin'];
        if($gstin===''&&$v['gstin']!=='')$gstin=$v['gstin'];
        if($gstin!==''&&$v['pan']!==''&&substr($gstin,2,10)!==$v['pan'])throw new DomainException('Invoice GSTIN and vendor PAN do not match.');
        sql($db,'INSERT INTO chs_vendor_invoices(society_id,vendor_id,contract_id,vendor_name,supplier_gstin,supplier_pan,invoice_no,invoice_date,due_date,expense_account,description,base_minor,gross_minor,cgst_minor,sgst_minor,igst_minor,itc_cgst_minor,itc_sgst_minor,itc_igst_minor,tds_minor,tds_section,currency,request_key,recorded_at,recorded_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$vid,$contract,$v['name'],$gstin,$v['pan'],$number,$date,$due,$account,$desc,$base,$gross,$tax['cgst'],$tax['sgst'],$tax['igst'],$tax['itc_cgst'],$tax['itc_sgst'],$tax['itc_igst'],$tax['tds'],$t['tds_section']??'',$society['currency'],$key,time(),$uid]);
        $id=(int)$db->lastInsertId();vendor_document($db,$sid,$id,'invoice',$file);$db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function vendor_invoice_mutate(PDO $db,array $society,int $uid,int $id):void {
    $sid=(int)$society['id'];$action=post_string('action');$db->beginTransaction();
    try{
        vendor_lock($db,$sid);$i=vendor_invoice($db,$sid,$id);if(!$i||$i['reversed_at']!==null)throw new DomainException('Invoice unavailable or reversed.');
        if($action==='pay'){
            $amount=bill_minor(post_string('amount'));$method=choice_field('method',array_keys(BILL_METHODS));$ref=clean_field('reference_no',100,$method!=='cash');$date=owner_date('payment_date');$key=vendor_key();
            if($date<$i['invoice_date']||$date>bill_today($society))throw new DomainException('Choose a valid payment date on or after the invoice date.');
            if(!sql($db,'SELECT id FROM chs_vendor_payments WHERE invoice_id=? AND request_key=?',[$id,$key])->fetchColumn()){
                if($amount<=0||$amount>vendor_balance($i))throw new DomainException('Payment must be positive and within the net outstanding balance.');
                sql($db,'INSERT INTO chs_vendor_payments(society_id,invoice_id,amount_minor,method,reference_no,payment_date,request_key,recorded_at,recorded_by) VALUES(?,?,?,?,?,?,?,?,?)',[$sid,$id,$amount,$method,$ref,$date,$key,time(),$uid]);
            }
        }elseif($action==='reverse_payment'){
            $r=sql($db,'UPDATE chs_vendor_payments SET reversed_at=?,reversed_by=?,reversal_reason=? WHERE id=? AND invoice_id=? AND society_id=? AND reversed_at IS NULL',[time(),$uid,clean_field('reason',200),id_field('payment_id'),$id,$sid]);if(!$r->rowCount())throw new DomainException('Payment not found or already reversed.');
        }elseif($action==='reverse_invoice'){
            if((int)$i['paid_minor']>0)throw new DomainException('Reverse or correct all recorded payments before reversing this invoice.');
            sql($db,'UPDATE chs_vendor_invoices SET reversed_at=?,reversed_by=?,reversal_reason=? WHERE id=? AND society_id=?',[time(),$uid,clean_field('reason',200),$id,$sid]);
        }else throw new DomainException('Invalid invoice action.');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
