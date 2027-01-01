/* Administration UI: all writes are authenticated CSRF forms handled by server policies. */
import { mountShell } from './v3-shell.js?v=20261222-shared-period';

function mountCoaControls(root) {
    const form = root.querySelector('[data-coa-source-form]');
    if (form) {
        const source = form.elements.source_id;
        const refresh = form.querySelector('button[data-coa-refresh]');
        const update = () => { refresh.disabled = source.selectedOptions[0]?.dataset.coaCanRefresh !== '1'; };
        source.addEventListener('change', update);
        update();
    }
    root.querySelector('[data-coa-open-card]')?.showModal();

    const status = root.querySelector('[data-coa-status-url]');
    if (!status) return;
    const poll = async () => {
        if (!status.isConnected) return;
        try {
            const response = await fetch(status.dataset.coaStatusUrl, {
                headers: { Accept: 'application/json' }, cache: 'no-store',
            });
            if (response.status === 403 || response.status === 404 || response.redirected) return;
            if (response.ok) {
                const result = await response.json();
                if (status.isConnected && ['completed', 'failed'].includes(result.status)) {
                    window.location.reload();
                    return;
                }
            }
        } catch {
            // The page still offers a manual status refresh.
        }
        if (status.isConnected) window.setTimeout(poll, 5000);
    };
    window.setTimeout(poll, 3000);
}

export async function mount(root){
    if(root.dataset.ready)return;root.dataset.ready='loading';
    mountShell(root);
    mountCoaControls(root);
    root.querySelector('[data-permission-search]')?.addEventListener('input', event => {
        const term = event.target.value.trim().toLowerCase();
        root.querySelectorAll('[data-permission-row]').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(term) ? '' : 'none';
        });
    });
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
    const transfer = root.querySelector('dialog#bank-transfer');
    if (transfer && (location.hash === '#bank-transfer' || transfer.hasAttribute('data-bank-transfer-retry'))) {
        if (location.hash === '#bank-transfer') history.replaceState(history.state, '', location.pathname + location.search);
        const trigger = root.querySelector('[data-control-dialog="bank-transfer"]');
        trigger?.focus({preventScroll: true});
        trigger?.click();
    }
    try{
        // Start recovery before chart/other module setup can fail or delay it.
        if(root.querySelector('[data-dashboard-display-pending]'))(await import('./dashboard-display.js?v=20261222-summary-recovery')).mountDashboardDisplay(root);
        if(root.querySelector('[data-bank-issue-pending]'))(await import('./bank-issue-display.js?v=20261221-resume')).mountBankIssueDisplay(root);
        if(root.querySelector('[data-bank-summary-pending]') && !root.querySelector('[data-bank-gl-pending]'))
            (await import('./bank-summary-refresh.js?v=20261213-speed')).mountBankSummary(root);
        if(root.querySelector('[data-ar-workspace]'))(await import('./ar-workspace.js?v=20261221-invoice-instant')).mount(root);
        if(root.querySelector('[data-v2-reconciliation]'))(await import('./reconciliation-v2.js')).mount(root);
        if(root.querySelector('[data-live-dashboard]'))(await import('./dashboard-page.js?v=20270101-global-period')).mount(root);
        if(root.querySelector('[data-bank-page-deferred]'))(await import('./bank-page-display.js?v=20261228-display-notices')).mount(root);
        if(root.querySelector('[data-invoice-bank]'))(await import('./invoice-bank-page.js?v=20261229-resolution-cache')).mount(root);
        if(root.hasAttribute('data-sap-v3'))(await import('./sap-v3.js?v=workspace-3')).mount(root);
        const closing=root.querySelector('[data-closing]');
        if(closing)(await import(closing.dataset.closingModule)).mountClosing(root);
        else if(root.hasAttribute('data-operations-v3'))(await import('./operations-v3.js?v=20261228-progressive-bank')).mount(root);
        if(root.querySelector('[data-report-center]'))(await import('./report-center.js')).mount(root);
        if(root.querySelector('[data-cash-operations]'))(await import('./wc-operations.js')).mount(root);
        root.dataset.ready='true';
    }catch{
        root.dataset.ready='error';const state=root.querySelector('[data-request-status]');state.hidden=false;state.setAttribute('role','alert');state.textContent='Komponen belum dapat dimuat. ';
        const retry=document.createElement('button');retry.type='button';retry.textContent='Muat ulang';retry.addEventListener('click',()=>location.reload());state.append(retry);
    }
}
