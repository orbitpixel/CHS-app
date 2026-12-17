<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/modules.php';
function check(bool $value,string $message): void { if (!$value) throw new RuntimeException($message); }
$valid=['application_name'=>'CHS App','society_name'=>'Test','society_slug'=>'test','timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>'admin@example.test','password'=>'Example!Pass12345','confirm_password'=>'Example!Pass12345'];
check(validate_install($valid)===[], 'valid bootstrap values');
check(validate_install(array_replace($valid,['confirm_password'=>'wrong']))!==[], 'mismatch rejected');
check(validate_install(array_replace($valid,['society_slug'=>'<script>']))!==[], 'invalid slug rejected');
check(validate_install(array_replace($valid,['password'=>str_repeat('x',73),'confirm_password'=>str_repeat('x',73)]))!==[], 'bcrypt truncation prevented');
check(esc('<script>')==='&lt;script&gt;', 'HTML escaped');
check(can_access(['roles'=>'society_admin'],'residents'), 'admin access');
check(can_access(['roles'=>'security'],'visitors'), 'security visitor access');
check(!can_access(['roles'=>'security'],'residents'), 'security resident isolation');
check(!can_access(['roles'=>'resident'],'visitors'), 'resident visitor isolation');
check(authorized_society([['id'=>1]],2)===null, 'tenant isolation');
check(unit_label(['wing'=>'A','flat_number'=>'101'])==='A / 101','unit label');
check(can_access(['roles'=>'manager'],'staff'), 'manager staff access');
check(can_access(['roles'=>'manager'],'visitors'), 'manager visitors access');
check(!can_access(['roles'=>'manager'],'residents'), 'manager resident isolation');
check(!can_access(['roles'=>'security'],'staff'), 'security staff isolation');
check(valid_staff_username('Security01'), 'username accepted');
check(valid_staff_username('guard-2.a'), 'username punctuation accepted');
check(!valid_staff_username('guard@example.test'), 'email cannot collide with username');
check(!valid_staff_username('ab'), 'short username rejected');
check(!valid_staff_username('guard 1'), 'username spaces rejected');
echo "20 unit checks passed.\n";
