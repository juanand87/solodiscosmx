(() => {
    document.querySelector('[data-discogs-select-all]')?.addEventListener('change',event=>document.querySelectorAll('input[name="ids[]"]:not(:disabled)').forEach(input=>input.checked=event.target.checked));
    const status=document.querySelector('[data-discogs-status-url]');
    if(!status)return;
    let busy=false;
    setInterval(async()=>{
        if(busy||document.hidden)return;busy=true;
        try{
            const response=await fetch(status.dataset.discogsStatusUrl,{headers:{Accept:'application/json'},cache:'no-store'});
            if(!response.ok)return;
            const data=await response.json();if(!data.run)return;
            const write=(selector,value)=>{const element=document.querySelector(selector);if(element)element.textContent=value;};
            write('[data-discogs-state]',({running:'En curso',paused:'Pausado',completed:'Completado',cancelled:'Finalizado'})[data.run.status]||data.run.status);write('[data-discogs-processed]',Number(data.run.processed).toLocaleString('es-MX'));write('[data-discogs-message]',data.run.message);
            write('[data-discogs-requests]',Number(data.requests).toLocaleString('es-MX'));
            if(data.run.heartbeat_at)write('[data-discogs-heartbeat]',new Date(data.run.heartbeat_at).toLocaleString('es-MX',{timeZone:'America/Santiago'}));
            const progress=document.querySelector('[data-discogs-progress]');if(progress){progress.max=Math.max(1,data.run.total);progress.value=data.run.processed;}
        }catch{}finally{busy=false;}
    },10000);
})();

