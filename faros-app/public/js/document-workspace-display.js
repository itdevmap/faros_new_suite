import {createDisplayPoller} from './display-poller.js';
export function mountDocumentWorkspace(root){
    const panel=root.querySelector('[data-document-display="PREPARING"]');
    if(!panel||panel.dataset.mounted)return;panel.dataset.mounted='1';
    const href=location.href,revision=document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    createDisplayPoller({attempts:120,delay:5000,
        current:()=>panel.isConnected&&location.href===href&&revision===document.querySelector('[data-global-source]')?.dataset.sourceRevision&&!document.querySelector('#premium-shell[aria-busy="true"]'),
        read:async signal=>{
            const url=new URL(href);url.searchParams.set('display_status','1');
            const response=await fetch(url,{signal,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
            if(!response.ok||response.redirected)throw Error('display');
            const data=await response.json();if(data.status==='READY'){
                if(panel.dataset.documentRetained){
                    panel.querySelector('[data-document-display-message]').textContent='Pembaruan selesai. Muat hasil terbaru saat Anda siap memuat ulang halaman.';
                    const link=panel.querySelector('a');if(link)link.textContent='Muat hasil terbaru';
                }else{location.reload();}
                return false;
            }
            if(data.status!=='PREPARING')throw Error('preparation');return true;
        },
        failed:()=>{panel.querySelector('[data-document-display-message]').textContent='Pemeriksaan belum selesai atau koneksi terputus. Pilih Coba lagi untuk memeriksa hasil.';}
    }).start();
}
