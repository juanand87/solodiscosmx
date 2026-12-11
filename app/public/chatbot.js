(() => {
    const dialog=document.querySelector('#disc-chat'), launch=document.querySelector('.disc-chat-launch');if(!dialog||!launch)return;
    const form=dialog.querySelector('form'), input=form.elements.message, results=dialog.querySelector('[data-chat-results]'), content=dialog.querySelector('.disc-chat-content');let reset=false,busy=false,choice=null;
    const el=(tag,text,className)=>{const node=document.createElement(tag);if(text!==undefined)node.textContent=text;if(className)node.className=className;return node;};
    const price=value=>'$'+new Intl.NumberFormat('es-MX',{minimumFractionDigits:2,maximumFractionDigits:2}).format(value);
    const link=(text,url)=>{const a=el('a',text);const target=new URL(url,location.origin);if(target.origin!==location.origin)throw Error('Invalid result URL');a.href=target.href;return a;};
    const scroll=()=>{content.scrollTop=content.scrollHeight;};
    const bubble=(text,role)=>{const node=el('div',undefined,`disc-chat-message disc-chat-${role}`);node.append(el('small',role==='user'?'Tú':'Asistente virtual'),el('p',text));results.append(node);return node;};
    launch.addEventListener('click',()=>{dialog.showModal();launch.setAttribute('aria-expanded','true');input.focus();});
    dialog.querySelector('[data-chat-close]').addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>{launch.setAttribute('aria-expanded','false');launch.focus();});
    dialog.querySelector('[data-chat-reset]').addEventListener('click',()=>{reset=true;choice=null;results.replaceChildren();input.value='';input.focus();});
    dialog.querySelectorAll('[data-chat-example]').forEach(button=>button.addEventListener('click',()=>{input.value=button.dataset.chatExample;form.requestSubmit();}));
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||!input.value.trim())return;busy=true;
        const message=input.value.trim(), selected=choice;choice=null;input.value='';bubble(message,'user');const reply=bubble('Un momento, estoy buscando tus discos…','assistant');scroll();results.setAttribute('aria-busy','true');dialog.querySelectorAll('button:not([data-chat-close])').forEach(b=>b.disabled=true);
        try{
            const response=await fetch(dialog.dataset.endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':dialog.dataset.csrf},body:JSON.stringify({message,reset,...(selected!==null?{choice:selected}:{})})});
            const data=await response.json();if(!response.ok)throw Error(response.status===429?'Has realizado varias consultas seguidas. Espera un momento.':data.message||'No pude completar la búsqueda.');
            reset=false;reply.querySelector('p').textContent=data.message;
            results.querySelectorAll('[data-chat-choice]').forEach(button=>button.remove());
            (data.choices||[]).forEach(option=>{const button=el('button',`${option.id+1}. ${option.label}`,'disc-chat-choice');button.type='button';button.dataset.chatChoice=option.id;button.addEventListener('click',()=>{choice=option.id;input.value=option.label;form.requestSubmit();});reply.append(button);});
            const filters=data.filters||{}, labels=[filters.format==='cd'?'CD':filters.format==='vinyl'?'Vinilo':null,({new:'Nuevo',used:'Usado',unknown:'Sin especificar'})[filters.condition],filters.max_price?'Hasta '+price(filters.max_price):null,filters.store].filter(Boolean);if(labels.length)reply.append(el('p',labels.join(' · '),'disc-chat-privacy'));
            (data.results||[]).forEach(result=>{
                const card=el('section',undefined,'disc-chat-result'), heading=el('div',undefined,'disc-chat-album');
                if(result.image){const image=el('img');try{const url=new URL(result.image);if(['https:','http:'].includes(url.protocol)){image.src=url.href;image.alt='';image.loading='lazy';image.referrerPolicy='no-referrer';image.addEventListener('error',()=>image.remove());heading.append(image);}}catch{}}
                const title=el('div');title.append(el('small',result.artist),el('strong',result.title),el('small',result.format==='cd'?'CD':'Vinilo'));heading.append(title);card.append(heading);
                result.offers.forEach(offer=>{const row=el('div',undefined,'disc-chat-offer'), name=el('div',offer.name);name.append(el('small',`${offer.best?'Mejor precio':'+ '+price(offer.difference)} · ${offer.condition}`));const a=link(price(offer.price)+' ↗',offer.url);a.target='_blank';a.rel='noopener noreferrer';row.append(name,a);card.append(row);});
                const all=link('Ver ficha y comparación →',result.url);all.className='disc-chat-all';card.append(all);reply.append(card);
            });
        }catch(error){reply.querySelector('p').textContent=error.message||'No pude completar la búsqueda. Usa el buscador del catálogo.';}
        finally{busy=false;results.setAttribute('aria-busy','false');dialog.querySelectorAll('button').forEach(b=>b.disabled=false);reply.scrollIntoView({block:'start',behavior:'instant'});}
    });
})();
