import {mountBankGlAnalysis} from './bank-gl-analysis.js';
import {mountBankGlOpening} from './bank-gl-opening.js';
import {mountWeeklyWorkspace} from './weekly-workspace.js';
import {mount as mountBankGl} from './bank-gl.js';
import {mountAllocationEditor} from './allocation-editor.js';
import {mountBankDocuments} from './bank-multiple-allocation.js';
import {mountBankWorkbench} from './bank-workbench.js';
import {mountBankWorker} from './bank-worker.js';
import {mountBankSummary} from './bank-summary-refresh.js';
import {mountReportDisplay} from './report-display.js';
import {mountDashboardDisplay} from './dashboard-display.js';
import {mountBankConsolidation} from './bank-consolidation.js';
import {mountDocumentWorkspace} from './document-workspace-display.js';

function mountStatementUpload(form) {
    const type = form.elements.document_type;
    const file = form.elements.file;
    const button = form.querySelector('button[type=submit]');
    const fields = [...form.querySelectorAll('[data-upload-kind]')];
    const cardHelp = form.querySelector('[data-card-upload-help]');
    const formats = form.querySelector('[data-upload-formats]');
    const period = form.querySelector('[data-upload-period]');

    const update = () => {
        let canUpload = false;
        for (const field of fields) {
            const select = field.querySelector('select');
            const active = field.dataset.uploadKind === type.value;
            field.hidden = !active;
            select.disabled = !active || form.dataset.operational !== '1' || select.options.length < 2;
            canUpload ||= !select.disabled;
        }
        file.disabled = button.disabled = !canUpload;
        const selectingCard = type.value === 'credit_card_statement';
        if (period) {
            period.hidden = selectingCard;
            period.querySelectorAll('input').forEach(input => { input.disabled = selectingCard || !canUpload; });
        }
        file.accept = selectingCard ? '.pdf,.csv,.xlsx' : '.pdf,.csv,.xls,.xlsx';
        formats.textContent = selectingCard ? 'PDF, CSV, atau XLSX' : 'PDF, CSV, XLS, atau XLSX';
        if (cardHelp) cardHelp.hidden = !selectingCard;
    };
    type.addEventListener('change', () => {
        file.value = '';
        form.querySelector('[data-upload-feedback]').textContent = '';
        update();
    });
    update();
}

function openGmailDetails(dialog) {
    if (!dialog || dialog.open) return;
    dialog.showModal();
    const abort = new AbortController();
    let timer;
    const pending = [...dialog.querySelectorAll('[data-gmail-document-status]')];
    dialog.addEventListener('close', () => {
        abort.abort();
        clearTimeout(timer);
    }, {once: true});

    async function refresh() {
        if (abort.signal.aborted || !dialog.isConnected || !pending.length) return;
        const batch = pending.splice(0, 8);
        await Promise.all(batch.map(async label => {
            try {
                const response = await fetch(label.dataset.gmailDocumentStatus, {
                    headers: {Accept: 'application/json'},
                    cache: 'no-store',
                    signal: AbortSignal.any([abort.signal, AbortSignal.timeout(8000)]),
                });
                if (!response.ok) return;
                const status = await response.json();
                const parser = {queued: 'Parsing dalam antrean', running: 'Sedang diparsing', completed: 'Parsing selesai', failed: 'Parsing gagal'};
                label.textContent = [status.status_label ?? status.security_label, parser[status.parser_status], status.error_message || status.parser_message]
                    .filter(Boolean).join(' · ');
                if (status.pending || status.poll || ['queued', 'running'].includes(status.parser_status)) pending.push(label);
            } catch {
                if (!abort.signal.aborted) pending.push(label);
            }
        }));
        if (pending.length && !abort.signal.aborted) timer = setTimeout(refresh, 5000);
    }
    refresh();
}

