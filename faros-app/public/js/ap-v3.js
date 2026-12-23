/* UI-05: synthetic presentation only, never a settlement/approval service. Integer IDR scenarios. */
import { mountShell } from './v3-shell.js?v=20261222-shared-period';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=v=>new Intl.NumberFormat('id-ID',{maximumFractionDigits:0}).format(v);
const money=v=>v===null?'Belum tersedia':`Rp ${num(v)}`;
const displayDate=v=>v?v.split('-').reverse().join('/'):'Belum tersedia';
const states=new Map(), STORAGE='faros.ap.synthetic-scenario.v1';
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
    const vendors=new Map();let total=0;
    for(const i of invoices){const bucket=agingFor(i,cutoff);buckets[bucket]+=i.outstanding;total+=i.outstanding;if(!['current','unknown'].includes(bucket))vendors.set(i.partner,(vendors.get(i.partner)??0)+i.outstanding);}
    return {invoices,buckets,total,current:buckets.current,overdue:total-buckets.current-buckets.unknown,unclassified:buckets.unknown,vendors:[...vendors].sort((a,b)=>b[1]-a[1])};
}
export function validateApScenario(data,payment,entries,cutoff){
    if(!validDate(cutoff)||cutoff>data.as_of)return {error:'Cut-off wajib valid dan tidak melewati snapshot fixture.',total:null};
    if(!payment||payment.source_on>cutoff)return {error:'Payment belum tersedia pada cut-off contoh ini.',total:null};
    if(!scopeKeys.every(k=>payment[k]===data.scope[k]))return {error:'Payment di luar company, sumber atau mata uang contoh.',total:null};
    let total=0;const seen=new Set();
    for(const [id,raw] of entries){
        if(seen.has(id))return {error:'Invoice yang sama tidak boleh dialokasikan dua kali.',total:null};seen.add(id);
        const invoice=data.invoices.find(i=>i.id===id);
        if(!invoice||invoice.partner!==payment.partner||!scopeKeys.every(k=>invoice[k]===payment[k]))return {error:'Invoice berbeda vendor, company, sumber atau mata uang.',total:null};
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
    const vendorIcon=$('.v3-page-symbol svg').outerHTML;
    const context=JSON.stringify([data.scope,data.as_of]);
    if(!states.has(context))states.set(context,{selected:data.invoices[0]?.id??null,allocations:new Map(),saved:'',history:[]});
    const state=states.get(context);let page=1,timer;
    const cutoff=()=>$('[data-ap-cutoff]')?.value??data.as_of;
    const selected=()=>data.invoices.find(i=>i.id===state.selected);
    const payment=()=>{const i=selected();return i&&!i.conflict&&portfolio(data,cutoff())&&i.source_on<=cutoff()?data.payments.find(p=>p.partner===i.partner&&p.source_on<=cutoff()):null;};
    const entries=()=>{const p=payment();if(!p)return new Map();if(!state.allocations.has(p.id)){state.allocations.set(p.id,new Map(data.invoices.filter(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff()).slice(0,3).map(i=>[i.id,String(i.outstanding)])));}return state.allocations.get(p.id);};
    const result=()=>validateApScenario(data,payment(),entries(),cutoff());
    function feedback(text,error=false){const e=$('[data-ap-feedback]');e.textContent=text;e.hidden=false;e.classList.toggle('error',error);e.setAttribute('role',error?'alert':'status');}
    function insights(){
        const p=portfolio(data,cutoff()),due=p?p.invoices.filter(i=>!i.conflict&&validDate(i.due_on)&&i.due_on>=cutoff()&&Date.parse(i.due_on+'T00:00:00Z')-Date.parse(cutoff()+'T00:00:00Z')<=7*86400000):null;
        for(const key of ['total','current','overdue'])$(`[data-ap-kpi="${key}"] .v3-kpi-copy>strong`).textContent=money(p?.[key]??null);
        if($('[data-ap-asof]'))$('[data-ap-asof]').textContent=validDate(cutoff())?displayDate(cutoff()):'tidak valid';
        if($('[data-ap-cutoff-summary]'))$('[data-ap-cutoff-summary]').textContent=`Due date sintetis · ${money(p?.unclassified??null)} belum terklasifikasi. Status sumber tidak dihitung ulang.`;
        if($('[data-ap-due-count]')){
            $('[data-ap-due-count]').textContent=due===null?'Belum tersedia':`${due.length} tagihan contoh`;
            $('[data-ap-due-amount]').textContent=money(due===null?null:due.reduce((a,i)=>a+i.outstanding,0));
            $('[data-ap-due-vendors]').textContent=due===null?'Cut-off tidak valid':[...new Set(due.map(i=>i.partner))].join(', ')||'Tidak ada tagihan dalam rentang contoh.';
            $('[data-ap-conflict-total]').textContent=p?`${p.invoices.filter(i=>i.conflict).length} baris / ${money(p.unclassified)}`:'Belum tersedia';
        }
        if($('[data-ap-aging-chart]')){
            $('[data-ap-aging-chart]').innerHTML=p?Object.entries(p.buckets).map(([key,value])=>`<div class="ap-aging-row ${key==='unknown'?'unknown':''}"><span>${key==='current'?'Current':key==='unknown'?'Konflik / unknown':key+' hari'}</span><strong>${money(value)}</strong><i><b style="width:${p.total?value/p.total*100:0}%"></b></i><small>${p.total?(value/p.total*100).toLocaleString('id-ID',{maximumFractionDigits:1}):0}%</small></div>`).join(''):'<p>Cut-off tidak valid; hasil tidak ditampilkan.</p>';
            $('[data-ap-top-overdue]').innerHTML=p&&p.vendors.length?p.vendors.slice(0,5).map(([partner,value])=>`<li><span>${esc(partner)}</span><strong>${money(value)}</strong></li>`).join(''):'<li>Belum ada supplier overdue dalam hasil ini.</li>';
        }
        updateQuality();
    }
    function updateQuality(){
        if(!$('[data-ap-ring]'))return;
        const p=payment(),r=result(),valid=p&&!r.error;
        const ratio=valid?Math.round(r.total/p.amount*1000)/10:null;
        $('[data-ap-ring]').style.setProperty('--ratio',ratio??0);$('[data-ap-ratio]').textContent=ratio===null?'—':ratio.toLocaleString('id-ID')+'%';
        $('[data-ap-ring]').setAttribute('aria-label',ratio===null?'Proporsi belum tersedia':`${ratio}% alokasi skenario, bukan confidence`);
        $('[data-ap-insight-allocated]').textContent=money(valid?r.total:null);$('[data-ap-insight-remaining]').textContent=money(valid?p.amount-r.total:null);
    }
    function filtered(){
        const p=portfolio(data,cutoff());if(!p)return [];
        const query=$('[data-ap-query]')?.value.trim().toLocaleLowerCase('id')??'',vendor=$('[data-ap-vendor]')?.value,status=$('[data-ap-status]')?.value,age=$('[data-ap-aging]')?.value;
        return p.invoices.filter(i=>(!query||`${i.id} ${i.partner} ${i.outstanding} ${num(i.outstanding)}`.toLocaleLowerCase('id').includes(query))&&(!vendor||i.partner===vendor)&&(!status||i.status===status)&&(!age||(age==='overdue'?!['current','unknown'].includes(agingFor(i,cutoff())):age==='due-soon'?!i.conflict&&validDate(i.due_on)&&i.due_on>=cutoff()&&Date.parse(i.due_on+'T00:00:00Z')-Date.parse(cutoff()+'T00:00:00Z')<=7*86400000:agingFor(i,cutoff())===age)));
    }
    function renderList(){
        if(!$('[data-ap-invoice-list]')){
            if($('[data-ap-payment-list]')){const p=portfolio(data,cutoff())?data.payments.filter(p=>p.source_on<=cutoff()):[];$('[data-ap-payment-list]').innerHTML=p.length?p.map(p=>`<button type="button" class="ap-payment-choice" data-ap-select-payment="${esc(p.id)}"><span>▣</span><div><strong>${esc(p.id)} · ${esc(p.partner)}</strong><small>${displayDate(p.source_on)} · kandidat ilustratif</small></div><b>${money(p.amount)}</b></button>`).join(''):'<div class="ap-empty">Payment belum tersedia pada cut-off ini.</div>';if(!p.length)state.selected=null;}
            renderDetail();insights();return;
        }
        $('[data-ap-vendor-caption]').textContent='Supplier: '+($('[data-ap-vendor]').value||'Semua');
        $('[data-ap-aging-caption]').textContent='Aging: '+($('[data-ap-aging]').selectedOptions[0]?.textContent??'Semua');
        $('[data-ap-status-caption]').textContent='Status: '+($('[data-ap-status]').value||'Semua');
        const rows=filtered(),size=Number($('[data-ap-page-size]').value),pages=Math.max(1,Math.ceil(rows.length/size));page=Math.min(page,pages);const visible=rows.slice((page-1)*size,page*size);
        if(!visible.some(i=>i.id===state.selected))state.selected=visible[0]?.id??null;
        $('[data-ap-invoice-list]').innerHTML=visible.map(i=>{const age=agingFor(i,cutoff());return `<button type="button" class="ap-invoice-row ${state.selected===i.id?'selected':''}" data-ap-select="${esc(i.id)}" aria-pressed="${state.selected===i.id}"><span class="ap-row-check" aria-hidden="true">${state.selected===i.id?'✓':''}</span><span class="ap-row-identity"><strong>${esc(i.id)} ↗</strong><small>${esc(i.partner)}</small></span><span class="ap-due">${i.due_on?displayDate(i.due_on):'Tidak tersedia'}<small>${esc(i.status)}${i.conflict?' · konflik':''}</small></span><span class="ap-row-amount">${num(i.outstanding)}<span class="ap-age ${age==='unknown'?'unknown':age==='current'?'current':'overdue'}">${age==='unknown'?'Konflik':age==='current'?'Current':age+' hari'}</span></span></button>`;}).join('');
        $('[data-ap-empty]').hidden=rows.length>0;$('[data-ap-page-description]').textContent=rows.length?`${(page-1)*size+1}–${Math.min(page*size,rows.length)} dari ${rows.length} contoh`:'0 dari 0';$('[data-ap-page]').textContent=page;$('[data-ap-prev]').disabled=page<=1;$('[data-ap-next]').disabled=page>=pages;
        renderDetail();insights();
    }
    function renderDetail(){
        if(!$('[data-ap-payment-detail]'))return;
        const i=selected(),p=payment(),target=$('[data-ap-payment-detail]');
        if(!p){target.innerHTML=`<div class="ap-empty ap-no-payment"><h3>${i?.conflict?'Konflik data sumber':'Outgoing Payment belum tersedia'}</h3><p>${i?`${esc(i.id)} · ${esc(i.partner)}. `:''}${i?.conflict?'Status Settled masih memiliki outstanding '+money(i.outstanding)+'. Tidak eligible untuk alokasi.':'Belum ada kandidat payment untuk vendor dan cut-off ini. Pilih tagihan yang mempunyai kandidat.'}</p><button type="button" class="ap-button" disabled aria-describedby="ap-approval-unavailable">Ajukan Review</button></div>`;updateQuality();return;}
        const map=entries(),eligible=data.invoices.filter(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff());
        target.innerHTML=`<div class="ap-payment-identity"><span class="ap-vendor-symbol">${vendorIcon}</span><div><small>Supplier · kandidat lokal</small><h3>${esc(p.partner)}</h3><span>${esc(p.id)}</span></div><div class="ap-payment-amount"><small>Jumlah Pembayaran</small><strong>${money(p.amount)}</strong></div></div><dl class="ap-payment-meta"><div><dt>Tanggal contoh</dt><dd>${displayDate(p.source_on)}</dd></div><div><dt>Sumber</dt><dd>Fixture Outgoing Payment</dd></div><div><dt>Referensi</dt><dd>${esc(p.id)}</dd></div></dl>
        <section class="ap-evidence"><h3>▤ Bukti Pendukung <button type="button" class="ap-button" disabled title="Upload/evidence backend belum tersedia">Tambah Bukti</button></h3><div><span>▤ Payment advice <small>Belum tersedia</small></span><span>▤ Bukti bank / SAP <small>Belum diverifikasi</small></span></div></section>
        <section class="ap-allocation"><h3>Alokasi Pembayaran ke Tagihan AP <button type="button" class="ap-button" data-ap-reset-allocation>Isi Alokasi Contoh</button></h3><p>Supplier: ${esc(p.partner)} · hanya kandidat contoh yang sejenis.</p><div class="ap-table-scroll"><table><caption class="visually-hidden">Alokasi skenario tagihan, bukan pelunasan AP</caption><thead><tr><th><span class="visually-hidden">Pilih</span></th><th>Tagihan / Due Date</th><th>Outstanding (Rp)</th><th>Alokasi (Rp)</th><th><span class="visually-hidden">Hapus</span></th></tr></thead><tbody>${[...new Set([...eligible.map(i=>i.id),...map.keys()])].map(id=>{const i=data.invoices.find(i=>i.id===id);return `<tr><td><input type="checkbox" data-ap-invoice="${esc(id)}" aria-label="Alokasikan ${esc(id)}" ${map.has(id)?'checked':''}></td><td><button type="button" class="ap-doc-link" data-ap-document="${esc(id)}">${esc(id)}</button><small>${displayDate(i.due_on)}${i.source_on>cutoff()?' · di luar cut-off':''}</small></td><td>${num(i.outstanding)}</td><td><input type="text" inputmode="numeric" data-ap-amount="${esc(id)}" value="${esc(map.get(id)??'')}" aria-label="Alokasi ${esc(id)} rupiah bulat" ${!map.has(id)?'disabled':''}></td><td><button type="button" class="ap-remove" data-ap-remove="${esc(id)}" aria-label="Hapus alokasi ${esc(id)}" ${!map.has(id)?'disabled':''}>×</button></td></tr>`;}).join('')}</tbody></table></div><footer><button type="button" class="ap-button" data-ap-add ${eligible.every(i=>map.has(i.id))?'disabled':''}>+ Tambah Alokasi</button><span>Status sumber tetap Open / Partial</span></footer><p class="ap-allocation-error" data-ap-allocation-error role="alert" hidden></p></section>
        <div class="ap-allocation-summary"><div><span>Σ Total Alokasi Contoh</span><strong data-ap-total>Belum tersedia</strong></div><div><span>Selisih Payment Contoh</span><strong data-ap-remaining>Belum tersedia</strong></div></div><p class="ap-payment-note">Sisa ini bukan saldo unapplied SAP. Alokasi tidak mengubah status tagihan.</p>
        <div class="ap-actions"><button type="button" class="ap-button" data-ap-save>▣ Simpan Draft Lokal</button><button type="button" class="ap-button ap-primary" disabled aria-describedby="ap-approval-unavailable">➤ Ajukan Review</button><button type="button" class="ap-button" disabled title="Bukti SAP belum tersedia">Bukti SAP ↗</button></div><p class="ap-source-note ap-draft-note">Draft disimpan di sesi browser, bukan database FAROS.</p><details class="ap-local-history"><summary>Riwayat skenario sesi (${state.history.length})</summary><ul>${state.history.map(h=>`<li>${esc(h)}</li>`).join('')||'<li>Belum ada skenario lokal tersimpan.</li>'}</ul></details>`;
        totals();
    }
    function totals(){
        const r=result(),p=payment();if($('[data-ap-total]')){$('[data-ap-total]').textContent=r.error?'Tidak valid':money(r.total);$('[data-ap-remaining]').textContent=r.error?'Periksa alokasi':money(p.amount-r.total);$('[data-ap-allocation-error]').textContent=r.error;$('[data-ap-allocation-error]').hidden=!r.error;$('[data-ap-save]').disabled=!!r.error;}updateQuality();
    }
    function save(){
        const r=result(),p=payment();if(r.error){feedback(r.error,true);return;}
        const payload=JSON.stringify({status:'LOCAL_AP_SCENARIO_ONLY',scope:data.scope,as_of:data.as_of,cutoff:cutoff(),payment:p.id,allocations:[...entries()].map(([id,amount])=>({id,amount:Number(amount)})),total:r.total,remaining:p.amount-r.total}),button=$('[data-ap-save]');button.disabled=true;
        try{if(payload===state.saved&&sessionStorage.getItem(STORAGE)===payload){feedback('Skenario yang sama sudah tersimpan; tidak digandakan.');return;}sessionStorage.setItem(STORAGE,payload);state.saved=payload;state.history.push(`${p.id} · ${money(r.total)} · skenario browser`);renderDetail();feedback('Skenario lokal tersimpan di sesi browser. Tidak mengubah FAROS, SAP atau pelunasan AP.');}
        catch{feedback('Skenario gagal disimpan: penyimpanan browser tidak tersedia. Tidak ada perubahan finansial.',true);}
        finally{if(button.isConnected)button.disabled=false;}
    }
    root.addEventListener('click',event=>{
        const b=event.target.closest('button');if(!b)return;
        if(b.matches('[data-ap-select]')){state.selected=b.dataset.apSelect;renderList();$(`[data-ap-select="${state.selected}"]`).focus({preventScroll:true});}
        if(b.matches('[data-ap-select-payment]')){const p=data.payments.find(p=>p.id===b.dataset.apSelectPayment);state.selected=data.invoices.find(i=>i.partner===p.partner&&!i.conflict&&i.source_on<=cutoff())?.id??null;renderDetail();updateQuality();}
        if(b.matches('[data-ap-filter-toggle]')){const p=$('#ap-filter-options');p.hidden=!p.hidden;b.setAttribute('aria-expanded',String(!p.hidden));}
        if(b.matches('[data-ap-reset]'))$('[data-ap-filters]').reset();
        if(b.matches('[data-ap-prev],[data-ap-next]')){page+=b.matches('[data-ap-prev]')?-1:1;renderList();}
        if(b.matches('[data-ap-remove]')){entries().delete(b.dataset.apRemove);renderDetail();$('[data-ap-add]').focus();}
        if(b.matches('[data-ap-add]')){const p=payment(),next=data.invoices.find(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff()&&!entries().has(i.id));if(next){entries().set(next.id,String(Math.min(next.outstanding,Math.max(0,p.amount-(result().total??0)))));renderDetail();$(`[data-ap-amount="${next.id}"]`).focus();}}
        if(b.matches('[data-ap-reset-allocation]')){const p=payment();let remaining=p.amount;entries().clear();for(const i of data.invoices.filter(i=>i.partner===p.partner&&!i.conflict&&i.status!=='Settled'&&i.source_on<=cutoff()&&scopeKeys.every(k=>i[k]===p[k]))){const amount=Math.min(i.outstanding,remaining);if(amount>0){entries().set(i.id,String(amount));remaining-=amount;}}renderDetail();feedback('Alokasi contoh diisi dari outstanding fixture. Tidak menjalankan matching engine atau mengubah AP.');}
        if(b.matches('[data-ap-save]'))save();
        if(b.matches('[data-ap-document]'))feedback(`${b.dataset.apDocument} adalah contoh. Bukti SAP asli belum tersedia.`);
        if(b.matches('[data-ap-guide]')){const p=$('[data-ap-guide-text]');p.hidden=!p.hidden;b.setAttribute('aria-expanded',String(!p.hidden));}
    });
    root.addEventListener('change',event=>{
        const e=event.target;
        if(e.matches('[data-ap-invoice]')){const i=data.invoices.find(i=>i.id===e.dataset.apInvoice);if(e.checked)entries().set(i.id,String(Math.min(i.outstanding,Math.max(0,payment().amount-(result().total??0)))));else entries().delete(i.id);renderDetail();$(`[data-ap-invoice="${i.id}"]`).focus();}
        if(e.matches('[data-ap-vendor],[data-ap-status],[data-ap-aging],[data-ap-page-size],[data-ap-cutoff]')){page=1;$('[data-ap-feedback]').hidden=true;if(!portfolio(data,cutoff()))feedback('Cut-off wajib valid dan tidak melewati snapshot fixture.',true);renderList();}
    });
    root.addEventListener('input',event=>{const e=event.target;if(e.matches('[data-ap-amount]')){entries().set(e.dataset.apAmount,e.value);totals();}if(e.matches('[data-ap-query]')){clearTimeout(timer);$('[data-ap-invoice-list]').setAttribute('aria-busy','true');timer=setTimeout(()=>{if(!root.isConnected)return;page=1;renderList();$('[data-ap-invoice-list]').removeAttribute('aria-busy');},140);}});
    root.addEventListener('submit',e=>{if(e.target.matches('[data-ap-filters]'))e.preventDefault();});
    root.addEventListener('reset',e=>{if(e.target.matches('[data-ap-filters]'))queueMicrotask(()=>{clearTimeout(timer);page=1;$('[data-ap-invoice-list]').removeAttribute('aria-busy');$('[data-ap-feedback]').hidden=true;renderList();});});
    if($('[data-ap-aging]')){const params=new URLSearchParams(location.search);if(['current','overdue','unknown','due-soon'].includes(params.get('aging')))$('[data-ap-aging]').value=params.get('aging');}
    renderList();root.dataset.ready='true';
}
