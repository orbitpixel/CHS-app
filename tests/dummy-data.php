<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/dummy-data.php';
function verify_dummy(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject_dummy(callable $fn):void{try{$fn();}catch(DomainException $e){return;}throw new RuntimeException('Expected rejection');}
if(getenv('CHS_DUMMY_CI')!=='1')throw new RuntimeException('Use only a disposable CI database.');
$config=['db_host'=>'localhost','db_port'=>3306,'db_name'=>'chs_dummy_ci','db_user'=>'chs_ci','db_password'=>'ci-only-password','db_ssl_ca'=>''];
$db=db($config);ensure_schema($db);dummy_schema($db);
perform_install($db,['application_name'=>'SNCHS','society_name'=>'Test Society','society_slug'=>SNCHS_PRIMARY_SLUG,'timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>'admin@example.test','password'=>'Only-Test-Admin-123']);
$society=$db->query('SELECT * FROM chs_societies')->fetch();$sid=(int)$society['id'];$admin=(int)$db->query('SELECT id FROM chs_users')->fetchColumn();
sql($db,'INSERT INTO chs_users(email,password_hash) VALUES(?,?)',['manager@example.test',password_hash('Only-Test-Manager-123',PASSWORD_DEFAULT)]);$manager=(int)$db->lastInsertId();
sql($db,"INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active')",[$manager,$sid]);$mid=$db->lastInsertId();
sql($db,"INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,'manager')",[$mid]);
sql($db,"INSERT INTO chs_units(society_id,wing,flat_number,unit_type,created_at,updated_at) VALUES(?,'A','101','flat',?,?)",[$sid,time(),time()]);$real=(int)$db->lastInsertId();
sql($db,'INSERT INTO chs_users(email,password_hash) VALUES(?,?)',['real-owner@example.test',password_hash('Real-Test-Only-123',PASSWORD_DEFAULT)]);$realUser=(int)$db->lastInsertId();
sql($db,"INSERT INTO chs_flat_owners(society_id,unit_id,user_id,name,phone,status,created_at) VALUES(?,?,?,'Existing owner','','approved',?)",[$sid,$real,$realUser,time()]);
$realOwner=(int)$db->lastInsertId();
reject_dummy(fn()=>dummy_seed($db,$society,$manager));
$password=dummy_seed($db,$society,$admin);
foreach(['chs_units'=>41,'chs_flat_owners'=>41,'chs_owner_family'=>100,'chs_owner_tenants'=>10,'chs_staff'=>8,'chs_visits'=>50,'chs_bills'=>120,'chs_bill_payments'=>80,'chs_parking_spaces'=>40,'chs_parking_charges'=>20,'chs_complaints'=>15,'chs_notices'=>5,'chs_vendors'=>10,'chs_assets'=>15,'chs_facility_bookings'=>4] as $table=>$count)
    verify_dummy((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===$count,"Unexpected count: $table");
verify_dummy(password_verify($password,(string)$db->query("SELECT password_hash FROM chs_users WHERE email='dummy-owner01@example.test'")->fetchColumn()),'Password mismatch');
verify_dummy((int)sql($db,'SELECT COUNT(*) FROM chs_bills WHERE unit_id=?',[$real])->fetchColumn()===0,'Generated a bill for existing property');
reject_dummy(fn()=>dummy_seed($db,$society,$admin));
reject_dummy(fn()=>dummy_clear($db,$sid,$manager));
// A manually created dependency must block the entire reset, even after some rows were deleted.
$sample=(int)$db->query("SELECT id FROM chs_flat_owners WHERE name='Dummy Owner 01'")->fetchColumn();
sql($db,"INSERT INTO chs_owner_family(owner_id,name,relationship,created_at) VALUES(?,'Manual linked record','Other',?)",[$sample,time()]);$dep=(int)$db->lastInsertId();
reject_dummy(fn()=>dummy_clear($db,$sid,$admin));
verify_dummy((int)$db->query('SELECT COUNT(*) FROM chs_bills')->fetchColumn()===120,'Reset did not roll back');
sql($db,'DELETE FROM chs_owner_family WHERE id=?',[$dep]);
dummy_clear($db,$sid,$admin);
verify_dummy(dummy_count($db,$sid)===0,'Registry not cleared');
verify_dummy((int)$db->query('SELECT COUNT(*) FROM chs_units')->fetchColumn()===1,'Existing property deleted');
verify_dummy((int)sql($db,'SELECT COUNT(*) FROM chs_flat_owners WHERE id=? AND user_id=?',[$realOwner,$realUser])->fetchColumn()===1,'Existing resident deleted');
verify_dummy((int)$db->query('SELECT COUNT(*) FROM chs_users')->fetchColumn()===3,'Existing accounts deleted or dummy users retained');
verify_dummy((int)$db->query("SELECT COUNT(*) FROM chs_membership_roles WHERE role IN ('society_admin','manager')")->fetchColumn()===2,'Management roles changed');
verify_dummy((int)$db->query('SELECT COUNT(*) FROM chs_bills')->fetchColumn()===0,'Dummy bills remain');
dummy_seed($db,$society,$admin);dummy_clear($db,$sid,$admin);
echo "Dummy seed and clear, existing records, roles, linked record rollback and repeat passed.\n";
