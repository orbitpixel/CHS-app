import schema from '../migrations/0001_initial.sql';
import * as v from './views.mjs';
import {random,digest,equal,keyed,validPassword,validEmail,hashPassword,verifyPassword,societyValid,roles} from './security.mjs';
const now=()=>Math.floor(Date.now()/1000);
const statements=schema.split(';').map(s=>s.trim()).filter(Boolean);
const headers={'content-type':'text/html; charset=utf-8','cache-control':'no-store','x-content-type-options':'nosniff','referrer-policy':'same-origin','x-frame-options':'DENY','content-security-policy':"default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"};
const isSecret=x=>typeof x==='string'&&x.length>=32;
const uuid=()=>crypto.randomUUID();
const cookiePattern=/^[0-9a-f]{64}$/;
const societyValues=(f,prefix='')=>({name:f(prefix+'name').trim(),slug:f(prefix+'slug').trim(),timezone:f('timezone').trim(),currency:f('currency')});
async function handler(req,env) {
 const url=new URL(req.url),path=url.pathname,local=['localhost','127.0.0.1','[::1]'].includes(url.hostname),secure=url.protocol==='https:';
 if(!secure&&!local) return new Response('HTTPS required',{status:400});
 const prefix=secure?'__Host-':'',cookies=Object.fromEntries((req.headers.get('cookie')||'').split(';').map(s=>s.trim().split(/=(.*)/s).slice(0,2)));
 const responseCookies=[];
 const cookie=(name,value,age)=>responseCookies.push(prefix+name+'='+value+'; Path=/; HttpOnly; SameSite=Strict; Max-Age='+age+(secure?'; Secure':''));
 let csrf=cookies[prefix+'chs_csrf'];
 if(!cookiePattern.test(csrf||'')){csrf=random();cookie('chs_csrf',csrf,86400);}
 const result=(body,status=200,extra={})=>{const h=new Headers({...headers,...extra});for(const c of responseCookies)h.append('set-cookie',c);return new Response(body,{status,headers:h});};
 const go=location=>result(null,303,{location});
 const page=(title,body,status=200)=>result(v.layout(title,body,{brand,user,csrf}),status);
 const error=(message,status)=>page('Error','<div class="alert alert-danger">'+message+'</div>',status);
 let user=null,brand='CHS App';
 if(!['GET','POST'].includes(req.method))return result('Method not allowed',405,{allow:'GET, POST'});
 if(!['/','/install','/login','/logout','/admin','/select-society'].includes(path))return error('Page not found.',404);
 const db=env.DB;
 if(!db)return error('D1 database binding DB is missing.',503);
 const q=(sql,...args)=>db.prepare(sql).bind(...args);
 let f=()=>''; 
 if(req.method==='POST'){
  // A no-referrer policy can cause browsers to send Origin: null on a same-origin form.
  // Accept an opaque/missing Origin only with browser-controlled same-origin Fetch Metadata.
  // Explicit foreign origins always fail; the CSRF cookie/form check below still applies.
  const origin=req.headers.get('origin'),fetchSite=req.headers.get('sec-fetch-site');
  const sameOrigin=!fetchSite||fetchSite==='same-origin';
  const trustedOrigin=sameOrigin&&(origin===url.origin||((origin===null||origin==='null')&&fetchSite==='same-origin'));
  if(!trustedOrigin || req.headers.get('content-type')?.split(';')[0].trim().toLowerCase()!=='application/x-www-form-urlencoded')return error('Invalid form origin or format.',403);
  const length=Number(req.headers.get('content-length')||0);if(length>16384)return error('Form too large.',413);
  const reader=req.body?.getReader();let size=0,parts=[];if(reader){while(true){const {done,value}=await reader.read();if(done)break;size+=value.length;if(size>16384){await reader.cancel();return error('Form too large.',413)}parts.push(value);}}
  const bytes=new Uint8Array(size);let offset=0;for(const part of parts){bytes.set(part,offset);offset+=part.length;}
  const params=new URLSearchParams(new TextDecoder().decode(bytes));f=k=>params.get(k)||'';
  if(!cookies[prefix+'chs_csrf']||!(await equal(f('csrf'),csrf)))return error('Invalid form token. Reload the page.',403);
 }
 const table=await q("SELECT name FROM sqlite_master WHERE type='table' AND name='chs_installation'").first();
 const installed=table?await q('SELECT application_name FROM chs_installation WHERE id=1').first():null;
 const setupProblems=['CHS_SETUP_TOKEN','CHS_AUTH_PEPPER'].flatMap(name=>{
  const value=env[name];
  return isSecret(value)?[]:[name+(typeof value==='string'?' must contain at least 32 characters.':' is not available in this deployed Worker.')];
 });
 const setupReady=setupProblems.length===0;
 if(!installed){
  if(path!=='/install')return go('/install');
  if(req.method==='GET')return page('Install',v.installer(csrf,setupReady,setupProblems.join(' ')),setupReady?200:503);
  if(!setupReady)return error('Set independent installation and authentication secrets first.',503);
  if(!await equal(f('setup_token'),env.CHS_SETUP_TOKEN))return page('Install',v.installer(csrf,true,'Invalid installation token.'),403);
  const name=f('application_name').trim(),s=societyValues(f,'society_'),email=f('email').trim().toLowerCase(),pass=f('password');
  if(!name||name.length>100||!societyValid(s)||!validEmail(email)||!validPassword(pass)||pass!==f('confirm_password'))return page('Install',v.installer(csrf,true,'Check the supplied details and matching passwords (minimum 12 characters).'),400);
  const uid=uuid(),sid=uuid(),mid=uuid();
  const hashed=await hashPassword(pass,env.CHS_AUTH_PEPPER);
  try{
   await db.batch([...statements.map(sql=>db.prepare(sql)),
    q("INSERT INTO chs_installation(id,application_name) VALUES(CASE WHEN EXISTS(SELECT 1 FROM chs_users) OR EXISTS(SELECT 1 FROM chs_societies) THEN 0 ELSE 1 END,?)",name),
    q('INSERT INTO chs_users(id,email,password_hash,is_platform_admin) VALUES(?,?,?,1)',uid,email,hashed),
    q('INSERT INTO chs_societies(id,name,slug,timezone,currency) VALUES(?,?,?,?,?)',sid,s.name,s.slug,s.timezone,s.currency),
    q("INSERT INTO chs_memberships(id,user_id,society_id,status) VALUES(?,?,?,'active')",mid,uid,sid),
    q("INSERT INTO chs_membership_roles(membership_id,role) VALUES(?,'society_admin')",mid)]);
  }catch{return page('Install',v.installer(csrf,true,'Installation could not complete. If already installed, open the sign-in page.'),409);}
  return go('/?installed=1');
 }
 brand=installed.application_name;
 if(!isSecret(env.CHS_AUTH_PEPPER))return error('Authentication secret is missing. Contact the administrator.',503);
 if(path==='/install')return go('/');
 const token=cookies[prefix+'chs_session'];const tokenHash=cookiePattern.test(token||'')?await digest(token):null;
 if(tokenHash)user=await q('SELECT u.id,u.email,u.is_platform_admin,s.society_id FROM chs_sessions s JOIN chs_users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>? AND u.active=1',tokenHash,now()).first();
 if(path==='/logout'){
  if(req.method!=='POST')return error('Method not allowed.',405);
  if(tokenHash)await q('DELETE FROM chs_sessions WHERE token_hash=?',tokenHash).run();
  cookie('chs_session','',0);cookie('chs_csrf','',0);return go('/');
 }
 if(path==='/login'){
  if(req.method!=='POST'||user)return go('/');
  const email=f('email').trim().toLowerCase(),pass=f('password'),window=now()-now()%900;
  const ip=req.headers.get('CF-Connecting-IP')||'local';
  const key=await keyed(env.CHS_AUTH_PEPPER,'login-ip:'+ip);
  const attempt=await q('INSERT INTO chs_login_attempts(attempt_key,window_start,attempts) VALUES(?,?,1) ON CONFLICT(attempt_key) DO UPDATE SET attempts=CASE WHEN window_start=excluded.window_start THEN MIN(attempts+1,1000) ELSE 1 END,window_start=excluded.window_start RETURNING attempts',key,window).first();
  if(attempt.attempts>12)return page('Sign in',v.login(csrf,'Too many sign-in attempts. Try again in 15 minutes.'),429);
  const account=validEmail(email)?await q('SELECT id,password_hash,active FROM chs_users WHERE email=?',email).first():null;
  const verified=validPassword(pass)&&await verifyPassword(pass,env.CHS_AUTH_PEPPER,account?.password_hash);
  if(!account?.active||!verified)return page('Sign in',v.login(csrf,'Invalid email or password.'),401);
  const newToken=random(),hash=await digest(newToken);
  await db.batch([q('DELETE FROM chs_sessions WHERE expires_at<=?',now()),q('DELETE FROM chs_login_attempts WHERE window_start<?',window-900),q('INSERT INTO chs_sessions(token_hash,user_id,expires_at) VALUES(?,?,?)',hash,account.id,now()+43200)]);
  cookie('chs_session',newToken,43200);cookie('chs_csrf',random(),86400);return go('/');
 }
 if(!user){if(path!=='/')return error('Sign in required.',403);return page('Sign in',v.login(csrf,'',url.searchParams.get('installed')==='1'));}
 const list=async()=> (await q("SELECT s.id,s.name,s.timezone,s.currency,group_concat(r.role,', ') roles FROM chs_memberships m JOIN chs_societies s ON s.id=m.society_id LEFT JOIN chs_membership_roles r ON r.membership_id=m.id WHERE m.user_id=? AND m.status='active' AND s.status='active' GROUP BY s.id ORDER BY s.name",user.id).all()).results;
 if(path==='/select-society'){
  if(req.method!=='POST')return error('Method not allowed.',405);
  const sid=f('society_id');if(!(await list()).some(s=>s.id===sid))return error('Society access denied.',403);
  await q('UPDATE chs_sessions SET society_id=? WHERE token_hash=?',sid,tokenHash).run();return go('/');
 }
 if(path==='/admin'){
  if(!user.is_platform_admin)return error('Access denied.',403);
  let message='';
  if(req.method==='POST'){
   try{
    if(f('action')==='create_society'){
     const s=societyValues(f);if(!societyValid(s))throw Error('Invalid society details.');
     await q('INSERT INTO chs_societies(id,name,slug,timezone,currency) VALUES(?,?,?,?,?)',uuid(),s.name,s.slug,s.timezone,s.currency).run();
    }else if(f('action')==='grant_membership'){
     const email=f('email').trim().toLowerCase(),pass=f('password'),sid=f('society_id'),role=f('role');
     if(!validEmail(email)||!roles.includes(role)||!await q("SELECT id FROM chs_societies WHERE id=? AND status='active'",sid).first())throw Error('Check user, role and society.');
     const existing=await q('SELECT id,active FROM chs_users WHERE email=?',email).first();
     const uid=existing?.id||uuid(),mid=uuid(),batch=[];
     if(existing){if(!existing.active||pass)throw Error('Account inactive or password supplied for an existing user.');}
     else{if(!validPassword(pass))throw Error('New accounts require a password of at least 12 characters.');batch.push(q('INSERT INTO chs_users(id,email,password_hash) VALUES(?,?,?)',uid,email,await hashPassword(pass,env.CHS_AUTH_PEPPER)));}
     batch.push(q("INSERT INTO chs_memberships(id,user_id,society_id,status) VALUES(?,?,?,'active') ON CONFLICT(user_id,society_id) DO UPDATE SET status='active'",mid,uid,sid),q('INSERT INTO chs_membership_roles(membership_id,role) SELECT id,? FROM chs_memberships WHERE user_id=? AND society_id=? ON CONFLICT(membership_id,role) DO NOTHING',role,uid,sid));
     await db.batch(batch);
    }else throw Error('Invalid action.');
    return go('/admin?saved=1');
   }catch{message='Could not save. Check society, account, password and duplicate identifiers.';}
  }
  const societies=(await q('SELECT id,name,slug,status,currency FROM chs_societies ORDER BY name').all()).results;
  return page('Administration',v.admin(csrf,societies,message,url.searchParams.get('saved')==='1'),message?400:200);
 }
 if(req.method!=='GET')return error('Method not allowed.',405);
 return page('Dashboard',v.dashboard(user,await list(),csrf));
}
export default {async fetch(request,env){try{return await handler(request,env);}catch(e){console.error('CHS operation failed',e?.name);return new Response('Application temporarily unavailable. Check D1 binding and Worker logs.',{status:503,headers});}}};
