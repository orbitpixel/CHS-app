import assert from 'node:assert/strict';
const origin=process.env.CHS_TEST_URL||'http://127.0.0.1:8791';
const jar=new Map();
async function request(path,body,status) {
 const r=await fetch(origin+path,{redirect:'manual',method:body?'POST':'GET',headers:{cookie:[...jar].map(([k,v])=>k+'='+v).join('; '),...(body?{origin,'content-type':'application/x-www-form-urlencoded'}:{})},body:body?new URLSearchParams(body):undefined});
 for(const c of r.headers.getSetCookie()){const [k,v]=c.split(';')[0].split('=');if(v)jar.set(k,v);else jar.delete(k);}
 const text=await r.text();assert.equal(r.status,status,path+': '+text.slice(0,350));return {text,location:r.headers.get('location')};
}
const csrf=()=>jar.get('chs_csrf');
assert.equal((await request('/',null,303)).location,'/install');
assert.match((await request('/install',null,200)).text,/Install CHS App/);
const install={csrf:csrf(),setup_token:'0123456789abcdef0123456789abcdef',application_name:'CHS Test',society_name:'Sunrise Society',society_slug:'sunrise',timezone:'Asia/Kolkata',currency:'INR',email:'admin@example.com',password:'ExamplePass_12345',confirm_password:'ExamplePass_12345'};
await request('/install',{...install,csrf:'invalid'},403);
await request('/install',{...install,setup_token:'invalid'},403);
await request('/install',install,303);
await request('/install',null,303);
assert.match((await request('/',null,200)).text,/Sign in/);
await request('/login',{csrf:csrf(),email:install.email,password:'Incorrect12345'},401);
await request('/login',{csrf:csrf(),email:install.email,password:install.password},303);
const home=(await request('/',null,200)).text;assert.match(home,/Sunrise Society/);
const sid=home.match(/name="society_id" value="([^"]+)"/)[1];
await request('/select-society',{csrf:csrf(),society_id:'invalid'},403);
await request('/select-society',{csrf:csrf(),society_id:sid},303);
await request('/admin',{csrf:csrf(),action:'create_society',name:'Other Society',slug:'other',timezone:'Asia/Kolkata',currency:'INR'},303);
assert.doesNotMatch((await request('/',null,200)).text,/Other Society/);
await request('/admin',{csrf:csrf(),action:'grant_membership',email:'resident@example.com',password:'ResidentPass12345',society_id:sid,role:'resident'},303);
await request('/logout',{csrf:csrf()},303);
await request('/',null,200);
await request('/login',{csrf:csrf(),email:'resident@example.com',password:'ResidentPass12345'},303);
assert.match((await request('/',null,200)).text,/Sunrise Society/);
await request('/admin',null,403);
await request('/logout',{csrf:csrf()},303);
await request('/assets/bootstrap.min.css',null,200);
await request('/assets/jquery.min.js',null,200);
console.log('Worker/D1 installer, login, authorization, logout, and static asset checks passed.');
