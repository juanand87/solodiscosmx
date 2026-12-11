export const money=value=>'$'+new Intl.NumberFormat('es-MX',{minimumFractionDigits:2,maximumFractionDigits:2}).format(Number(value)||0);
export const formatLabel=format=>format==='cd'?'CD':'Vinilo';
export const conditionLabel=value=>({new:'Nuevo',used:'Usado',unknown:'Sin especificar'})[value]||'Cualquier condición';
export function cheapestWithTies(offers){
  const ordered=[...offers].sort((a,b)=>a.price-b.price), byStore=new Map();
  for(const offer of ordered)if(!byStore.has(offer.store))byStore.set(offer.store,offer);
  const distinct=[...byStore.values()];
  const threshold=distinct[Math.min(2,distinct.length-1)]?.price;
  return distinct.filter(o=>o.price<=threshold);
}
export function safeExternal(value){
  try{const url=new URL(value);if(url.protocol!=='https:'||url.username||url.password)return null;return url.href;}catch{return null;}
}
export function validSaved(items){
  return (Array.isArray(items)?items:[]).filter(i=>i&&typeof i==='object'&&Number.isInteger(i.id)&&i.id>0&&['cd','vinyl'].includes(i.format)&&typeof i.artist==='string'&&typeof i.title==='string').slice(0,150);
}
