export function mount(root){
    const page=root.querySelector('[data-v2-reconciliation]');if(!page||page.dataset.mounted)return;page.dataset.mounted='true';
    root.querySelector('[data-dashboard-period-open]')?.addEventListener('click',()=>{const filter=page.querySelector('#dashboard-period-details');if(filter){filter.open=true;filter.scrollIntoView({behavior:'smooth'});filter.querySelector('input[type=date]')?.focus();}});
    const revision=root.querySelector('[name=_source_revision]')?.value;
    page.querySelectorAll('[data-v2-chart-toggle]').forEach(button=>button.addEventListener('click',()=>{const panel=button.closest('[data-v2-chart-panel]');const table=button.dataset.v2ChartToggle==='table';panel.querySelector('[data-v2-chart]').hidden=table;panel.querySelector('[data-v2-chart-table]').hidden=!table;panel.querySelectorAll('[data-v2-chart-toggle]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));}));
    page.querySelectorAll('[data-batch-version]').forEach(input=>{const check=input.closest('tr').querySelector('input[type=checkbox]');input.disabled=!check.checked;check.addEventListener('change',()=>input.disabled=!check.checked);});
    page.querySelectorAll('[data-v2-run]').forEach(row=>{
        let timer;const controller=new AbortController();
        async function poll(){
            if(!row.isConnected){controller.abort();clearTimeout(timer);return;}
            try{
                const response=await fetch(row.dataset.v2Run,{headers:{Accept:'application/json'},credentials:'same-origin',signal:controller.signal});
                if(!response.ok)throw new Error('HTTP');const data=await response.json();
                if(revision&&data.source_revision&&data.source_revision!==revision)throw new Error('SOURCE');
                row.querySelector('[data-run-state]').textContent=data.status;
                const progress=row.querySelector('[data-run-progress]');progress.max=Math.max(1,data.total);progress.value=data.processed;
                row.querySelector('[data-run-count]').textContent=`${data.processed} / ${data.total}`;
                if(data.status==='failed'){row.querySelector('[data-run-message]').textContent=data.error_message||'Pencarian gagal. Periksa sumber lalu buat run baru.';return;}
                if(data.status==='completed'){
                    const cell=row.querySelector('[data-run-message]');cell.textContent='Hasil tersimpan. ';
                    const link=document.createElement('a');link.href=location.href;link.textContent='Muat hasil terbaru';link.className='control-link';cell.append(link);return;
                }
                timer=setTimeout(poll,4000);
            }catch(error){if(error.name==='AbortError')return;const cell=row.querySelector('[data-run-message]');cell.textContent='Progres belum dapat dibaca. ';const button=document.createElement('button');button.type='button';button.className='control-button';button.textContent='Coba lagi';button.addEventListener('click',()=>{cell.textContent='Memeriksa progres…';poll();},{once:true});cell.append(button);}
        }
        timer=setTimeout(poll,1200);window.addEventListener('pagehide',()=>{clearTimeout(timer);controller.abort();},{once:true});
    });
}
