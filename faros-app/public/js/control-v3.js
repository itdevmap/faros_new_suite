/* Administration UI: all writes are authenticated CSRF forms handled by server policies. */
import { mountShell } from './v3-shell.js';
export async function mount(root){
    if(root.dataset.ready)return;root.dataset.ready='loading';
    mountShell(root);
    root.addEventListener('submit', event=>{
        const form=event.target;if(!form.matches('[data-review-change]'))return;
        const changes=[];
        form.querySelectorAll('input[type=checkbox]').forEach(e=>{const old=e.dataset.original===undefined?e.defaultChecked:e.dataset.original==='1';if(old!==e.checked)changes.push((e.checked?'Tambah: ':'Cabut: ')+e.value);});
        form.querySelectorAll('[data-original]:not([type=checkbox])').forEach(e=>{if(e.value!==e.dataset.original)changes.push(e.name+': '+e.dataset.original+' → '+e.value);});
        if(!window.confirm('Tinjau perubahan sebelum menyimpan.\n'+(changes.join('\n')||'Periksa pilihan pada form.')+'\nCompany scope tetap terpisah. Hak berlaku pada pemeriksaan server berikutnya.')){event.preventDefault();event.stopImmediatePropagation();}
    },true);
    root.addEventListener('click',event=>{
        const button=event.target.closest('button');if(!button)return;
        if(button.dataset.controlDialog){const dialog=root.querySelector('#'+CSS.escape(button.dataset.controlDialog));dialog.showModal();dialog.querySelector('input:not([type=hidden])')?.focus();}
        if(button.hasAttribute('data-control-close'))button.closest('dialog').close();
    });
    try{
        // Start recovery before chart/other module setup can fail or delay it.
        if(root.querySelector('[data-dashboard-display-pending]'))(await import('./dashboard-display.js?v=20261213-availability')).mountDashboardDisplay(root);
        if(root.querySelector('[data-bank-summary-pending]') && !root.querySelector('[data-bank-gl-pending]'))
            (await import('./bank-summary-refresh.js?v=20261213-speed')).mountBankSummary(root);
        if(root.querySelector('[data-ar-workspace]'))(await import('./ar-workspace.js')).mount(root);
        if(root.querySelector('[data-v2-reconciliation]'))(await import('./reconciliation-v2.js')).mount(root);
        if(root.querySelector('[data-live-dashboard]'))(await import('./dashboard-page.js')).mount(root);
        if(root.hasAttribute('data-sap-v3'))(await import('./sap-v3.js?v=worker-controls-20261228')).mount(root);
        const closing=root.querySelector('[data-closing]');
        if(closing)(await import(closing.dataset.closingModule)).mountClosing(root);
        else if(root.hasAttribute('data-operations-v3'))(await import('./operations-v3.js?v=20261218-inline-planning')).mount(root);
        if(root.querySelector('[data-report-center]'))(await import('./report-center.js')).mount(root);
        if(root.querySelector('[data-cash-operations]'))(await import('./wc-operations.js')).mount(root);
        root.dataset.ready='true';
    }catch{
        root.dataset.ready='error';const state=root.querySelector('[data-request-status]');state.hidden=false;state.setAttribute('role','alert');state.textContent='Komponen belum dapat dimuat. ';
        const retry=document.createElement('button');retry.type='button';retry.textContent='Muat ulang';retry.addEventListener('click',()=>location.reload());state.append(retry);
    }
}
