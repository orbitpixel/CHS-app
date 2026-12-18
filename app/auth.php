<?php
declare(strict_types=1);

function current_user(PDO $db): ?array {
    if (!isset($_SESSION['user_id'])) return null;
    $stmt = $db->prepare("SELECT u.id,u.email,u.is_platform_admin,a.generation AS staff_generation FROM chs_users u LEFT JOIN chs_staff_accounts a ON a.user_id=u.id LEFT JOIN chs_staff s ON s.id=a.staff_id WHERE u.id=? AND u.active=1 AND (a.staff_id IS NULL OR (s.status='active' AND s.staff_role='security'))");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if ($user && $user['staff_generation']!==null && (string)$user['staff_generation']!==(string)($_SESSION['staff_generation']??'')) $user=null;
    if (!$user) unset($_SESSION['user_id'], $_SESSION['society_id'], $_SESSION['staff_generation']);
    return $user ?: null;
}
// Navigation and form routes redirect expired/anonymous sessions to sign-in.
 // Private file/API routes intentionally continue to use current_user and reject access.
function require_page_user(PDO $db):array {
    $user=current_user($db);
    if($user)return $user;
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        $_SESSION['auth_notice']='Your session has ended. Changes were not saved. Please sign in again.';
    }elseif(!isset($_SESSION['auth_notice'])){
        $_SESSION['auth_notice']='Please sign in to continue.';
    }
    redirect_to('index.php');
}
function claim_login_attempt(PDO $db, array $config,string $scope='login'): bool {
    // Use the web server's peer address, never a client-supplied forwarded header.
    $key = hash_hmac('sha256', ($scope==='login'?'':$scope.':').(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $config['app_key']);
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
function valid_staff_username(string $username): bool {
    return preg_match('/^[a-z0-9][a-z0-9_.-]{2,31}$/Di',$username)===1;
}
function authenticate(PDO $db, string $identifier, string $password): ?array {
    $byEmail=str_contains($identifier,'@');
    $loginColumn=$byEmail?'u.email':'n.username';
    $stmt = $db->prepare("SELECT u.id,u.email,u.password_hash,a.generation AS staff_generation FROM chs_users u LEFT JOIN chs_staff_accounts a ON a.user_id=u.id LEFT JOIN chs_staff s ON s.id=a.staff_id LEFT JOIN chs_staff_usernames n ON n.staff_id=a.staff_id WHERE $loginColumn=? AND u.active=1 AND (a.staff_id IS NULL OR (s.status='active' AND s.staff_role='security'))");
    $stmt->execute([strtolower(trim($identifier))]);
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
    if(!session_regenerate_id(true))fail_page('Session storage unavailable.');
    $_SESSION = ['user_id'=>(int)$user['id'],'login_at'=>time(),'csrf'=>bin2hex(random_bytes(32)),'staff_generation'=>$user['staff_generation']??null];
}
function memberships(PDO $db, int $user): array {
    $stmt = $db->prepare("SELECT s.id,s.name,s.slug,s.timezone,s.currency,(l.society_id IS NOT NULL) AS has_logo,GROUP_CONCAT(r.role ORDER BY r.role SEPARATOR ',') AS roles
        FROM chs_memberships m JOIN chs_societies s ON s.id=m.society_id
        LEFT JOIN chs_membership_roles r ON r.membership_id=m.id
        LEFT JOIN chs_society_logos l ON l.society_id=s.id
        LEFT JOIN chs_staff_accounts sa ON sa.user_id=m.user_id LEFT JOIN chs_staff st ON st.id=sa.staff_id
        WHERE m.user_id=? AND m.status='active' AND s.status='active' AND (sa.staff_id IS NULL OR (st.society_id=s.id AND st.status='active' AND st.staff_role='security' AND r.role='security'))
        GROUP BY s.id,s.name,s.slug,s.timezone,s.currency,l.society_id ORDER BY s.name");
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
    return in_array('society_admin',$roles,true) || (in_array('manager',$roles,true) && in_array($page,['staff','visitors','properties','flat-owners','billing','complaints','notices','facilities','parking','finance','assets'],true)) || ($page==='visitors' && in_array('security',$roles,true));
}

function security_only(?array $society): bool {
    return can_access($society,'visitors')&&!can_access($society,'staff');
}

function has_owner_profile(PDO $db,int $uid): bool {
    $s=$db->prepare('SELECT id FROM chs_flat_owners WHERE user_id=?');$s->execute([$uid]);return (bool)$s->fetchColumn();
}
