import { useState, type FormEvent } from 'react'
import { api, ApiError } from './api'

type Details = {application_name:string; society_name:string; society_slug:string; timezone:string; currency:string; email:string; password:string; confirm_password:string}
const initial:Details = {application_name:'CHS App',society_name:'',society_slug:'',timezone:'Asia/Kolkata',currency:'INR',email:'',password:'',confirm_password:''}
const steps = ['System check','Society settings','Administrator','Complete']

export function Installer({onComplete}:{onComplete:()=>void}){
  const [step,setStep]=useState(0)
  const [token,setToken]=useState('')
  const [details,setDetails]=useState<Details>(initial)
  const [busy,setBusy]=useState(false)
  const [error,setError]=useState('')
  const [fieldErrors,setFieldErrors]=useState<Record<string,{message:string}[]>>({})
  const update=(key:keyof Details,value:string)=>setDetails(d=>({...d,[key]:value}))
  const field=(key:keyof Details,label:string,type='text',autoComplete?:string, minLength?:number)=>
    <label className="block text-sm font-semibold">{label}<input type={type} value={details[key]} required onChange={e=>update(key,e.target.value)} autoComplete={autoComplete} minLength={minLength} aria-invalid={!!fieldErrors[key]} />{fieldErrors[key]?.map((e,i)=><span key={i} className="mt-1 block text-red-800">{e.message}</span>)}</label>
  async function next(e:FormEvent<HTMLFormElement>){
    e.preventDefault();setError('');setFieldErrors({});setBusy(true)
    try{
      if(step===0){await api('install/check/','POST',{}, {'X-Setup-Token':token});setStep(1)}
      else if(step===1){setStep(2)}
      else if(step===2){
        if(details.password!==details.confirm_password){setError('Passwords must match.');return}
        await api('install/complete/','POST',details,{'X-Setup-Token':token})
        setToken('');setDetails(initial);setStep(3)
      }
    }catch(e){
      if(e instanceof ApiError){
        setError(e.message)
        if(e.fieldErrors){setFieldErrors(e.fieldErrors); if(Object.keys(e.fieldErrors).some(k=>['society_name','society_slug','application_name','timezone','currency'].includes(k)))setStep(1)}
      }else setError('Setup could not connect to the server. Try again.')
    }finally{setBusy(false)}
  }
  return <section className="mx-auto max-w-3xl">
    <div className="mb-6"><h1 className="text-3xl font-bold tracking-tight">Set up CHS App</h1><p className="mt-2 text-slate-600">Configure your first housing society and administrator.</p></div>
    <ol className="mb-8 grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Installation steps">
      {steps.map((s,i)=><li key={s} aria-current={i===step?'step':undefined} className={`rounded-xl border px-3 py-3 text-sm font-semibold ${i===step?'border-teal-800 bg-teal-800 text-white':i<step?'border-teal-200 bg-teal-50 text-teal-900':'border-slate-200 bg-white text-slate-600'}`}><span className="block text-xs">{i+1}</span>{s}</li>)}
    </ol>
    <div className="panel shadow-sm">
      {error&&<div role="alert" className="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-red-800">{error}</div>}
      {step===3?<div role="status"><h2 className="text-xl font-bold">Installation complete</h2><p className="mt-3 text-slate-600">Your administrator and first society are ready. Setup is locked. Remove the setup token from your server configuration.</p><button onClick={onComplete} className="primary mt-6">Continue to sign in</button></div>:
        <form onSubmit={next} className="space-y-5">
          <h2 className="text-xl font-bold">{steps[step]}</h2>
          {step===0&&<><p className="text-slate-600">Enter the private setup token from your server configuration. The installer checks the configured database and migrations; database credentials are managed on the server.</p><label className="block text-sm font-semibold">Setup token<input type="password" autoComplete="off" required value={token} onChange={e=>setToken(e.target.value)}/></label></>}
          {step===1&&<>
            {field('application_name','Application name')}
            {field('society_name','First society name')}
            <label className="block text-sm font-semibold">Society identifier<input required pattern="[a-zA-Z0-9_-]+" maxLength={50} value={details.society_slug} onChange={e=>update('society_slug',e.target.value)}/><span className="mt-1 block text-xs font-normal text-slate-600">Letters, numbers, hyphens and underscores only.</span>{fieldErrors.society_slug?.map((e,i)=><span key={i} className="block text-red-800">{e.message}</span>)}</label>
            <div className="grid gap-4 sm:grid-cols-2">{field('timezone','Time zone')}<label className="block text-sm font-semibold">Currency<select className="mt-2 block w-full rounded-lg border border-slate-400 bg-white p-3" value={details.currency} onChange={e=>update('currency',e.target.value)}>{['INR','USD','EUR','GBP'].map(c=><option key={c}>{c}</option>)}</select></label></div>
          </>}
          {step===2&&<><p className="text-slate-600">This account is the platform super administrator and the administrator of the first society.</p>{field('email','Email address','email','username')}{field('password','Password','password','new-password',12)}{field('confirm_password','Confirm password','password','new-password',12)}<p className="text-sm text-slate-600">Use at least 12 characters. Installation can only be completed once.</p></>}
          <div className="flex items-center justify-between gap-4 border-t border-slate-200 pt-5">
            {step>0?<button type="button" className="secondary" disabled={busy} onClick={()=>{setStep(step-1);setError('')}}>Back</button>:<span/>}
            <button className="primary" disabled={busy}>{busy?'Please wait…':step===0?'Check database':step===1?'Continue':'Install CHS App'}</button>
          </div>
        </form>}
    </div>
  </section>
}
