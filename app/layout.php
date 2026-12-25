<?php
declare(strict_types=1);
require_once __DIR__.'/admin-shell.php';
require_once __DIR__.'/owner-header.php';

function page_header(string $title, string $brand=SNCHS_SHORT_NAME, ?array $user=null,bool $securityMobile=false,?array $notifications=null,?array $workspace=null,?array $brandSociety=null,?array $ownerHeader=null): void {
    if(defined('CHS_DEMO_MODE')&&CHS_DEMO_MODE)$brand.=' · DEMO';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.esc($title).' | '.esc($brand).'</title><link rel="stylesheet" href="assets/bootstrap.min.css"><link rel="stylesheet" href="assets/app.css"><script defer src="assets/jquery.min.js"></script><script defer src="assets/app.js"></script></head><body class="'.($securityMobile?'security-mobile':($workspace?'admin-shell':($ownerHeader?'owner-shell':''))).'"'.($user?' data-session-remaining="'.esc(session_remaining_seconds()).'"':'').'>';
    if($workspace&&!$securityMobile&&$user){
        echo '<a class="visually-hidden-focusable skip" href="#main">Skip to content</a>';
        admin_header($title,$brand,$user,$workspace);return;
    }
    if($ownerHeader&&$user&&!$securityMobile){
        echo '<a class="visually-hidden-focusable skip" href="#main">Skip to content</a>';
        render_owner_header($brand,$brandSociety,$ownerHeader);return;
    }
    echo '<a class="visually-hidden-focusable skip" href="#main">Skip to content</a><header class="topbar"><div class="container d-flex justify-content-between align-items-center py-3"><a class="brand" href="'.($securityMobile?'visitors.php':'index.php').'">'.society_logo_mark($brandSociety).'<span>'.esc($brand).'</span></a>';
    if($securityMobile&&$notifications!==null){
        echo '<details class="security-notifications"><summary class="btn btn-outline-primary btn-sm"><span>Notifications</span> <span id="visitor-notification-count" class="badge '.($notifications['count']?'text-bg-warning':'text-bg-secondary').'" aria-live="polite">'.esc($notifications['count']).'</span></summary><div class="security-notification-panel"><div id="visitor-attention" data-url="visitor-alerts.php">'.$notifications['html'].'</div><p id="visitor-alert-error" class="small text-danger px-3" role="status" hidden>Could not refresh notifications. Check your connection.</p></div></details>';
    }
    if ($user && !$securityMobile && (int)$user['is_platform_admin']===1) echo '<a class="btn btn-outline-primary btn-sm ms-auto me-3" href="admin.php">User &amp; Role Management</a>';
    if ($user) echo '<form action="logout.php" method="post"><input type="hidden" name="csrf" value="'.esc(csrf()).'"><button class="btn btn-outline-secondary btn-sm">Sign out</button></form>';
    echo '</div></header><main id="main" class="container py-5">';
}
function page_footer(bool $securityMobile=false): void { echo '</main>'.($securityMobile?'':'<footer class="container text-secondary small py-4">SNCHS &middot; Society management</footer>').'</body></html>'; }
function alert_list(array $errors): void {
    if (!$errors) return;
    echo '<div class="alert alert-danger" role="alert"><ul class="mb-0">';
    foreach ($errors as $error) echo '<li>'.esc($error).'</li>';
    echo '</ul></div>';
}

/** Navigation tabs link to PHP pages, so aria-current (not a JS tablist) is appropriate. */
function module_navigation_tabs(array $links,string $current,string $label,string $class):string {
    $html='<nav aria-label="'.esc($label).'" class="mb-4 d-print-none"><ul class="nav nav-tabs '.esc($class).'">';
    foreach($links as $href=>$title){
        $active=$current===$href;
        $html.='<li class="nav-item"><a class="nav-link'.($active?' active':'').'" href="'.esc($href).'"'.($active?' aria-current="page"':'').'>'.esc($title).'</a></li>';
    }
    return $html.'</ul></nav>';
}
function billing_navigation(string $current):string {
    return module_navigation_tabs([
        'billing.php'=>'Bills & Payments',
        'billing-settings.php'=>'Recurring billing settings',
        'billing-reports.php'=>'Billing reports',
    ],$current,'Maintenance Billing & Payments','billing-tabs');
}