(() => {
    const panel=document.querySelector('[data-discogs-direct-panel]');
    if(!panel)return;
    const message=panel.querySelector('[data-discogs-direct-message]'), progress=panel.querySelector('[data-discogs-direct-progress]');
    const count=panel.querySelector('[data-discogs-direct-count]'), pause=panel.querySelector('[data-discogs-direct-pause]');
    const resume=panel.querySelector('[data-discogs-direct-resume]'), refresh=panel.querySelector('[data-discogs-direct-refresh]');
    const results=panel.querySelector('[data-discogs-direct-results]');
    const key=panel.dataset.storageKey||'solodiscos:discogs-direct-run', labels={confirmed:'Identificado',ambiguous:'Ambiguo',not_found:'Sin coincidencia',error:'Con error',changed:'Origen modificado',skipped:'Omitido',reverted:'Revertido'};
    let run=null, active=false, busy=false, timer;
    const url=(template,id,action='')=>template.replace('__RUN__',String(id)).replace('__ACTION__',action);
    const stored=()=>{try{return sessionStorage.getItem(key);}catch{return null;}};
    const save=id=>{try{sessionStorage.setItem(key,String(id));}catch{}};
    const forget=()=>{try{sessionStorage.removeItem(key);}catch{}};
    const token=()=>document.querySelector('input[name="_token"]')?.value||'';
    async function request(address,body){
        const response=await fetch(address,{method:body?'POST':'GET',body,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
        const data=await response.json().catch(()=>({}));
        if(!response.ok){const validation=Object.values(data.errors||{}).flat()[0];throw new Error(response.status===419?'La sesión venció. Recarga la página para continuar.':validation||data.message||'No se pudo avanzar. El progreso guardado se conserva.');}
        return data;
    }
    function paint(data){
        run=data;panel.hidden=false;progress.max=Math.max(1,Number(data.total));progress.value=Number(data.processed);
        count.textContent=`${Number(data.processed).toLocaleString('es-MX')} de ${Number(data.total).toLocaleString('es-MX')}`;
        results.replaceChildren();
        for(const result of data.results||[]){
            const li=document.createElement('li'), link=document.createElement('a'), detail=document.createElement('small');
            link.href=panel.dataset.offerTemplate.replace('__OFFER__',String(Number(result.offer_id)));
            link.textContent=`Publicación ${result.offer_id}: ${labels[result.status]||result.status}`;detail.textContent=result.reason||'';
            li.append(link,detail);results.append(li);
            const checkbox=document.querySelector(`input[name="ids[]"][value="${Number(result.offer_id)}"]`);
            if(checkbox){checkbox.checked=false;checkbox.disabled=true;const tag=checkbox.closest('tr')?.querySelector('.tag');if(tag)tag.textContent=labels[result.status]||result.status;}
        }
        message.textContent=data.busy?'Otro proceso de Discogs está terminando una consulta. Tu selección continuará cuando se libere.':data.message||'Avanzando…';
        if(['completed','cancelled'].includes(data.status)){
            active=false;forget();message.textContent=data.status==='completed'?'Selección terminada. Puedes revisar cada resultado o actualizar la página.':'Recorrido finalizado. Los resultados terminados se conservan.';
            pause.hidden=true;resume.hidden=true;refresh.hidden=false;
        }else{
            if(data.status==='paused')active=false;
            pause.hidden=!active;resume.hidden=active;refresh.hidden=false;
            if(!data.enabled){active=false;pause.hidden=true;resume.hidden=false;message.textContent='Discogs está desactivado. Actívalo en Integraciones; el avance se conserva.';}
            else if(active&&!data.busy&&Number(data.retry_after)>1)message.textContent+=` Próxima consulta en aproximadamente ${Math.ceil(data.retry_after)} segundos.`;
        }
    }
    function schedule(seconds){clearTimeout(timer);if(active)timer=setTimeout(advance,Math.max(1000,Number(seconds)*1000||1000));}
    async function advance(){
        if(!active||busy||!run)return;busy=true;
        try{
            const data=await request(url(panel.dataset.stepTemplate,run.id),new URLSearchParams({_token:token()}));
            paint(data);if(active)schedule(data.busy?Math.max(3,data.retry_after||0):data.retry_after||1);
        }catch(error){active=false;message.textContent=error.message;pause.hidden=true;resume.hidden=false;}
        finally{busy=false;}
    }
    document.querySelectorAll('[data-discogs-direct-form]').forEach(form=>form.addEventListener('submit',async event=>{
        event.preventDefault();panel.hidden=false;
        if(active||busy){message.textContent='Ya hay una selección en proceso en esta pantalla. Páusala antes de iniciar otra.';panel.scrollIntoView({block:'start'});return;}
        const body=new FormData(form);
        if(!form.hasAttribute('data-discogs-artist-form')&&!body.getAll('ids[]').length){message.textContent='Selecciona al menos una publicación pendiente.';return;}
        busy=true;const button=event.submitter;if(button)button.disabled=true;message.textContent='Preparando únicamente las publicaciones seleccionadas…';
        try{
            const data=await request(form.action,body);active=data.status==='running';save(data.id);
            history.replaceState(history.state,'',`${location.pathname}${location.search}#discogs-direct-${data.id}`);
            paint(data);panel.scrollIntoView({block:'start',behavior:'smooth'});schedule(data.retry_after||1);
        }catch(error){message.textContent=error.message;}
        finally{busy=false;if(button)button.disabled=false;}
    }));
    pause.addEventListener('click',async()=>{
        active=false;clearTimeout(timer);pause.disabled=true;message.textContent='Pausando después de la consulta en curso…';
        try{await request(url(panel.dataset.controlTemplate,run.id,'pause'),new URLSearchParams({_token:token()}));paint(await request(url(panel.dataset.statusTemplate,run.id)));message.textContent='Selección pausada. El avance está guardado.';}
        catch(error){message.textContent=error.message;pause.hidden=true;resume.hidden=false;}
        finally{pause.disabled=false;}
    });
    resume.addEventListener('click',async()=>{
        if(!run||busy)return;resume.disabled=true;
        try{
            await request(url(panel.dataset.controlTemplate,run.id,'resume'),new URLSearchParams({_token:token()}));
            const data=await request(url(panel.dataset.statusTemplate,run.id));active=data.status==='running';paint(data);schedule(data.retry_after||1);
        }catch(error){message.textContent=error.message;}finally{resume.disabled=false;}
    });
    const saved=panel.dataset.artistRun||location.hash.match(/^#discogs-direct-([1-9][0-9]*)$/)?.[1]||stored();
    if(saved&&/^[1-9][0-9]*$/.test(saved))request(url(panel.dataset.statusTemplate,saved)).then(data=>{
        if(run||busy)return;
        active=String(data.id)===panel.dataset.artistRun&&data.status==='running'&&data.enabled;
        paint(data);
        if(active){
            schedule(data.retry_after||1);
        }else if(data.enabled&&!['completed','cancelled'].includes(data.status)){
            message.textContent='Pulsa «Continuar esta selección» para retomar el análisis desde el avance guardado.';
        }
    }).catch(()=>forget());
})();
