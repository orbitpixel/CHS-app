const encoder = new TextEncoder();
export const hex = b => [...new Uint8Array(b)].map(x => x.toString(16).padStart(2,'0')).join('');
export const random = () => hex(crypto.getRandomValues(new Uint8Array(32)));
export const digest = async s => hex(await crypto.subtle.digest('SHA-256',encoder.encode(s)));
export async function equal(a,b) {
  const x = await digest(a), y = await digest(b);
  let mismatch = 0;
  for (let i=0;i<x.length;i++) mismatch |= x.charCodeAt(i)^y.charCodeAt(i);
  return mismatch===0;
}
export async function keyed(pepper,value) {
  const key=await crypto.subtle.importKey('raw',encoder.encode(pepper),{name:'HMAC',hash:'SHA-256'},false,['sign']);
  return hex(await crypto.subtle.sign('HMAC',key,encoder.encode(value)));
}
export const validPassword = p => typeof p==='string' && p.length>=12 && encoder.encode(p).length<=256 && !p.includes('\0');
export const validEmail = s => typeof s==='string' && s.length<=254 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s);
export async function hashPassword(password,pepper,salt=random()) {
  const key=await crypto.subtle.importKey('raw',encoder.encode(await keyed(pepper,'password:'+password)),'PBKDF2',false,['deriveBits']);
  const bits=await crypto.subtle.deriveBits({name:'PBKDF2',hash:'SHA-256',salt:encoder.encode(salt),iterations:100000},key,256);
  return 'v1$'+salt+'$'+hex(bits);
}
export async function verifyPassword(password,pepper,hash) {
  const valid=/^v1\$[0-9a-f]{64}\$[0-9a-f]{64}$/.test(hash||'');
  const salt=valid?hash.split('$')[1]:'0'.repeat(64);
  const candidate=await hashPassword(password,pepper,salt);
  return (await equal(candidate,hash||'')) && valid;
}
export const escape = value => String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
export const currencies=['INR','USD','EUR','GBP'];
export const roles=['society_admin','treasurer','committee','resident','security','maintenance'];
export function societyValid({name,slug,timezone,currency}) {
  if(!name || name.length>180 || !/^[a-z0-9][a-z0-9_-]{0,49}$/.test(slug) || timezone.length>64 || !currencies.includes(currency)) return false;
  try { new Intl.DateTimeFormat('en',{timeZone:timezone}); return true; } catch { return false; }
}
