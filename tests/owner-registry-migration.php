<?php
declare(strict_types=1);
// Recreate the previous owner schema only in disposable CI; existing linked owner data must survive.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$config=app_config();if($config['db_name']!=='chs_ci')exit(1);
$db=db($config);
$fk=$db->query("SELECT CONSTRAINT_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='chs_flat_owners' AND column_name='user_id' AND referenced_table_name='chs_users'")->fetchColumn();
if(!is_string($fk))exit(1);
$db->exec('ALTER TABLE chs_flat_owners DROP FOREIGN KEY `'.str_replace('`','``',$fk).'`, MODIFY user_id BIGINT UNSIGNED NOT NULL, ADD CONSTRAINT chs_test_owner_login_fk FOREIGN KEY(user_id) REFERENCES chs_users(id), DROP COLUMN contact_email');
