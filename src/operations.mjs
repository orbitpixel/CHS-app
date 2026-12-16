import schema from '../migrations/0002_visitor_staff.sql';
import {visitorPage,staffPage} from './operations-views.mjs';
import {canAccess} from './operation-access.mjs';
import {ensureProperty,activeUnits,unitLabel} from './property-db.mjs';
export const purposes=['guest','delivery','service','other'];
export const staffRoles=['security','maintenance'];
const now=()=>Math.floor(Date.now()/1000);
const clean=(v,max,required=true)=>{
 const s=v.trim();
 if((required&&!s)||s.length>max||/[\u0000-\u001f\u007f]/.test(s))throw new Error('Invalid field.');
 return s;
};
const contact=v=>{const s=clean(v,32,false);if(s&&!/^[+0-9() .-]{5,32}$/.test(s))throw new Error('Invalid phone.');return s;};
const member=(v,options)=>{if(!options.includes(v))throw new Error('Invalid option.');return v;};
const idValid=v=>/^[a-f0-9-]{36}$/i.test(v);
const statements=schema.split(';').map(x=>x.trim()).filter(Boolean);
export async function ensureOperations(db){
 const tables=await db.prepare("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('chs_visits','chs_staff')").all();
 if(tables.results.length!==2)await db.batch(statements.map(sql=>db.prepare(sql)));
}
export async function operations({path,req,url,db,q,user,society,f,csrf,page,error,go}){
 if(!society||!canAccess(society,path))return error('Access denied. Select a society with the required role.',403);
 await ensureOperations(db);
 const sid=society.id,visitor=path==='/visitors';
 if(visitor)await ensureProperty(db);
 const statusOptions=visitor?['all','inside','departed']:['all','active','inactive'];
 const filter=statusOptions.includes(url.searchParams.get('status'))?url.searchParams.get('status'):'all';
 const search=(url.searchParams.get('q')||'').trim().slice(0,120);
 const n=Number(url.searchParams.get('page')||1),pageNo=Number.isSafeInteger(n)&&n>0?Math.min(n,100000):1;
 let message='',code=200;
 if(req.method==='POST'){
  // Reject a stale form if the active society changed in another browser tab.
  if(f('society_id')!==sid)return error('Society selection changed. Reload the page.',409);
  const action=f('action'),id=f('id');
  try{
   if(visitor&&action==='check_in'){
    const name=clean(f('name'),120),phone=contact(f('phone')),purpose=member(f('purpose'),purposes),visitId=crypto.randomUUID(),unitId=f('unit_id');
    if(unitId){
     const unit=await q("SELECT id,wing,flat_number FROM chs_units WHERE id=? AND society_id=? AND status='active'",unitId,sid).first();
     if(!unit)return error('Property not found or inactive.',409);
     if(f('destination').trim())return error('Choose a property or enter another destination, not both.',400);
     // Preserve destination text as a historical snapshot while retaining the unit link.
     await db.batch([
      q('INSERT INTO chs_visits(id,society_id,visitor_name,phone,destination,purpose,checked_in_at,checked_in_by) VALUES(?,?,?,?,?,?,?,?)',visitId,sid,name,phone,unitLabel(unit),purpose,now(),user.id),
      q('INSERT INTO chs_visit_units(visit_id,society_id,unit_id) VALUES(?,?,?)',visitId,sid,unit.id)]);
    }else{
     const destination=clean(f('destination'),100);
     await q('INSERT INTO chs_visits(id,society_id,visitor_name,phone,destination,purpose,checked_in_at,checked_in_by) VALUES(?,?,?,?,?,?,?,?)',visitId,sid,name,phone,destination,purpose,now(),user.id).run();
    }
   }else if(visitor&&action==='check_out'&&idValid(id)){
    const r=await q('UPDATE chs_visits SET checked_out_at=?,checked_out_by=? WHERE id=? AND society_id=? AND checked_out_at IS NULL',now(),user.id,id,sid).run();
    if(!r.meta.changes)return error('Visitor not found or already checked out.',409);
   }else if(!visitor&&['create','edit'].includes(action)){
    const name=clean(f('name'),120),phone=contact(f('phone')),role=member(f('staff_role'),staffRoles),shift=clean(f('shift'),80,false),ts=now();
    if(action==='create')await q('INSERT INTO chs_staff(id,society_id,name,phone,staff_role,shift,created_at,created_by,updated_at,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?)',crypto.randomUUID(),sid,name,phone,role,shift,ts,user.id,ts,user.id).run();
    else{
     if(!idValid(id))return error('Staff member not found.',404);
     const r=await q('UPDATE chs_staff SET name=?,phone=?,staff_role=?,shift=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',name,phone,role,shift,ts,user.id,id,sid).run();
     if(!r.meta.changes)return error('Staff member not found.',404);
    }
   }else if(!visitor&&action==='status'&&idValid(id)){
    const status=member(f('staff_status'),['active','inactive']);
    const r=await q('UPDATE chs_staff SET status=?,updated_at=?,updated_by=? WHERE id=? AND society_id=?',status,now(),user.id,id,sid).run();
    if(!r.meta.changes)return error('Staff member not found.',404);
   }else return error('Invalid action.',400);
   return go(path+'?saved=1');
  }catch(e){
   if(e.message==='Invalid field.'||e.message==='Invalid phone.'||e.message==='Invalid option.'){message='Check the required fields, phone number and selected options.';code=400;}
   else throw e;
  }
 }
 const size=25,offset=(pageNo-1)*size;
 const conditions=visitor?{all:'1=1',inside:'checked_out_at IS NULL',departed:'checked_out_at IS NOT NULL'}:{all:'1=1',active:"status='active'",inactive:"status='inactive'"};
 const table=visitor?'chs_visits':'chs_staff',columns=visitor?'id,visitor_name,phone,destination,purpose,checked_in_at,checked_out_at':'id,name,phone,staff_role,shift,status';
 const fields=visitor?['visitor_name','destination','phone']:['name','phone','staff_role','shift'];
 const where='society_id=? AND '+conditions[filter]+' AND ('+fields.map(c=>'instr(lower('+c+'),lower(?))>0').join(' OR ')+')';
 const binds=[sid,...fields.map(()=>search)];
 const order=visitor?'checked_in_at DESC,id':'name COLLATE NOCASE,id';
 const rows=(await q('SELECT '+columns+' FROM '+table+' WHERE '+where+' ORDER BY '+order+' LIMIT ? OFFSET ?',...binds,size+1,offset).all()).results;
 const total=await q('SELECT COUNT(*) AS n FROM '+table+' WHERE society_id=? AND '+conditions[visitor?'inside':'active'],sid).first();
 let edit=null;
 if(!visitor&&req.method==='GET'&&url.searchParams.has('edit')){
  const id=url.searchParams.get('edit');
  if(!idValid(id))return error('Staff member not found.',404);
  edit=await q('SELECT '+columns+' FROM chs_staff WHERE id=? AND society_id=?',id,sid).first();
  if(!edit)return error('Staff member not found.',404);
 }
 const opts={society,csrf,units:visitor?await activeUnits(q,sid):[],rows:rows.slice(0,size),filter,search,pageNo,hasMore:rows.length>size,total:total.n,message,saved:req.method==='GET'&&url.searchParams.get('saved')==='1',edit};
 return page(visitor?'Visitor Management':'Staff Management',visitor?visitorPage(opts):staffPage(opts),code);
}
