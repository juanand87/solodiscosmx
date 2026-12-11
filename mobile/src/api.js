import { read,write,clientToken } from './storage';
const configured=import.meta.env.VITE_API_BASE_URL||'https://solodiscos.com.mx/api/v1/mobile';
export const base=configured.replace(/\/$/,'');
export async function api(path,query={},options={}){
  const params=new URLSearchParams(Object.entries(query).filter(([,v])=>v!==''&&v!==null&&v!==undefined)), url=base+path+(params.size?'?'+params:'');
  const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),30000);
  const cacheable=!options.method&&['/catalog','/discounts','/stores','/config'].includes(path);
  try{
    const response=await fetch(url,{...options,signal:controller.signal,credentials:'omit',headers:{Accept:'application/json','Content-Type':'application/json','X-SoloDiscos-Client':await clientToken(),...options.headers}});
    const data=await response.json().catch(()=>{const error=new Error('El servidor no devolvió una respuesta válida. Intenta de nuevo.');error.status=response.status||502;throw error;});
    if(!response.ok){const error=new Error(response.status===429?'Hay muchas consultas. Intenta de nuevo en un momento.':data.message||'No pudimos cargar la información.');error.status=response.status;throw error;}
    if(cacheable){const cache=await read('public-cache',{});delete cache[url];cache[url]={at:Date.now(),data};await write('public-cache',Object.fromEntries(Object.entries(cache).slice(-6)));}
    return {...data,offline:false};
  }catch(error){
    if(cacheable&&!error.status){const cached=(await read('public-cache',{}))[url];if(cached)return {...cached.data,offline:true,cached_at:cached.at};}
    if(error.name==='AbortError')throw new Error('La conexión está tardando. Vuelve a intentarlo.');
    if(error instanceof TypeError)throw new Error('No pudimos conectar. Comprueba internet y vuelve a intentarlo.');
    throw error;
  }finally{clearTimeout(timeout);}
}
