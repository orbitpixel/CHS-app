<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/bootstrap.php';
require __DIR__.'/schema.php';
require __DIR__.'/parking.php';
// Explicit opt-in when scheduling the task: this command issues actual charges.
if(($argv[1]??'')!=='--issue'){fwrite(STDERR,"Review parking assignments first. Run with --issue to generate current-month parking charges.\n");exit(1);}
try{
    $db=db(app_config());ensure_schema($db);
    if(!installation_locked($db))throw new RuntimeException('Complete application setup first.');
    $ids=$db->query("SELECT DISTINCT a.society_id FROM chs_parking_assignments a JOIN chs_societies s ON s.id=a.society_id WHERE a.released_at IS NULL AND a.rate_minor>0 AND s.status='active'")->fetchAll(PDO::FETCH_COLUMN);
    $failed=false;
    foreach($ids as $sid){
        try{
            $db->beginTransaction();parking_lock($db,(int)$sid);
            $society=sql($db,'SELECT * FROM chs_societies WHERE id=?',[$sid])->fetch();
            $today=bill_today($society);$period=substr($today,0,7).'-01';$due=max($today,substr($today,0,7).'-28');
            $n=parking_generate_locked($db,$society,$period,$due);$db->commit();
            echo 'Society '.(int)$sid.': '.$n.' parking charge(s) issued'.PHP_EOL;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$failed=true;error_log('CHS parking generation error: '.$e->getMessage());}
    }
    exit($failed?1:0);
}catch(Throwable $e){fwrite(STDERR,"Parking generation unavailable. Check configuration and database permissions.\n");exit(1);}
