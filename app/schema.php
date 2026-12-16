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
        "CREATE TABLE IF NOT EXISTS chs_membership_roles (membership_id BIGINT UNSIGNED NOT NULL, role ENUM('society_admin','treasurer','committee','resident','security','maintenance') NOT NULL, PRIMARY KEY(membership_id,role), FOREIGN KEY(membership_id) REFERENCES chs_memberships(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chs_login_attempts (attempt_key CHAR(64) NOT NULL PRIMARY KEY, window_start INT UNSIGNED NOT NULL, attempts INT UNSIGNED NOT NULL, KEY chs_attempt_window(window_start)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($statements as $sql) $db->exec($sql);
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
    if (!table_exists($db, 'chs_installation')) return 'CHS App';
    return (string)($db->query('SELECT application_name FROM chs_installation WHERE id=1')->fetchColumn() ?: 'CHS App');
}
