export function mount(root){
    const controller=new AbortController();let timer;
    const state=root.querySelector('[data-sap-poll-state]');
    async function poll(){
        if(!root.isConnected){controller.abort();clearTimeout(timer);return;}
        const rows=[...root.querySelectorAll('[data-sap-run]')];if(!rows.length)return;
        try{
            await Promise.all(rows.map(async row=>{
                const response=await fetch(row.dataset.sapRun,{headers:{Accept:'application/json'},cache:'no-store',signal:controller.signal});
                if(!response.ok)throw new Error('status');const data=await response.json();
                row.querySelector('[data-sap-count]').textContent=data.fetched_count;
                const badge=row.querySelector('[data-sap-status]');badge.textContent=data.status;badge.className='control-pill '+(data.status==='completed'?'yes':data.status==='failed'?'no':'');
                row.querySelector('[data-sap-progress]').textContent=`${data.completed_objects}/${data.total_objects} objek`;
                row.querySelector('[data-sap-error]').textContent=data.error_message||data.error_code||'';
                if(['completed','failed'].includes(data.status))delete row.dataset.sapRun;
            }));
            state.textContent=root.querySelector('[data-sap-run]')?'Memantau progres aktual…':'Proses selesai. Hasil sesuai status server.';
        }catch(error){if(error.name==='AbortError')return;state.textContent='Status gagal dimuat. Memeriksa ulang dalam 5 detik; refresh halaman untuk mencoba sekarang.';}
        timer=setTimeout(poll,5000);
    }
    poll();
}
