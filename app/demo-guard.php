<?php
declare(strict_types=1);

// Demo mode is deliberately limited to a fresh, explicitly named local database.
function demo_mode_enabled(array $config):bool { return ($config['demo_mode']??false)===true; }
function demo_guard(PDO $db,array $config):void {
    if(!demo_mode_enabled($config))return;
    $name=(string)$db->query('SELECT DATABASE()')->fetchColumn();
    if(!str_ends_with($name,'_demo')||$name!==$config['db_name']||!in_array($config['db_host'],['localhost','127.0.0.1','::1'],true))
        throw new DomainException('Demo mode requires a separate local database ending in _demo.');
    $lock='chs_demo_'.substr(hash('sha256',$name),0,40);
    $stmt=$db->prepare('SELECT GET_LOCK(?,10)');$stmt->execute([$lock]);
    if((int)$stmt->fetchColumn()!==1)throw new RuntimeException('Demo database busy.');
    try{
        $tables=$db->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
        if(!in_array('chs_demo_guard',$tables,true)){
            if($tables)throw new DomainException('Demo mode requires a new, empty database; existing databases cannot be converted.');
            $db->exec("CREATE TABLE chs_demo_guard (id TINYINT UNSIGNED PRIMARY KEY, database_name VARCHAR(64) NOT NULL, seeded_at BIGINT UNSIGNED NULL) ENGINE=InnoDB");
            $stmt=$db->prepare('INSERT INTO chs_demo_guard(id,database_name) VALUES(1,?)');$stmt->execute([$name]);
        }
        demo_assert_database($db,$config);
    }finally{$stmt=$db->prepare('SELECT RELEASE_LOCK(?)');$stmt->execute([$lock]);}
}
function demo_assert_database(PDO $db,array $config):void {
    $name=(string)$db->query('SELECT DATABASE()')->fetchColumn();
    if(!demo_mode_enabled($config)||!str_ends_with($name,'_demo')||$name!==$config['db_name']||!in_array($config['db_host'],['localhost','127.0.0.1','::1'],true))
        throw new DomainException('Demo operations are disabled for this database.');
    $marker=$db->query('SELECT database_name FROM chs_demo_guard WHERE id=1')->fetchColumn();
    if($marker!==$name)throw new DomainException('Unverified demo database. No records changed.');
}
