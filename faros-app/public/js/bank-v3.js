/* UI-03 presentation only. Integer-IDR scenario arithmetic; no engine, financial API or SAP client. */
import { mountShell } from './v3-shell.js';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=v=>new Intl.NumberFormat('id-ID').format(v);
const money=v=>v===null?'Belum tersedia':`Rp ${num(v)}`;
const scopeStates=new Map();
const STORAGE='faros.premium.synthetic-scenario.v1';
export function validateScenario(transaction,candidate,entries) {
    const t=transaction,c=candidate;if(!t||!c)return {error:'Belum ada kandidat yang dapat dialokasikan.',total:null};
    let total=0;
    const seen=new Set();
        for(const [id,raw] of entries){
            if(seen.has(id))return {error:'Dokumen yang sama tidak boleh dialokasikan dua kali.',total:null};
            seen.add(id);
            const invoice=c.invoices.find(i=>i.id===id);
            if(!invoice)return {error:'Dokumen tidak termasuk kandidat mutasi ini.',total:null};
            if(!/^\d+$/.test(raw))return {error:'Nominal wajib diisi dengan rupiah bulat nonnegatif; kosong bukan nol.',total:null};
            const amount=Number(raw);
            if(!Number.isSafeInteger(amount)||!Number.isSafeInteger(total+amount))return {error:'Nominal melebihi batas aritmetika aman.',total:null};
            if(amount>invoice.outstanding)return {error:`Alokasi ${invoice.id} melebihi outstanding contoh.`,total:null};
            total+=amount;
    }
        if(total>Math.abs(t.amount))return {error:'Total alokasi melebihi nominal mutasi bank.',total:null};
        return {error:'',total};
}

