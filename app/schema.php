<?php
declare(strict_types=1);

function table_exists(PDO $db, string $name): bool {
    $stmt = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $stmt->execute([$name]);
    return (int)$stmt->fetchColumn() === 1;
}
function installation_locked(PDO $db): bool {
    if (table_exists($db, 'chs_installation') &&
        $db->query('SELECT installed_at FROM chs_installation WHERE id=1')->fetchColumn()) return true;
    // Existing data never gets taken over, including an interrupted or manual deployment.
    foreach (['chs_users','chs_societies'] as $table) {
        if (table_exists($db, $table) && (int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn() > 0) return true;
    }
    return false;
}
function create_schema(PDO $db): void {
    // DDL commits implicitly in MySQL; create all tables before the data transaction.
    $statements = [
        "CREATE TABLE IF NOT EXISTS chs_installation (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, application_name VARCHAR(100) NOT NULL, installed_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_users (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, email VARCHAR(254) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, is_platform_admin TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_societies (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL, slug VARCHAR(50) NOT NULL UNIQUE, timezone VARCHAR(64) NOT NULL, currency CHAR(3) NOT NULL, status ENUM('active','suspended','archived') NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_memberships (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, society_id BIGINT UNSIGNED NOT NULL, status ENUM('pending','active','inactive') NOT NULL DEFAULT 'pending', UNIQUE KEY chs_membership_unique(user_id,society_id), FOREIGN KEY (user_id) REFERENCES chs_users(id), FOREIGN KEY (society_id) REFERENCES chs_societies(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_membership_roles (membership_id BIGINT UNSIGNED NOT NULL, role ENUM('society_admin','treasurer','committee','resident','security','maintenance','manager','flat_owner') NOT NULL, PRIMARY KEY(membership_id,role), FOREIGN KEY(membership_id) REFERENCES chs_memberships(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_login_attempts (attempt_key CHAR(64) NOT NULL PRIMARY KEY, window_start INT UNSIGNED NOT NULL, attempts INT UNSIGNED NOT NULL, KEY chs_attempt_window(window_start)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($statements as $sql) $db->exec($sql);
    foreach (operation_schema() as $sql) $db->exec($sql);
    foreach (billing_schema() as $sql) $db->exec($sql);
    foreach (complaint_schema() as $sql) $db->exec($sql);
    foreach (notice_schema() as $sql) $db->exec($sql);
    foreach (facility_schema() as $sql) $db->exec($sql);
    foreach (parking_schema() as $sql) $db->exec($sql);
    foreach (finance_schema() as $sql) $db->exec($sql);
    foreach (tax_schema() as $sql) $db->exec($sql);
    foreach (vendor_schema() as $sql) $db->exec($sql);
    foreach (asset_schema() as $sql) $db->exec($sql);
    foreach (society_logo_schema() as $sql) $db->exec($sql);
    foreach (society_profile_schema() as $sql) $db->exec($sql);
    foreach (board_schema() as $sql) $db->exec($sql);
}
function validate_install(array $values): array {
    $errors = [];
    if ($values['application_name'] === '' || strlen($values['application_name']) > 100) $errors[] = 'Enter an application name of up to 100 bytes.';
    if ($values['society_name'] === '' || strlen($values['society_name']) > 180) $errors[] = 'Enter a society name of up to 180 bytes.';
    if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/D', $values['society_slug'])) $errors[] = 'Use a society identifier with 1–50 lowercase letters, numbers, hyphens or underscores.';
    if (!in_array($values['timezone'], timezone_identifiers_list(), true)) $errors[] = 'Enter a valid IANA timezone.';
    if (!in_array($values['currency'], ['INR','USD','EUR','GBP'], true)) $errors[] = 'Select a supported currency.';
    if (strlen($values['email']) > 254 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (strlen($values['password']) < 12 || strlen($values['password']) > 72 || str_contains($values['password'], "\0")) $errors[] = 'Use a password of 12–72 bytes without null characters.';
    if ($values['password'] !== $values['confirm_password']) $errors[] = 'Passwords must match.';
    return $errors;
}
function perform_install(PDO $db, array $values): void {
    // Database-scoped advisory lock serializes all MySQL installer requests across workers.
    $name = 'chs_install_' . substr(hash('sha256', (string)$db->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
    $lock = $db->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$name]);
    if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Installation busy. Retry shortly.');
    try {
        if (installation_locked($db)) throw new DomainException('Installation already completed or existing records found.');
        create_schema($db);
        $db->beginTransaction();
        try {
            if (installation_locked($db)) throw new DomainException('Installation already completed.');
            $stmt = $db->prepare('INSERT INTO chs_users(email,password_hash,is_platform_admin) VALUES(?,?,1)');
            $stmt->execute([$values['email'], password_hash($values['password'], PASSWORD_DEFAULT)]);
            $user = $db->lastInsertId();
            $stmt = $db->prepare('INSERT INTO chs_societies(name,slug,timezone,currency) VALUES(?,?,?,?)');
            $stmt->execute([$values['society_name'],$values['society_slug'],$values['timezone'],$values['currency']]);
            $society = $db->lastInsertId();
            $stmt = $db->prepare("INSERT INTO chs_memberships(user_id,society_id,status) VALUES(?,?,'active')");
            $stmt->execute([$user, $society]);
            $stmt = $db->prepare("INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,'society_admin')");
            $stmt->execute([$db->lastInsertId()]);
            $stmt = $db->prepare('INSERT INTO chs_installation(id,application_name,installed_at) VALUES(1,?,UTC_TIMESTAMP())');
            $stmt->execute([$values['application_name']]);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    } finally { $stmt = $db->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$name]); }
}
function application_name(PDO $db): string {
    if (!table_exists($db, 'chs_installation')) return SNCHS_SHORT_NAME;
    $name=(string)$db->query('SELECT application_name FROM chs_installation WHERE id=1')->fetchColumn();
    return $name===''||$name==='CHS App'?SNCHS_SHORT_NAME:$name;
}
function primary_society(PDO $db,bool $lock=false):?array {
    $stmt=$db->prepare("SELECT id,name,slug FROM chs_societies WHERE slug=? AND status='active'".($lock?' FOR UPDATE':''));
    $stmt->execute([SNCHS_PRIMARY_SLUG]);
    return $stmt->fetch()?:null;
}

function ensure_schema(PDO $db): void {
    foreach (['chs_installation','chs_users','chs_societies','chs_memberships','chs_membership_roles','chs_login_attempts','chs_visits','chs_staff','chs_units','chs_residents','chs_unit_residents','chs_visit_units','chs_staff_accounts','chs_staff_usernames','chs_visit_photos','chs_flat_owners','chs_owner_family','chs_owner_tenants','chs_tenant_documents','chs_bills','chs_bill_payments','chs_billing_schedules','chs_complaints','chs_complaint_events','chs_complaint_attachments','chs_notices','chs_notice_attachments','chs_notice_reads','chs_facilities','chs_facility_bookings','chs_facility_events','chs_parking_spaces','chs_parking_claims','chs_parking_assignments','chs_parking_charges','chs_parking_payments','chs_finance_vouchers','chs_finance_attachments','chs_tax_settings','chs_tax_output','chs_tax_expenses','chs_tax_movements','chs_vendors','chs_vendor_contracts','chs_vendor_contract_docs','chs_vendor_invoices','chs_vendor_invoice_docs','chs_vendor_payments','chs_assets','chs_society_logos','chs_society_profiles','chs_board_members'] as $table) {
        if (!table_exists($db,$table)) { create_schema($db); break; }
    }
    // Append roles without changing any existing ENUM positions or memberships.
    $type=$db->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chs_membership_roles' AND column_name='role'")->fetchColumn();
    if (!str_contains((string)$type,"'flat_owner'")) $db->exec("ALTER TABLE chs_membership_roles MODIFY role ENUM('society_admin','treasurer','committee','resident','security','maintenance','manager','flat_owner') NOT NULL");
    ensure_property_occupancy($db);
    ensure_property_registration_status($db);
    ensure_owner_registry($db);
    // Upgrade only the original placeholder, not names deliberately saved in Society Settings.
    $primary=primary_society($db);
    if($primary&&strcasecmp($primary['name'],'Housing Society')===0){
        $stmt=$db->prepare('UPDATE chs_societies SET name=? WHERE id=? AND name=?');
        $stmt->execute([SNCHS_NAME,$primary['id'],$primary['name']]);
    }
}

function ensure_property_occupancy(PDO $db):void {
    $has=static fn()=> (bool)$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chs_units' AND column_name='occupancy_declaration'")->fetchColumn();
    if($has())return;
    $name='chs_occupancy_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $lock=$db->prepare('SELECT GET_LOCK(?,10)');$lock->execute([$name]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Occupancy migration busy.');
    try{if(!$has())$db->exec("ALTER TABLE chs_units ADD COLUMN occupancy_declaration ENUM('unknown','owner','tenant','family','other','vacant') NOT NULL DEFAULT 'unknown'");}
    finally{$release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$name]);}
}

