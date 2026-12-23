import { mountShell } from './v3-shell.js?v=20261222-shared-period';

/* Isolated UI-02 fixture interactions. No email, parser, upload, approval or finance API. */
export function mount(root, data) {
    if(root.dataset.ready==='true')return;
    mountShell(root);
    const $=s=>root.querySelector(s);
    const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const num=v=>new Intl.NumberFormat('id-ID',{maximumFractionDigits:0}).format(v);
    const money=v=>v===null||v===undefined?'Belum tersedia':`${v<0?'−':''}Rp ${num(Math.abs(v))}`;
    const tab=$('[data-st-current-tab]').dataset.stCurrentTab;
    const state={query:'',status:'',bank:'',format:tab==='PDF OCR Review'?'PDF':'',page:1,size:8,selected:null,attachment:null};
    const urls=new Map();
    let searchTimer;
    const currentMessage=()=>data.messages.find(m=>m.id===state.selected);
    const currentAttachment=()=>currentMessage()?.attachments.find(a=>a.id===state.attachment);
    const currentDoc=()=>data.documents[currentAttachment()?.document]??null;
    function sampleURL(key){
        if(urls.has(key))return urls.get(key);
        const sample=data.samples[key];if(!sample)return null;
        const bytes=Uint8Array.from(atob(sample.base64),c=>c.charCodeAt(0));
        const url=URL.createObjectURL(new Blob([bytes],{type:sample.mime}));urls.set(key,url);return url;
    }
    function feedback(text,error=false,target=$('[data-st-feedback]')){
        target.textContent=text;target.classList.toggle('error',error);target.hidden=false;
    }
    function download(key){
        const url=sampleURL(key);if(!url)return;
        const link=document.createElement('a');link.href=url;link.download=data.samples[key].name;link.click();
        feedback('Contoh sintetis disiapkan untuk unduh. Bukan evidence bank atau hasil import.');
    }
    function formats(message){return [...new Set(message.attachments.map(a=>a.format))];}
    function renderInbox(){
        const q=state.query.trim().toLowerCase();
        const filtered=data.messages.filter(m=>(!q||[m.sender,m.subject,...m.attachments.map(a=>a.name)].join(' ').toLowerCase().includes(q))&&(!state.status||m.status===state.status)&&(!state.bank||m.bank===state.bank)&&(!state.format||formats(m).includes(state.format)));
        const pages=Math.max(1,Math.ceil(filtered.length/state.size));state.page=Math.max(1,Math.min(pages,state.page));
        const rows=filtered.slice((state.page-1)*state.size,state.page*state.size);
        if(!rows.some(m=>m.id===state.selected)){state.selected=rows[0]?.id??null;state.attachment=rows[0]?.attachments[0]?.id??null;}
        $('[data-st-email-rows]').innerHTML=rows.map(m=>`<tr class="${m.id===state.selected?'selected':''}"><td><input type="radio" name="st-message" data-st-select-email="${m.id}" aria-label="Pilih email contoh ${esc(m.subject)}" ${m.id===state.selected?'checked':''}></td><td><button type="button" class="st-email-select" data-st-select-email="${m.id}">${esc(m.received_date.replace(' 2026',''))}</button><time>${esc(m.received_time)}</time></td><td class="st-sender"><span title="${esc(m.sender)}">${esc(m.sender)}</span></td><td><button type="button" class="st-email-select" title="${esc(m.subject)}" data-st-select-email="${m.id}">${esc(m.subject)}</button></td><td><span class="st-format ${formats(m)[0].toLowerCase()}">${esc(formats(m)[0])}</span></td><td><span class="st-email-status ${m.status==='Baru'?'new':m.status==='Imported'?'imported':'review'}">${esc(m.status)}</span></td></tr>`).join('');
        $('[data-st-email-empty]').hidden=rows.length>0;
        $('[data-st-page-summary]').textContent=filtered.length?`${(state.page-1)*state.size+1}–${Math.min(state.page*state.size,filtered.length)} dari ${filtered.length} email contoh`:'0 email contoh';
        $('[data-st-page-number]').textContent=state.page;
        $('[data-st-page-prev]').disabled=state.page<=1;$('[data-st-page-next]').disabled=state.page>=pages;
        $('[data-st-filter-summary]').textContent=`Status: ${state.status||'Semua'} · Bank: ${state.bank||'Semua'} · ${state.format||'Semua format'}`;
        $('.st-email-table-wrap').removeAttribute('aria-busy');renderDetail();
    }
    function selectMessage(id){
        const message=data.messages.find(m=>m.id===id);if(!message)return;
        if(state.selected!==id){state.selected=id;state.attachment=message.attachments[0]?.id??null;}
        renderInbox();root.querySelector(`[data-st-select-email="${id}"]`)?.focus({preventScroll:true});
    }
    function renderPDF(){
        const file=currentAttachment(), frame=$('[data-st-pdf-frame]'), image=$('[data-st-page-image]'), empty=$('[data-st-document-empty]'),pending=$('[data-st-document-status]');
        frame.hidden=true;frame.removeAttribute('src');image.hidden=true;image.removeAttribute('src');pending.hidden=true;
        $('[data-st-native-pdf]').disabled=file?.sample!=='pdf';$('[data-st-native-pdf]').setAttribute('aria-pressed','false');
        $('[data-st-document-format]').textContent=file?`(${file.format})`:'';
        $('[data-st-pdf-zoom]').disabled=file?.sample!=='pdf';$('[data-st-open-pdf]').disabled=file?.sample!=='pdf';
        $('[data-st-pdf-fallback]').disabled=file?.sample!=='pdf';
        if(file?.sample==='pdf'){
            empty.hidden=true;image.hidden=false;pending.hidden=false;
            image.style.width=$('[data-st-pdf-zoom]').value==='page-width'?'100%':595*Number($('[data-st-pdf-zoom]').value)/100+'px';
            image.src=sampleURL('svg');
            frame.src=sampleURL('pdf')+'#toolbar=0&navpanes=0&zoom='+$('[data-st-pdf-zoom]').value;
        }else{
            empty.hidden=false;
            empty.innerHTML=`<strong>${file&&['CSV','XLSX'].includes(file.format)?'Lampiran terstruktur — gunakan Mapping':'Preview belum tersedia'}</strong><span>${file?'Tidak ada PDF/hasil OCR untuk lampiran ini. Data lampiran sebelumnya tidak digunakan.':'Pilih email dan lampiran yang sesuai.'}</span>`;
        }
    }
    function renderDetail(){
        $('[data-st-feedback]').hidden=true;
        const m=currentMessage(),file=currentAttachment(),doc=currentDoc();
        $('[data-st-message-detail]').innerHTML=m?`<div class="st-message-from"><span class="st-mail-symbol">✉</span><div><strong>${esc(m.sender)}</strong><span>${esc(m.subject)}</span></div></div><div class="st-message-meta"><span>Kepada: finance@example.invalid</span><time>${esc(m.received_date)}</time><span>Cc: recon@example.invalid</span><time>${esc(m.received_time)}</time></div><div class="st-mail-body">Yth. Tim Finance,<br><br>Contoh lampiran rekening koran <b>${esc(m.bank)} · Oktober 2026</b> untuk evaluasi tampilan.<br><br>Pesan sintetis — tidak diambil dari mailbox bank.</div>`:'<div class="st-empty"><strong>Belum ada email dipilih</strong><span>Reset filter untuk menampilkan contoh.</span></div>';
        $('[data-st-attachment-count]').textContent=m?`(${m.attachments.length})`:'(0)';
        $('[data-st-attachments]').innerHTML=m?m.attachments.map(a=>`<div class="st-attachment-row ${a.id===state.attachment?'selected':''}"><input id="st-attachment-${a.id}" type="radio" name="st-attachment" data-st-select-attachment="${a.id}" ${a.id===state.attachment?'checked':''} aria-label="Pilih lampiran ${esc(a.name)}"><label for="st-attachment-${a.id}"><span class="st-format ${a.format.toLowerCase()}">${esc(a.format)}</span><strong title="${esc(a.name)}">${esc(a.name)}</strong></label><button type="button" class="st-icon-button" data-st-download="${a.sample??''}" ${a.sample?'':'disabled'} aria-label="Unduh contoh sintetis ${esc(a.name)}">↓</button></div>`).join(''):'';
        $('[data-st-identity]').innerHTML=doc?`<h3>Identitas Rekening <span>· fixture</span></h3><dl>${[['Bank',doc.bank],['No. Rekening',doc.account],['Nama Rekening',doc.account_name],['Periode',doc.period]].map(([label,v])=>`<div><dt>${label}</dt><dd>${esc(v??'Belum tersedia')}</dd></div>`).join('')}</dl>`:`<div class="st-empty"><strong>${file&&['CSV','XLSX'].includes(file.format)?'CSV/Excel tidak di-OCR':'Identitas belum tersedia'}</strong><span>Belum ada hasil pembacaan sesuai lampiran.</span></div>`;
        $('[data-st-confidence]').innerHTML=doc?.confidence===null||!doc?'<span class="st-source-note">Belum tersedia untuk lampiran ini.</span>':`<span class="st-confidence-ring" style="--score:${doc.confidence}%" role="img" aria-label="Skor contoh ${doc.confidence} persen, bukan hasil OCR"><b>${doc.confidence}%</b></span><span class="st-confidence-scale"><strong>SIMULASI</strong>Contoh skor agregat<br>Periksa field rendah<br>Bukan evidence valid</span>`;
        const rows=doc?.rows??[];
        $('[data-st-row-count]').textContent=doc&&rows.length?`${rows.length} baris`:'Belum tersedia';
        const calculated=doc?.opening===null||!doc?null:doc.opening+rows.reduce((sum,r)=>sum+r.credit-r.debit,0);
        $('[data-st-balance-state]').textContent=calculated===null||doc.closing===null?'Belum tersedia':calculated===doc.closing?'Seimbang · contoh':'Selisih · contoh';
        $('[data-st-extracted-count]').textContent=rows.length?`(${rows.length} baris contoh)`:'';
        $('[data-st-extracted-rows]').innerHTML=rows.map((row,i)=>`<tr><td>${i+1}</td><td>${esc(row.date)}</td><td>${esc(row.description)}</td><td>${row.credit?num(row.credit):'—'}</td><td>${row.debit?num(row.debit):'—'}</td><td>${num(row.balance)}</td></tr>`).join('');
        $('[data-st-extracted-empty]').hidden=rows.length>0;
        const issues=doc?.issues??[{title:'Belum ada hasil parser',detail:'Pilih PDF contoh yang tersedia, atau gunakan tab Mapping untuk CSV/Excel.',tone:'amber'}];
        $('[data-st-issue-count]').textContent=`(${issues.length})`;
        $('[data-st-issues]').innerHTML=issues.map(issue=>`<li><span class="v3-badge v3-badge-${esc(issue.tone)}">${issue.tone==='red'?'Perlu bukti':'Perlu review'}</span><div><strong>${esc(issue.title)}</strong><p>${esc(issue.detail)}</p></div></li>`).join('');
        if($('[data-st-correction-form]')){
            for(const key of ['opening','closing']){const input=$('[data-st-correct-'+key+']');input.value=doc?.[key]??'';input.disabled=doc?.[key]===null||!doc;}
            $('[data-st-check-correction]').disabled=!rows.length;
            $('[data-st-correction-result]').hidden=true;
        }
        renderPDF();
    }
    function resetFilters(){Object.assign(state,{query:'',status:'',bank:'',format:'',page:1});for(const [key,selector] of [['query','[data-st-query]'],['status','[data-st-status]'],['bank','[data-st-bank]'],['format','[data-st-format]']])$(selector).value=state[key];renderInbox();}
    function sheet(){return data.structured.sheets.find(s=>s.id===$('[data-st-sheet]').value);}
    function renderSheet(){
        $('[data-st-sheet-rows]').innerHTML=sheet().rows.map(row=>`<tr>${row.map(v=>`<td>${typeof v==='number'?num(v):esc(v)}</td>`).join('')}</tr>`).join('');
        if($('[data-st-mapping-result]'))$('[data-st-mapping-result]').hidden=true;
    }
    function checkMapping(){
        const inputs=[...root.querySelectorAll('[data-st-map]')];const selected=inputs.map(i=>i.value);
        let error='';
        if(!$('[data-st-header]').checked)error='Tentukan header terlebih dahulu; contoh ini menggunakan baris pertama.';
        else if(selected.some(v=>v===''))error='Semua kolom tanggal, referensi, deskripsi, debit, kredit dan saldo harus dipilih.';
        else if(new Set(selected).size!==selected.length)error='Satu kolom tidak boleh digunakan untuk beberapa field.';
        else if(['debit','credit','balance'].some(field=>!sheet().rows.every(row=>Number.isSafeInteger(row[Number(inputs.find(i=>i.dataset.stMap===field).value)]))))error='Kolom debit, kredit dan saldo harus berisi nilai numerik rupiah bulat pada contoh ini.';
        else if(!$('[data-st-date-format]').value.includes('dmy')||!sheet().rows.every(row=>/^\d{2}\/\d{2}\/\d{4}$/.test(String(row[Number(inputs.find(i=>i.dataset.stMap==='date').value)]))))error='Format tanggal tidak sesuai dengan kolom contoh. Gunakan DD/MM/YYYY.';
        feedback(error||`Pemeriksaan tampilan berhasil untuk ${sheet().rows.length} baris contoh. Belum ada parsing/import atau template yang disimpan.`,!!error,$('[data-st-mapping-result]'));
    }
    root.addEventListener('click',event=>{
        const target=event.target.closest('button,a');if(!target)return;
        if(target.matches('[data-st-toggle-filters]')){const panel=$('#st-filter-panel');panel.hidden=!panel.hidden;target.setAttribute('aria-expanded',String(!panel.hidden));}
        if(target.matches('[data-st-select-email]'))selectMessage(target.dataset.stSelectEmail);
        if(target.matches('[data-st-page-prev],[data-st-page-next]')){state.page+=target.hasAttribute('data-st-page-next')?1:-1;renderInbox();}
        if(target.matches('[data-st-download]')&&!target.disabled&&target.dataset.stDownload)download(target.dataset.stDownload);
        if(target.matches('[data-st-open-pdf]')&&!target.disabled)window.open(sampleURL('pdf'),'_blank','noopener');
        if(target.matches('[data-st-native-pdf]')&&!target.disabled){
            const native=target.getAttribute('aria-pressed')!=='true';target.setAttribute('aria-pressed',String(native));
            $('[data-st-pdf-frame]').hidden=!native;$('[data-st-page-image]').hidden=native;
            feedback(native?'Viewer PDF native dibuka. Jika browser tidak merender, kembali ke pratinjau vektor atau unduh contoh.':'Pratinjau vektor contoh ditampilkan; bukan hasil OCR.');
        }
    });
    root.addEventListener('change',event=>{
        const input=event.target;
        if(input.matches('[data-st-select-email]'))selectMessage(input.dataset.stSelectEmail);
        if(input.matches('[data-st-select-attachment]')){state.attachment=input.dataset.stSelectAttachment;renderDetail();root.querySelector(`[data-st-select-attachment="${state.attachment}"]`)?.focus({preventScroll:true});}
        if(input.matches('[data-st-status],[data-st-bank],[data-st-format],[data-st-page-size]')){
            state.status=$('[data-st-status]').value;state.bank=$('[data-st-bank]').value;state.format=$('[data-st-format]').value;state.size=Number($('[data-st-page-size]').value);state.page=1;renderInbox();
        }
        if(input.matches('[data-st-pdf-zoom]'))renderPDF();
        if(input.matches('[data-st-sheet]'))renderSheet();
        if(input.matches('[data-st-local-file]')){
            const file=input.files?.[0];const target=$('[data-st-upload-result]');
            const invalid=file&&!/\.(pdf|csv|xls|xlsx)$/i.test(file.name);
            target.textContent=!file?'Belum ada berkas dipilih.':invalid?'Format contoh tidak didukung. Pilih PDF, CSV, XLS atau XLSX.':`${file.name} · ${num(file.size)} byte. Hanya metadata lokal; tidak diunggah, diparse atau divalidasi server.`;
            target.classList.toggle('error',!!invalid);target.setAttribute('role',invalid?'alert':'status');
        }
    });
    root.addEventListener('input',event=>{if(event.target.matches('[data-st-query]')){state.query=event.target.value;state.page=1;clearTimeout(searchTimer);$('.st-email-table-wrap').setAttribute('aria-busy','true');searchTimer=setTimeout(renderInbox,140);}});
    root.addEventListener('reset',event=>{if(event.target.matches('[data-st-filter-form]')){event.preventDefault();clearTimeout(searchTimer);resetFilters();}});
    root.addEventListener('submit',event=>{
        if(event.target.matches('[data-st-filter-form],[data-st-upload-form]'))event.preventDefault();
        if(event.target.matches('[data-st-mapping-form]')){event.preventDefault();checkMapping();}
        if(event.target.matches('[data-st-correction-form]')){
            event.preventDefault();const doc=currentDoc(),a=$('[data-st-correct-opening]').value,b=$('[data-st-correct-closing]').value;
            if(!doc||![a,b].every(v=>/^-?\d+$/.test(v)&&Number.isSafeInteger(Number(v)))){feedback('Masukkan saldo rupiah bulat yang valid. Nilai kosong bukan nol.',true,$('[data-st-correction-result]'));return;}
            const expected=Number(a)+doc.rows.reduce((sum,r)=>sum+r.credit-r.debit,0);const difference=Number(b)-expected;
            if(!Number.isSafeInteger(expected)||!Number.isSafeInteger(difference)){feedback('Nilai skenario melampaui batas aritmetika aman. Tidak ada pemeriksaan/simpan yang diselesaikan.',true,$('[data-st-correction-result]'));return;}
            feedback(difference?`Selisih skenario: ${money(difference)}. Periksa saldo, bukan approval.`:`Aritmetika contoh seimbang: ${money(expected)}. Tidak disimpan, diimpor atau disetujui.`,difference!==0,$('[data-st-correction-result]'));
        }
    });
    if($('[data-st-email-rows]')){
        $('[data-st-format]').value=state.format;
        const frame=$('[data-st-pdf-frame]');
        frame.addEventListener('load',()=>{if(frame.src.startsWith('blob:'))frame.dataset.loaded='true';});
        $('[data-st-page-image]').addEventListener('load',()=>{$('[data-st-document-status]').hidden=true;});
        $('[data-st-page-image]').addEventListener('error',()=>{if(!$('[data-st-page-image]').hidden){$('[data-st-document-status]').hidden=true;feedback('Pratinjau halaman gagal dimuat; PDF sintetis tetap dapat diunduh.',true);}});
        frame.addEventListener('error',()=>{$('[data-st-document-status]').hidden=true;feedback('Viewer PDF tidak tersedia. Gunakan unduh contoh; tidak ada OCR yang dijalankan.',true);});
        renderInbox();
    }
    if($('[data-st-sheet]'))renderSheet();
    const lifecycle=new ResizeObserver(()=>{if(!root.isConnected){lifecycle.disconnect();clearTimeout(searchTimer);urls.forEach(url=>URL.revokeObjectURL(url));}});lifecycle.observe(root);
    root.dataset.ready='true';
}
