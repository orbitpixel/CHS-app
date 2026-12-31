<?php
declare(strict_types=1);
require_once __DIR__.'/billing.php';

function admin_dashboard_data(PDO $db,array $society):array {
    $sid=(int)$society['id'];$zone=new DateTimeZone($society['timezone']);
    $day=new DateTimeImmutable('today',$zone);$start=$day->getTimestamp();$end=$day->modify('+1 day')->getTimestamp();
    $count=static fn(string $q,array $params):int=>(int)sql($db,$q,$params)->fetchColumn();
    $flats=$count("SELECT COUNT(*) FROM chs_units WHERE society_id=? AND unit_type='flat' AND status='active'",[$sid]);
    $owners=$count("SELECT COUNT(*) FROM chs_flat_owners WHERE society_id=? AND status='approved'",[$sid]);
    $pending=$count("SELECT COUNT(*) FROM chs_flat_owners WHERE society_id=? AND status='pending'",[$sid]);
    $visits=$count('SELECT COUNT(*) FROM chs_visits WHERE society_id=? AND checked_in_at>=? AND checked_in_at<?',[$sid,$start,$end]);
    $inside=$count('SELECT COUNT(*) FROM chs_visits WHERE society_id=? AND checked_out_at IS NULL',[$sid]);
    $complaints=$count("SELECT COUNT(*) FROM chs_complaints WHERE society_id=? AND status IN ('open','in_progress')",[$sid]);
    $notices=$count("SELECT COUNT(*) FROM chs_notices WHERE society_id=? AND status='published' AND starts_on<=? AND (expires_on IS NULL OR expires_on>=?)",[$sid,$day->format('Y-m-d'),$day->format('Y-m-d')]);
    $bookings=$count("SELECT COUNT(*) FROM chs_facility_bookings WHERE society_id=? AND status='pending' AND (booking_date>? OR (booking_date=? AND starts_at>?))",[$sid,$day->format('Y-m-d'),$day->format('Y-m-d'),(new DateTimeImmutable('now',$zone))->format('H:i:s')]);
    $parking=$count("SELECT COUNT(*) FROM chs_parking_claims c JOIN chs_flat_owners o ON o.id=c.owner_id AND o.society_id=c.society_id WHERE c.society_id=? AND c.status='pending' AND o.status='approved'",[$sid]);
    $assetAttention=$count("SELECT COUNT(*) FROM chs_assets WHERE society_id=? AND status IN ('under_repair','out_of_service')",[$sid]);
    $staff=$count("SELECT COUNT(*) FROM chs_staff WHERE society_id=? AND status='active'",[$sid]);
    $recent=sql($db,'SELECT visitor_name,destination,purpose,checked_in_at,checked_out_at FROM chs_visits WHERE society_id=? AND checked_in_at>=? AND checked_in_at<? ORDER BY checked_in_at DESC,id DESC LIMIT 5',[$sid,$start,$end])->fetchAll();
    $days=[];for($i=6;$i>=0;$i--){
        $d=$day->modify('-'.$i.' days');$n=$d->modify('+1 day');
        $days[]=['label'=>$d->format('D, d M'),'count'=>$count('SELECT COUNT(*) FROM chs_visits WHERE society_id=? AND checked_in_at>=? AND checked_in_at<?',[$sid,$d->getTimestamp(),$n->getTimestamp()])];
    }
    return compact('day','zone','flats','owners','pending','visits','inside','staff','complaints','notices','bookings','parking','assetAttention','recent','days');
}
function admin_metric(string $label,int $number,string $hint,string $href,string $theme):void {
    echo '<a class="dash-metric dash-'.$theme.'" href="'.esc($href).'"><span class="dash-metric-label">'.esc($label).'</span><strong data-dashboard-metric="'.esc($theme).'">'.esc(number_format($number)).'</strong><span class="dash-metric-hint">'.esc($hint).'<span aria-hidden="true">↗</span></span></a>';
}
function render_admin_dashboard(PDO $db,array $society):void {
    $m=admin_dashboard_data($db,$society);$day=$m['day'];
    ?>
    <section class="dash-welcome"><div><h1>Dashboard</h1><p><?=esc($society['name'])?></p><span class="dash-date"><?=esc($day->format('l, d F Y'))?> · <?=esc($society['timezone'])?></span></div><a class="btn dash-welcome-action" href="visitors.php">View visitor log <span aria-hidden="true">↗</span></a></section>
    <section class="dash-metric-grid" aria-label="Society overview">
    <?php
    admin_metric('Active flats',$m['flats'],can_access($society,'properties')?'Property inventory':'Owner registry',can_access($society,'properties')?'properties.php':'flat-owners.php?status=all','flats');
    admin_metric('Approved flat owners',$m['owners'],'Resident directory','flat-owners.php?status=approved','owners');
    admin_metric('Visitors today',$m['visits'],'Today’s check-ins','visitors.php','visits');
    admin_metric('Visitors inside',$m['inside'],'Open visits across dates','visitors.php?status=inside&date=all','inside');
    ?>
    </section>
    <div class="dash-content-grid society-dashboard-grid">
        <section class="dash-panel"><div class="dash-panel-heading"><div><h2>Needs attention</h2><p>Current operational queue</p></div></div><div class="dash-task-list">
        <a href="flat-owners.php?status=pending"><span><strong>Owner approvals</strong><small>Pending registrations</small></span><span class="dash-count"><?=esc($m['pending'])?></span></a>
        <a href="visitors.php?status=inside&amp;date=all"><span><strong>Open visitor entries</strong><small>Awaiting checkout</small></span><span class="dash-count"><?=esc($m['inside'])?></span></a>
        <a href="complaints.php"><span><strong>Unresolved complaints</strong><small>Open and in progress</small></span><span class="dash-count"><?=esc($m['complaints'])?></span></a>
        <a href="notices.php?status=published"><span><strong>Active announcements</strong><small>Currently visible to owners</small></span><span class="dash-count"><?=esc($m['notices'])?></span></a>
        <a href="facilities.php?status=pending"><span><strong>Facility booking requests</strong><small>Pending approval</small></span><span class="dash-count"><?=esc($m['bookings'])?></span></a>
        <a href="parking.php"><span><strong>Parking requests</strong><small>Awaiting verification</small></span><span class="dash-count"><?=esc($m['parking'])?></span></a>
        <a href="asset-register.php"><span><strong>Assets needing attention</strong><small>Under repair or out of service</small></span><span class="dash-count"><?=esc($m['assetAttention'])?></span></a>
        <a href="staff.php"><span><strong>Active staff</strong><small>Security and maintenance</small></span><span class="dash-count"><?=esc($m['staff'])?></span></a>
        </div></section>
        <section class="dash-panel"><div class="dash-panel-heading"><div><h2>Visitor activity</h2><p>Check-ins over the last 7 days</p></div></div>
        <?php $max=max(1,...array_column($m['days'],'count')); ?>
        <div class="dash-activity"><?php foreach($m['days'] as $d): ?><div class="dash-activity-row"><span><?=esc($d['label'])?></span><meter class="dash-meter" min="0" max="<?=esc($max)?>" value="<?=esc($d['count'])?>" aria-label="<?=esc($d['label'].' visitor check-ins')?>"></meter><strong><?=esc($d['count'])?></strong></div><?php endforeach ?></div></section>
        <section class="dash-panel"><div class="dash-panel-heading"><div><h2>Recent visitors</h2><p>Today’s latest check-ins</p></div><a href="visitors.php">View all <span aria-hidden="true">↗</span></a></div>
        <?php if(!$m['recent']): ?><div class="dash-empty">No visitor check-ins today.</div><?php else: ?><div class="dash-visitor-list"><?php foreach($m['recent'] as $v): ?><div class="dash-visitor"><div><strong><?=esc($v['visitor_name'])?></strong><small><?=esc($v['destination'].' · '.ucfirst($v['purpose']))?></small></div><div class="dash-visitor-meta"><strong><?=esc((new DateTimeImmutable('@'.$v['checked_in_at']))->setTimezone($m['zone'])->format('g:i A'))?></strong><span class="dash-visit-status <?= $v['checked_out_at']===null?'is-inside':'' ?>"><?= $v['checked_out_at']===null?'Inside':'Checked out' ?></span></div></div><?php endforeach ?></div><?php endif ?>
        </section>
    </div>
    <?php
}
