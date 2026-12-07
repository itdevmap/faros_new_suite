(() => {
    const page=document.querySelector('[data-session-recovery]');
    if(!page||page.dataset.retrySafe!=='1')return;
    const status=page.querySelector('[data-busy-status]');
    const key='faros.busy-retry:'+location.pathname;
    let attempts=0,timer;
    try{const stored=JSON.parse(sessionStorage.getItem(key)||'null');if(stored&&Date.now()-stored.at<180000)attempts=stored.count;}catch{}
    const reload=()=>location.reload();
    page.querySelector('[data-busy-retry]').addEventListener('click',()=>{clearTimeout(timer);try{sessionStorage.removeItem(key);}catch{}reload();});
    page.querySelector('[data-busy-pause]').addEventListener('click',()=>{clearTimeout(timer);status.textContent='Percobaan otomatis dihentikan. Klik Coba lagi sekarang setelah proses selesai.';});
    if(attempts>=3){status.textContent='Proses masih belum tersedia. Tunggu beberapa saat, lalu klik Coba lagi sekarang.';return;}
    try{sessionStorage.setItem(key,JSON.stringify({count:attempts+1,at:Date.now()}));}catch{status.textContent='Klik Coba lagi sekarang setelah proses selesai.';return;}
    timer=setTimeout(reload,2000);
})();
