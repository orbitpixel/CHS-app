<?php
declare(strict_types=1);
require_once __DIR__.'/billing.php';

function billing_schedule(PDO $db,int $sid):?array {
    $r=sql($db,'SELECT * FROM chs_billing_schedules WHERE society_id=?',[$sid])->fetch();
    return $r?:null;
}
function billing_schedule_save(PDO $db,array $society,int $uid):void {
    $sid=(int)$society['id'];$start=bill_period(post_string('start_month'));
    $enabled=choice_field('enabled',['0','1']);
    $issue=filter_var(post_string('issue_day'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>28]]);
    $due=filter_var(post_string('due_day'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>28]]);
    if($issue===false||$due===false||$due<$issue)throw new DomainException('Choose an issue and due day from 1–28; due day must not precede issue day.');
    $amounts=[];foreach(BILL_CHARGES as $key=>$label)$amounts[]=bill_minor(post_string($key));
    if(array_sum($amounts)<=0)throw new DomainException('Enter at least one positive charge.');
    $other=clean_field('other_label',100,$amounts[4]>0);if($amounts[4]===0)$other='';
    $db->beginTransaction();
    try{
        sql($db,'SELECT id FROM chs_societies WHERE id=? FOR UPDATE',[$sid])->fetch();
        sql($db,'INSERT INTO chs_billing_schedules (society_id,enabled,start_period,issue_day,due_day,currency,maintenance_minor,parking_minor,sinking_minor,repair_minor,other_minor,other_label,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),start_period=VALUES(start_period),issue_day=VALUES(issue_day),due_day=VALUES(due_day),currency=VALUES(currency),maintenance_minor=VALUES(maintenance_minor),parking_minor=VALUES(parking_minor),sinking_minor=VALUES(sinking_minor),repair_minor=VALUES(repair_minor),other_minor=VALUES(other_minor),other_label=VALUES(other_label),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',array_merge([$sid,$enabled,$start,$issue,$due,$society['currency']],$amounts,[$other,$uid,time()]));
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
// Called only by the CLI runner (and disposable tests). The same lock and unique invoice
// constraint used by manual issuance prevent concurrent or repeated monthly runs.
function billing_schedule_run(PDO $db,int $sid):?int {
    $db->beginTransaction();
    try{
        $society=sql($db,"SELECT * FROM chs_societies WHERE id=? AND status='active' FOR UPDATE",[$sid])->fetch();
        $s=$society?billing_schedule($db,$sid):null;
        if(!$s||!(int)$s['enabled']){$db->commit();return null;}
        $today=bill_today($society);$period=bill_period(substr($today,0,7));
        if($period<$s['start_period']||(int)substr($today,8,2)<(int)$s['issue_day']||($s['last_period']!==null&&$s['last_period']>=$period)){$db->commit();return null;}
        if($s['currency']!==$society['currency'])throw new DomainException('Society currency changed; review and save billing settings.');
        $due=substr($period,0,8).str_pad((string)$s['due_day'],2,'0',STR_PAD_LEFT);
        // No automatic backfill of earlier months. If this month's run is late, allow
        // at least until today to pay; issued bills and their original due dates are unchanged.
        if($due<$today)$due=$today;
        $amounts=[];foreach(BILL_CHARGES as $key=>$label)$amounts[]=(int)$s[$key.'_minor'];
        if(array_sum($amounts)<=0)throw new DomainException('Schedule charges are invalid.');
        $count=bill_issue_locked($db,$society,(int)$s['updated_by'],$period,$due,null,$amounts,$s['other_label']);
        sql($db,'UPDATE chs_billing_schedules SET last_period=?,last_run_at=?,last_count=? WHERE society_id=?',[$period,time(),$count,$sid]);
        $db->commit();return $count;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
