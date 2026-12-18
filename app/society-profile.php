<?php
declare(strict_types=1);

function society_profile_defaults():array {
    return ['registration_number'=>'','address'=>'','city'=>'','state'=>'','postal_code'=>'','phone'=>'','email'=>'','contact_person'=>''];
}
function society_profile(PDO $db,int $sid):array {
    $stmt=$db->prepare('SELECT registration_number,address,city,state,postal_code,phone,email,contact_person FROM chs_society_profiles WHERE society_id=?');
    $stmt->execute([$sid]);return $stmt->fetch()?:society_profile_defaults();
}
function society_profile_input():array {
    $limits=['name'=>180,'registration_number'=>120,'address'=>1000,'city'=>120,'state'=>120,'postal_code'=>20,'phone'=>32,'email'=>254,'contact_person'=>120];
    $values=[];
    foreach($limits as $key=>$max){
        // Treat missing or array inputs as invalid instead of silently erasing data.
        if(!isset($_POST[$key])||!is_string($_POST[$key]))throw new DomainException('Invalid society profile field.');
        $value=trim(post_string($key));
        if($key==='address')$value=str_replace(["\r\n","\r"],"\n",$value);
        $control=$key==='address'?'/[\x00-\x08\x0b-\x1f\x7f]/':'/[\x00-\x1f\x7f]/';
        if(strlen($value)>$max||!preg_match('//u',$value)||preg_match($control,$value))throw new DomainException('Check the length and format of your society details.');
        $values[$key]=$value;
    }
    if($values['name']==='')throw new DomainException('Enter the society name.');
    if($values['phone']!==''&&(!preg_match('/^[+0-9() .-]{5,32}$/D',$values['phone'])||strlen(preg_replace('/\D/','',$values['phone']))<5))throw new DomainException('Enter a valid society phone number.');
    if($values['email']!==''&&!filter_var($values['email'],FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid society email address.');
    return $values;
}
function society_profile_save(PDO $db,int $sid,int $uid,array $v):void {
    $db->beginTransaction();
    try{
        // Preserve the internal slug and all existing units, residents, memberships and financial records.
        $stmt=$db->prepare("SELECT id FROM chs_societies WHERE id=? AND status='active' FOR UPDATE");$stmt->execute([$sid]);
        if(!$stmt->fetchColumn())throw new DomainException('Society unavailable.');
        $stmt=$db->prepare('UPDATE chs_societies SET name=? WHERE id=?');$stmt->execute([$v['name'],$sid]);
        $stmt=$db->prepare('INSERT INTO chs_society_profiles(society_id,registration_number,address,city,state,postal_code,phone,email,contact_person,updated_at,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE registration_number=VALUES(registration_number),address=VALUES(address),city=VALUES(city),state=VALUES(state),postal_code=VALUES(postal_code),phone=VALUES(phone),email=VALUES(email),contact_person=VALUES(contact_person),updated_at=VALUES(updated_at),updated_by=VALUES(updated_by)');
        $stmt->execute([$sid,$v['registration_number'],$v['address'],$v['city'],$v['state'],$v['postal_code'],$v['phone'],$v['email'],$v['contact_person'],time(),$uid]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