function ensure_property_registration_status(PDO $db):void {
    $has=static fn()=>str_contains((string)$db->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chs_units' AND column_name='status'")->fetchColumn(),"'pending_registration'");
    if($has())return;
    $name='chs_property_registration_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,36);
    $lock=$db->prepare('SELECT GET_LOCK(?,10)');$lock->execute([$name]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Property registration migration busy.');
    try{if(!$has())$db->exec("ALTER TABLE chs_units MODIFY status ENUM('active','inactive','pending_registration') NOT NULL DEFAULT 'active'");}
    finally{$release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$name]);}
}

function ensure_owner_registry(PDO $db):void {
    $columns=static fn()=> $db->query("SELECT COLUMN_NAME,IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chs_flat_owners' AND column_name IN ('user_id','contact_email')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $c=$columns();if(($c['user_id']??'')==='YES'&&isset($c['contact_email']))return;
    $name='chs_registry_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $lock=$db->prepare('SELECT GET_LOCK(?,10)');$lock->execute([$name]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Owner registry migration busy.');
    try{
        $c=$columns();
        if(($c['user_id']??'')!=='YES'){
            $fk=$db->query("SELECT CONSTRAINT_NAME FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='chs_flat_owners' AND column_name='user_id' AND referenced_table_name='chs_users'")->fetchColumn();
            if(!is_string($fk)||$fk==='')throw new RuntimeException('Owner login foreign key unavailable.');
            $quoted='`'.str_replace('`','``',$fk).'`';
            $db->exec('ALTER TABLE chs_flat_owners DROP FOREIGN KEY '.$quoted.', MODIFY user_id BIGINT UNSIGNED NULL, ADD CONSTRAINT chs_owner_login_fk FOREIGN KEY(user_id) REFERENCES chs_users(id)');
        }
        if(!isset($c['contact_email']))$db->exec("ALTER TABLE chs_flat_owners ADD COLUMN contact_email VARCHAR(254) NOT NULL DEFAULT '' AFTER phone");
    }finally{$release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$name]);}
}
function operation_schema(): array {
 return [
 "CREATE TABLE IF NOT EXISTS chs_visits (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, visitor_name VARCHAR(120) NOT NULL, phone VARCHAR(32) NOT NULL DEFAULT '', destination VARCHAR(100) NOT NULL, purpose ENUM('guest','delivery','service','other') NOT NULL, checked_in_at BIGINT NOT NULL, checked_in_by BIGINT UNSIGNED NOT NULL, checked_out_at BIGINT NULL, checked_out_by BIGINT UNSIGNED NULL, UNIQUE KEY visit_society(id,society_id), KEY visit_time(society_id,checked_in_at), KEY visit_open(society_id,checked_out_at), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(checked_in_by) REFERENCES chs_users(id), FOREIGN KEY(checked_out_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_visit_photos (visit_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, registered_at BIGINT NOT NULL, timezone VARCHAR(64) NOT NULL, watermark_text VARCHAR(100) NOT NULL, photo_jpeg MEDIUMBLOB NOT NULL, FOREIGN KEY(visit_id,society_id) REFERENCES chs_visits(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_staff (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(32) NOT NULL DEFAULT '', staff_role ENUM('security','maintenance') NOT NULL, shift VARCHAR(80) NOT NULL DEFAULT '', status ENUM('active','inactive') NOT NULL DEFAULT 'active', created_at BIGINT NOT NULL, created_by BIGINT UNSIGNED NOT NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL, KEY staff_name(society_id,name), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(created_by) REFERENCES chs_users(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_staff_accounts (staff_id BIGINT UNSIGNED PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL UNIQUE, generation BIGINT UNSIGNED NOT NULL DEFAULT 1, created_by BIGINT UNSIGNED NOT NULL, updated_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(staff_id) REFERENCES chs_staff(id), FOREIGN KEY(user_id) REFERENCES chs_users(id), FOREIGN KEY(created_by) REFERENCES chs_users(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_staff_usernames (staff_id BIGINT UNSIGNED PRIMARY KEY, username VARCHAR(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL UNIQUE, FOREIGN KEY(staff_id) REFERENCES chs_staff_accounts(staff_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_units (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, wing VARCHAR(40) NOT NULL DEFAULT '', flat_number VARCHAR(40) NOT NULL, unit_type ENUM('flat','shop','other') NOT NULL, occupancy_declaration ENUM('unknown','owner','tenant','family','other','vacant') NOT NULL DEFAULT 'unknown', area_sqft DECIMAL(9,2) NULL, status ENUM('active','inactive','pending_registration') NOT NULL DEFAULT 'active', created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, UNIQUE KEY unit_number(society_id,wing,flat_number), UNIQUE KEY unit_society(id,society_id), FOREIGN KEY(society_id) REFERENCES chs_societies(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_residents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(32) NOT NULL DEFAULT '', email VARCHAR(254) NOT NULL DEFAULT '', status ENUM('active','inactive') NOT NULL DEFAULT 'active', created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, UNIQUE KEY resident_society(id,society_id), KEY resident_name(society_id,name), FOREIGN KEY(society_id) REFERENCES chs_societies(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_unit_residents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, resident_id BIGINT UNSIGNED NOT NULL, relationship ENUM('owner','tenant','family','other') NOT NULL, lives_here TINYINT(1) NOT NULL, started_at BIGINT NOT NULL, ended_at BIGINT NULL, created_by BIGINT UNSIGNED NOT NULL, ended_by BIGINT UNSIGNED NULL, open_marker TINYINT GENERATED ALWAYS AS (IF(ended_at IS NULL,1,NULL)) STORED, UNIQUE KEY assignment_open(society_id,unit_id,resident_id,open_marker), KEY assignment_resident(society_id,resident_id,ended_at), FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id), FOREIGN KEY(resident_id,society_id) REFERENCES chs_residents(id,society_id), FOREIGN KEY(created_by) REFERENCES chs_users(id), FOREIGN KEY(ended_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_visit_units (visit_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, FOREIGN KEY(visit_id,society_id) REFERENCES chs_visits(id,society_id), FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_flat_owners (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL UNIQUE, society_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(32) NOT NULL, contact_email VARCHAR(254) NOT NULL DEFAULT '', status ENUM('pending','approved','rejected','revoked') NOT NULL DEFAULT 'pending', bike_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, car_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, created_at BIGINT NOT NULL, reviewed_at BIGINT NULL, reviewed_by BIGINT UNSIGNED NULL, approved_unit BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status='approved',unit_id,NULL)) STORED, UNIQUE KEY owner_approved_flat(society_id,approved_unit), KEY owner_review(society_id,status,id), FOREIGN KEY(user_id) REFERENCES chs_users(id), FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id), FOREIGN KEY(reviewed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_owner_family (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, relationship VARCHAR(60) NOT NULL, created_at BIGINT NOT NULL, KEY family_owner(owner_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_owner_tenants (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(32) NOT NULL, email VARCHAR(254) NOT NULL DEFAULT '', start_date DATE NOT NULL, end_date DATE NULL, created_at BIGINT NOT NULL, KEY tenant_owner(owner_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
 "CREATE TABLE IF NOT EXISTS chs_tenant_documents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, document_type ENUM('rent_agreement','other') NOT NULL, file_name VARCHAR(180) NOT NULL, mime_type VARCHAR(40) NOT NULL, file_bytes MEDIUMBLOB NOT NULL, uploaded_at BIGINT NOT NULL, KEY document_tenant(tenant_id), FOREIGN KEY(tenant_id) REFERENCES chs_owner_tenants(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 ];
}

function billing_schema(): array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_bills (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NULL, flat_label VARCHAR(100) NOT NULL, owner_name VARCHAR(120) NOT NULL DEFAULT '', period_start DATE NOT NULL, due_date DATE NOT NULL, currency CHAR(3) NOT NULL, maintenance_minor BIGINT UNSIGNED NOT NULL, parking_minor BIGINT UNSIGNED NOT NULL, sinking_minor BIGINT UNSIGNED NOT NULL, repair_minor BIGINT UNSIGNED NOT NULL, other_minor BIGINT UNSIGNED NOT NULL, other_label VARCHAR(100) NOT NULL DEFAULT '', total_minor BIGINT UNSIGNED NOT NULL, issued_at BIGINT NOT NULL, issued_by BIGINT UNSIGNED NOT NULL, UNIQUE KEY bill_period(society_id,unit_id,period_start), UNIQUE KEY bill_society(id,society_id), KEY bill_owner(owner_id,period_start), FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id), FOREIGN KEY(issued_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_bill_payments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bill_id BIGINT UNSIGNED NOT NULL, society_id BIGINT UNSIGNED NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, method ENUM('cash','cheque','bank_transfer','upi') NOT NULL, reference_no VARCHAR(100) NOT NULL DEFAULT '', payment_date DATE NOT NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, recorded_at BIGINT NOT NULL, recorded_by BIGINT UNSIGNED NOT NULL, reversed_at BIGINT NULL, reversed_by BIGINT UNSIGNED NULL, reversal_reason VARCHAR(200) NOT NULL DEFAULT '', UNIQUE KEY payment_request(bill_id,request_key), KEY bill_payments(bill_id,society_id,reversed_at), FOREIGN KEY(bill_id,society_id) REFERENCES chs_bills(id,society_id), FOREIGN KEY(recorded_by) REFERENCES chs_users(id), FOREIGN KEY(reversed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_billing_schedules (society_id BIGINT UNSIGNED PRIMARY KEY, enabled TINYINT(1) NOT NULL DEFAULT 0, start_period DATE NOT NULL, issue_day TINYINT UNSIGNED NOT NULL, due_day TINYINT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, maintenance_minor BIGINT UNSIGNED NOT NULL, parking_minor BIGINT UNSIGNED NOT NULL, sinking_minor BIGINT UNSIGNED NOT NULL, repair_minor BIGINT UNSIGNED NOT NULL, other_minor BIGINT UNSIGNED NOT NULL, other_label VARCHAR(100) NOT NULL DEFAULT '', updated_by BIGINT UNSIGNED NOT NULL, updated_at BIGINT NOT NULL, last_period DATE NULL, last_run_at BIGINT NULL, last_count INT UNSIGNED NULL, FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function complaint_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_complaints (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, flat_label VARCHAR(100) NOT NULL, owner_name VARCHAR(120) NOT NULL, subject VARCHAR(150) NOT NULL, description TEXT NOT NULL, category ENUM('plumbing','electrical','cleaning','lift','security','parking','other') NOT NULL, priority ENUM('low','normal','high','urgent') NOT NULL, status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open', staff_id BIGINT UNSIGNED NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, UNIQUE KEY complaint_request(owner_id,request_key), UNIQUE KEY complaint_society(id,society_id), KEY complaint_queue(society_id,status,updated_at), KEY complaint_owner(owner_id,updated_at), FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id), FOREIGN KEY(staff_id) REFERENCES chs_staff(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_complaint_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, complaint_id BIGINT UNSIGNED NOT NULL, society_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL, actor_role ENUM('owner','management') NOT NULL, event_type ENUM('created','updated','resolved','reopened','closed') NOT NULL, status ENUM('open','in_progress','resolved','closed') NOT NULL, note TEXT NOT NULL, rating TINYINT UNSIGNED NULL, created_at BIGINT NOT NULL, FOREIGN KEY(complaint_id,society_id) REFERENCES chs_complaints(id,society_id), FOREIGN KEY(actor_id) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_complaint_attachments (complaint_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, file_name VARCHAR(180) NOT NULL, mime_type VARCHAR(40) NOT NULL, file_bytes MEDIUMBLOB NOT NULL, FOREIGN KEY(complaint_id,society_id) REFERENCES chs_complaints(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function notice_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_notices (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, title VARCHAR(150) NOT NULL, body TEXT NOT NULL, category ENUM('general','maintenance','meeting','event','emergency') NOT NULL, priority ENUM('normal','important','urgent') NOT NULL DEFAULT 'normal', status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft', starts_on DATE NOT NULL, expires_on DATE NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL, updated_at BIGINT NOT NULL, published_by BIGINT UNSIGNED NULL, published_at BIGINT NULL, UNIQUE KEY notice_request(society_id,created_by,request_key), UNIQUE KEY notice_society(id,society_id), KEY notice_visibility(society_id,status,starts_on,expires_on), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(created_by) REFERENCES chs_users(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id), FOREIGN KEY(published_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_notice_attachments (notice_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, file_name VARCHAR(180) NOT NULL, mime_type VARCHAR(40) NOT NULL, file_bytes MEDIUMBLOB NOT NULL, FOREIGN KEY(notice_id,society_id) REFERENCES chs_notices(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_notice_reads (notice_id BIGINT UNSIGNED NOT NULL, society_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL, read_at BIGINT NOT NULL, PRIMARY KEY(notice_id,owner_id), FOREIGN KEY(notice_id,society_id) REFERENCES chs_notices(id,society_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function facility_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_facilities (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, name VARCHAR(100) NOT NULL, category ENUM('hall','clubhouse','gym','sports','garden','other') NOT NULL, description VARCHAR(1000) NOT NULL DEFAULT '', capacity SMALLINT UNSIGNED NOT NULL, opens_at TIME NOT NULL, closes_at TIME NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL, UNIQUE KEY facility_name(society_id,name), UNIQUE KEY facility_society(id,society_id), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_facility_bookings (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, facility_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, owner_name VARCHAR(120) NOT NULL, flat_label VARCHAR(100) NOT NULL, facility_name VARCHAR(100) NOT NULL, booking_date DATE NOT NULL, starts_at TIME NOT NULL, ends_at TIME NOT NULL, attendees SMALLINT UNSIGNED NOT NULL, purpose VARCHAR(250) NOT NULL, status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending', request_key CHAR(32) CHARACTER SET ascii NOT NULL, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, UNIQUE KEY facility_request(owner_id,request_key), UNIQUE KEY booking_society(id,society_id), KEY facility_conflict(facility_id,booking_date,status,starts_at,ends_at), KEY booking_owner(owner_id,booking_date), FOREIGN KEY(facility_id,society_id) REFERENCES chs_facilities(id,society_id), FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_facility_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, booking_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL, actor_role ENUM('owner','management') NOT NULL, status ENUM('pending','approved','rejected','cancelled') NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', created_at BIGINT NOT NULL, FOREIGN KEY(booking_id,society_id) REFERENCES chs_facility_bookings(id,society_id), FOREIGN KEY(actor_id) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function parking_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_parking_spaces (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, vehicle_type ENUM('car','bike') NOT NULL, parking_number VARCHAR(50) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at BIGINT NOT NULL, created_by BIGINT UNSIGNED NOT NULL, UNIQUE KEY parking_number(society_id,vehicle_type,parking_number), UNIQUE KEY parking_space_society(id,society_id), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(created_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_parking_claims (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL, vehicle_type ENUM('car','bike') NOT NULL, parking_number VARCHAR(50) NOT NULL, vehicle_registration VARCHAR(30) NOT NULL DEFAULT '', status ENUM('pending','assigned','rejected','withdrawn') NOT NULL DEFAULT 'pending', created_at BIGINT NOT NULL, reviewed_at BIGINT NULL, reviewed_by BIGINT UNSIGNED NULL, KEY parking_claim_scope(society_id,status,owner_id), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id), FOREIGN KEY(reviewed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_parking_assignments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, space_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NULL, flat_label VARCHAR(100) NOT NULL, assignee_name VARCHAR(120) NOT NULL, vehicle_registration VARCHAR(30) NOT NULL DEFAULT '', billing_cycle ENUM('monthly','yearly') NOT NULL, rate_minor BIGINT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, first_period DATE NOT NULL, assigned_at BIGINT NOT NULL, assigned_by BIGINT UNSIGNED NOT NULL, released_at BIGINT NULL, released_by BIGINT UNSIGNED NULL, release_reason VARCHAR(200) NULL, active_space BIGINT UNSIGNED GENERATED ALWAYS AS (IF(released_at IS NULL,space_id,NULL)) STORED, UNIQUE KEY parking_active_space(active_space), UNIQUE KEY parking_assignment_society(id,society_id), KEY parking_owner(society_id,owner_id), FOREIGN KEY(space_id,society_id) REFERENCES chs_parking_spaces(id,society_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id), FOREIGN KEY(tenant_id) REFERENCES chs_owner_tenants(id), FOREIGN KEY(assigned_by) REFERENCES chs_users(id), FOREIGN KEY(released_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_parking_charges (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, assignment_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL, parking_number VARCHAR(50) NOT NULL, vehicle_type ENUM('car','bike') NOT NULL, flat_label VARCHAR(100) NOT NULL, assignee_name VARCHAR(120) NOT NULL, billing_cycle ENUM('monthly','yearly') NOT NULL, period_start DATE NOT NULL, period_end DATE NOT NULL, due_date DATE NOT NULL, total_minor BIGINT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, issued_at BIGINT NOT NULL, issued_by BIGINT UNSIGNED NOT NULL, UNIQUE KEY parking_charge_period(assignment_id,period_start), UNIQUE KEY parking_charge_society(id,society_id), KEY parking_charge_owner(society_id,owner_id,period_start), FOREIGN KEY(assignment_id,society_id) REFERENCES chs_parking_assignments(id,society_id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id), FOREIGN KEY(issued_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_parking_payments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, charge_id BIGINT UNSIGNED NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, method ENUM('cash','cheque','bank_transfer','upi') NOT NULL, reference_no VARCHAR(100) NOT NULL DEFAULT '', payment_date DATE NOT NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, recorded_at BIGINT NOT NULL, recorded_by BIGINT UNSIGNED NOT NULL, reversed_at BIGINT NULL, reversed_by BIGINT UNSIGNED NULL, reversal_reason VARCHAR(200) NULL, UNIQUE KEY parking_payment_key(charge_id,request_key), FOREIGN KEY(charge_id,society_id) REFERENCES chs_parking_charges(id,society_id), FOREIGN KEY(recorded_by) REFERENCES chs_users(id), FOREIGN KEY(reversed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function finance_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_finance_vouchers (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, kind ENUM('income','expense','transfer','opening') NOT NULL, debit_account VARCHAR(32) NOT NULL, credit_account VARCHAR(32) NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, entry_date DATE NOT NULL, party VARCHAR(150) NOT NULL DEFAULT '', description VARCHAR(250) NOT NULL, reference_no VARCHAR(100) NOT NULL DEFAULT '', request_key CHAR(32) CHARACTER SET ascii NOT NULL, recorded_at BIGINT NOT NULL, recorded_by BIGINT UNSIGNED NOT NULL, reversed_at BIGINT NULL, reversed_by BIGINT UNSIGNED NULL, reversal_reason VARCHAR(200) NULL, UNIQUE KEY finance_request(society_id,request_key), UNIQUE KEY finance_voucher_society(id,society_id), KEY finance_date(society_id,entry_date), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(recorded_by) REFERENCES chs_users(id), FOREIGN KEY(reversed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_finance_attachments (voucher_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, mime_type VARCHAR(40) NOT NULL, file_name VARCHAR(180) NOT NULL, file_bytes MEDIUMBLOB NOT NULL, FOREIGN KEY(voucher_id,society_id) REFERENCES chs_finance_vouchers(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function tax_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_tax_settings (society_id BIGINT UNSIGNED PRIMARY KEY, enabled TINYINT(1) NOT NULL DEFAULT 0, gstin CHAR(15) NOT NULL DEFAULT '', legal_name VARCHAR(180) NOT NULL DEFAULT '', address VARCHAR(500) NOT NULL DEFAULT '', state_code CHAR(2) NOT NULL DEFAULT '', sac VARCHAR(8) NOT NULL DEFAULT '', maintenance_gate ENUM('none','threshold') NOT NULL DEFAULT 'none', threshold_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, rates_json TEXT NOT NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL, FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_tax_output (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, source_type ENUM('maintenance','parking') NOT NULL, source_id BIGINT UNSIGNED NOT NULL, gstin CHAR(15) NOT NULL, legal_name VARCHAR(180) NOT NULL, address VARCHAR(500) NOT NULL, state_code CHAR(2) NOT NULL, sac VARCHAR(8) NOT NULL, lines_json TEXT NOT NULL, base_minor BIGINT UNSIGNED NOT NULL, taxable_minor BIGINT UNSIGNED NOT NULL, cgst_minor BIGINT UNSIGNED NOT NULL, sgst_minor BIGINT UNSIGNED NOT NULL, issued_at BIGINT NOT NULL, UNIQUE KEY tax_source(society_id,source_type,source_id), KEY tax_date(society_id,issued_at), FOREIGN KEY(society_id) REFERENCES chs_societies(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_tax_expenses (voucher_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, supplier_gstin CHAR(15) NOT NULL DEFAULT '', tax_reference VARCHAR(100) NOT NULL DEFAULT '', cgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, sgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, igst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, itc_cgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, itc_sgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, itc_igst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, tds_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, tds_section VARCHAR(30) NOT NULL DEFAULT '', FOREIGN KEY(voucher_id,society_id) REFERENCES chs_finance_vouchers(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_tax_movements (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, kind ENUM('remittance','offset') NOT NULL, tax_head ENUM('cgst','sgst','igst','tds') NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, entry_date DATE NOT NULL, reference_no VARCHAR(100) NOT NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, recorded_at BIGINT NOT NULL, recorded_by BIGINT UNSIGNED NOT NULL, reversed_at BIGINT NULL, reversed_by BIGINT UNSIGNED NULL, reversal_reason VARCHAR(200) NULL, UNIQUE KEY tax_movement_request(society_id,request_key), KEY tax_movement_date(society_id,entry_date), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(recorded_by) REFERENCES chs_users(id), FOREIGN KEY(reversed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function vendor_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_vendors (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, name VARCHAR(180) NOT NULL, category VARCHAR(32) NOT NULL, contact_name VARCHAR(120) NOT NULL DEFAULT '', phone VARCHAR(32) NOT NULL DEFAULT '', email VARCHAR(254) NOT NULL DEFAULT '', address VARCHAR(500) NOT NULL DEFAULT '', gstin CHAR(15) NOT NULL DEFAULT '', pan CHAR(10) NOT NULL DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL, UNIQUE KEY vendor_name(society_id,name), UNIQUE KEY vendor_society(id,society_id), FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_vendor_contracts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, vendor_id BIGINT UNSIGNED NOT NULL, kind ENUM('service','amc','other') NOT NULL, title VARCHAR(180) NOT NULL, reference_no VARCHAR(100) NOT NULL DEFAULT '', starts_on DATE NOT NULL, ends_on DATE NOT NULL, value_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL, notes VARCHAR(500) NOT NULL DEFAULT '', request_key CHAR(32) CHARACTER SET ascii NOT NULL, created_at BIGINT NOT NULL, created_by BIGINT UNSIGNED NOT NULL, terminated_at BIGINT NULL, terminated_by BIGINT UNSIGNED NULL, termination_reason VARCHAR(200) NULL, UNIQUE KEY contract_request(society_id,request_key), UNIQUE KEY contract_society(id,society_id), KEY contract_expiry(society_id,ends_on), FOREIGN KEY(vendor_id,society_id) REFERENCES chs_vendors(id,society_id), FOREIGN KEY(created_by) REFERENCES chs_users(id), FOREIGN KEY(terminated_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_vendor_contract_docs (contract_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, mime_type VARCHAR(40) NOT NULL, file_name VARCHAR(180) NOT NULL, file_bytes MEDIUMBLOB NOT NULL, FOREIGN KEY(contract_id,society_id) REFERENCES chs_vendor_contracts(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_vendor_invoices (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, vendor_id BIGINT UNSIGNED NOT NULL, contract_id BIGINT UNSIGNED NULL, vendor_name VARCHAR(180) NOT NULL, supplier_gstin CHAR(15) NOT NULL DEFAULT '', supplier_pan CHAR(10) NOT NULL DEFAULT '', invoice_no VARCHAR(100) NOT NULL, invoice_date DATE NOT NULL, due_date DATE NOT NULL, expense_account VARCHAR(32) NOT NULL, description VARCHAR(250) NOT NULL, base_minor BIGINT UNSIGNED NOT NULL, gross_minor BIGINT UNSIGNED NOT NULL, cgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, sgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, igst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, itc_cgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, itc_sgst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, itc_igst_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, tds_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, tds_section VARCHAR(30) NOT NULL DEFAULT '', currency CHAR(3) NOT NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, recorded_at BIGINT NOT NULL, recorded_by BIGINT UNSIGNED NOT NULL, reversed_at BIGINT NULL, reversed_by BIGINT UNSIGNED NULL, reversal_reason VARCHAR(200) NULL, active_invoice_no VARCHAR(100) GENERATED ALWAYS AS (IF(reversed_at IS NULL,invoice_no,NULL)) STORED, UNIQUE KEY vendor_invoice_number(vendor_id,active_invoice_no), UNIQUE KEY vendor_invoice_request(society_id,request_key), UNIQUE KEY vendor_invoice_society(id,society_id), KEY vendor_invoice_date(society_id,invoice_date), FOREIGN KEY(vendor_id,society_id) REFERENCES chs_vendors(id,society_id), FOREIGN KEY(contract_id,society_id) REFERENCES chs_vendor_contracts(id,society_id), FOREIGN KEY(recorded_by) REFERENCES chs_users(id), FOREIGN KEY(reversed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_vendor_invoice_docs (invoice_id BIGINT UNSIGNED PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, mime_type VARCHAR(40) NOT NULL, file_name VARCHAR(180) NOT NULL, file_bytes MEDIUMBLOB NOT NULL, FOREIGN KEY(invoice_id,society_id) REFERENCES chs_vendor_invoices(id,society_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_vendor_payments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, method ENUM('cash','cheque','bank_transfer','upi') NOT NULL, reference_no VARCHAR(100) NOT NULL DEFAULT '', payment_date DATE NOT NULL, request_key CHAR(32) CHARACTER SET ascii NOT NULL, recorded_at BIGINT NOT NULL, recorded_by BIGINT UNSIGNED NOT NULL, reversed_at BIGINT NULL, reversed_by BIGINT UNSIGNED NULL, reversal_reason VARCHAR(200) NULL, UNIQUE KEY vendor_payment_request(invoice_id,request_key), KEY vendor_payments(invoice_id,society_id,reversed_at), FOREIGN KEY(invoice_id,society_id) REFERENCES chs_vendor_invoices(id,society_id), FOREIGN KEY(recorded_by) REFERENCES chs_users(id), FOREIGN KEY(reversed_by) REFERENCES chs_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function asset_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_assets (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, society_id BIGINT UNSIGNED NOT NULL,
            asset_code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, category VARCHAR(32) NOT NULL,
            location VARCHAR(150) NOT NULL, manufacturer VARCHAR(100) NOT NULL DEFAULT '', model_no VARCHAR(100) NOT NULL DEFAULT '', serial_no VARCHAR(100) NOT NULL DEFAULT '',
            purchased_on DATE NULL, warranty_until DATE NULL, status ENUM('operational','under_repair','out_of_service','retired') NOT NULL DEFAULT 'operational',
            vendor_id BIGINT UNSIGNED NULL, contract_id BIGINT UNSIGNED NULL, notes VARCHAR(500) NOT NULL DEFAULT '',
            created_at BIGINT NOT NULL, created_by BIGINT UNSIGNED NOT NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL,
            UNIQUE KEY asset_code_unique(society_id,asset_code), UNIQUE KEY asset_society(id,society_id), KEY asset_status(society_id,status), KEY asset_warranty(society_id,warranty_until),
            FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(vendor_id,society_id) REFERENCES chs_vendors(id,society_id),
            FOREIGN KEY(contract_id,society_id) REFERENCES chs_vendor_contracts(id,society_id),
            FOREIGN KEY(created_by) REFERENCES chs_users(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function society_logo_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_society_logos (
            society_id BIGINT UNSIGNED PRIMARY KEY, mime_type ENUM('image/png','image/jpeg') NOT NULL,
            file_bytes MEDIUMBLOB NOT NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL,
            FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function society_profile_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_society_profiles (
            society_id BIGINT UNSIGNED PRIMARY KEY,
            registration_number VARCHAR(120) NOT NULL DEFAULT '',
            address VARCHAR(1000) NOT NULL DEFAULT '',
            city VARCHAR(120) NOT NULL DEFAULT '',
            state VARCHAR(120) NOT NULL DEFAULT '',
            postal_code VARCHAR(20) NOT NULL DEFAULT '',
            phone VARCHAR(32) NOT NULL DEFAULT '',
            email VARCHAR(254) NOT NULL DEFAULT '',
            contact_person VARCHAR(120) NOT NULL DEFAULT '',
            updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL,
            FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(updated_by) REFERENCES chs_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}

function board_schema():array {
    return [
        "CREATE TABLE IF NOT EXISTS chs_board_members (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            society_id BIGINT UNSIGNED NOT NULL, owner_id BIGINT UNSIGNED NOT NULL,
            role ENUM('chairperson','vice_chairperson','secretary','joint_secretary','treasurer','committee_member') NOT NULL,
            office_role VARCHAR(32) GENERATED ALWAYS AS (IF(role='committee_member',NULL,role)) STORED,
            photo_jpeg MEDIUMBLOB NULL, updated_at BIGINT NOT NULL, updated_by BIGINT UNSIGNED NOT NULL,
            UNIQUE KEY board_owner(society_id,owner_id), UNIQUE KEY board_office(society_id,office_role),
            FOREIGN KEY(society_id) REFERENCES chs_societies(id), FOREIGN KEY(owner_id) REFERENCES chs_flat_owners(id),
            FOREIGN KEY(updated_by) REFERENCES chs_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
}
