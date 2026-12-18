<?php
declare(strict_types=1);

const PROPERTY_CSV_LIMIT=1000;
const PROPERTY_CSV_BYTES=1048576;

function property_csv_headers():array {
    return ['wing','floor_no','flat_number','unit_type','area_sqft','occupancy_declaration'];
}
function property_csv_text(string $value,int $max,bool $required,string $label):string {
    $value=trim($value);
    if(($required&&$value==='')||strlen($value)>$max||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new DomainException('Invalid '.$label.'.');
    return $value;
}
function property_csv_fields(array $record):array {
    $type=strtolower(trim($record['unit_type']));
    if($type==='others')$type='other';
    if(!in_array($type,['flat','shop','other'],true))throw new DomainException('Type must be flat, shop or other.');
    $wing=property_csv_text($record['wing'],40,$type==='flat','wing');
    $flat=property_csv_text($record['flat_number'],40,true,'flat number');
    $floorRaw=trim($record['floor_no']);$floor=null;
    if($floorRaw!==''||$type==='flat'){
        $floor=filter_var($floorRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>-99,'max_range'=>999]]);
        if($floor===false)throw new DomainException('Floor must be an integer from -99 to 999 (0 = ground floor).');
    }
    $area=trim($record['area_sqft']??'');
    if($area!==''&&(!preg_match('/^\d{1,7}(\.\d{1,2})?$/D',$area)||(float)$area<=0||(float)$area>1000000))throw new DomainException('Area must be positive and at most 1,000,000 sq ft.');
    $occupancy=strtolower(trim($record['occupancy_declaration']??''));
    if($occupancy==='')$occupancy='unknown';
    if(!in_array($occupancy,['unknown','owner','tenant','family','other','vacant'],true))throw new DomainException('Invalid occupancy confirmation.');
    return ['wing'=>property_wing_aliases($wing)[0],'floor_no'=>$floor,'flat_number'=>$flat,'unit_type'=>$type,'area_sqft'=>$area===''?null:$area,'occupancy_declaration'=>$occupancy];
}
function property_csv_read(PDO $db,int $sid,array $upload):array {
    if(($upload['error']??null)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name'])||filesize($upload['tmp_name'])>PROPERTY_CSV_BYTES)throw new DomainException('Upload a CSV file up to 1 MB.');
    $stream=fopen($upload['tmp_name'],'rb');
    if(!$stream)throw new DomainException('Unable to read CSV.');
    try{
        $header=fgetcsv($stream,0,',','"','');
        if(!$header)throw new DomainException('CSV header is missing.');
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0]);
        $header=array_map(static fn($v)=>strtolower(trim((string)$v)),$header);
        if(count($header)!==count(array_unique($header))||array_diff($header,property_csv_headers())||array_diff(['wing','floor_no','flat_number','unit_type'],$header))throw new DomainException('CSV headers do not match the template. Download the template and try again.');
        $rows=[];$errors=[];$seen=[];$line=1;$count=0;
        while(($values=fgetcsv($stream,0,',','"',''))!==false){
            $line++;
            if($values===[null]||!array_filter($values,static fn($v)=>trim((string)$v)!==''))continue;
            if(++$count>PROPERTY_CSV_LIMIT)throw new DomainException('Import a maximum of 1,000 property rows at a time.');
            try{
                if(count($values)!==count($header))throw new DomainException('Wrong number of columns.');
                $record=property_csv_fields(array_combine($header,array_map('strval',$values)));
                $key=json_encode([strtolower($record['wing']),strtolower($record['flat_number'])],JSON_THROW_ON_ERROR);
                if(isset($seen[$key]))throw new DomainException('Duplicate wing and flat number in this CSV (row '.$seen[$key].').');
                $seen[$key]=$line;
                if(property_matching_units($db,$sid,$record['wing'],$record['flat_number']))throw new DomainException('Wing and flat number already exist in Property Management.');
                $rows[]=['row'=>$line,'fields'=>$record];
            }catch(DomainException $e){$errors[]='Row '.$line.': '.$e->getMessage();}
        }
        if(!$count)throw new DomainException('The CSV has no property rows.');
        return ['rows'=>$rows,'errors'=>$errors,'count'=>$count];
    }finally{fclose($stream);}
}
function property_csv_insert(PDO $db,int $sid,array $rows):int {
    if(!$rows||count($rows)>PROPERTY_CSV_LIMIT)throw new DomainException('No valid import to save.');
    $db->beginTransaction();
    try{
        property_lock_society($db,$sid);
        $ts=time();
        foreach($rows as $entry){
            $r=$entry['fields'];
            // Recheck under the same society lock used by single-property creation;
            // this also catches collation-equivalent duplicates within the file.
            if(property_matching_units($db,$sid,$r['wing'],$r['flat_number']))throw new DomainException('Row '.$entry['row'].': Wing and flat number already exist. No properties were imported.');
            sql($db,"INSERT INTO chs_units(society_id,wing,floor_no,flat_number,unit_type,area_sqft,occupancy_declaration,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,'active',?,?)",[$sid,$r['wing'],$r['floor_no'],$r['flat_number'],$r['unit_type'],$r['area_sqft'],$r['occupancy_declaration'],$ts,$ts]);
        }
        $db->commit();return count($rows);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
