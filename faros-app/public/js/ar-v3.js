/* UI-04: synthetic presentation only, never a settlement/approval service. Integer IDR scenarios. */
import { mountShell } from './v3-shell.js';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=v=>new Intl.NumberFormat('id-ID',{maximumFractionDigits:0}).format(v);
const money=v=>v===null?'Belum tersedia':`Rp ${num(v)}`;
const displayDate=v=>v?v.split('-').reverse().join('/'):'Belum tersedia';
const states=new Map(), STORAGE='faros.ar.synthetic-scenario.v1';
const scopeKeys=['company','source','environment','company_db','currency'];
function validDate(value){if(!/^\d{4}-\d{2}-\d{2}$/.test(value??''))return false;const d=new Date(value+'T00:00:00Z');return Number.isFinite(d.valueOf())&&d.toISOString().slice(0,10)===value;}
export function agingFor(row,cutoff){
    if(row.conflict||!validDate(row.due_on))return 'unknown';
    const days=(Date.parse(cutoff+'T00:00:00Z')-Date.parse(row.due_on+'T00:00:00Z'))/86400000;
    return days<=0?'current':days<=30?'1–30':days<=60?'31–60':days<=90?'61–90':days<=120?'91–120':'>120';
}
export function portfolio(data,cutoff){
    if(!validDate(cutoff)||cutoff>data.as_of)return null;
    const invoices=data.invoices.filter(i=>i.source_on<=cutoff),buckets={current:0,'1–30':0,'31–60':0,'61–90':0,'91–120':0,'>120':0,unknown:0};
    const customers=new Map();let total=0;
    for(const i of invoices){const bucket=agingFor(i,cutoff);buckets[bucket]+=i.outstanding;total+=i.outstanding;if(!['current','unknown'].includes(bucket))customers.set(i.partner,(customers.get(i.partner)??0)+i.outstanding);}
    return {invoices,buckets,total,current:buckets.current,overdue:total-buckets.current-buckets.unknown,unclassified:buckets.unknown,customers:[...customers].sort((a,b)=>b[1]-a[1])};
}
export function validateArScenario(data,payment,entries,cutoff){
    if(!validDate(cutoff)||cutoff>data.as_of)return {error:'Cut-off wajib valid dan tidak melewati snapshot fixture.',total:null};
    if(!payment||payment.source_on>cutoff)return {error:'Payment belum tersedia pada cut-off contoh ini.',total:null};
    if(!scopeKeys.every(k=>payment[k]===data.scope[k]))return {error:'Payment di luar company, sumber atau mata uang contoh.',total:null};
    let total=0;const seen=new Set();
    for(const [id,raw] of entries){
        if(seen.has(id))return {error:'Invoice yang sama tidak boleh dialokasikan dua kali.',total:null};seen.add(id);
        const invoice=data.invoices.find(i=>i.id===id);
        if(!invoice||invoice.partner!==payment.partner||!scopeKeys.every(k=>invoice[k]===payment[k]))return {error:'Invoice berbeda customer, company, sumber atau mata uang.',total:null};
        if(invoice.source_on>cutoff)return {error:'Invoice di luar cut-off contoh.',total:null};
        if(invoice.conflict||invoice.status==='Settled')return {error:'Status sumber konflik/Settled; invoice tidak eligible untuk skenario.',total:null};
        if(!/^\d+$/.test(raw))return {error:'Isi rupiah bulat nonnegatif; kosong bukan nol.',total:null};
        const amount=Number(raw);
        if(!Number.isSafeInteger(amount)||!Number.isSafeInteger(total+amount))return {error:'Nominal melebihi batas aritmetika aman.',total:null};
        if(amount>invoice.outstanding)return {error:`Alokasi ${id} melebihi outstanding contoh.`,total:null};
        total+=amount;
    }
    if(total>payment.amount)return {error:'Total alokasi melebihi nominal payment.',total:null};
    return {error:'',total};
}
export function mount(root,data){
    if(root.dataset.ready)return;mountShell(root);
    const $=s=>root.querySelector(s),all=s=>[...root.querySelectorAll(s)];
    const customerIcon=$('.v3-page-symbol svg').outerHTML;
    const context=JSON.stringify([data.scope,data.as_of]);
    if(!states.has(context))states.set(context,{selected:data.invoices[0]?.id??null,allocations:new Map(),saved:'',history:[]});
    const state=states.get(context);let page=1,timer;
    const cutoff=()=>$('[data-ar-cutoff]')?.value??data.as_of;
    const selected=()=>data.invoices.find(i=>i.id===state.selected);
    const payment=()=>{const i=selected();return i&&!i.conflict&&portfolio(data,cutoff())&&i.source_on<=cutoff()?data.payments.find(p=>p.partner===i.partner&&p.source_on<=cutoff()):null;};
    const entries=()=>{const p=payment();if(!p)return new Map();if(!state.allocations.has(p.id)){state.allocations.set(p.id,new Map(data.invoices.filter(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff()).slice(0,2).map(i=>[i.id,String(i.outstanding)])));}return state.allocations.get(p.id);};
    const result=()=>validateArScenario(data,payment(),entries(),cutoff());
    function feedback(text,error=false){const e=$('[data-ar-feedback]');e.textContent=text;e.hidden=false;e.classList.toggle('error',error);e.setAttribute('role',error?'alert':'status');}
    function insights(){
        const p=portfolio(data,cutoff());
        for(const key of ['total','current','overdue'])$(`[data-ar-kpi="${key}"] .v3-kpi-copy>strong`).textContent=money(p?.[key]??null);
        if($('[data-ar-asof]'))$('[data-ar-asof]').textContent=validDate(cutoff())?displayDate(cutoff()):'tidak valid';
        if($('[data-ar-cutoff-summary]'))$('[data-ar-cutoff-summary]').textContent=`Due date sintetis · ${money(p?.unclassified??null)} belum terklasifikasi. Status sumber tidak dihitung ulang.`;
        if(!$('[data-ar-aging-chart]'))return;
        $('[data-ar-aging-chart]').innerHTML=p?Object.entries(p.buckets).map(([key,value])=>`<div class="ar-aging-row ${key==='unknown'?'unknown':''}"><span>${key==='current'?'Current':key==='unknown'?'Konflik / unknown':key+' hari'}</span><strong>${money(value)}</strong><i><b style="width:${p.total?value/p.total*100:0}%"></b></i><small>${p.total?(value/p.total*100).toLocaleString('id-ID',{maximumFractionDigits:1}):0}%</small></div>`).join(''):'<p>Cut-off tidak valid; hasil tidak ditampilkan.</p>';
        $('[data-ar-top-overdue]').innerHTML=p&&p.customers.length?p.customers.slice(0,5).map(([partner,value])=>`<li><span>${esc(partner)}</span><strong>${money(value)}</strong></li>`).join(''):'<li>Belum ada customer overdue dalam hasil ini.</li>';
        updateQuality();
    }
    function updateQuality(){
        if(!$('[data-ar-ring]'))return;
        const p=payment(),r=result(),valid=p&&!r.error;
        const ratio=valid?Math.round(r.total/p.amount*1000)/10:null;
        $('[data-ar-ring]').style.setProperty('--ratio',ratio??0);$('[data-ar-ratio]').textContent=ratio===null?'—':ratio.toLocaleString('id-ID')+'%';
        $('[data-ar-ring]').setAttribute('aria-label',ratio===null?'Proporsi belum tersedia':`${ratio}% alokasi skenario, bukan confidence`);
        $('[data-ar-insight-allocated]').textContent=money(valid?r.total:null);$('[data-ar-insight-remaining]').textContent=money(valid?p.amount-r.total:null);
    }
    function filtered(){
        const p=portfolio(data,cutoff());if(!p)return [];
        const query=$('[data-ar-query]')?.value.trim().toLocaleLowerCase('id')??'',customer=$('[data-ar-customer]')?.value,status=$('[data-ar-status]')?.value,age=$('[data-ar-aging]')?.value;
        return p.invoices.filter(i=>(!query||`${i.id} ${i.partner} ${i.outstanding} ${num(i.outstanding)}`.toLocaleLowerCase('id').includes(query))&&(!customer||i.partner===customer)&&(!status||i.status===status)&&(!age||(age==='overdue'?!['current','unknown'].includes(agingFor(i,cutoff())):agingFor(i,cutoff())===age)));
    }
    function renderList(){
        if(!$('[data-ar-invoice-list]')){
            if($('[data-ar-payment-list]')){const p=portfolio(data,cutoff())?data.payments.filter(p=>p.source_on<=cutoff()):[];$('[data-ar-payment-list]').innerHTML=p.length?p.map(p=>`<button type="button" class="ar-payment-choice" data-ar-select-payment="${esc(p.id)}"><span>▣</span><div><strong>${esc(p.id)} · ${esc(p.partner)}</strong><small>${displayDate(p.source_on)} · kandidat ilustratif</small></div><b>${money(p.amount)}</b></button>`).join(''):'<div class="ar-empty">Payment belum tersedia pada cut-off ini.</div>';if(!p.length)state.selected=null;}
            renderDetail();insights();return;
        }
        $('[data-ar-customer-caption]').textContent='Customer: '+($('[data-ar-customer]').value||'Semua');
        $('[data-ar-status-caption]').textContent='Status: '+($('[data-ar-status]').value||'Semua');
        const rows=filtered(),size=Number($('[data-ar-page-size]').value),pages=Math.max(1,Math.ceil(rows.length/size));page=Math.min(page,pages);const visible=rows.slice((page-1)*size,page*size);
        if(!visible.some(i=>i.id===state.selected))state.selected=visible[0]?.id??null;
        $('[data-ar-invoice-list]').innerHTML=visible.map(i=>{const age=agingFor(i,cutoff());return `<button type="button" class="ar-invoice-row ${state.selected===i.id?'selected':''}" data-ar-select="${esc(i.id)}" aria-pressed="${state.selected===i.id}"><span class="ar-row-check" aria-hidden="true">${state.selected===i.id?'✓':''}</span><span class="ar-row-identity"><strong>${esc(i.id)} ↗</strong><small>${esc(i.partner)}</small></span><span class="ar-due">${i.due_on?displayDate(i.due_on):'Tidak tersedia'}<small>${esc(i.status)}${i.conflict?' · konflik':''}</small></span><span class="ar-row-amount">${num(i.outstanding)}<span class="ar-age ${age==='unknown'?'unknown':age==='current'?'current':'overdue'}">${age==='unknown'?'Konflik':age==='current'?'Current':age+' hari'}</span></span></button>`;}).join('');
        $('[data-ar-empty]').hidden=rows.length>0;$('[data-ar-page-description]').textContent=rows.length?`${(page-1)*size+1}–${Math.min(page*size,rows.length)} dari ${rows.length} contoh`:'0 dari 0';$('[data-ar-page]').textContent=page;$('[data-ar-prev]').disabled=page<=1;$('[data-ar-next]').disabled=page>=pages;
        renderDetail();insights();
    }
    function renderDetail(){
        if(!$('[data-ar-payment-detail]'))return;
        const i=selected(),p=payment(),target=$('[data-ar-payment-detail]');
        if(!p){target.innerHTML=`<div class="ar-empty ar-no-payment"><h3>${i?.conflict?'Konflik data sumber':'Incoming Payment belum tersedia'}</h3><p>${i?`${esc(i.id)} · ${esc(i.partner)}. `:''}${i?.conflict?'Status Settled masih memiliki outstanding '+money(i.outstanding)+'. Tidak eligible untuk alokasi.':'Belum ada kandidat payment untuk customer dan cut-off ini. Pilih invoice yang mempunyai kandidat.'}</p><button type="button" class="ar-button" disabled aria-describedby="ar-approval-unavailable">Ajukan Review</button></div>`;updateQuality();return;}
        const map=entries(),eligible=data.invoices.filter(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff());
        target.innerHTML=`<div class="ar-payment-identity"><span class="ar-customer-symbol">${customerIcon}</span><div><small>Customer · kandidat lokal</small><h3>${esc(p.partner)}</h3><span>${esc(p.id)}</span></div><div class="ar-payment-amount"><small>Jumlah Pembayaran</small><strong>${money(p.amount)}</strong></div></div><dl class="ar-payment-meta"><div><dt>Tanggal contoh</dt><dd>${displayDate(p.source_on)}</dd></div><div><dt>Sumber</dt><dd>Fixture Incoming Payment</dd></div><div><dt>Referensi</dt><dd>${esc(p.id)}</dd></div></dl>
        <section class="ar-evidence"><h3>▤ Bukti / Dokumen Pendukung</h3><div><span>▤ Payment advice <small>Belum tersedia</small></span><span>▤ Bukti bank / SAP <small>Belum diverifikasi</small></span></div></section>
        <section class="ar-allocation"><h3>Alokasi Pembayaran ke Invoice AR</h3><p>Customer: ${esc(p.partner)} · hanya kandidat contoh yang sejenis.</p><div class="ar-table-scroll"><table><caption class="visually-hidden">Alokasi skenario invoice, bukan pelunasan AR</caption><thead><tr><th><span class="visually-hidden">Pilih</span></th><th>Invoice / Due Date</th><th>Outstanding (Rp)</th><th>Alokasi (Rp)</th><th><span class="visually-hidden">Hapus</span></th></tr></thead><tbody>${[...new Set([...eligible.map(i=>i.id),...map.keys()])].map(id=>{const i=data.invoices.find(i=>i.id===id);return `<tr><td><input type="checkbox" data-ar-invoice="${esc(id)}" aria-label="Alokasikan ${esc(id)}" ${map.has(id)?'checked':''}></td><td><button type="button" class="ar-doc-link" data-ar-document="${esc(id)}">${esc(id)}</button><small>${displayDate(i.due_on)}${i.source_on>cutoff()?' · di luar cut-off':''}</small></td><td>${num(i.outstanding)}</td><td><input type="text" inputmode="numeric" data-ar-amount="${esc(id)}" value="${esc(map.get(id)??'')}" aria-label="Alokasi ${esc(id)} rupiah bulat" ${!map.has(id)?'disabled':''}></td><td><button type="button" class="ar-remove" data-ar-remove="${esc(id)}" aria-label="Hapus alokasi ${esc(id)}" ${!map.has(id)?'disabled':''}>×</button></td></tr>`;}).join('')}</tbody></table></div><footer><button type="button" class="ar-button" data-ar-add ${eligible.every(i=>map.has(i.id))?'disabled':''}>+ Tambah Alokasi</button><span>Status sumber tetap Open / Partial</span></footer><p class="ar-allocation-error" data-ar-allocation-error role="alert" hidden></p></section>
        <div class="ar-allocation-summary"><div><span>Σ Total Alokasi Contoh</span><strong data-ar-total>Belum tersedia</strong></div><div><span>Sisa Payment Contoh</span><strong data-ar-remaining>Belum tersedia</strong></div></div><p class="ar-payment-note">Sisa ini bukan saldo unapplied SAP. Alokasi tidak mengubah status invoice.</p>
        <div class="ar-actions"><button type="button" class="ar-button" data-ar-save>▣ Simpan Draft Lokal</button><button type="button" class="ar-button ar-primary" disabled aria-describedby="ar-approval-unavailable">➤ Ajukan Review</button><button type="button" class="ar-button" disabled title="Bukti SAP belum tersedia">Bukti SAP ↗</button></div><p class="ar-source-note ar-draft-note">Draft disimpan di sesi browser, bukan database FAROS.</p><details class="ar-local-history"><summary>Riwayat skenario sesi (${state.history.length})</summary><ul>${state.history.map(h=>`<li>${esc(h)}</li>`).join('')||'<li>Belum ada skenario lokal tersimpan.</li>'}</ul></details>`;
        totals();
    }
    function totals(){
        const r=result(),p=payment();if($('[data-ar-total]')){$('[data-ar-total]').textContent=r.error?'Tidak valid':money(r.total);$('[data-ar-remaining]').textContent=r.error?'Periksa alokasi':money(p.amount-r.total);$('[data-ar-allocation-error]').textContent=r.error;$('[data-ar-allocation-error]').hidden=!r.error;$('[data-ar-save]').disabled=!!r.error;}updateQuality();
    }
    function save(){
        const r=result(),p=payment();if(r.error){feedback(r.error,true);return;}
        const payload=JSON.stringify({status:'LOCAL_AR_SCENARIO_ONLY',scope:data.scope,as_of:data.as_of,cutoff:cutoff(),payment:p.id,allocations:[...entries()].map(([id,amount])=>({id,amount:Number(amount)})),total:r.total,remaining:p.amount-r.total}),button=$('[data-ar-save]');button.disabled=true;
        try{if(payload===state.saved&&sessionStorage.getItem(STORAGE)===payload){feedback('Skenario yang sama sudah tersimpan; tidak digandakan.');return;}sessionStorage.setItem(STORAGE,payload);state.saved=payload;state.history.push(`${p.id} · ${money(r.total)} · skenario browser`);renderDetail();feedback('Skenario lokal tersimpan di sesi browser. Tidak mengubah FAROS, SAP atau pelunasan AR.');}
        catch{feedback('Skenario gagal disimpan: penyimpanan browser tidak tersedia. Tidak ada perubahan finansial.',true);}
        finally{if(button.isConnected)button.disabled=false;}
    }
    root.addEventListener('click',event=>{
        const b=event.target.closest('button');if(!b)return;
        if(b.matches('[data-ar-select]')){state.selected=b.dataset.arSelect;renderList();$(`[data-ar-select="${state.selected}"]`).focus({preventScroll:true});}
        if(b.matches('[data-ar-select-payment]')){const p=data.payments.find(p=>p.id===b.dataset.arSelectPayment);state.selected=data.invoices.find(i=>i.partner===p.partner&&!i.conflict&&i.source_on<=cutoff())?.id??null;renderDetail();updateQuality();}
        if(b.matches('[data-ar-filter-toggle]')){const p=$('#ar-filter-options');p.hidden=!p.hidden;b.setAttribute('aria-expanded',String(!p.hidden));}
        if(b.matches('[data-ar-reset]'))$('[data-ar-filters]').reset();
        if(b.matches('[data-ar-prev],[data-ar-next]')){page+=b.matches('[data-ar-prev]')?-1:1;renderList();}
        if(b.matches('[data-ar-remove]')){entries().delete(b.dataset.arRemove);renderDetail();$('[data-ar-add]').focus();}
        if(b.matches('[data-ar-add]')){const p=payment(),next=data.invoices.find(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff()&&!entries().has(i.id));if(next){entries().set(next.id,String(Math.min(next.outstanding,Math.max(0,p.amount-(result().total??0)))));renderDetail();$(`[data-ar-amount="${next.id}"]`).focus();}}
        if(b.matches('[data-ar-save]'))save();
        if(b.matches('[data-ar-document]'))feedback(`${b.dataset.arDocument} adalah contoh. Bukti SAP asli belum tersedia.`);
        if(b.matches('[data-ar-guide]')){const p=$('[data-ar-guide-text]');p.hidden=!p.hidden;b.setAttribute('aria-expanded',String(!p.hidden));}
    });
    root.addEventListener('change',event=>{
        const e=event.target;
        if(e.matches('[data-ar-invoice]')){const i=data.invoices.find(i=>i.id===e.dataset.arInvoice);if(e.checked)entries().set(i.id,String(Math.min(i.outstanding,Math.max(0,payment().amount-(result().total??0)))));else entries().delete(i.id);renderDetail();$(`[data-ar-invoice="${i.id}"]`).focus();}
        if(e.matches('[data-ar-customer],[data-ar-status],[data-ar-aging],[data-ar-page-size],[data-ar-cutoff]')){page=1;$('[data-ar-feedback]').hidden=true;if(!portfolio(data,cutoff()))feedback('Cut-off wajib valid dan tidak melewati snapshot fixture.',true);renderList();}
    });
    root.addEventListener('input',event=>{const e=event.target;if(e.matches('[data-ar-amount]')){entries().set(e.dataset.arAmount,e.value);totals();}if(e.matches('[data-ar-query]')){clearTimeout(timer);$('[data-ar-invoice-list]').setAttribute('aria-busy','true');timer=setTimeout(()=>{if(!root.isConnected)return;page=1;renderList();$('[data-ar-invoice-list]').removeAttribute('aria-busy');},140);}});
    root.addEventListener('submit',e=>{if(e.target.matches('[data-ar-filters]'))e.preventDefault();});
    root.addEventListener('reset',e=>{if(e.target.matches('[data-ar-filters]'))queueMicrotask(()=>{clearTimeout(timer);page=1;$('[data-ar-invoice-list]').removeAttribute('aria-busy');$('[data-ar-feedback]').hidden=true;renderList();});});
    renderList();root.dataset.ready='true';
}
