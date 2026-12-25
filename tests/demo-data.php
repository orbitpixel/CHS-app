<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/demo-data.php';
function check_demo(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function reject_demo(callable $fn):void{
    try{$fn();}catch(DomainException $e){return;}
    throw new RuntimeException('Expected demo operation to be rejected');
}
$config=['db_host'=>'localhost','db_port'=>3306,'db_name'=>'chs_ci_demo','db_user'=>'chs_ci','db_password'=>'ci-only-password','db_ssl_ca'=>'','demo_mode'=>true];
if(getenv('CHS_DEMO_CI')!=='1')throw new RuntimeException('This test requires a fresh disposable CI database.');
$live=$config;$live['db_name']='chs_ci_live';$live['demo_mode']=false;
$liveDb=db($live);$liveDb->exec('CREATE TABLE sentinel (id INT PRIMARY KEY) ENGINE=InnoDB');$liveDb->exec('INSERT INTO sentinel VALUES (1)');
reject_demo(fn()=>db(array_replace($live,['demo_mode'=>true])));
$nonempty=$config;$nonempty['db_name']='chs_ci_existing_demo';$nonempty['demo_mode']=false;
$existing=db($nonempty);$existing->exec('CREATE TABLE sentinel (id INT PRIMARY KEY) ENGINE=InnoDB');
reject_demo(fn()=>db(array_replace($nonempty,['demo_mode'=>true])));
$db=db($config);ensure_schema($db);
perform_install($db,['application_name'=>'SNCHS','society_name'=>'Demo Society','society_slug'=>SNCHS_PRIMARY_SLUG,'timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>'demo-admin@example.test','password'=>'Only-Test-Admin-123']);
$society=$db->query('SELECT * FROM chs_societies')->fetch();$sid=(int)$society['id'];$admin=(int)$db->query('SELECT id FROM chs_users')->fetchColumn();
$manager=demo_account($db,$sid,'demo-manager@example.test',password_hash('Only-Test-Manager-123',PASSWORD_DEFAULT),'manager');
reject_demo(fn()=>demo_seed($db,$config,$society,$manager));
reject_demo(fn()=>demo_clear($db,array_replace($config,['demo_mode'=>false]),$sid,$admin));
$password=demo_seed($db,$config,$society,$admin);
foreach(['chs_units'=>40,'chs_flat_owners'=>40,'chs_owner_family'=>100,'chs_owner_tenants'=>10,'chs_staff'=>8,'chs_visits'=>50,'chs_bills'=>120,'chs_bill_payments'=>80,'chs_parking_spaces'=>40,'chs_parking_charges'=>20,'chs_complaints'=>15,'chs_notices'=>5,'chs_vendors'=>10,'chs_assets'=>15,'chs_facility_bookings'=>4] as $table=>$count)
    check_demo((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===$count,"Unexpected $table count");
check_demo(password_verify($password,(string)$db->query("SELECT password_hash FROM chs_users WHERE email='demo-owner01@example.test'")->fetchColumn()),'Owner password mismatch');
reject_demo(fn()=>demo_seed($db,$config,$society,$admin));
reject_demo(fn()=>demo_clear($db,$config,$sid,$manager));
$db->exec('CREATE TABLE unexpected (id INT PRIMARY KEY) ENGINE=InnoDB');
reject_demo(fn()=>demo_clear($db,$config,$sid,$admin));
check_demo((int)$db->query('SELECT COUNT(*) FROM chs_units')->fetchColumn()===40,'Unexpected table guard did not preserve data');
$db->exec('DROP TABLE unexpected');
demo_clear($db,$config,$sid,$admin);
foreach(demo_tables() as $table)check_demo((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===0,"Reset retained $table");
check_demo((int)$db->query('SELECT COUNT(*) FROM chs_users')->fetchColumn()===2,'Management logins not preserved');
check_demo((int)$db->query("SELECT COUNT(*) FROM chs_membership_roles WHERE role IN ('society_admin','manager')")->fetchColumn()===2,'Management roles not preserved');
check_demo((int)$liveDb->query('SELECT COUNT(*) FROM sentinel')->fetchColumn()===1,'Live sentinel changed');
demo_seed($db,$config,$society,$admin);demo_clear($db,$config,$sid,$admin);
echo "Demo seed, access guards, reset and repeat passed.\n";