export function mount(root, preview) {
    if(root.dataset.ready)return;
    mountShell(root);
    const $=s=>root.querySelector(s), all=s=>[...root.querySelectorAll(s)];
    const scope=JSON.stringify([preview.company,preview.as_of,preview.bank_period]);
    if(!scopeStates.has(scope))scopeStates.set(scope,{selected:null,allocations:new Map(),saved:'',history:[]});
    const state=scopeStates.get(scope);
    let page=1, timer;
    const tx=()=>preview.transactions.find(t=>t.id===state.selected);
    const candidate=()=>preview.candidates[state.selected];
    const allocations=()=>{if(!state.allocations.has(state.selected))state.allocations.set(state.selected,new Map());return state.allocations.get(state.selected);};
    const badge=status=>`<span class="bk-badge ${esc(status.toLowerCase())}">${esc(status==='Review'?'Perlu Review':status)}</span>`;
    function feedback(text,error=false){const el=$('[data-bk-feedback]');el.textContent=text;el.hidden=false;el.classList.toggle('error',error);el.setAttribute('role',error?'alert':'status');}
    function dateISO(t){const months={Jan:'01',Feb:'02',Mar:'03',Apr:'04',Mei:'05',Jun:'06',Jul:'07',Agu:'08',Sep:'09',Okt:'10',Nov:'11',Des:'12'};const [d,m,y]=t.date.split(' ');return `${y}-${months[m]}-${d.padStart(2,'0')}`;}
    function filtered(){
        const query=$('[data-bk-query]').value.trim().toLocaleLowerCase('id'), status=$('[data-bk-status]').value, direction=$('[data-bk-direction]').value, from=$('[data-bk-from]').value, to=$('[data-bk-to]').value;
        if(from&&to&&from>to){feedback('Rentang tanggal tidak valid: tanggal awal melebihi tanggal akhir.',true);return [];}
        return preview.transactions.filter(t=>(!query||`${t.description} ${t.reference} ${t.amount} ${num(Math.abs(t.amount))}`.toLocaleLowerCase('id').includes(query))&&(!status||t.status===status)&&(!direction||(direction==='in'?t.amount>0:t.amount<0))&&(!from||dateISO(t)>=from)&&(!to||dateISO(t)<=to));
    }
    function renderList(){
        const rows=filtered(),size=Number($('[data-bk-page-size]').value),pages=Math.max(1,Math.ceil(rows.length/size));page=Math.min(page,pages);
        const visible=rows.slice((page-1)*size,page*size);
        if(!visible.some(t=>t.id===state.selected))state.selected=visible[0]?.id??null;
        $('[data-bk-list]').innerHTML=visible.map(t=>`<button type="button" class="bk-transaction ${state.selected===t.id?'selected':''}" data-bk-select="${esc(t.id)}" aria-pressed="${state.selected===t.id}"><span class="bk-row-radio" aria-hidden="true">${state.selected===t.id?'✓':''}</span><time>${esc(t.date)}</time><span class="bk-direction ${t.amount>0?'in':'out'}" aria-hidden="true">${t.amount>0?'↑':'↓'}</span><span class="bk-row-copy"><strong>${esc(t.description)}</strong><small>${esc(t.reference)}</small></span><span class="bk-row-amount">${t.amount>0?'+':'−'} ${num(Math.abs(t.amount))}</span>${badge(t.status)}<span aria-hidden="true">›</span></button>`).join('');
        $('[data-bk-empty]').hidden=rows.length>0;$('[data-bk-count]').textContent=`${rows.length} dari ${preview.transactions.length} transaksi contoh`;
        $('[data-bk-page-description]').textContent=rows.length?`${(page-1)*size+1}–${Math.min(page*size,rows.length)} dari ${rows.length}`:'0 dari 0';
        $('[data-bk-page-number]').textContent=page;$('[data-bk-prev]').disabled=page<=1;$('[data-bk-next]').disabled=page>=pages;
        renderDetail();
    }
    function validation(){return validateScenario(tx(),candidate(),allocations());}
    function renderTotals(){
        const {error,total}=validation(), t=tx();if(!$('[data-bk-total]'))return;
        $('[data-bk-total]').textContent=total===null?'Tidak valid':money(total);
        $('[data-bk-remaining]').textContent=total===null?'Periksa alokasi':money(Math.abs(t.amount)-total);
        $('[data-bk-allocation-error]').textContent=error;$('[data-bk-allocation-error]').hidden=!error;
        $('[data-bk-save]').disabled=!!error;
        $('[data-bk-remaining-note]').textContent=error?'Perbaiki nominal sebelum menyimpan skenario.':total===Math.abs(t.amount)?'Selisih nol hanya perhitungan contoh, bukan status Matched atau pelunasan.':'Tambah kandidat yang tersedia atau periksa selisih. Review finansial belum tersedia.';
    }
    function renderDetail(){
        const t=tx(), c=candidate(), target=$('[data-bk-detail]');
        if(!t){target.innerHTML='<div class="bk-empty"><h3>Pilih mutasi bank</h3><p>Detail dan kandidat belum tersedia untuk filter ini.</p></div>';return;}
        const map=allocations();
        target.innerHTML=`<div class="bk-mutation"><div class="bk-mutation-heading"><span class="bk-transfer-symbol">⇄</span><div><h3>${esc(t.description)}</h3><p>${esc(c?.partner??'Partner belum diverifikasi')}</p></div><strong class="${t.amount>0?'in':'out'}">${t.amount>0?'+':'−'} ${money(Math.abs(t.amount))}</strong></div><dl><div><dt>Tanggal Mutasi</dt><dd>${esc(t.date)}</dd></div><div><dt>Bank</dt><dd>${esc(t.bank)}</dd></div><div><dt>No. Referensi</dt><dd>${esc(t.reference)}</dd></div><div><dt>Arus kas</dt><dd>${t.amount>0?'Masuk':'Keluar'} · ${esc(t.status)}</dd></div></dl></div>
        <div class="bk-candidate-grid"><section class="bk-box"><h3>Rekomendasi Kandidat SAP <span>(${c?.invoices.length??0})</span></h3>${c?`<p class="bk-candidate-note">${esc(c.document)} · ${esc(c.type)} · ${money(c.amount)}</p><div class="bk-candidates">${c.invoices.map(i=>`<label><input type="checkbox" data-bk-invoice="${esc(i.id)}" ${map.has(i.id)?'checked':''}><span class="bk-doc-symbol">▤</span><span><strong>${esc(i.id)} · ${esc(i.partner)}</strong><small>${esc(i.date)} · ${money(i.outstanding)}</small></span></label>`).join('')}</div><details class="bk-confidence"><summary>Skor contoh ${esc(c.confidence)}% · alasan</summary><p>Bukan skor engine atau bukti terverifikasi.</p><ul>${c.reasons.map(r=>`<li>${esc(r)}</li>`).join('')}</ul></details>`:'<div class="bk-unavailable">Belum ada kandidat untuk mutasi ini. Tidak ada dokumen SAP yang dibuat atau diasumsikan.</div>'}</section><section class="bk-box bk-evidence"><h3>Bukti & Referensi</h3><span class="bk-evidence-item">▤ Mutasi bank asli <small>Belum tersedia</small></span><span class="bk-evidence-item">▤ Payment / Journal SAP <small>Belum diverifikasi</small></span><button type="button" class="bk-button" disabled title="Evidence repository dan SAP source belum tersedia">Lihat Bukti SAP ↗</button></section></div>
        <section class="bk-box bk-allocation"><h3>Alokasi Mutasi ke Beberapa Dokumen <small>(Multiple Allocation)</small></h3><div class="bk-table-scroll"><table><caption class="visually-hidden">Alokasi invoice contoh, bukan financial matching</caption><thead><tr><th>Dokumen SAP</th><th>Tipe</th><th>Outstanding (Rp)</th><th>Alokasi (Rp)</th><th><span class="visually-hidden">Hapus</span></th></tr></thead><tbody>${c?[...map].map(([id,raw])=>{const i=c.invoices.find(v=>v.id===id);return `<tr><td><button type="button" class="bk-document-link" data-bk-document="${esc(id)}">${esc(id)}</button></td><td>${id.startsWith('AR')?'AR':'AP'}</td><td>${num(i.outstanding)}</td><td><input type="text" inputmode="numeric" data-bk-amount="${esc(id)}" aria-label="Alokasi ${esc(id)} dalam rupiah bulat" value="${esc(raw)}" autocomplete="off"></td><td><button type="button" class="bk-remove" data-bk-remove="${esc(id)}" aria-label="Hapus alokasi ${esc(id)}">×</button></td></tr>`;}).join(''):''}</tbody></table></div><div class="bk-allocation-footer"><button type="button" class="bk-button" data-bk-add ${!c||map.size===c.invoices.length?'disabled':''}>+ Tambah Alokasi</button><span>Total Alokasi <strong data-bk-total>Belum tersedia</strong></span></div><p class="bk-allocation-error" data-bk-allocation-error role="alert" hidden></p></section>
        <div class="bk-remaining"><div><span>⚖ Sisa Selisih (Remaining Difference)</span><strong data-bk-remaining>Belum tersedia</strong></div><p data-bk-remaining-note>Belum ada kandidat.</p></div>
        <div class="bk-journal"><strong>Hubungan Payment / Journal SAP</strong><p>${c?`${esc(c.document)} · payment ilustratif. Invoice = rincian, bukan tambahan nominal.`:'Belum tersedia.'} Journal lines dan rekonsiliasi SAP belum diverifikasi.</p></div>
        <div class="bk-detail-actions"><button type="button" class="bk-button" data-bk-save ${!c?'disabled':''}>▣ Simpan Draft Lokal</button><button type="button" class="bk-button bk-primary" disabled aria-describedby="approval-unavailable">➤ Ajukan Review</button><button type="button" class="bk-button" disabled aria-describedby="approval-unavailable">Tandai Issue</button></div><p class="bk-draft-note">Draft = skenario sessionStorage browser. Bukan draft finansial FAROS.</p><details class="bk-local-history"><summary>Riwayat skenario sesi (${state.history.length})</summary><ul>${state.history.map(h=>`<li>${esc(h)}</li>`).join('')||'<li>Belum ada skenario disimpan dari tampilan ini.</li>'}</ul></details>`;
        if(c)renderTotals();
    }
    function save(){
        const {error,total}=validation();if(error){feedback(error,true);return;}
        const t=tx();const payload={status:'LOCAL_SCENARIO_ONLY',company:preview.company,source:'local-fixture',as_of:preview.as_of,transaction:t.id,allocations:[...allocations()].map(([document,amount])=>({document,amount:Number(amount)})),total,remaining:Math.abs(t.amount)-total};
        const serialized=JSON.stringify(payload),button=$('[data-bk-save]');button.disabled=true;
        try{
            if(serialized===state.saved&&sessionStorage.getItem(STORAGE)===serialized){feedback('Skenario yang sama sudah tersimpan; tidak digandakan.');return;}
            sessionStorage.setItem(STORAGE,serialized);state.saved=serialized;state.history.push(`${t.id} · ${money(total)} · hanya browser`);renderDetail();feedback('Skenario lokal berhasil disimpan di sesi browser. Tidak ada perubahan FAROS atau SAP.');
        }catch{feedback('Skenario gagal disimpan: penyimpanan browser tidak tersedia. Tidak ada perubahan FAROS atau SAP.',true);}
        finally{if(button.isConnected)button.disabled=false;}
    }
    function transfer(kind){
        all('[data-bk-transfer]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.bkTransfer===kind)));
        const record=preview.transactions.find(t=>kind==='bank'?t.status==='Transfer':t.reference==='HLDPMO01');
        $('[data-bk-transfer-content]').innerHTML=record?`<div class="bk-transfer-example"><h3>${kind==='bank'?'Transfer Antarbank':'Transfer Antarperusahaan'} · contoh</h3><strong>${esc(record.description)}</strong><p>${esc(record.date)} · ${esc(record.reference)} · ${money(Math.abs(record.amount))}</p><p>Pasangan ${kind==='bank'?'rekening tujuan':'company/sumber holding'}, bank GL, approval dan evidence belum diverifikasi.</p></div>`:'<p>Contoh transfer belum tersedia.</p>';
    }
    root.addEventListener('click',event=>{
        const b=event.target.closest('button');if(!b)return;
        if(b.matches('[data-bk-select]')){state.selected=b.dataset.bkSelect;renderList();$(`[data-bk-select="${state.selected}"]`).focus({preventScroll:true});}
        if(b.matches('[data-bk-filter-toggle]')){const panel=$('#bk-filter-options');panel.hidden=!panel.hidden;b.setAttribute('aria-expanded',String(!panel.hidden));}
        if(b.matches('[data-bk-prev],[data-bk-next]')){page+=b.matches('[data-bk-prev]')?-1:1;renderList();}
        if(b.matches('[data-bk-reset]'))$('[data-bk-filters]').reset();
        if(b.matches('[data-bk-remove]')){allocations().delete(b.dataset.bkRemove);renderDetail();$('[data-bk-add]').focus();}
        if(b.matches('[data-bk-add]')){const next=candidate()?.invoices.find(i=>!allocations().has(i.id));if(next){allocations().set(next.id,String(Math.min(next.outstanding,Math.max(0,Math.abs(tx().amount)-(validation().total??0)))));renderDetail();$(`[data-bk-amount="${next.id}"]`).focus();}}
        if(b.matches('[data-bk-save]'))save();
        if(b.matches('[data-bk-document]'))feedback(`${b.dataset.bkDocument}: dokumen fixture. Bukti SAP asli belum tersedia.`);
        if(b.matches('[data-bk-guide]')){const text=$('[data-bk-guide-text]');text.hidden=!text.hidden;b.setAttribute('aria-expanded',String(!text.hidden));}
        if(b.matches('[data-bk-transfer]'))transfer(b.dataset.bkTransfer);
    });
    root.addEventListener('change',event=>{
        const el=event.target;
        if(el.matches('[data-bk-invoice]')){const i=candidate().invoices.find(i=>i.id===el.dataset.bkInvoice);if(el.checked)allocations().set(i.id,String(Math.min(i.outstanding,Math.max(0,Math.abs(tx().amount)-(validation().total??0)))));else allocations().delete(i.id);renderDetail();$(`[data-bk-invoice="${i.id}"]`).focus();}
        if(el.matches('[data-bk-status],[data-bk-direction],[data-bk-from],[data-bk-to],[data-bk-page-size]')){page=1;$('[data-bk-feedback]').hidden=true;renderList();}
    });
    root.addEventListener('input',event=>{
        const el=event.target;
        if(el.matches('[data-bk-amount]')){allocations().set(el.dataset.bkAmount,el.value);renderTotals();}
        if(el.matches('[data-bk-query]')){clearTimeout(timer);$('[data-bk-list]').setAttribute('aria-busy','true');timer=setTimeout(()=>{if(!root.isConnected)return;page=1;renderList();$('[data-bk-list]').removeAttribute('aria-busy');},140);}
    });
    root.addEventListener('submit',event=>{if(event.target.matches('[data-bk-filters]'))event.preventDefault();});
    root.addEventListener('reset',event=>{if(event.target.matches('[data-bk-filters]'))queueMicrotask(()=>{clearTimeout(timer);page=1;$('[data-bk-feedback]').hidden=true;$('[data-bk-list]').removeAttribute('aria-busy');renderList();});});
    if($('[data-bk-filters]')){
        const params=new URLSearchParams(location.search);$('[data-bk-query]').value=params.get('q')??'';
        $('[data-bk-status]').value=['Matched','Review','Unmatched','Transfer'].includes(params.get('status'))?params.get('status'):'';
        if(!state.selected)state.selected=preview.transactions[0]?.id??null;
        // Start with two invoices to expose the partial allocation journey from image02. All candidates remain available.
        if(state.selected&&!state.allocations.has(state.selected))state.allocations.set(state.selected,new Map((candidate()?.invoices??[]).slice(0,2).map(i=>[i.id,String(i.outstanding)])));
        renderList();
    }
    if($('[data-bk-transfer-content]'))transfer('bank');
    root.dataset.ready='true';
}
