import {canAccess} from './operation-access.mjs';
import {ensureProperty,activeUnits} from './property-db.mjs';
import {propertyPage,residentsPage} from './property-views.mjs';
import {validEmail} from './security.mjs';
const now=()=>Math.floor(Date.now()/1000);
const uuid=()=>crypto.randomUUID();
const validId=v=>/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(v);
function clean(v,max,required=true){
 const s=v.trim();
 if((required&&!s)||s.length>max||/[\u0000-\u001f\u007f]/.test(s))throw new Error('invalid');
 return s;
}
function choice(v,values){if(!values.includes(v))throw new Error('invalid');return v;}
function contact(v){const s=clean(v,32,false);if(s&&!/^[+0-9() .-]{5,32}$/.test(s))throw new Error('invalid');return s;}
function areaValue(v){v=v.trim();if(!v)return null;if(!/^\d{1,7}(\.\d{1,2})?$/.test(v)||Number(v)<=0||Number(v)>1000000)throw new Error('invalid');return Number(v);}
export async function property({path,req,url,db,q,user,society,f,csrf,page,error,go}){
 if(!society||!canAccess(society,path))return error('Access denied. Select a society with the required role.',403);
 await ensureProperty(db);
 const sid=society.id,isUnit=path==='/properties',table=isUnit?'chs_units':'chs_residents';
 let message='',code=200;
 const formAction=f('action'),id=f('id');
 if(req.method==='POST'){
  if(f('society_id')!==sid)return error('Society selection changed. Reload the page.',409);
  try{
   const ts=now();
   if(['create','edit'].includes(formAction)){
    if(formAction==='edit'&&!validId(id))return error('Record not found.',404);
    let result;
    if(isUnit){
     const wing=clean(f('wing'),40,false),flat=clean(f('flat_number'),40),type=choice(f('unit_type'),['flat','shop','other']),area=areaValue(f('area_sqft'));
     if(await q('SELECT id FROM chs_units WHERE society_id=? AND wing=? COLLATE NOCASE AND flat_number=? COLLATE NOCASE AND id<>?',sid,wing,flat,formAction==='edit'?id:'').first())throw Error('duplicate');
     result=formAction==='create'?await q('INSERT INTO chs_units(id,society_id,wing,flat_number,unit_type,area_sqft,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',uuid(),sid,wing,flat,type,area,ts,ts).run():await q('UPDATE chs_units SET wing=?,flat_number=?,unit_type=?,area_sqft=?,updated_at=? WHERE id=? AND society_id=?',wing,flat,type,area,ts,id,sid).run();
    }else{
     const name=clean(f('name'),120),phone=contact(f('phone')),email=clean(f('email'),254,false).toLowerCase();if(email&&!validEmail(email))throw Error('invalid');
     result=formAction==='create'?await q('INSERT INTO chs_residents(id,society_id,name,phone,email,created_at,updated_at) VALUES(?,?,?,?,?,?,?)',uuid(),sid,name,phone,email,ts,ts).run():await q('UPDATE chs_residents SET name=?,phone=?,email=?,updated_at=? WHERE id=? AND society_id=?',name,phone,email,ts,id,sid).run();
    }
    if(!result.meta.changes)return error('Record not found.',404);
   }else if(formAction==='status'&&validId(id)){
    const status=choice(f('record_status'),['active','inactive']),field=isUnit?'unit_id':'resident_id';
    // Refuse archive when any ownership or occupancy assignment remains current.
    const r=await q('UPDATE '+table+' SET status=?,updated_at=? WHERE id=? AND society_id=? AND (?=\'active\' OR NOT EXISTS(SELECT 1 FROM chs_unit_residents WHERE society_id=? AND '+field+'=? AND ended_at IS NULL))',status,ts,id,sid,status,sid,id).run();
    if(!r.meta.changes)return error('Record not found or has current assignments. End them before deactivation.',409);
   }else if(!isUnit&&formAction==='assign'){
    const rid=f('resident_id'),uid=f('unit_id');
    if(!validId(rid)||!validId(uid))throw Error('invalid');
    const relation=choice(f('relationship'),['owner','tenant','family','other']),lives=Number(choice(f('lives_here'),['0','1']));
    const r=await q("INSERT INTO chs_unit_residents(id,society_id,unit_id,resident_id,relationship,lives_here,started_at,created_by) SELECT ?,?,?,?,?,?,?,? WHERE EXISTS(SELECT 1 FROM chs_units WHERE id=? AND society_id=? AND status='active') AND EXISTS(SELECT 1 FROM chs_residents WHERE id=? AND society_id=? AND status='active') ON CONFLICT DO NOTHING",uuid(),sid,uid,rid,relation,lives,ts,user.id,uid,sid,rid,sid).run();
    if(!r.meta.changes)return error('Select an active resident and flat in this society without an existing assignment.',409);
   }else if(!isUnit&&formAction==='end_assignment'&&validId(id)){
    const r=await q('UPDATE chs_unit_residents SET ended_at=?,ended_by=? WHERE id=? AND society_id=? AND ended_at IS NULL',ts,user.id,id,sid).run();
    if(!r.meta.changes)return error('Assignment not found or already ended.',409);
   }else return error('Invalid action.',400);
   return go(path+'?saved=1');
  }catch(e){
   if(e.message==='invalid'){message='Check required fields and valid contact, area and selection values.';code=400;}
   else if(e.message==='duplicate'||String(e.message).includes('UNIQUE constraint failed: chs_units')){message='This wing and flat number already exist.';code=409;}
   else throw e;
  }
 }
 const options=isUnit?['all','active','inactive','occupied','vacant']:['all','active','inactive'];
 const filter=options.includes(url.searchParams.get('status'))?url.searchParams.get('status'):'all';
 const search=(url.searchParams.get('q')||'').trim().slice(0,120),n=Number(url.searchParams.get('page')||1),pageNo=Number.isSafeInteger(n)&&n>0?Math.min(n,100000):1;
 const occupied="EXISTS(SELECT 1 FROM chs_unit_residents a WHERE a.society_id=t.society_id AND a.unit_id=t.id AND a.ended_at IS NULL AND a.lives_here=1)";
 const conditions={all:'1=1',active:"t.status='active'",inactive:"t.status='inactive'",occupied:"t.status='active' AND "+occupied,vacant:"t.status='active' AND NOT "+occupied};
 const cols=isUnit?'t.id,t.wing,t.flat_number,t.unit_type,t.area_sqft,t.status,'+occupied+' AS occupied,(SELECT COUNT(*) FROM chs_unit_residents a WHERE a.society_id=t.society_id AND a.unit_id=t.id AND a.ended_at IS NULL AND a.relationship=\'owner\') AS owners':'t.id,t.name,t.phone,t.email,t.status,(SELECT COUNT(*) FROM chs_unit_residents a WHERE a.society_id=t.society_id AND a.resident_id=t.id AND a.ended_at IS NULL) AS assignments';
 const fields=isUnit?['wing','flat_number','unit_type']:['name','phone','email'];
 const where='t.society_id=? AND '+conditions[filter]+' AND ('+fields.map(c=>'instr(lower(t.'+c+'),lower(?))>0').join(' OR ')+')';
 const rows=(await q('SELECT '+cols+' FROM '+table+' t WHERE '+where+' ORDER BY '+(isUnit?'t.wing,t.flat_number,t.id':'t.name,t.id')+' LIMIT 26 OFFSET ?',sid,...fields.map(()=>search),(pageNo-1)*25).all()).results;
 const count=await q('SELECT COUNT(*) AS n FROM '+table+" WHERE society_id=? AND status='active'",sid).first();
 let edit=null;
 if(req.method==='GET'&&url.searchParams.has('edit')){
  const eid=url.searchParams.get('edit');if(!validId(eid))return error('Record not found.',404);
  edit=await q('SELECT '+cols+' FROM '+table+' t WHERE t.id=? AND t.society_id=?',eid,sid).first();if(!edit)return error('Record not found.',404);
 }
 let units=[],residents=[],assignments=[],assignmentPage=1,assignmentMore=false;
 if(!isUnit){
  units=await activeUnits(q,sid);
  residents=(await q("SELECT id,name FROM chs_residents WHERE society_id=? AND status='active' ORDER BY name,id",sid).all()).results;
  const a=Number(url.searchParams.get('assign_page')||1);assignmentPage=Number.isSafeInteger(a)&&a>0?Math.min(a,100000):1;
  const aid=url.searchParams.get('resident')||'';
  if(aid&&!validId(aid))return error('Record not found.',404);
  assignments=(await q("SELECT a.id,r.name,u.wing,u.flat_number,a.relationship,a.lives_here,a.started_at,a.ended_at FROM chs_unit_residents a JOIN chs_residents r ON (r.id=a.resident_id AND r.society_id=a.society_id) JOIN chs_units u ON (u.id=a.unit_id AND u.society_id=a.society_id) WHERE a.society_id=? AND (?='' OR a.resident_id=?) ORDER BY a.ended_at IS NOT NULL,a.started_at DESC,a.id LIMIT 26 OFFSET ?",sid,aid,aid,(assignmentPage-1)*25).all()).results;
  assignmentMore=assignments.length>25;
 }
 const opts={society,csrf,rows:rows.slice(0,25),filter,search,pageNo,hasMore:rows.length>25,total:count.n,message,saved:req.method==='GET'&&url.searchParams.get('saved')==='1',edit,units,residents,assignments:assignments.slice(0,25),assignmentPage,assignmentMore,residentFilter:url.searchParams.get('resident')||''};
 return page(isUnit?'Property Management':'Resident Management',isUnit?propertyPage(opts):residentsPage(opts),code);
}
