<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require APP_ROOT.'/app/auth.php';
require APP_ROOT.'/app/board-members.php';
[$config,$db]=boot();
if($_SERVER['REQUEST_METHOD']!=='GET')fail_page('Method not allowed.',405);
$user=current_user($db);if(!$user)fail_page('Access denied.',403);
[$society,$owner,$manage]=board_scope($db,$user);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id)fail_page('Photo not found.',404);
$today=board_today($society);
$row=sql($db,'SELECT b.photo_jpeg FROM chs_board_members b JOIN chs_flat_owners o ON o.id=b.owner_id AND o.society_id=b.society_id JOIN chs_units u ON u.id=o.unit_id AND u.society_id=o.society_id WHERE '.board_eligibility().' AND b.society_id=? AND b.id=?',[$today,$today,$society['id'],$id])->fetch();
if(!$row||$row['photo_jpeg']===null)fail_page('Photo not found.',404);
header('Content-Type: image/jpeg');header('Content-Disposition: inline');header('Content-Length: '.strlen($row['photo_jpeg']));echo $row['photo_jpeg'];
