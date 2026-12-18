<?php
declare(strict_types=1);
require_once __DIR__.'/billing-reports.php';

const FIN_ACCOUNTS=[
    'cash'=>['Cash','asset'],'bank'=>['Bank','asset'],'receivable'=>['Member receivables','asset'],
    'input_cgst'=>['Eligible input CGST','asset'],'input_sgst'=>['Eligible input SGST','asset'],'input_igst'=>['Eligible input IGST','asset'],
    'gst_cgst'=>['Output CGST payable','liability'],'gst_sgst'=>['Output SGST payable','liability'],'gst_igst'=>['Output IGST payable','liability'],'tds_payable'=>['TDS payable','liability'],'vendor_payable'=>['Vendor payables','liability'],
    'other_assets'=>['Other assets (opening)','asset'],'payable'=>['Other liabilities (opening)','liability'],
    'opening_equity'=>['Opening balances / accumulated funds','equity'],
    'maintenance'=>['Maintenance income','income'],'parking'=>['Parking income','income'],
    'sinking'=>['Sinking fund contributions','income'],'repair'=>['Repair fund contributions','income'],
    'other_bill'=>['Other billed income','income'],'facility'=>['Facility booking receipts','income'],
    'interest'=>['Bank interest received','income'],'other_income'=>['Other income','income'],
    'security'=>['Security expenses','expense'],'staff'=>['Staff salaries','expense'],
    'electricity'=>['Electricity','expense'],'water'=>['Water','expense'],'repairs'=>['Repairs & maintenance','expense'],
    'lift'=>['Lift maintenance','expense'],'vendor'=>['Vendor payments','expense'],'insurance'=>['Insurance','expense'],
    'income_tax'=>['Income tax paid','expense'],'administration'=>['Administration','expense'],'bank_fees'=>['Bank charges','expense'],'other_expense'=>['Other expenses','expense']
];
const FIN_KINDS=['income'=>'Receipt voucher','expense'=>'Payment voucher','transfer'=>'Cash / bank transfer','opening'=>'Opening balance'];
const FIN_REPORTS=['summary'=>'Overview','income'=>'Income & expenditure','journal'=>'General journal','cash'=>'Cash book','bank'=>'Bank book','members'=>'Member ledger','trial'=>'Trial balance','balance'=>'Balance sheet','vouchers'=>'Vouchers'];

function finance_scope(PDO $db,array $user):array {
    $society=selected_society($db,$user);
    if(owner_by_user($db,(int)$user['id'])||!can_access($society,'finance'))fail_page('Access denied.',403);
    return $society;
}
function finance_year(array $society):int {
    $today=bill_today($society);return (int)substr($today,0,4)-((int)substr($today,5,2)<4?1:0);
}
function finance_range(array $society,mixed $raw):array {
    $year=$raw===null?finance_year($society):filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>2000,'max_range'=>finance_year($society)]]);
    if($year===false||$year<2000)throw new DomainException('Choose a valid financial year.');
    $start=sprintf('%04d-04-01',$year);$end=sprintf('%04d-03-31',$year+1);$asof=min($end,bill_today($society));
    return [$year,$start,$end,$asof];
}
function finance_date(int $timestamp,array $society):string {
    return (new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone($society['timezone']))->format('Y-m-d');
}
function finance_signed(int $amount,string $currency):string {
    return ($amount<0?'−':'').bill_money(abs($amount),$currency);
}
function finance_decimal(int $amount):string {
    return ($amount<0?'-':'').billing_decimal(abs($amount));
}
function finance_account_options(string $type):array {
    $out=[];foreach(FIN_ACCOUNTS as $key=>[$label,$group])if($group===$type)$out[$key]=$label;return $out;
}
function finance_bank(string $method):string {return $method==='cash'?'cash':'bank';}

