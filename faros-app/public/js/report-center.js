/* Bounded synchronous private exports; real fetch state, no fabricated progress. */
export function mount(root){
    if(root.dataset.reportDownloadsMounted)return;root.dataset.reportDownloadsMounted='true';
    let busy=false;
    root.addEventListener('click',async event=>{
        const link=event.target.closest('[data-report-download]');if(!link)return;
        event.preventDefault();if(busy)return;
        const state=root.querySelector('[data-report-download-status]');
        const links=[...root.querySelectorAll('[data-report-download]')];
        busy=true;links.forEach(a=>{a.setAttribute('aria-disabled','true');a.setAttribute('aria-busy','true');});
        state.setAttribute('role','status');state.textContent='Menyiapkan file laporan…';
        const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),45000);
        try{
            const response=await fetch(link.href,{credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{'X-Requested-With':'XMLHttpRequest'}});
            if(!response.ok||response.redirected)throw new Error(response.status===403?'Hak ekspor berubah. Muat ulang dan periksa akses.':response.status===422?'Scope laporan terlalu besar atau bukti belum lengkap. Persempit filter dan buat snapshot baru.':'File belum dapat disiapkan. Coba lagi setelah memeriksa sesi dan koneksi.');
            const type=response.headers.get('content-type')||'';
            if(!type.includes('application/pdf')&&!type.includes('spreadsheetml'))throw new Error('Respons bukan file laporan. Muat ulang sesi sebelum mencoba lagi.');
            const blob=await response.blob();const url=URL.createObjectURL(blob);
            const save=document.createElement('a');save.href=url;save.download=(response.headers.get('content-disposition')?.match(/filename="([A-Za-z0-9._-]+)"/)||[])[1]||'FAROS-report';save.click();
            setTimeout(()=>URL.revokeObjectURL(url),1000);state.textContent='File laporan siap diunduh.';
        }catch(error){state.setAttribute('role','alert');state.textContent=error.name==='AbortError'?'Permintaan terlalu lama. Persempit filter atau coba lagi.':error.message;}
        finally{clearTimeout(timer);busy=false;links.forEach(a=>{a.removeAttribute('aria-disabled');a.removeAttribute('aria-busy');});}
    });
}
