<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/bootstrap.php';
require __DIR__.'/schema.php';
require __DIR__.'/billing-schedule.php';
try{
    $db=db(app_config());ensure_schema($db);
    if(!installation_locked($db)){fwrite(STDERR,"Complete application setup first.\n");exit(1);}
    $ids=$db->query("SELECT s.society_id FROM chs_billing_schedules s JOIN chs_societies c ON c.id=s.society_id WHERE s.enabled=1 AND c.status='active' ORDER BY s.society_id")->fetchAll(PDO::FETCH_COLUMN);
    $failed=false;
    foreach($ids as $sid){
        try{$count=billing_schedule_run($db,(int)$sid);echo 'Society '.(int)$sid.': '.($count===null?'not due or already processed':$count.' bill(s) issued').PHP_EOL;}
        catch(Throwable $e){$failed=true;fwrite(STDERR,'Society '.(int)$sid.': generation failed; review billing configuration and database log.'.PHP_EOL);error_log('CHS scheduled billing error: '.$e->getMessage());}
    }
    if(!$ids)echo "No enabled billing schedules.\n";
    exit($failed?1:0);
}catch(Throwable $e){fwrite(STDERR,"Billing runner unavailable. Check configuration and database permissions.\n");exit(1);}
