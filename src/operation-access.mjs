export const membershipRoles=s=>new Set((s?.roles||'').split(',').map(x=>x.trim()));
export function canAccess(s,path){
 const roles=membershipRoles(s);
 return roles.has('society_admin')||(path==='/visitors'&&roles.has('security'));
}
export function selectedSociety(user,list){
 return list.find(s=>s.id===user.society_id)||(list.length===1?list[0]:null);
}