function finance_post_voucher(PDO $db,array $society,int $uid):int {
    $sid=(int)$society['id'];$kind=choice_field('kind',array_keys(FIN_KINDS));$amount=bill_minor(post_string('amount'));
    if($amount<=0)throw new DomainException('Amount must be positive.');
    $date=owner_date('entry_date');if($date<'2000-01-01'||$date>bill_today($society))throw new DomainException('Choose a valid date no later than today.');
    $party=clean_field('party',150,in_array($kind,['income','expense'],true));$description=clean_field('description',250);
    $reference=clean_field('reference_no',100,false);$request=post_string('request_key');
    if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new DomainException('Reload the voucher form.');
    $account=post_string('account');$fund=post_string('fund');
    if($kind==='income'){
        if(!in_array($account,['facility','interest','other_income'],true)||!in_array($fund,['cash','bank'],true))throw new DomainException('Choose a receipt category and cash or bank. Maintenance and parking receipts come from their existing payment registers.');
        $debit=$fund;$credit=$account;
    }elseif($kind==='expense'){
        if(!isset(FIN_ACCOUNTS[$account])||FIN_ACCOUNTS[$account][1]!=='expense'||!in_array($fund,['cash','bank'],true))throw new DomainException('Choose an expense category and payment account.');
        $debit=$account;$credit=$fund;
    }elseif($kind==='transfer'){
        if(!in_array($fund,['cash','bank'],true))throw new DomainException('Choose the source account.');
        $credit=$fund;$debit=$fund==='cash'?'bank':'cash';
    }else{
        // Opening receivables are derived from existing invoices, not manually duplicated.
        if(!in_array($account,['cash','bank','other_assets','payable'],true))throw new DomainException('Choose an opening account.');
        $debit=$account==='payable'?'opening_equity':$account;$credit=$account==='payable'?'payable':'opening_equity';
    }
    $file=null;if(isset($_FILES['attachment'])&&($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$file=owner_upload($_FILES['attachment']);
    $db->beginTransaction();
    try{
        sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        $old=sql($db,'SELECT id FROM chs_finance_vouchers WHERE society_id=? AND request_key=?',[$sid,$request])->fetchColumn();
        if($old){$db->commit();return (int)$old;}
        if($kind==='opening'&&sql($db,"SELECT id FROM chs_finance_vouchers WHERE society_id=? AND currency=? AND kind='opening' AND reversed_at IS NULL AND (debit_account=? OR credit_account=?)",[$sid,$society['currency'],$account,$account])->fetchColumn())throw new DomainException('An active opening balance already exists for that account and currency. Reverse the incorrect entry first.');
        $tax=$kind==='expense'?tax_expense_fields($db,$sid,$amount):null;if($tax&&$society['currency']!=='INR')throw new DomainException('Indian tax recording requires INR.');
        sql($db,'INSERT INTO chs_finance_vouchers(society_id,kind,debit_account,credit_account,amount_minor,currency,entry_date,party,description,reference_no,request_key,recorded_at,recorded_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$sid,$kind,$debit,$credit,$amount,$society['currency'],$date,$party,$description,$reference,$request,time(),$uid]);
        $id=(int)$db->lastInsertId();tax_store_expense($db,$sid,$id,$tax);
        if($file){$s=$db->prepare('INSERT INTO chs_finance_attachments(voucher_id,society_id,mime_type,file_name,file_bytes) VALUES(?,?,?,?,?)');$s->bindValue(1,$id,PDO::PARAM_INT);$s->bindValue(2,$sid,PDO::PARAM_INT);$s->bindValue(3,$file['mime']);$s->bindValue(4,$file['name']);$s->bindValue(5,$file['bytes'],PDO::PARAM_LOB);$s->execute();}
        $db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function finance_reverse_voucher(PDO $db,int $sid,int $uid,int $id):void {
    $reason=clean_field('reason',200);$db->beginTransaction();
    try{
        sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        $r=sql($db,'UPDATE chs_finance_vouchers SET reversed_at=?,reversed_by=?,reversal_reason=? WHERE id=? AND society_id=? AND reversed_at IS NULL',[time(),$uid,$reason,$id,$sid]);
        if(!$r->rowCount())throw new DomainException('Voucher was not found or was already reversed.');$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function finance_voucher(PDO $db,int $sid,int $id):?array {
    $v=sql($db,'SELECT v.*,EXISTS(SELECT 1 FROM chs_finance_attachments a WHERE a.voucher_id=v.id AND a.society_id=v.society_id) has_attachment FROM chs_finance_vouchers v WHERE v.id=? AND v.society_id=?',[$id,$sid])->fetch();return $v?:null;
}
function finance_entry(array &$entries,string $date,string $ref,string $label,string $debit,string $credit,int $amount,string $currency,string $href='',string $invoice='',string $flat='',string $name='',string $due=''):void {
    if($amount<=0)return;
    $entries[]=compact('date','ref','label','debit','credit','amount','currency','href','invoice','flat','name','due');
}
// Convert the existing immutable invoice/receipt records to balanced postings.
// Reversals are new offsetting postings dated at reversal, not deletions.
function finance_ledger(PDO $db,array $society,string $asof):array {
    $sid=(int)$society['id'];$zone=new DateTimeZone($society['timezone']);
    $cutoff=(new DateTimeImmutable($asof,$zone))->modify('+1 day')->getTimestamp();
    $entries=[];$db->beginTransaction();
    try{
        $output=[];foreach(sql($db,'SELECT * FROM chs_tax_output WHERE society_id=? AND issued_at<?',[$sid,$cutoff])->fetchAll() as $t)$output[$t['source_type'].'-'.$t['source_id']]=$t;
        $bills=sql($db,'SELECT * FROM chs_bills WHERE society_id=? AND issued_at<?',[$sid,$cutoff])->fetchAll();
        foreach($bills as $b){
            $ref='INV-'.$b['id'];$date=finance_date((int)$b['issued_at'],$society);
            foreach(['maintenance'=>'maintenance','parking'=>'parking','sinking'=>'sinking','repair'=>'repair','other'=>'other_bill'] as $field=>$account)
                finance_entry($entries,$date,$ref,$field==='other'&&$b['other_label']!==''?$b['other_label']:FIN_ACCOUNTS[$account][0],'receivable',$account,(int)$b[$field.'_minor'],$b['currency'],'billing.php?id='.$b['id'],$ref,$b['flat_label'],$b['owner_name'],$b['due_date']);
            $tax=$output['maintenance-'.$b['id']]??null;if($tax)foreach(['cgst','sgst'] as $head)finance_entry($entries,$date,$ref,strtoupper($head).' charged','receivable','gst_'.$head,(int)$tax[$head.'_minor'],$b['currency'],'billing.php?id='.$b['id'],$ref,$b['flat_label'],$b['owner_name'],$b['due_date']);
        }
        $parks=sql($db,'SELECT * FROM chs_parking_charges WHERE society_id=? AND issued_at<?',[$sid,$cutoff])->fetchAll();
        foreach($parks as $b){$ref='PK-'.$b['id'];$date=finance_date((int)$b['issued_at'],$society);$tax=$output['parking-'.$b['id']]??null;
            finance_entry($entries,$date,$ref,'Parking charge '.$b['parking_number'],'receivable','parking',$tax?(int)$tax['base_minor']:(int)$b['total_minor'],$b['currency'],'parking.php?charge='.$b['id'],$ref,$b['flat_label'],$b['assignee_name'],$b['due_date']);
            if($tax)foreach(['cgst','sgst'] as $head)finance_entry($entries,$date,$ref,strtoupper($head).' charged','receivable','gst_'.$head,(int)$tax[$head.'_minor'],$b['currency'],'parking.php?charge='.$b['id'],$ref,$b['flat_label'],$b['assignee_name'],$b['due_date']);
        }
        foreach([['chs_bill_payments','chs_bills','bill_id','INV-','RC-M-','owner_name','billing.php?id='],['chs_parking_payments','chs_parking_charges','charge_id','PK-','RC-P-','assignee_name','parking.php?charge=']] as [$payments,$invoices,$fk,$prefix,$receipt,$person,$link]){
            $rows=sql($db,"SELECT p.*,b.currency,b.flat_label,b.$person AS member_name,b.due_date,b.issued_at AS invoice_issued_at FROM $payments p JOIN $invoices b ON b.id=p.$fk AND b.society_id=p.society_id WHERE p.society_id=? AND p.payment_date<=? AND b.issued_at<?",[$sid,$asof,$cutoff])->fetchAll();
            foreach($rows as $p){
                $ref=$receipt.$p['id'];$inv=$prefix.$p[$fk];$fund=finance_bank($p['method']);$href=$link.$p[$fk];$paymentDate=max($p['payment_date'],finance_date((int)$p['invoice_issued_at'],$society));
                finance_entry($entries,$paymentDate,$ref,'Receipt against '.$inv,$fund,'receivable',(int)$p['amount_minor'],$p['currency'],$href,$inv,$p['flat_label'],$p['member_name'],$p['due_date']);
                if($p['reversed_at']!==null&&(int)$p['reversed_at']<$cutoff){
                    $rev=max($paymentDate,finance_date((int)$p['reversed_at'],$society));
                    finance_entry($entries,$rev,$ref.'-R','Receipt reversal: '.$p['reversal_reason'],'receivable',$fund,(int)$p['amount_minor'],$p['currency'],$href,$inv,$p['flat_label'],$p['member_name'],$p['due_date']);
                }
            }
        }
        $vouchers=sql($db,'SELECT v.*,t.itc_cgst_minor,t.itc_sgst_minor,t.itc_igst_minor,t.tds_minor FROM chs_finance_vouchers v LEFT JOIN chs_tax_expenses t ON t.voucher_id=v.id AND t.society_id=v.society_id WHERE v.society_id=? AND v.entry_date<=?',[$sid,$asof])->fetchAll();
        foreach($vouchers as $v){
            $ref='V-'.$v['id'];$href='finance-voucher.php?id='.$v['id'];$label=$v['description'].($v['party']!==''?' · '.$v['party']:'');
            $itc=(int)$v['itc_cgst_minor']+(int)$v['itc_sgst_minor']+(int)$v['itc_igst_minor'];$tds=(int)$v['tds_minor'];
            $postings=[[$v['debit_account'],$v['credit_account'],(int)$v['amount_minor']-$itc-$tds]];
            if($tds>0)$postings[]=[$v['debit_account'],'tds_payable',$tds];
            foreach(['cgst','sgst','igst'] as $head)if((int)$v['itc_'.$head.'_minor']>0)$postings[]=['input_'.$head,$v['credit_account'],(int)$v['itc_'.$head.'_minor']];
            foreach($postings as [$debit,$credit,$amount]){
                finance_entry($entries,$v['entry_date'],$ref,$label,$debit,$credit,$amount,$v['currency'],$href);
                if($v['reversed_at']!==null&&(int)$v['reversed_at']<$cutoff)finance_entry($entries,max($v['entry_date'],finance_date((int)$v['reversed_at'],$society)),$ref.'-R','Voucher reversal: '.$v['reversal_reason'],$credit,$debit,$amount,$v['currency'],$href);
            }
        }
        foreach(sql($db,'SELECT * FROM chs_vendor_invoices WHERE society_id=? AND invoice_date<=?',[$sid,$asof])->fetchAll() as $v){
            $ref='VI-'.$v['id'];$href='vendor-invoice.php?id='.$v['id'];$label=$v['vendor_name'].' · '.$v['invoice_no'].' · '.$v['description'];$itc=(int)$v['itc_cgst_minor']+(int)$v['itc_sgst_minor']+(int)$v['itc_igst_minor'];$tds=(int)$v['tds_minor'];
            $postings=[[$v['expense_account'],'vendor_payable',(int)$v['gross_minor']-$itc-$tds]];
            if($tds>0)$postings[]=[$v['expense_account'],'tds_payable',$tds];
            foreach(['cgst','sgst','igst'] as $head)if((int)$v['itc_'.$head.'_minor']>0)$postings[]=['input_'.$head,'vendor_payable',(int)$v['itc_'.$head.'_minor']];
            foreach($postings as [$debit,$credit,$amount]){
                finance_entry($entries,$v['invoice_date'],$ref,$label,$debit,$credit,$amount,$v['currency'],$href);
                if($v['reversed_at']!==null&&(int)$v['reversed_at']<$cutoff)finance_entry($entries,max($v['invoice_date'],finance_date((int)$v['reversed_at'],$society)),$ref.'-R','Vendor invoice reversal: '.$v['reversal_reason'],$credit,$debit,$amount,$v['currency'],$href);
            }
        }
        foreach(sql($db,'SELECT p.*,i.currency,i.vendor_name,i.invoice_no FROM chs_vendor_payments p JOIN chs_vendor_invoices i ON i.id=p.invoice_id AND i.society_id=p.society_id WHERE p.society_id=? AND p.payment_date<=?',[$sid,$asof])->fetchAll() as $p){
            $ref='VP-'.$p['id'];$href='vendor-invoice.php?id='.$p['invoice_id'];$fund=finance_bank($p['method']);
            finance_entry($entries,$p['payment_date'],$ref,'Vendor payment · '.$p['vendor_name'].' · '.$p['invoice_no'],'vendor_payable',$fund,(int)$p['amount_minor'],$p['currency'],$href);
            if($p['reversed_at']!==null&&(int)$p['reversed_at']<$cutoff)finance_entry($entries,max($p['payment_date'],finance_date((int)$p['reversed_at'],$society)),$ref.'-R','Vendor payment reversal: '.$p['reversal_reason'],$fund,'vendor_payable',(int)$p['amount_minor'],$p['currency'],$href);
        }
        foreach(sql($db,'SELECT * FROM chs_tax_movements WHERE society_id=? AND entry_date<=?',[$sid,$asof])->fetchAll() as $m){
            $head=$m['tax_head'];$debit=$head==='tds'?'tds_payable':'gst_'.$head;$credit=$m['kind']==='offset'?'input_'.$head:'bank';$ref='TAX-'.$m['id'];$label=TAX_HEADS[$head].' '.$m['kind'].' · '.$m['reference_no'];
            finance_entry($entries,$m['entry_date'],$ref,$label,$debit,$credit,(int)$m['amount_minor'],'INR','tax.php');
            if($m['reversed_at']!==null&&(int)$m['reversed_at']<$cutoff)finance_entry($entries,max($m['entry_date'],finance_date((int)$m['reversed_at'],$society)),$ref.'-R','Tax movement reversal: '.$m['reversal_reason'],$credit,$debit,(int)$m['amount_minor'],'INR','tax.php');
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    usort($entries,static fn($a,$b)=>[$a['date'],$a['ref'],$a['debit'],$a['credit']]<=>[$b['date'],$b['ref'],$b['debit'],$b['credit']]);
    return $entries;
}
function finance_aggregate(array $entries,string $start,string $asof):array {
    $currencies=[];$members=[];
    foreach($entries as $e){
        $c=$e['currency'];$a=$e['debit'];$b=$e['credit'];$n=$e['amount'];
        $currencies[$c]??=['all'=>[],'period'=>[],'opening'=>[]];
        foreach([$a=>1,$b=>-1] as $account=>$sign){
            foreach(['all',$e['date']<$start?'opening':'period'] as $bucket){
                $currencies[$c][$bucket][$account]??=0;$currencies[$c][$bucket][$account]+=$sign*$n;
            }
        }
        if($e['invoice']!==''){
            $key=$c.'|'.$e['invoice'];
            $members[$key]??=['invoice'=>$e['invoice'],'flat'=>$e['flat'],'name'=>$e['name'],'due'=>$e['due'],'currency'=>$c,'href'=>$e['href'],'billed'=>0,'paid'=>0,'opening'=>0,'period_billed'=>0,'period_paid'=>0];
            $m=&$members[$key];
            if($a==='receivable'&&$b!=='cash'&&$b!=='bank'){$m['billed']+=$n;if($e['date']>=$start)$m['period_billed']+=$n;}
            elseif($a==='receivable'){$m['paid']-=$n;if($e['date']>=$start)$m['period_paid']-=$n;}
            elseif($b==='receivable'){$m['paid']+=$n;if($e['date']>=$start)$m['period_paid']+=$n;}
            if($e['date']<$start)$m['opening']+=($a==='receivable'?$n:-$n);
            unset($m);
        }
    }
    ksort($currencies);usort($members,static fn($a,$b)=>[$a['flat'],$a['invoice']]<=>[$b['flat'],$b['invoice']]);
    return [$currencies,$members];
}
function finance_group_total(array $balances,string $group):int {
    $total=0;foreach(FIN_ACCOUNTS as $key=>[$label,$type])if($group===$type)$total+=(int)($balances[$key]??0);return $total;
}

// Report tables return display-independent data, so screen and CSV agree.
function finance_table(string $view,array $entries,array $totals,array $members,string $start,string $asof,string $flat=''):array {
    $rows=[];$columns=[];$links=[];$money=[];
    if($view==='journal'){
        $columns=['Date','Reference','Narration','Flat','Debit account','Credit account','Currency','Amount'];
        foreach($entries as $e){if($e['date']<$start||($flat!==''&&$e['flat']!==$flat))continue;
            $links[count($rows)]=$e['href'];$rows[]=[$e['date'],$e['ref'],$e['label'],$e['flat'],FIN_ACCOUNTS[$e['debit']][0],FIN_ACCOUNTS[$e['credit']][0],$e['currency'],$e['amount']];}
        $money=[7=>6];
    }elseif(in_array($view,['cash','bank'],true)){
        $columns=['Date','Reference','Narration','Currency','Received','Paid','Running balance'];$money=[4=>3,5=>3,6=>3];
        foreach($totals as $c=>$t){
            $balance=$t['opening'][$view]??0;$rows[]=[$start,'Opening','Balance brought forward',$c,0,0,$balance];
            foreach($entries as $e){
                if($e['date']<$start||$e['currency']!==$c||($e['debit']!==$view&&$e['credit']!==$view))continue;
                $in=$e['debit']===$view?$e['amount']:0;$out=$e['credit']===$view?$e['amount']:0;$balance+=$in-$out;
                $links[count($rows)]=$e['href'];$rows[]=[$e['date'],$e['ref'],$e['label'],$c,$in,$out,$balance];
            }
            $rows[]=[$asof,'Closing','Balance carried forward',$c,0,0,$balance];
        }
    }elseif($view==='members'){
        $columns=['Invoice','Flat','Recorded owner / assignee','Due date','Currency','Opening balance','Billed in year','Collected in year','Outstanding','Overdue'];$money=[5=>4,6=>4,7=>4,8=>4,9=>4];
        foreach($members as $m){
            if($flat!==''&&$m['flat']!==$flat)continue;
            $balance=$m['billed']-$m['paid'];
            if($balance===0&&$m['opening']===0&&$m['period_billed']===0&&$m['period_paid']===0)continue;
            $links[count($rows)]=$m['href'];$rows[]=[$m['invoice'],$m['flat'],$m['name'],$m['due'],$m['currency'],$m['opening'],$m['period_billed'],$m['period_paid'],$balance,$m['due']<$asof?max(0,$balance):0];
        }
    }elseif($view==='income'){
        $columns=['Section','Account','Currency','Amount'];$money=[3=>2];
        foreach($totals as $c=>$t){$p=$t['period'];$income=-finance_group_total($p,'income');$expense=finance_group_total($p,'expense');
            foreach(FIN_ACCOUNTS as $key=>[$label,$type])if(in_array($type,['income','expense'],true))$rows[]=[ucfirst($type),$label,$c,($type==='income'?-1:1)*($p[$key]??0)];
            $rows[]=['Total','Income',$c,$income];$rows[]=['Total','Expenditure',$c,$expense];$rows[]=['Result','Surplus / (deficit)',$c,$income-$expense];
        }
    }elseif($view==='trial'){
        $columns=['Account','Group','Currency','Debit balance','Credit balance'];$money=[3=>2,4=>2];
        foreach($totals as $c=>$t){$debit=0;$credit=0;
            foreach(FIN_ACCOUNTS as $key=>[$label,$type]){$n=$t['all'][$key]??0;$d=max(0,$n);$k=max(0,-$n);$debit+=$d;$credit+=$k;$rows[]=[$label,ucfirst($type),$c,$d,$k];}
            $rows[]=['Total','',$c,$debit,$credit];$rows[]=['Difference','',$c,$debit-$credit,0];
        }
    }elseif($view==='balance'){
        $columns=['Section','Account','Currency','Amount'];$money=[3=>2];
        foreach($totals as $c=>$t){$p=$t['all'];$assets=finance_group_total($p,'asset');$liabilities=-finance_group_total($p,'liability');$equity=-finance_group_total($p,'equity');
            $result=-finance_group_total($p,'income')-finance_group_total($p,'expense');
            foreach(FIN_ACCOUNTS as $key=>[$label,$type])if(in_array($type,['asset','liability','equity'],true))$rows[]=[ucfirst($type),$label,$c,($type==='asset'?1:-1)*($p[$key]??0)];
            $rows[]=['Equity','Cumulative surplus / (deficit)',$c,$result];$rows[]=['Total','Assets',$c,$assets];$rows[]=['Total','Liabilities & funds',$c,$liabilities+$equity+$result];$rows[]=['Difference','',$c,$assets-$liabilities-$equity-$result];
        }
    }else{
        $columns=['Currency','Billed income','Other income','Total income','Expenditure','Surplus / (deficit)','Cash balance','Bank balance','Member receivables','Maintenance collections','Parking collections','Vendor payables'];$money=[1=>0,2=>0,3=>0,4=>0,5=>0,6=>0,7=>0,8=>0,9=>0,10=>0,11=>0];
        foreach($totals as $c=>$t){
            $p=$t['period'];$income=-finance_group_total($p,'income');$expense=finance_group_total($p,'expense');$billed=0;
            foreach(['maintenance','parking','sinking','repair','other_bill'] as $k)$billed-=$p[$k]??0;
            $maintenanceCollected=0;$parkingCollected=0;
            foreach($members as $m){if($m['currency']!==$c)continue;if(str_starts_with($m['invoice'],'PK-'))$parkingCollected+=$m['period_paid'];else $maintenanceCollected+=$m['period_paid'];}
            $rows[]=[$c,$billed,$income-$billed,$income,$expense,$income-$expense,$t['all']['cash']??0,$t['all']['bank']??0,$t['all']['receivable']??0,$maintenanceCollected,$parkingCollected,-($t['all']['vendor_payable']??0)];
        }
    }
    return compact('columns','rows','links','money');
}
function finance_csv(array $table,string $filename):never {
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'"');
    $out=fopen('php://output','wb');fputcsv($out,$table['columns'],',','"','');
    foreach($table['rows'] as $row){
        $line=[];foreach($row as $i=>$v)$line[]=isset($table['money'][$i])?finance_decimal((int)$v):billing_csv_safe((string)$v);
        fputcsv($out,$line,',','"','');
    }
    fclose($out);exit;
}
