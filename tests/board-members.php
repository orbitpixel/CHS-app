<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/board-members.php';
function board_check(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
function board_reject(callable $action):void{try{$action();}catch(DomainException $e){return;}throw new RuntimeException('Expected board assignment rejection');}
if(getenv('CHS_BOARD_CI')!=='1')throw new RuntimeException('Use only a disposable CI database.');
$db=db(['db_host'=>'localhost','db_port'=>3306,'db_name'=>'chs_board_ci','db_user'=>'chs_ci','db_password'=>'ci-only-password','db_ssl_ca'=>'']);
ensure_schema($db);
perform_install($db,['application_name'=>'SNCHS','society_name'=>'Board fixture','society_slug'=>SNCHS_PRIMARY_SLUG,'timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>'admin@example.test','password'=>'Test-Admin-Only-123']);
$society=$db->query('SELECT * FROM chs_societies')->fetch();$sid=(int)$society['id'];$admin=(int)$db->query('SELECT id FROM chs_users')->fetchColumn();
function board_test_user(PDO $db,int $sid,string $email,string $role):int{
    sql($db,'INSERT INTO chs_users(email,password_hash) VALUES(?,?)',[$email,password_hash('Test-Only-123456',PASSWORD_DEFAULT)]);$uid=(int)$db->lastInsertId();
    sql($db,"INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active')",[$uid,$sid]);$mid=$db->lastInsertId();
    sql($db,'INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,?)',[$mid,$role]);return $uid;
}
function board_test_owner(PDO $db,int $sid,string $flat,string $status,string $occupancy,string $unitStatus='active',string $unitType='flat'):int{
    sql($db,"INSERT INTO chs_units(society_id,wing,flat_number,status,unit_type,occupancy_declaration,created_at,updated_at) VALUES(?,'A',?,?,?,?,?,?)",[$sid,$flat,$unitStatus,$unitType,$occupancy,time(),time()]);$unit=$db->lastInsertId();
    sql($db,"INSERT INTO chs_flat_owners(society_id,unit_id,name,phone,status,created_at) VALUES(?,?,?,'',?,?)",[$sid,$unit,'Resident '.$flat,$status,time()]);return (int)$db->lastInsertId();
}
$manager=board_test_user($db,$sid,'manager@example.test','manager');
$security=board_test_user($db,$sid,'security@example.test','security');
$a=board_test_owner($db,$sid,'101','approved','owner');$b=board_test_owner($db,$sid,'102','approved','owner');$c=board_test_owner($db,$sid,'103','approved','owner');
$pending=board_test_owner($db,$sid,'104','pending','owner');$rented=board_test_owner($db,$sid,'105','approved','tenant');$inactive=board_test_owner($db,$sid,'106','approved','owner','inactive');$unknown=board_test_owner($db,$sid,'107','approved','unknown');$shop=board_test_owner($db,$sid,'108','approved','owner','active','shop');
$lease=board_test_owner($db,$sid,'109','approved','owner');
sql($db,"INSERT INTO chs_owner_tenants(owner_id,name,phone,start_date,created_at) VALUES(?,'Current tenant','','2020-01-01',?)",[$lease,time()]);
sql($db,"INSERT INTO chs_societies(name,slug,timezone,currency) VALUES('Other society','other-society','Asia/Kolkata','INR')");$other=(int)$db->lastInsertId();
$foreign=board_test_owner($db,$other,'101','approved','owner');
board_check(count(board_candidates($db,$society))===3,'Only verified owner-occupied flats should qualify');
foreach([$pending,$rented,$inactive,$unknown,$shop,$lease,$foreign] as $id)board_reject(fn()=>board_save($db,$society,$admin,null,$id,'chairperson',null));
board_reject(fn()=>board_save($db,$society,$security,null,$a,'chairperson',null));
board_save($db,$society,$admin,null,$a,'chairperson',null);
board_reject(fn()=>board_save($db,$society,$manager,null,$a,'secretary',null));
board_reject(fn()=>board_save($db,$society,$manager,null,$b,'chairperson',null));
board_save($db,$society,$manager,null,$b,'committee_member',null);
board_save($db,$society,$manager,null,$c,'committee_member',null);
$rows=board_members($db,$society);
board_check(count($rows)===3&&$rows[0]['name']==='Resident 101'&&$rows[0]['flat_number']==='101','Hierarchy must show resident name and number');
$chair=(int)$rows[0]['id'];
board_save($db,$society,$admin,$chair,null,'secretary',null);
board_check(sql($db,'SELECT role FROM chs_board_members WHERE id=?',[$chair])->fetchColumn()==='secretary','Role update failed');
sql($db,"UPDATE chs_flat_owners SET status='revoked' WHERE id=?",[$a]);
$rows=board_members($db,$society);foreach($rows as $r)if((int)$r['id']===$chair)board_check(!(bool)$r['eligible'],'Revoked member must be hidden');
board_reject(fn()=>board_save($db,$society,$manager,$chair,null,'secretary',null));
board_reject(fn()=>board_remove($db,$sid,$security,$chair));
board_remove($db,$sid,$manager,$chair);
board_check((int)sql($db,'SELECT COUNT(*) FROM chs_flat_owners WHERE id=?',[$a])->fetchColumn()===1,'Removing assignment must preserve resident');
board_check(count(board_members($db,$society))===2,'Unexpected board member count');
board_check(count(board_members($db,['id'=>$other,'timezone'=>'Asia/Kolkata']))===0,'Other society must not see board records');
echo "Board hierarchy, eligibility, unique offices, scope and management controls passed.\n";
