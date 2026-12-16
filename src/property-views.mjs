import {escape as e} from './security.mjs';
import {hidden,alert} from './views.mjs';
import {unitLabel} from './property-db.mjs';
const title=v=>v.charAt(0).toUpperCase()+v.slice(1);
const input=(name,label,value='',max=120,req=true,type='text',extra='')=>'<div class="mb-3"><label for="'+name+'" class="form-label">'+e(label)+'</label><input class="form-control" id="'+name+'" name="'+name+'" type="'+type+'" value="'+e(value??'')+'" maxlength="'+max+'"'+(req?' required':'')+' '+extra+'></div>';
const select=(name,label,values,value='',required=true)=>'<div class="mb-3"><label class="form-label" for="'+name+'">'+e(label)+'</label><select class="form-select" id="'+name+'" name="'+name+'"'+(required?' required':'')+'>'+values.map(([v,l])=>'<option value="'+e(v)+'"'+(v===value?' selected':'')+'>'+e(l)+'</option>').join('')+'</select></div>';
const choices=values=>values.map(v=>[v,title(v)]);
const tokens=(o,action,id='')=>hidden('csrf',o.csrf)+hidden('society_id',o.society.id)+hidden('action',action)+(id?hidden('id',id):'');
const button=(label,cls='btn-primary')=>'<button type="submit" class="btn '+cls+'">'+e(label)+'</button>';
const link=(url,name,cls='btn-outline-primary')=>'<a class="btn '+cls+' btn-sm" href="'+e(url)+'">'+e(name)+'</a>';
const cell=v=>'<td>'+e(v??'—')+'</td>';
const table=(columns,rows)=>rows?'<div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr>'+columns.map(v=>'<th scope="col">'+e(v)+'</th>').join('')+'</tr></thead><tbody>'+rows+'</tbody></table></div>':'<p class="text-secondary">No matching records.</p>';
const badge=(s,active)=>'<span class="badge '+(active?'text-bg-success':'text-bg-secondary')+'">'+e(s)+'</span>';
const panel=html=>'<section class="panel p-4 mb-4">'+html+'</section>';
const nav=path=>'<nav aria-label="Society navigation" class="d-flex gap-2 flex-wrap mb-4">'+link('/','← Dashboard','btn-outline-secondary')+[['/properties','Properties'],['/residents','Residents'],['/visitors','Visitors'],['/staff','Staff']].map(([p,l])=>link(p,l,path===p?'btn-primary':'btn-outline-primary')).join('')+'</nav>';
const shell=(o,path,title,desc,stat,body)=>nav(path)+'<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><p class="text-secondary small mb-1">'+e(o.society.name)+'</p><h1 class="h2 fw-bold">'+e(title)+'</h1><p class="text-secondary mb-0">'+e(desc)+'</p></div><div class="panel px-4 py-3"><span class="d-block text-secondary small">'+e(stat)+'</span><strong class="fs-3">'+e(o.total)+'</strong></div></div>'+alert(o.message)+(o.saved?'<div class="alert alert-success" role="status">Changes saved.</div>':'')+body;
const field=html=>'<div class="col-md-6 col-lg-3">'+html+'</div>';
const filters=(o,path,values)=>'<form method="get" action="'+path+'" class="row g-2 align-items-end"><div class="col-sm-7">'+input('q','Search',o.search,120,false,'search')+'</div><div class="col-sm-3">'+select('status','Status',choices(values),o.filter)+'</div><div class="col-sm-2 d-grid mb-3">'+button('Filter','btn-outline-primary')+'</div></form>';
const paging=(o,path,assignment=false)=>{
 const p=assignment?o.assignmentPage:o.pageNo,more=assignment?o.assignmentMore:o.hasMore;
 const href=n=>path+'?'+new URLSearchParams({q:o.search,status:o.filter,page:String(assignment?o.pageNo:n),...(assignment?{assign_page:String(n),resident:o.residentFilter}:{})}).toString()+(assignment?'#assignments':'');
 return '<nav aria-label="'+(assignment?'Assignment':'Directory')+' pagination" class="d-flex justify-content-between mt-3"><span class="text-secondary small">Page '+p+'</span><div class="d-flex gap-2">'+(p>1?link(href(p-1),'Previous'):'')+(more?link(href(p+1),'Next'):'')+'</div></nav>';
};
const statusButton=(o,path,r)=>'<form method="post" action="'+path+'">'+tokens(o,'status',r.id)+hidden('record_status',r.status==='active'?'inactive':'active')+button(r.status==='active'?'Deactivate':'Reactivate','btn-outline-secondary btn-sm')+'</form>';
const editButton=(path,id)=>link(path+'?edit='+encodeURIComponent(id),'Edit');
const actions=(o,path,r,extra='')=>'<td><div class="d-flex flex-wrap gap-2">'+editButton(path,r.id)+statusButton(o,path,r)+extra+'</div></td>';
export function propertyPage(o){
 const path='/properties',r=o.edit;
 const form='<h2 class="h5 fw-bold">'+(r?'Edit property':'Add property')+'</h2><form method="post" action="'+path+'">'+tokens(o,r?'edit':'create',r?.id)+'<div class="row g-2">'+field(input('wing','Wing / building (optional)',r?.wing,40,false))+field(input('flat_number','Flat / unit number',r?.flat_number,40))+field(select('unit_type','Type',choices(['flat','shop','other']),r?.unit_type||'flat'))+field(input('area_sqft','Area in sq ft (optional)',r?.area_sqft,10,false,'number','min="0.01" max="1000000" step="0.01"'))+'</div>'+button(r?'Save changes':'Add property')+(r?' '+link(path,'Cancel','btn-outline-secondary'):'')+'</form>';
 const rows=o.rows.map(x=>'<tr>'+cell(unitLabel(x))+cell(title(x.unit_type))+cell(x.area_sqft??'—')+cell(x.owners)+'<td>'+badge(x.occupied?'Occupied':'Vacant',!!x.occupied)+'</td><td>'+badge(title(x.status),x.status==='active')+'</td>'+actions(o,path,x)+'</tr>').join('');
 return shell(o,path,'Property Management','Manage wings, flat numbers and occupancy. Occupancy is calculated from current resident assignments.','Active properties',panel(form)+panel('<h2 class="h5 fw-bold">Property directory</h2>'+filters(o,path,['all','active','inactive','occupied','vacant'])+table(['Wing / Unit','Type','Area (sq ft)','Owners','Occupancy','Status','Actions'],rows)+paging(o,path)));
}
const fmt=(t,tz)=>t==null?'—':new Intl.DateTimeFormat('en-IN',{timeZone:tz,dateStyle:'medium'}).format(new Date(t*1000));
export function residentsPage(o){
 const path='/residents',r=o.edit;
 const form='<h2 class="h5 fw-bold">'+(r?'Edit resident':'Add resident')+'</h2><form method="post" action="'+path+'">'+tokens(o,r?'edit':'create',r?.id)+'<div class="row g-2">'+field(input('name','Full name',r?.name))+field(input('phone','Phone (optional)',r?.phone,32,false,'tel'))+field(input('email','Email (optional)',r?.email,254,false,'email'))+'</div>'+button(r?'Save changes':'Add resident')+(r?' '+link(path,'Cancel','btn-outline-secondary'):'')+'</form>';
 const rows=o.rows.map(x=>'<tr>'+cell(x.name)+cell(x.phone||'—')+cell(x.email||'—')+cell(x.assignments)+'<td>'+badge(title(x.status),x.status==='active')+'</td>'+actions(o,path,x,link(path+'?resident='+encodeURIComponent(x.id)+'#assignments','Assignments'))+'</tr>').join('');
 const assignForm='<h2 class="h5 fw-bold">Assign resident to property</h2>'+(!o.units.length||!o.residents.length?'<p class="text-secondary mb-0">Add an active property and resident first.</p>':'<form method="post" action="'+path+'">'+tokens(o,'assign')+'<div class="row g-2">'+field(select('resident_id','Resident',[['','Select resident'],...o.residents.map(x=>[x.id,x.name])],''))+field(select('unit_id','Property',[['','Select property'],...o.units.map(x=>[x.id,unitLabel(x)])],''))+field(select('relationship','Relationship',choices(['owner','tenant','family','other']),'owner'))+field(select('lives_here','Lives at this property?',[['1','Yes'],['0','No (ownership only)']],'1'))+'</div>'+button('Assign resident')+'</form>');
 const as=o.assignments.map(a=>'<tr>'+cell(a.name)+cell(unitLabel(a))+cell(title(a.relationship))+cell(a.lives_here?'Yes':'No')+cell(fmt(a.started_at,o.society.timezone))+cell(fmt(a.ended_at,o.society.timezone))+'<td>'+badge(a.ended_at==null?'Current':'Ended',a.ended_at==null)+'</td><td>'+(a.ended_at==null?'<form method="post" action="'+path+'">'+tokens(o,'end_assignment',a.id)+button('End assignment','btn-outline-secondary btn-sm')+'</form>':'—')+'</td></tr>').join('');
 const directory=panel('<h2 class="h5 fw-bold">Resident directory</h2>'+filters(o,path,['all','active','inactive'])+table(['Resident','Phone','Email','Current assignments','Status','Actions'],rows)+paging(o,path));
 const history='<section class="panel p-4 mb-4" id="assignments"><div class="d-flex justify-content-between align-items-center"><h2 class="h5 fw-bold">Ownership and occupancy history</h2>'+(o.residentFilter?link(path+'#assignments','Show all assignments'):'')+'</div>'+table(['Resident','Property','Relationship','Occupies','Start','End','Status','Action'],as)+paging(o,path,true)+'</section>';
 return shell(o,path,'Resident Management','Maintain resident profiles and property relationships. Profile registration does not create a login account.','Active residents',panel(form)+directory+panel(assignForm)+history);
}
