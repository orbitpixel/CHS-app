<?php
declare(strict_types=1);

function page_header(string $title, string $brand='CHS App', ?array $user=null,bool $securityMobile=false): void {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.esc($title).' | '.esc($brand).'</title><link rel="stylesheet" href="assets/bootstrap.min.css"><link rel="stylesheet" href="assets/app.css"><script defer src="assets/jquery.min.js"></script><script defer src="assets/app.js"></script></head><body class="'.($securityMobile?'security-mobile':'').'">';
    echo '<a class="visually-hidden-focusable skip" href="#main">Skip to content</a><header class="topbar"><div class="container d-flex justify-content-between align-items-center py-3"><a class="brand" href="index.php"><span class="brand-mark">CHS</span><span>'.esc($brand).'</span></a>';
    if ($user && (int)$user['is_platform_admin']===1) echo '<a class="btn btn-outline-primary btn-sm ms-auto me-3" href="admin.php">Administration</a>';
    if ($user) echo '<form action="logout.php" method="post"><input type="hidden" name="csrf" value="'.esc(csrf()).'"><button class="btn btn-outline-secondary btn-sm">Sign out</button></form>';
    echo '</div></header><main id="main" class="container py-5">';
}
function page_footer(): void { echo '</main><footer class="container text-secondary small py-4">CHS App &middot; Society management</footer></body></html>'; }
function alert_list(array $errors): void {
    if (!$errors) return;
    echo '<div class="alert alert-danger" role="alert"><ul class="mb-0">';
    foreach ($errors as $error) echo '<li>'.esc($error).'</li>';
    echo '</ul></div>';
}
