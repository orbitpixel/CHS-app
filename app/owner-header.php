<?php
declare(strict_types=1);

/** Build an owner-only attention queue from current records, not a second ledger.
 * Every record query is constrained to the authenticated owner's society and ID.
 * The selected ID is a direct link to one matching record (oldest bill first).
 */
function owner_header_context(PDO $db,?array $owner,string $current):?array {
    if(!owner_ready($owner))return null;
    $sid=(int)$owner['society_id'];$oid=(int)$owner['id'];
    $ctx=['current'=>$current,'count'=>0,'items'=>[],'available'=>true];
    try{
        $zone=sql($db,'SELECT timezone FROM chs_societies WHERE id=?',[$sid])->fetchColumn();
        $now=new DateTimeImmutable('now',new DateTimeZone((string)$zone));
        $today=$now->format('Y-m-d');$clock=$now->format('H:i:s');
        // MySQL/MariaDB window count preserves an accurate count when displaying only one link.
        $queries=[
            ['bills','Pending maintenance bills','Review oldest unpaid bill','billing.php?id=',
                "SELECT b.id,COUNT(*) OVER() AS total FROM chs_bills b WHERE b.society_id=? AND b.owner_id=? AND b.total_minor>COALESCE((SELECT SUM(p.amount_minor) FROM chs_bill_payments p WHERE p.bill_id=b.id AND p.society_id=b.society_id AND p.reversed_at IS NULL),0) ORDER BY b.due_date,b.id LIMIT 1",[$sid,$oid]],
            ['notices','Unread notices','Read next notice','notices.php?id=',
                "SELECT n.id,COUNT(*) OVER() AS total FROM chs_notices n WHERE n.society_id=? AND n.status='published' AND n.starts_on<=? AND (n.expires_on IS NULL OR n.expires_on>=?) AND NOT EXISTS(SELECT 1 FROM chs_notice_reads r WHERE r.notice_id=n.id AND r.society_id=n.society_id AND r.owner_id=?) ORDER BY FIELD(n.priority,'urgent','important','normal'),n.starts_on DESC,n.id DESC LIMIT 1",[$sid,$today,$today,$oid]],
            ['parking','Pending parking charges','Review oldest unpaid charge','parking.php?charge=',
                "SELECT b.id,COUNT(*) OVER() AS total FROM chs_parking_charges b WHERE b.society_id=? AND b.owner_id=? AND b.total_minor>COALESCE((SELECT SUM(p.amount_minor) FROM chs_parking_payments p WHERE p.charge_id=b.id AND p.society_id=b.society_id AND p.reversed_at IS NULL),0) ORDER BY b.due_date,b.id LIMIT 1",[$sid,$oid]],
            ['complaints','Open complaints','View latest open complaint','complaints.php?id=',
                "SELECT id,COUNT(*) OVER() AS total FROM chs_complaints WHERE society_id=? AND owner_id=? AND status IN ('open','in_progress') ORDER BY updated_at DESC,id DESC LIMIT 1",[$sid,$oid]],
            ['bookings','Upcoming bookings','View next booking','facilities.php?booking=',
                "SELECT id,COUNT(*) OVER() AS total FROM chs_facility_bookings WHERE society_id=? AND owner_id=? AND status IN ('pending','approved') AND (booking_date>? OR (booking_date=? AND ends_at>?)) ORDER BY booking_date,starts_at,id LIMIT 1",[$sid,$oid,$today,$today,$clock]],
        ];
        foreach($queries as [$key,$label,$description,$href,$query,$params]){
            $row=sql($db,$query,$params)->fetch();
            if(!$row)continue;
            $count=(int)$row['total'];$ctx['count']+=$count;
            $ctx['items'][]=['key'=>$key,'label'=>$label,'description'=>$description,'href'=>$href.(int)$row['id'],'count'=>$count];
        }
    }catch(Throwable $e){
        // Do not block access to the owner's workspace if notification retrieval fails.
        error_log('CHS owner notification summary unavailable.');
        $ctx['available']=false;$ctx['count']=0;$ctx['items']=[];
    }
    return $ctx;
}

function owner_header_icon(string $name):string {
    $path=match($name){
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'bills','parking'=>'<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>',
        'notices'=>'<path d="M4 5h16v12H9l-5 4zM8 9h8M8 13h5"/>',
        'complaints'=>'<path d="M12 3 3 20h18zM12 9v4M12 16v.2"/>',
        'bookings'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M8 14h2m4 0h2"/>',
        default=>'',
    };
    return '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$path.'</svg>';
}

function render_owner_header(string $brand,?array $brandSociety,array $context):void {
    $links=['owner.php?view=dashboard'=>'Dashboard','owner.php?view=family'=>'Family','owner.php?view=vehicles'=>'Vehicles','owner.php?view=tenants'=>'Tenants','billing.php'=>'Maintenance bills','complaints.php'=>'Complaints','notices.php'=>'Notice board','board-members.php'=>'Board members','facilities.php'=>'Facility booking','parking.php'=>'My parking'];
    $count=$context['count'];
    echo '<header class="topbar owner-topbar d-print-none" data-owner-header><div class="container-fluid owner-header-inner"><div class="owner-header-row"><a class="brand owner-header-brand" href="owner.php">'.society_logo_mark($brandSociety).'<span>'.esc($brand).'</span></a>';
    echo '<div class="owner-header-actions"><details class="owner-notifications" id="owner-notifications"><summary class="owner-icon-button" aria-label="Notifications'.($context['available']?', '.esc($count).' attention items':', unavailable').'">'.owner_header_icon('bell').($count?'<span class="owner-notification-badge" data-count="'.esc($count).'" aria-hidden="true">'.esc($count>99?'99+':$count).'</span>':'').'</summary><section class="owner-notification-panel" aria-labelledby="owner-notification-title"><div class="owner-notification-heading"><h2 id="owner-notification-title">Notifications</h2>'.($context['available']?'<span class="owner-notification-total">'.esc($count).' items</span>':'').'</div>';
    if(!$context['available'])echo '<p class="owner-notification-empty">Notifications are temporarily unavailable. Reload to retry.</p>';
    elseif(!$count)echo '<p class="owner-notification-empty">You’re all caught up. No pending bills, unread notices or current updates.</p>';
    else{
        echo '<ul class="owner-notification-list">';
        foreach($context['items'] as $item)echo '<li><a href="'.esc($item['href']).'" data-notification-category="'.esc($item['key']).'" data-notification-count="'.esc($item['count']).'"><span class="owner-notification-icon">'.owner_header_icon($item['key']).'</span><span class="owner-notification-text"><strong>'.esc($item['label']).'</strong><small>'.esc($item['description']).'</small></span><span class="owner-notification-number">'.esc($item['count']).'</span></a></li>';
        echo '</ul>';
    }
    echo '</section></details><button type="button" class="owner-icon-button owner-menu-toggle" aria-label="Navigation menu" aria-controls="owner-header-nav" aria-expanded="true">'.owner_header_icon('menu').'</button><form action="logout.php" method="post"><input type="hidden" name="csrf" value="'.esc(csrf()).'"><button class="btn btn-outline-secondary owner-sign-out">Sign out</button></form></div></div>';
    echo '<nav id="owner-header-nav" aria-label="Flat owner navigation" class="owner-header-nav">';
    foreach($links as $href=>$label){$active=$href===$context['current'];echo '<a href="'.esc($href).'"'.($active?' aria-current="page" class="is-current"':'').'>'.esc($label).'</a>';}
    echo '</nav></div></header><main id="main" class="container owner-main py-4">';
}
