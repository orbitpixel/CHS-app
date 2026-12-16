<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/schema.php';
require APP_ROOT.'/app/auth.php';

function check(bool $value,string $message): void { if (!$value) throw new RuntimeException($message); }
$valid=['application_name'=>'CHS App','society_name'=>'Test','society_slug'=>'test','timezone'=>'Asia/Kolkata','currency'=>'INR','email'=>'admin@example.test','password'=>'Example!Pass12345','confirm_password'=>'Example!Pass12345'];
check(validate_install($valid)===[], 'valid installer values');
check(validate_install(array_replace($valid,['confirm_password'=>'wrong']))!==[], 'mismatch rejected');
check(validate_install(array_replace($valid,['society_slug'=>'<script>']))!==[], 'invalid slug rejected');
check(validate_install(array_replace($valid,['timezone'=>'invalid']))!==[], 'invalid timezone rejected');
check(validate_install(array_replace($valid,['password'=>str_repeat('x',73),'confirm_password'=>str_repeat('x',73)]))!==[], 'bcrypt truncation prevented');
check(esc('<script>')==='&lt;script&gt;', 'HTML escaped');
check(!setup_enabled(['setup_token'=>'short']), 'setup disabled by default');
check(setup_enabled(['setup_token'=>str_repeat('a',32)]), 'valid token length');
check(authorized_society([['id'=>1,'name'=>'One']],2)===null, 'tenant isolation');
check(authorized_society([['id'=>'1','name'=>'One']],1)['name']==='One', 'authorized tenant');
echo "10 unit checks passed.\n";
