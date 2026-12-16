import schema from '../migrations/0003_property_residents.sql';
import opsSchema from '../migrations/0002_visitor_staff.sql';
const statements=schema.split(';').map(x=>x.trim()).filter(Boolean);
export async function ensureProperty(db){
 const t=await db.prepare("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('chs_units','chs_residents','chs_unit_residents','chs_visit_units')").all();
 if(t.results.length!==4)await db.batch([...opsSchema.split(';').map(x=>x.trim()).filter(Boolean),...statements].map(sql=>db.prepare(sql)));
}
export const unitLabel=u=>(u.wing?u.wing+' / ':'')+u.flat_number;
export const activeUnits=async(q,sid)=>(await q("SELECT id,wing,flat_number FROM chs_units WHERE society_id=? AND status='active' ORDER BY wing,flat_number",sid).all()).results;
