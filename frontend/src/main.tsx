import { StrictMode, useEffect, useState, type FormEvent } from 'react'
import { createRoot } from 'react-dom/client'
import { api, ApiError, type Society, type User } from './api'
import { Installer } from './Installer'
import './styles.css'

function App(){
  const [user,setUser]=useState<User|null>(null)
  const [societies,setSocieties]=useState<Society[]>([])
  const [selected,setSelected]=useState<Society|null>(null)
  const [email,setEmail]=useState('')
  const [password,setPassword]=useState('')
  const [busy,setBusy]=useState(true)
  const [error,setError]=useState('')
  const [brand,setBrand]=useState('CHS App')
  const [setup,setSetup]=useState<'loading'|'available'|'installed'|'disabled'|'unavailable'>('loading')
  async function loadSocieties(){
    const list=await api<Society[]>('me/societies/')
    setSocieties(list);setSelected(list.length===1?list[0]:null)
  }
  useEffect(()=>{
    let mounted=true
    async function restore(){
      try {
        const installation=await api<{state:'available'|'installed'|'disabled';application_name:string}>('install/status/')
        if(mounted){setSetup(installation.state);setBrand(installation.application_name)}
        if(installation.state==='available')return
        const profile=await api<User>('me/')
        const list=await api<Society[]>('me/societies/')
        if(mounted){setUser(profile);setSocieties(list);setSelected(list.length===1?list[0]:null)}
      } catch(e) {if(mounted && !(e instanceof ApiError && [401,403].includes(e.status))){setError('Could not connect to the server. Please try again.');setSetup(current=>current==='loading'?'unavailable':current)}}
      finally {if(mounted)setBusy(false)}
    }
    void restore();return()=>{mounted=false}
  },[])
  async function signIn(e:FormEvent<HTMLFormElement>){
    e.preventDefault();setBusy(true);setError('')
    try{const profile=await api<User>('auth/login/','POST',{email,password});setUser(profile);setPassword('');await loadSocieties()}
    catch(e){setError(e instanceof Error?e.message:'Sign-in failed.')}
    finally{setBusy(false)}
  }
  async function signOut(){
    setBusy(true);setError('')
    try{await api('auth/logout/','POST');setUser(null);setSocieties([]);setSelected(null)}
    catch(e){setError(e instanceof Error?e.message:'Sign-out failed.')}
    finally{setBusy(false)}
  }
  return <div className="min-h-screen">
    <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:bg-white focus:p-4">Skip to main content</a>
    <header className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
        <a href="/" className="flex items-center gap-3 font-bold text-slate-900"><span className="rounded-lg bg-teal-800 px-3 py-2 text-white">CHS</span> <span>{brand}</span></a>
        {user&&<button type="button" onClick={signOut} disabled={busy} className="secondary">Sign out</button>}
      </div>
    </header>
    <main id="main" className="mx-auto max-w-6xl px-6 py-12">
      {error&&<div role="alert" className="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-red-800">{error}</div>}
      {setup==='loading' ? <p role="status">Checking installation…</p> : setup==='unavailable' ? <section className="panel"><h1 className="text-xl font-bold">Installation unavailable</h1><p className="mt-2">Check the database and server migrations.</p><button className="secondary mt-4" onClick={()=>location.reload()}>Retry</button></section> : setup==='available' ? <Installer onComplete={()=>location.assign('/')}/> : !user ? <section className="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
        <h1 className="mb-2 text-2xl font-bold">Sign in</h1>{setup==='disabled'&&<p className="mb-4 rounded-lg bg-slate-100 p-3 text-sm">First installation? Configure the private setup token on your server and reload, or use the CLI administrator setup.</p>}<p className="mb-7 text-slate-600">Access your housing society workspace.</p>
        <form onSubmit={signIn} className="space-y-5">
          <label className="block text-sm font-semibold">Email address<input type="email" required autoComplete="username" value={email} onChange={e=>setEmail(e.target.value)} /></label>
          <label className="block text-sm font-semibold">Password<input type="password" required autoComplete="current-password" value={password} onChange={e=>setPassword(e.target.value)} /></label>
          <button disabled={busy} className="primary w-full">{busy?'Please wait…':'Sign in'}</button>
        </form>
      </section> : <section>
        <p className="mb-1 text-sm text-slate-500">{user.email}</p><h1 className="mb-8 text-3xl font-bold">Your societies</h1>
        {!societies.length ? <div className="panel"><h2 className="font-bold">No active memberships</h2><p className="mt-2 text-slate-600">Ask your society administrator to activate your membership.</p><button onClick={()=>void loadSocieties().catch(e=>setError(String(e)))} className="secondary mt-4">Refresh memberships</button></div> :
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{societies.map(s=><button key={s.id} onClick={()=>setSelected(s)} aria-pressed={selected?.id===s.id} className="panel text-left hover:border-teal-700 aria-pressed:border-teal-800 aria-pressed:ring-2 aria-pressed:ring-teal-100"><h2 className="text-lg font-bold">{s.name}</h2><p className="mt-2 text-sm text-slate-600">{s.roles.map(r=>r.replaceAll('_',' ')).join(', ')||'Member'}</p></button>)}</div>}
        {selected&&<div className="panel mt-8"><h2 className="text-xl font-bold">{selected.name}</h2><p className="mt-2 text-slate-600">{selected.timezone} · {selected.currency}</p><p className="mt-5 text-slate-600">Your membership is active. Society operations will be introduced in the next development phases.</p></div>}
      </section>}
    </main>
  </div>
}
createRoot(document.getElementById('root')!).render(<StrictMode><App/></StrictMode>)