export function mount(root){
    mountDocumentWorkspace(root);
    mountBankConsolidation(root);
    mountReportDisplay(root);
    mountDashboardDisplay(root);
    root.querySelectorAll('[data-statement-upload]').forEach(mountStatementUpload);
    root.querySelectorAll('[data-gmail-dialog]').forEach(button => {
        button.addEventListener('click', () => openGmailDetails(root.querySelector('#'+CSS.escape(button.dataset.gmailDialog))));
    });
    mountWeeklyWorkspace(root);
    mountBankGlOpening(root);
    mountBankGlAnalysis(root);
    if (!root.querySelector('[data-bank-gl-pending]')) mountBankSummary(root);
    mountBankGl(root);
    mountAllocationEditor(root);
    mountBankDocuments(root);
    mountBankWorker(root);
    mountBankWorkbench(root);
    root.querySelectorAll('[data-use-bank-candidate]').forEach(button=>button.addEventListener('click',()=>{
        const documents=root.querySelector('[data-bank-document-allocation]');
        if(documents){documents.dispatchEvent(new CustomEvent('bank:use-candidate',{detail:{glKey:button.dataset.glKey}}));return;}
        const rows=root.querySelector('[data-allocation-rows]');let row=[...rows.children].find(r=>!r.querySelector('input[name$="[amount]"]').value);
        if(!row){root.querySelector('[data-add-allocation]').click();row=rows.lastElementChild;}
        row.querySelector('select').value=button.dataset.bankId;row.querySelector('input[name$="[gl_key]"]').value=button.dataset.glKey;row.querySelector('input[name$="[amount]"]').value=button.dataset.amount;row.querySelector('input[name$="[amount]"]').focus();
        rows.closest('form').dispatchEvent(new Event('allocation:changed'));
    }));
    root.querySelector('[data-add-allocation]')?.addEventListener('click',()=>{
        const rows=root.querySelector('[data-allocation-rows]');const count=rows.children.length;if(count>=100)return;
        const row=rows.firstElementChild.cloneNode(true);row.querySelectorAll('[name]').forEach(input=>{input.name=input.name.replace(/allocations\[\d+\]/,'allocations['+count+']');input.value='';});rows.append(row);row.querySelector('select')?.focus();
        rows.closest('form').dispatchEvent(new Event('allocation:changed'));
    });
    const controller=new AbortController();let timer;
    root.querySelectorAll('[data-private-pdf-image]').forEach(img=>{
        const box=img.closest('[data-private-preview]');
        const ready=()=>{box.querySelector('[data-preview-loading]').hidden=true;box.querySelector('[data-preview-error]').hidden=true;img.hidden=false;};
        const failed=()=>{box.querySelector('[data-preview-loading]').hidden=true;box.querySelector('[data-preview-error]').hidden=false;img.hidden=true;};
        img.addEventListener('load',ready);img.addEventListener('error',failed);
        if(img.complete)(img.naturalWidth?ready:failed)();
    });
    root.addEventListener('submit',event=>{
        const form=event.target.closest('[data-ops-upload]');if(!form)return;event.preventDefault();
        if(form.dataset.submitting==='true' || form.dataset.operational==='0')return;
        const button=form.querySelector('button[type=submit]'),progress=form.querySelector('[data-upload-progress]'),bar=progress.querySelector('progress'),label=progress.querySelector('span'),feedback=form.querySelector('[data-upload-feedback]');
        const payload = new FormData(form);
        const type = form.elements.document_type;
        if (type) type.disabled = true;
        form.dataset.submitting='true';button.disabled=true;button.setAttribute('aria-busy','true');progress.hidden=false;bar.value=0;label.textContent='Mengunggah…';feedback.textContent='';feedback.classList.remove('ops-form-error');
        const xhr=new XMLHttpRequest();xhr.open('POST',form.action);xhr.setRequestHeader('Accept','application/json');
        const cardTimeout = /\.pdf$/i.test(form.elements.file?.files[0]?.name ?? '') ? form.dataset.cardPdfTimeout : form.dataset.cardUploadTimeout;
        xhr.timeout = payload.get('document_type') === 'credit_card_statement' ? Number(cardTimeout) || 120000 : 120000;
        xhr.upload.onprogress=e=>{if(e.lengthComputable){bar.value=Math.round(e.loaded/e.total*100);label.textContent=bar.value+'% terkirim'+(e.loaded===e.total?' · menunggu validasi server…':'');}else{bar.removeAttribute('value');label.textContent='Mengunggah…';}};
        const reset=()=>{form.dataset.submitting='false';button.disabled=false;button.removeAttribute('aria-busy');progress.hidden=true;if(type)type.disabled=false;};
        xhr.onload=()=>{let data;try{data=JSON.parse(xhr.responseText);}catch{data={};}if(xhr.status>=200&&xhr.status<300&&data.url){feedback.textContent=data.message||(data.duplicate?'Dokumen ini sudah diterima sebelumnya.':'Dokumen tersimpan di karantina. Pemeriksaan belum selesai.');const link=document.createElement('a');link.href=data.url;link.textContent='Lihat status dokumen';link.dataset.premiumNav='';link.className='control-link';feedback.append(' ',link);bar.value=100;label.textContent='Upload diterima server';}else{feedback.textContent=data.message||'Upload gagal. Periksa akses, ukuran, dan format; lalu coba lagi.';if(data.errors)feedback.textContent+=' '+Object.values(data.errors).flat().join(' ');feedback.classList.add('ops-form-error');}reset();};
        xhr.onerror=xhr.ontimeout=()=>{feedback.textContent='Koneksi gagal atau waktu habis. Coba lagi; checksum mencegah dokumen ganda.';feedback.classList.add('ops-form-error');reset();};xhr.onabort=reset;xhr.send(payload);
    });
    function updateParsing(row,d){
        if(d.parsing_percent===undefined)return;
        row.querySelectorAll('[data-parse-progress]').forEach(box=>{
            box.querySelector('[data-parse-percent]').textContent='Parsing: '+d.parsing_percent+'%';
            const bar=box.querySelector('[data-parse-bar]');if(d.total===null&&d.parse_status!=='failed')bar.removeAttribute('value');else bar.value=d.parsing_percent;
            box.querySelector('[data-parse-count]').textContent=d.parse_status==='failed'?(d.recovery_message||'Parsing gagal; periksa alasan pada hasil dokumen'):(d.total===null?'Menunggu jumlah data diketahui':d.processed+'/'+d.total+' '+d.unit+(d.parsing_percent===99?' (finalisasi)':''));
            box.querySelector('[data-validation-percent]').textContent='Validasi: '+d.validation_percent+'%';
            box.querySelector('[data-validation-bar]').value=d.validation_percent;
            box.querySelector('[data-validation-count]').textContent=d.checks_passed+'/'+d.checks_total+' pemeriksaan wajib lulus';
            box.querySelector('[data-validation-state]').textContent=d.validation_state;
            const explanation=box.querySelector('[data-validation-explanation]');
            if(explanation){explanation.hidden=!(d.checks_passed>0);explanation.querySelector('[data-content-state]').textContent='Isi transaksi: '+(d.content_state||'Belum dinilai');explanation.querySelector('[data-period-state]').textContent='Periode laporan: '+(d.period_state||'Belum dinilai');explanation.querySelector('[data-validation-meaning]').hidden=!d.period_missing;explanation.querySelector('[data-confirm-period-link]').hidden=!d.period_missing;}

            box.querySelector('[data-submission-state]').textContent=d.submission_state;
        });
    }
    async function poll(){
        if(!root.isConnected){controller.abort();clearTimeout(timer);return;}
        const rows=[...root.querySelectorAll('[data-ops-job]')];if(!rows.length)return;
        const state=root.querySelector('[data-ops-poll-state]');
        try{await Promise.all(rows.map(async row=>{const response=await fetch(row.dataset.opsJob,{headers:{Accept:'application/json'},cache:'no-store',signal:controller.signal});if(!response.ok)throw new Error('status');const d=await response.json();updateParsing(row,d);if(row.hasAttribute('data-progress-only')){if(['completed','failed'].includes(d.status)&&!d.poll_submission)delete row.dataset.opsJob;return;}if(row.hasAttribute('data-scan-row')){row.querySelector('[data-ops-status]').textContent=d.security_label;row.querySelector('[data-ops-progress]').textContent=d.queue_status;row.querySelector('[data-ops-error]').textContent=d.error_message||'';const reason=row.querySelector('[data-scan-code]');if(reason)reason.textContent=d.reason_code||'';row.querySelector('[data-scan-start]').textContent=d.scan_started_at||'-';row.querySelector('[data-scan-finish]').textContent=d.scan_finished_at||'-';row.querySelector('[data-scan-loader]').hidden=d.security_state!=='SCANNING';row.querySelector('[data-clean-download]').hidden=d.security_state!=='CLEAN';row.querySelector('[data-parse-preview]')?.toggleAttribute('hidden',d.security_state!=='CLEAN');const retry=row.querySelector('[data-scan-retry]');if(retry)retry.hidden=!d.retry_ready;row.querySelector('[data-scan-result]').textContent=d.security_state==='CLEAN'?'Scan bersih; proses parsing terpisah.':d.security_state==='INFECTED'?'Dokumen ditolak; tidak diteruskan.':'Dokumen tetap di karantina.';row.querySelector('[data-parser-status]').textContent=d.parser_status?'Parser: '+d.parser_status+' '+(d.parser_message||''):'';if(!d.poll&&!['queued','running'].includes(d.parser_status)&&!d.poll_submission)delete row.dataset.opsJob;return;}row.querySelector('[data-ops-status]').textContent=({quarantined:'Karantina',ready:'Siap diparsing',rejected:'Ditolak',queued:'Mengantre',running:'Diproses',completed:'Selesai',failed:'Gagal'})[d.status]||d.status;row.querySelector('[data-ops-progress]').textContent=d.pages_done!==undefined?d.pages_done+' / '+(d.pages_total??'belum tersedia')+' halaman':d.scan_status?'Scan: '+d.scan_status:d.processed_count+' pesan diperiksa';row.querySelector('[data-ops-error]').textContent=d.error_message||d.error_code||'';row.querySelector('[data-ops-error]').dataset.errorCode=d.error_code||'';if((d.scan_status?d.scan_status!=='pending':['completed','failed'].includes(d.status))&&!d.poll_submission)delete row.dataset.opsJob;}));state.textContent=root.querySelector('[data-ops-job]')?'Memantau proses aktual…':'Status sudah diperbarui dari server. Muat ulang untuk melihat aksi yang tersedia.';}
        catch(e){if(e.name==='AbortError')return;state.textContent='Status belum dapat dimuat. Memeriksa ulang dalam 5 detik; gunakan muat ulang untuk mencoba sekarang.';}
        timer=setTimeout(poll,5000);
    }poll();
}
