/* Input wiring only. All exact money, scope, capacity and approval checks run on the server. */
import {mount as mountConsolidation} from './cash-consolidation.js';
import {mount as mountArChecklist} from './ar-receipt-checklist.js';
export function mount(root){
    if(root.querySelector('[data-cash-consolidation]')){mountConsolidation(root);return;}
    mountArChecklist(root);
    const data=JSON.parse(root.querySelector('[data-cash-candidates]').textContent);
    const lines=root.querySelector('[data-cash-lines]');
    function addLine(saved){
        if(!lines||lines.children.length>=100)return;
        const index=lines.children.length;const row=document.createElement('div');row.className='cash-plan-editor';
        const field=(label,name,type='text',value='')=>{const l=document.createElement('label');l.textContent=label;const e=document.createElement('input');e.type=type;e.name=`lines[${index}][${name}]`;e.value=value;e.required=true;if(type==='hidden')l.hidden=true;l.append(e);row.append(l);return e;};
        const label=document.createElement('label');label.textContent='Invoice dari review approved';const select=document.createElement('select');select.required=true;select.dataset.cashCandidate='';const empty=document.createElement('option');empty.value='';empty.textContent='Pilih invoice';select.append(empty);
        data.candidates.forEach((c,i)=>{const option=document.createElement('option');option.value=String(i);option.textContent=`${c.module.toUpperCase()} #${c.invoice_key} · sisa ${c.open} · review #${c.reconciliation_snapshot_id.slice(0,8)}`;select.append(option);});label.append(select);row.append(label);
        const module=field('','module','hidden'),snapshot=field('','reconciliation_snapshot_id','hidden'),invoice=field('','invoice_key','hidden');
        const amount=field('Nominal rencana','amount','text',saved?.amount||'');amount.inputMode='decimal';
        const date=field('Tanggal rencana','expected_date','date',saved?.expected_date||data.week_start);
        const probability=field('Probabilitas AR (%) / AP 100%','probability','number',saved?.probability??80);probability.min='0';probability.max='100';
        const priorityLabel=document.createElement('label');priorityLabel.textContent='Prioritas';const priority=document.createElement('select');priority.name=`lines[${index}][priority]`;['High','Normal','Low'].forEach(v=>{const o=document.createElement('option');o.value=o.textContent=v;priority.append(o);});priority.value=saved?.priority||'Normal';priorityLabel.append(priority);row.append(priorityLabel);
        const apply=()=>{const c=data.candidates[select.value];module.value=c?.module||'';snapshot.value=c?.reconciliation_snapshot_id||'';invoice.value=c?.invoice_key||'';if(c?.module==='ap')probability.value='100';probability.readOnly=c?.module==='ap';};
        select.addEventListener('change',apply);
        if(saved){let found=data.candidates.findIndex(c=>c.module===saved.module&&c.invoice_key===saved.invoice_key&&c.reconciliation_snapshot_id===saved.reconciliation_snapshot_id);if(found>=0){select.value=String(found);apply();}}
        const remove=document.createElement('button');remove.type='button';remove.className='control-button';remove.textContent='Hapus baris';remove.addEventListener('click',()=>{row.remove();[...lines.children].forEach((r,i)=>r.querySelectorAll('[name]').forEach(e=>e.name=e.name.replace(/lines\[\d+\]/,`lines[${i}]`)));});row.append(remove);lines.append(row);if(!saved)select.focus();
    }
    root.querySelector('[data-cash-add-line]')?.addEventListener('click',()=>addLine());data.lines.forEach(addLine);
    root.querySelector('[data-cash-funding]')?.addEventListener('change',event=>{event.target.form.querySelector('[name=bank_account_id]').value=event.target.selectedOptions[0]?.dataset.account||'';});
    root.querySelector('[data-cash-close-kind]')?.addEventListener('change',event=>{const form=event.target.form;form.action=event.target.value;const cancelled=event.target.value.endsWith('funding_cancel');const label=form.querySelector('[data-cash-transfer-label]');label.hidden=cancelled;label.querySelector('select').disabled=cancelled;label.querySelector('select').required=!cancelled;});
}
