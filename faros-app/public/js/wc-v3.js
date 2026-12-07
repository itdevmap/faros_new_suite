/* UI-06 private fixture presentation. No budget/forecast/approval business service. */
import { mountShell } from './v3-shell.js';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=v=>new Intl.NumberFormat('id-ID',{maximumFractionDigits:0}).format(v);
const money=v=>v===null||v===undefined?'Belum tersedia':`${v<0?'−':''}Rp ${num(Math.abs(v))}`;
const compact=v=>v===null?'—':`${(v/1e9).toLocaleString('id-ID',{maximumFractionDigits:2})} M`;
const integer=v=>Number.isSafeInteger(v)&&v>=0;
const known=(a,b,operation)=>integer(a)&&integer(b)&&Number.isSafeInteger(operation(a,b))?operation(a,b):null;
const states=new Map(),STORAGE='faros.wc.synthetic-budget.v1';
export function weekMetrics(w,asOf){
    const historical=w.end<asOf,ar=historical&&integer(w.actual_ar)?w.actual_ar:null,ap=historical&&integer(w.actual_ap)?w.actual_ap:null;
    // Nonzero funding needs genuine inclusion/evidence service; none exists in this UI.
    const funding=w.funding===0?0:null;
    let ending=integer(w.beginning_balance)&&integer(w.planned_ar)&&integer(w.planned_ap)&&funding===0?w.beginning_balance+w.planned_ar-w.planned_ap:null;
    if(!Number.isSafeInteger(ending))ending=null;
    return {actual_ar:ar,actual_ap:ap,ar_variance:known(ar,w.budget_ar,(a,b)=>a-b),ap_variance:known(w.budget_ap,ap,(b,a)=>b-a),ending,included_funding:funding};
}
export function cutoffSummary(accounts,company,includeProvisional=false){
    const rows=accounts.filter(a=>company==='GROUP'||a.company===company),verified=rows.filter(a=>a.status==='VERIFIED'&&integer(a.balance));
    const sum=rows=>{const n=rows.reduce((n,a)=>n+a,0);return Number.isSafeInteger(n)?n:null;};
    const knownBalance=verified.length?sum(verified.map(a=>a.balance)):null;
    const values=rows.map(a=>a.status==='VERIFIED'&&integer(a.balance)?a.balance:a.status==='PROVISIONAL'&&includeProvisional&&integer(a.last_known_balance)?a.last_known_balance:null);
    return {rows,known:knownBalance,opening:company!=='GROUP'&&values.length&&values.every(v=>v!==null)?sum(values):null,incomplete:rows.length===0||values.some(v=>v===null)||company==='GROUP'};
}
export function budgetScenario(data,week,scope,ar,ap,reason){
    if(!['company','source','environment','company_db','currency'].every(k=>scope[k]===data.scope[k]))return {error:'Company, sumber atau mata uang di luar konteks contoh.'};
    if(!week||!data.weeks.some(w=>w.week_id===week.week_id&&w.status==='Draft')||week.status!=='Draft')return {error:'Baseline Approved/Review terkunci; layanan revisi belum tersedia.'};
    if(!/^\d+$/.test(ar)||!/^\d+$/.test(ap))return {error:'Isi rupiah bulat nonnegatif; kosong bukan nol.'};
    const amounts=[Number(ar),Number(ap)];if(!amounts.every(integer)||!Number.isSafeInteger(amounts[0]+amounts[1]))return {error:'Nominal melebihi batas aritmetika aman.'};
    if(!reason.trim()||reason.trim().length>300)return {error:'Alasan skenario wajib diisi, maksimal 300 karakter.'};
    return {error:'',budget_ar:amounts[0],budget_ap:amounts[1],reason:reason.trim()};
}
export function mount(root,data){
    if(root.dataset.ready)return;mountShell(root);
    const $=s=>root.querySelector(s),all=s=>[...root.querySelectorAll(s)];
    const context=JSON.stringify([data.scope,data.as_of]);
    if(!states.has(context))states.set(context,{company:data.company,week:data.weeks.find(w=>w.start<=data.as_of&&w.end>=data.as_of)?.week_id??data.weeks[0].week_id,drafts:new Map(),history:[],saved:'',provisional:false});
    const state=states.get(context);let timer;
    const requested=new URLSearchParams(location.search).get('week');if(data.weeks.some(w=>w.week_id===requested))state.week=requested;
    const week=()=>data.weeks.find(w=>w.week_id===state.week),primary=()=>state.company===data.company;
    const weeks=()=>primary()?data.weeks:[];
    const currentMetrics=()=>primary()?weekMetrics(week(),data.as_of):null;
    const draft=()=>{const w=week();if(!state.drafts.has(w.week_id))state.drafts.set(w.week_id,{ar:String(w.budget_ar),ap:String(w.budget_ap),reason:''});return state.drafts.get(w.week_id);};
    const link=tab=>{const u=new URL(location.href);u.search='';u.searchParams.set('tab',tab);return u.pathname+u.search;};
    function feedback(message,error=false){const e=$('[data-wc-feedback]');e.textContent=message;e.hidden=false;e.classList.toggle('error',error);e.setAttribute('role',error?'alert':'status');}
    const badge=(text,kind='')=>`<span class="wc-badge ${kind}">${esc(text)}</span>`;
    const variance=v=>`<span class="${v===null?'wc-unknown':v<0?'wc-negative':'wc-positive'}">${money(v)}</span>`;
    const empty=message=>`<div class="wc-empty"><strong>Belum tersedia</strong><p>${message}</p></div>`;
    function renderAccounts(){
        if(!$('[data-wc-accounts]'))return;
        const balance=cutoffSummary(data.cutoff_accounts,state.company,state.provisional),bank=$('[data-wc-bank]')?.value??'',rows=balance.rows.filter(a=>!bank||a.bank===bank);
        $('[data-wc-accounts]').innerHTML=rows.length?`<table class="wc-small-table"><caption class="visually-hidden">Saldo rekening sumber sintetis, bukan bukti operasional</caption><thead><tr><th>Rekening / Perusahaan</th><th>Saldo (Rp)</th><th>Status fixture</th></tr></thead><tbody>${rows.map(a=>`<tr><td>${esc(a.bank)}<small>${esc(a.company)}</small></td><td>${money(a.balance)}${a.status==='PROVISIONAL'?`<small>Last-known ${money(a.last_known_balance)}</small>`:''}</td><td>${badge(a.status,a.status.toLowerCase())}</td></tr>`).join('')}</tbody></table>`:empty('Tidak ada rekening dalam filter ini.');
        $('[data-wc-accounts]').innerHTML+=`<p class="wc-total">${state.company==='GROUP'?'Subtotal diketahui (bukan total grup)':'Saldo awal eligible contoh'}<strong>${money(state.company==='GROUP'?balance.known:balance.opening)}</strong></p><p class="wc-caption">Bukti operasional: Belum tersedia. Tidak ada nomor rekening riil.</p>`;
        if($('[data-wc-provisional-result]')){$('[data-wc-provisional]').checked=state.provisional;$('[data-wc-provisional-result]').textContent=`Saldo awal skenario: ${money(balance.opening)}. ${state.provisional?'Last-known hanya untuk ilustrasi; bukan VERIFIED.':'PROVISIONAL belum disertakan.'} Forecast tetap belum tersedia jika rencana tidak lengkap.`;}
    }
    function renderFunding(){
        if(!$('[data-wc-funding]'))return;
        const rows=data.funding.filter(f=>state.company==='GROUP'||f.company===state.company);
        $('[data-wc-funding]').innerHTML=rows.length?`<table class="wc-small-table"><caption class="visually-hidden">Proposal funding, bukan kas tersedia</caption><thead><tr><th>Dari → Tujuan</th><th>Nominal / Minggu</th><th>Status</th></tr></thead><tbody>${rows.map(f=>`<tr><td>${esc(f.from_company)} → ${esc(f.company)}</td><td>${money(f.amount)}<small>${esc(f.week_id)}</small></td><td>${badge(f.status,'draft')}</td></tr>`).join('')}</tbody></table><p class="wc-total">Proposal contoh<strong>${money(rows.reduce((n,f)=>n+f.amount,0))}</strong></p><p class="wc-caption">Draft dikecualikan dari forecast; bukti pencairan/clearing belum tersedia.</p>`:empty('Tidak ada proposal funding contoh untuk perusahaan ini. Approved/cash funding operasional belum tersedia.');
    }
    function renderWeeks(){
        if(!$('[data-wc-week-table]'))return;
        $('[data-wc-week-table]').innerHTML=weeks().length?`<table class="wc-week-table"><caption class="visually-hidden">Budget dan actual lima minggu sintetis, seluruh subset</caption><thead><tr><th>Minggu / Periode</th><th>Saldo Awal</th><th>Budget AR</th><th>Actual AR</th><th>Variance AR</th><th>Budget AP</th><th>Actual AP</th><th>Variance AP</th><th>Forecast Akhir</th><th>Status Sumber</th></tr></thead><tbody>${weeks().map(w=>{const m=weekMetrics(w,data.as_of);return `<tr class="${w.week_id===state.week?'selected':''}" data-wc-week-row="${w.week_id}"><td><a href="${esc(link('Budget Mingguan')+'&week='+w.week_id)}" data-premium-nav>${esc(w.week_id)}</a><small>${esc(w.start.slice(5))}–${esc(w.end.slice(5))}</small></td><td>${num(w.beginning_balance)}</td><td>${num(w.budget_ar)}</td><td class="${m.actual_ar===null?'wc-unknown':''}">${m.actual_ar===null?'Belum tersedia':num(m.actual_ar)}</td><td>${variance(m.ar_variance)}</td><td>${num(w.budget_ap)}</td><td class="${m.actual_ap===null?'wc-unknown':''}">${m.actual_ap===null?'Belum tersedia':num(m.actual_ap)}</td><td>${variance(m.ap_variance)}</td><td class="wc-forecast-value">${money(m.ending)}</td><td>${badge(w.status,w.status.toLowerCase())}<small>fixture saja</small></td></tr>`;}).join('')}</tbody></table>`:empty('Budget mingguan perusahaan/grup belum tersedia. Tidak mendistribusikan budget PMO ke perusahaan lain.');
    }
    function renderCharts(){
        if(!$('[data-wc-chart]'))return;
        if(!weeks().length){$('[data-wc-chart]').innerHTML=empty('Forecast konsolidasi/perusahaan belum lengkap. Tidak memakai subtotal parsial.');return;}
        const width=520,height=238,top=25,bottom=198,left=43,right=12,plot=height-top-40,max=Math.max(...data.weeks.map(w=>weekMetrics(w,data.as_of).ending??0),1e9)*1.12;
        const y=v=>bottom-v/max*plot,x=i=>left+38+i*(width-left-right-25)/5;
        const colors=['#07863a','#6dce91','#e4a11c','#ffdc86'];
        let svg=`<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="Budget AR/AP dan actual W46, forecast akhir W46 sampai W50 dalam miliar rupiah"><title>Actual W47+ tidak tersedia; tidak digambar sebagai nol</title>`;
        for(let i=0;i<=4;i++){const v=max*i/4;svg+=`<line x1="${left}" x2="${width-right}" y1="${y(v)}" y2="${y(v)}" stroke="#d9e8df"/><text x="${left-6}" y="${y(v)+4}" text-anchor="end">${(v/1e9).toLocaleString('id-ID',{maximumFractionDigits:1})} M</text>`;}
        weeks().forEach((w,i)=>{const m=weekMetrics(w,data.as_of),values=[w.budget_ar,m.actual_ar,w.budget_ap,m.actual_ap];values.forEach((v,j)=>{if(v!==null)svg+=`<rect x="${x(i)-27+j*13}" y="${y(v)}" width="11" height="${bottom-y(v)}" rx="2" fill="${colors[j]}"><title>${w.week_id}: ${['Budget AR','Actual AR','Budget AP','Actual AP'][j]} ${money(v)}</title></rect>`;});svg+=`<text x="${x(i)}" y="220" text-anchor="middle">${w.week_id.slice(5)}</text>`;});
        const points=weeks().map((w,i)=>[x(i),y(weekMetrics(w,data.as_of).ending)]);svg+=`<polyline points="${points.map(p=>p.join(',')).join(' ')}" fill="none" stroke="#07912f" stroke-width="2.2" stroke-dasharray="5 4"/>`;
        points.forEach(([px,py],i)=>{svg+=`<circle cx="${px}" cy="${py}" r="4" fill="white" stroke="#078633" stroke-width="2"/><text x="${px}" y="${py-10}" text-anchor="middle" class="wc-chart-label">${compact(weekMetrics(weeks()[i],data.as_of).ending)}</text>`;});svg+='</svg>';$('[data-wc-chart]').innerHTML=svg;
    }
    function renderInsights(){
        const m=currentMetrics(),w=primary()?week():null,closed=weeks().filter(w=>{const m=weekMetrics(w,data.as_of);return m.actual_ar!==null&&m.actual_ap!==null;}).length;
        if($('[data-wc-ring]')){const ratio=weeks().length?closed/weeks().length*100:null;$('[data-wc-ring]').style.setProperty('--ratio',ratio??0);$('[data-wc-coverage-ratio]').textContent=ratio===null?'—':num(ratio)+'%';$('[data-wc-coverage-count]').textContent=weeks().length?`${closed} dari ${weeks().length} minggu contoh`:'Coverage belum tersedia';
            all('[data-wc-insight]').forEach(e=>{const k=e.dataset.wcInsight,v=k.startsWith('budget')?w?.[k]:m?.[k];e.textContent=money(v);e.classList.toggle('wc-negative',v<0);});
            $('[data-wc-cutoff-risk]').textContent=state.company==='GROUP'?'Konsolidasi tidak lengkap: saldo provisional/missing dan eliminasi transfer belum diverifikasi.':'Saldo fixture bukan bukti operasional. PROVISIONAL/MISSING tidak otomatis menjadi saldo nol.';
        }
        if($('[data-wc-coverage]'))$('[data-wc-coverage]').textContent=weeks().length?`Actual lengkap pada ${closed}/${weeks().length} minggu fixture; as-of ${data.as_of}. W47 sedang berjalan. Coverage rekening operasional belum tersedia.`:'Coverage actual belum tersedia untuk perusahaan/grup ini.';
    }
    function validateForm(){
        if(!$('[data-wc-budget-form]'))return;
        const d=draft(),r=budgetScenario(data,week(),{...data.scope,company:state.company},d.ar,d.ap,d.reason),eligible=primary()&&week().status==='Draft';
        all('[data-wc-budget-ar],[data-wc-budget-ap],[data-wc-budget-reason],[data-wc-reset-budget]').forEach(e=>e.disabled=!eligible);
        $('[data-wc-save]').disabled=!eligible||!!r.error;$('[data-wc-budget-error]').hidden=!r.error;$('[data-wc-budget-error]').textContent=r.error;
        return r;
    }
    function renderBudget(){
        if(!$('[data-wc-budget-form]'))return;
        const w=week(),d=draft();$('[data-wc-budget-ar]').value=primary()?d.ar:'';$('[data-wc-budget-ap]').value=primary()?d.ap:'';$('[data-wc-budget-reason]').value=primary()?d.reason:'';
        $('[data-wc-budget-summary]').innerHTML=`<div class="wc-budget-heading"><h3>${esc(state.company)} · ${esc(w.week_id)}</h3>${primary()?badge(w.status+' (sumber contoh)',w.status.toLowerCase()):badge('Baseline belum tersedia')}</div><p class="wc-note">${esc(w.start)} – ${esc(w.end)} · IDR · Semua rekening (agregat)</p>`;
        $('[data-wc-baseline]').innerHTML=primary()?`<dl class="wc-data-list"><div><dt>Baseline Budget AR</dt><dd>${money(w.budget_ar)}</dd></div><div><dt>Baseline Budget AP</dt><dd>${money(w.budget_ap)}</dd></div><div><dt>Rencana AR / AP</dt><dd>${money(w.planned_ar)} / ${money(w.planned_ap)}</dd></div><div><dt>Forecast sumber</dt><dd>${money(weekMetrics(w,data.as_of).ending)}</dd></div><div><dt>Versi approved operasional</dt><dd>Belum tersedia</dd></div></dl>`:empty('Baseline tidak tersedia untuk perusahaan/grup ini.');
        $('[data-wc-history-caption]').textContent=`Riwayat skenario sesi (${state.history.length})`;$('[data-wc-history]').innerHTML=state.history.map(h=>`<li>${esc(h)}</li>`).join('')||'<li>Belum ada skenario tersimpan.</li>';validateForm();
    }
    function renderPlan(){
        const container=$('[data-wc-plan-table]');if(!container)return;
        const kind=container.dataset.kind,query=$('[data-wc-plan-query]').value.trim().toLocaleLowerCase('id'),rows=data[kind+'_plan'].filter(r=>r.company===state.company&&r.week_id===state.week&&(!query||JSON.stringify(r).toLocaleLowerCase('id').includes(query)));
        container.innerHTML=rows.length?`<table class="wc-plan-table"><thead><tr><th>Dokumen / Partner</th><th>Tanggal Rencana</th><th>Nominal (Rp)</th><th>${kind==='ar'?'Probabilitas':'Prioritas'}</th><th>Status Sumber</th></tr></thead><tbody>${rows.map(r=>`<tr><td><button type="button" class="wc-link" data-wc-document="${esc(r.doc)}">${esc(r.doc)}</button><small>${esc(r.customer??r.supplier)}</small></td><td>${esc(r.expected_date)}</td><td>${money(r.expected_amount)}</td><td>${kind==='ar'?num(r.probability*100)+'%':esc(r.priority)}</td><td>${badge(r.status)}</td></tr>`).join('')}</tbody></table>`:empty('Tidak ada baris rencana contoh untuk minggu/perusahaan/filter ini. Data tidak tersedia bukan nominal nol.');
        $('[data-wc-plan-total]').textContent=rows.length?`Subtotal baris terfilter: ${money(rows.reduce((n,r)=>n+r.expected_amount,0))}.${kind==='ar'?` Berbobot probabilitas: ${money(rows.reduce((n,r)=>n+Math.round(r.expected_amount*r.probability),0))}; forecast sumber memakai nominal gross, bukan bobot tersembunyi.`:' Prioritas High/Normal tidak membuktikan tagihan telah dibayar.'}`:'Rencana sumber per dokumen belum tersedia dalam hasil ini.';
        $('[data-wc-plan-detail]').textContent='Pilih dokumen untuk melihat konteks contoh. Tidak ada bukti SAP asli.';
    }
    function renderOtherTables(){
        if($('[data-wc-forecast]'))$('[data-wc-forecast]').innerHTML=weeks().length?`<table class="wc-plan-table"><thead><tr><th>Minggu</th><th>Opening Contoh</th><th>Planned AR</th><th>Planned AP</th><th>Funding Termasuk</th><th>Ending Contoh</th></tr></thead><tbody>${weeks().map(w=>{const m=weekMetrics(w,data.as_of);return `<tr><td>${esc(w.week_id)}</td><td>${money(w.beginning_balance)}</td><td>${money(w.planned_ar)}</td><td>${money(w.planned_ap)}</td><td>${money(m.included_funding)}</td><td>${money(m.ending)}</td></tr>`;}).join('')}</tbody></table>`:empty('Saldo awal/rencana lengkap dan eliminasi antarperusahaan belum tersedia.');
        if($('[data-wc-comparison]'))$('[data-wc-comparison]').innerHTML=weeks().length?`<table class="wc-plan-table"><thead><tr><th>Minggu / Status Sumber</th><th>Budget AR</th><th>Actual AR</th><th>Variance AR</th><th>Budget AP</th><th>Actual AP</th><th>Variance AP</th><th>Coverage Fixture</th></tr></thead><tbody>${weeks().map(w=>{const m=weekMetrics(w,data.as_of);return `<tr><td>${esc(w.week_id)}<small>${esc(w.status)} · bukan approval riil</small></td><td>${money(w.budget_ar)}</td><td>${money(m.actual_ar)}</td><td>${variance(m.ar_variance)}</td><td>${money(w.budget_ap)}</td><td>${money(m.actual_ap)}</td><td>${variance(m.ap_variance)}</td><td>${m.actual_ar===null?'Belum tersedia':esc(w.actual_completeness)}</td></tr>`;}).join('')}</tbody></table>`:empty('Perbandingan grup/perusahaan belum tersedia.');
    }
    function render(){
        $('[data-wc-company]').value=state.company;$('[data-wc-week]').value=state.week;
        const w=primary()?week():null,m=currentMetrics(),balance=cutoffSummary(data.cutoff_accounts,state.company,false);
        for(const [key,value] of Object.entries({opening:balance.opening,ar:w?.budget_ar,ap:w?.budget_ap,ending:m?.ending}))$(`[data-wc-kpi="${key}"] .v3-kpi-copy>strong`).textContent=money(value);
        $('[data-wc-context-note]').textContent=state.company==='GROUP'?'Konsolidasi belum lengkap; bukan total grup':`${state.company} · ${state.week} · Semua rekening (agregat)`;
        renderWeeks();renderAccounts();renderFunding();renderCharts();renderInsights();renderBudget();renderPlan();renderOtherTables();
    }
    root.addEventListener('change',e=>{if(e.target.matches('[data-wc-company]')){state.company=e.target.value;state.provisional=false;$('[data-wc-feedback]').hidden=true;render();}if(e.target.matches('[data-wc-week]')){state.week=e.target.value;$('[data-wc-feedback]').hidden=true;render();}if(e.target.matches('[data-wc-bank]'))renderAccounts();if(e.target.matches('[data-wc-provisional]')){state.provisional=e.target.checked;renderAccounts();}});
    root.addEventListener('input',e=>{if(e.target.matches('[data-wc-budget-ar],[data-wc-budget-ap],[data-wc-budget-reason]')){const d=draft();d.ar=$('[data-wc-budget-ar]').value;d.ap=$('[data-wc-budget-ap]').value;d.reason=$('[data-wc-budget-reason]').value;validateForm();}if(e.target.matches('[data-wc-plan-query]')){clearTimeout(timer);$('[data-wc-plan-table]').setAttribute('aria-busy','true');timer=setTimeout(()=>{if(!root.isConnected)return;renderPlan();$('[data-wc-plan-table]').removeAttribute('aria-busy');},140);}});
    root.addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;if(b.matches('[data-wc-reset-budget]')){state.drafts.delete(state.week);renderBudget();feedback('Skenario direset ke nilai sumber; baseline tidak berubah.');}if(b.matches('[data-wc-document]')){const kind=$('[data-wc-plan-table]').dataset.kind,r=data[kind+'_plan'].find(r=>r.doc===b.dataset.wcDocument&&r.company===state.company&&r.week_id===state.week);if(r)$('[data-wc-plan-detail]').textContent=`${r.doc} · ${r.company} · ${r.expected_date} · ${money(r.expected_amount)}. Sumber: fixture rencana November. Bukti SAP asli belum tersedia; bukan pelunasan.`;}});
    root.addEventListener('submit',e=>{if(!e.target.matches('[data-wc-budget-form]'))return;e.preventDefault();const r=validateForm();if(r.error||$('[data-wc-save]').disabled)return;const payload=JSON.stringify({status:'LOCAL_WC_BUDGET_SCENARIO_ONLY',scope:data.scope,as_of:data.as_of,week:state.week,budget_ar:r.budget_ar,budget_ap:r.budget_ap,reason:r.reason}),button=$('[data-wc-save]');button.disabled=true;try{if(payload===state.saved&&sessionStorage.getItem(STORAGE)===payload){feedback('Skenario yang sama sudah tersimpan; tidak digandakan.');return;}sessionStorage.setItem(STORAGE,payload);state.saved=payload;state.history.push(`${state.week} · AR ${money(r.budget_ar)} / AP ${money(r.budget_ap)} · ${r.reason}`);renderBudget();feedback('Skenario tersimpan di sesi browser. Baseline, rencana, actual, forecast, FAROS dan SAP tidak berubah.');}catch{feedback('Gagal menyimpan: penyimpanan browser tidak tersedia. Tidak ada budget finansial tersimpan.',true);}finally{validateForm();}});
    render();root.dataset.ready='true';
}
