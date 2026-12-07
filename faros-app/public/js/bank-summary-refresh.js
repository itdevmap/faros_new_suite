/* Read-only bounded evidence polling. Never replays a financial POST or changes source. */
export function mountBankSummary(root) {
    const box=root.querySelector('[data-bank-summary-pending]');
    if(!box || box.dataset.polling)return;
    box.dataset.polling='true';
    const revision=box.dataset.sourceRevision;
    let attempts=0,running=false;
    const current=()=>box.isConnected && box.dataset.sourceRevision===revision && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision===revision);
    const retry=box.querySelector('[data-summary-retry]'),message=box.querySelector('[data-summary-progress]'),progress=box.querySelector('progress');
    function fail(text){if(!box.isConnected)return;message.textContent=text;progress.hidden=true;retry.hidden=false;}
    async function poll(){
        if(!current()||running)return;
        if(++attempts>30){fail('Bukti belum siap. Pastikan worker rekonsiliasi aktif, lalu coba lagi.');return;}
        running=true;
        try{
            const response=await fetch(box.dataset.summaryUrl,{headers:{Accept:'application/json'},credentials:'same-origin',signal:AbortSignal.timeout(15000)});
            if(!current())return;
            const data=await response.json();
            if(!response.ok || data.source_revision!==revision && revision)throw new Error('Sumber atau sesi berubah. Muat ulang halaman.');
            if(data.pending){setTimeout(poll,2000);return;}
            const template=document.createElement('template');template.innerHTML=data.html;
            const next=template.content.querySelector('.bank-summary-wrap');if(!next)throw new Error('Ringkasan belum tersedia.');
            box.replaceWith(next);
        }catch{fail('Ringkasan belum dapat dimuat. Periksa koneksi atau worker, lalu coba lagi.');}
        finally{running=false;}
    }
    retry.addEventListener('click',()=>{attempts=0;retry.hidden=true;progress.hidden=false;message.textContent='Menyiapkan bukti sumber…';void poll();});
    setTimeout(poll,2000);
}
