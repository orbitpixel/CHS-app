<?php
declare(strict_types=1);

function current_user(PDO $db): ?array {
    if (!isset($_SESSION['user_id'])) return null;
    $stmt = $db->prepare('SELECT id,email,is_platform_admin FROM chs_users WHERE id=? AND active=1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) unset($_SESSION['user_id'], $_SESSION['society_id']);
    return $user ?: null;
}
function claim_login_attempt(PDO $db, array $config): bool {
    // Use the web server's peer address, never a client-supplied forwarded header.
    $key = hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $config['app_key']);
    $now = time();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT IGNORE INTO chs_login_attempts(attempt_key,window_start,attempts) VALUES(?,?,0)');
        $stmt->execute([$key,$now]);
        $stmt = $db->prepare('SELECT window_start,attempts FROM chs_login_attempts WHERE attempt_key=? FOR UPDATE');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $start = (int)$row['window_start'];
        $count = (int)$row['attempts'];
        if ($now - $start >= 900) { $start = $now; $count = 0; }
        $allowed = $count < 10;
        if ($allowed) {
            $stmt = $db->prepare('UPDATE chs_login_attempts SET window_start=?,attempts=? WHERE attempt_key=?');
            $stmt->execute([$start,$count+1,$key]);
        }
        $db->commit();
        return $allowed;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function authenticate(PDO $db, string $email, string $password): ?array {
    $stmt = $db->prepare('SELECT id,email,password_hash FROM chs_users WHERE email=? AND active=1');
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();
    // Fixed valid bcrypt hash makes missing accounts perform comparable work.
    $hash = $user ? $user['password_hash'] : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    if (!password_verify($password, $hash) || !$user) return null;
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $stmt = $db->prepare('UPDATE chs_users SET password_hash=? WHERE id=? AND password_hash=?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT),$user['id'],$hash]);
    }
    return $user;
}
function start_login(array $user): void {
    session_regenerate_id(true);
    $_SESSION = ['user_id'=>(int)$user['id'],'login_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];
}
function memberships(PDO $db, int $user): array {
    $stmt = $db->prepare("SELECT s.id,s.name,s.slug,s.timezone,s.currency,GROUP_CONCAT(r.role ORDER BY r.role SEPARATOR ',') AS roles
        FROM chs_memberships m JOIN chs_societies s ON s.id=m.society_id
        LEFT JOIN chs_membership_roles r ON r.membership_id=m.id
        WHERE m.user_id=? AND m.status='active' AND s.status='active'
        GROUP BY s.id,s.name,s.slug,s.timezone,s.currency ORDER BY s.name");
    $stmt->execute([$user]);
    return $stmt->fetchAll();
}
function authorized_society(array $memberships, int $id): ?array {
    foreach ($memberships as $society) if ((int)$society['id'] === $id) return $society;
    return null;
}

function selected_society(PDO $db, array $user): ?array {
    $all=memberships($db,(int)$user['id']);
    return authorized_society($all,(int)($_SESSION['society_id']??0)) ?? (count($all)===1?$all[0]:null);
}
function can_access(?array $society,string $page): bool {
    if (!$society) return false;
    $roles=array_map('trim',explode(',',(string)($society['roles']??'')));
    return in_array('society_admin',$roles,true) || ($page==='visitors' && in_array('security',$roles,true));
}
