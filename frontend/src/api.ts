export type User = {id:string; email:string; name?:string}
export type Society = {id:string; name:string; slug:string; timezone:string; currency:string; roles:string[]}

const csrfToken = () => document.cookie.split('; ').find(c => c.startsWith('csrftoken='))?.split('=')[1] ?? ''
export class ApiError extends Error {
  constructor(public status:number, message:string, public fieldErrors?:Record<string,{message:string}[]>){super(message)}
}
export async function api<T>(path:string, method='GET', data?:unknown, extraHeaders:Record<string,string>={}):Promise<T>{
  const headers:Record<string,string> = {'Accept':'application/json',...extraHeaders}
  if(method!=='GET'){
    await fetch('/api/v1/auth/csrf/',{credentials:'same-origin'})
    headers['X-CSRFToken']=decodeURIComponent(csrfToken())
    if(data!==undefined) headers['Content-Type']='application/json'
  }
  const response=await fetch('/api/v1/'+path,{method,headers,credentials:'same-origin',body:data===undefined?undefined:JSON.stringify(data)})
  if(!response.ok) {
    const error=await response.json().catch(()=>({}))
    throw new ApiError(response.status,error.message ?? error.detail ?? 'Unable to complete the request.', error.field_errors)
  }
  return response.json() as Promise<T>
}
