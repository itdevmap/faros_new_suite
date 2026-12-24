import {formatScaledAmount} from './working-capital-money.js';

const fixed=value=>{const match=/^(-?)(\d+)(?:\.(\d{1,4}))?$/.exec(String(value));if(!match)throw Error('Nominal tidak valid');return (match[1]?-1n:1n)*(BigInt(match[2])*10000n+BigInt((match[3]||'').padEnd(4,'0')));};
const sum=values=>values.some(v=>v==null)?null:values.reduce((n,v)=>n+fixed(v),0n);

export function mountWeeklyBudget(box){
 const fitMoney=()=>{if(!box.isConnected)return;for(const value of box.querySelectorAll('[data-budget-kpi]')){value.style.fontSize='';let size=parseFloat(getComputedStyle(value).fontSize);while(value.scrollWidth>value.clientWidth+1&&size>9){size-=.5;value.style.fontSize=size+'px';}}};
 const kpis=box.querySelector('.wcw-master-kpis');if(kpis){let width=-1;const observer=new ResizeObserver(entries=>{if(!box.isConnected){observer.disconnect();return;}const next=entries[0].contentRect.width;if(next!==width){width=next;requestAnimationFrame(fitMoney);}});observer.observe(kpis);requestAnimationFrame(fitMoney);}
 if(box.hasAttribute('data-weekly-preparing')){
  let attempts=0;const status=box.querySelector('[data-weekly-prepare-message]');
  async function poll(){if(!box.isConnected)return;if(++attempts>120){status.textContent='Persiapan belum selesai. Gunakan Periksa kembali; hasil belum dinyatakan valid.';return;}
   try{const response=await fetch(location.href,{headers:{Accept:'application/json'},cache:'no-store',credentials:'same-origin'});if(response.redirected||!response.ok)throw Error();const value=await response.json();if(value.status==='READY'){location.reload();return;}if(value.status==='WORKER_REQUIRED'){status.textContent='Worker display belum tersedia. Periksa kesehatan antrean.';return;}if(value.status==='FAILED')status.textContent='Pemeriksaan gagal. Sistem mencoba ulang tanpa mengubah bukti sumber.';}catch{status.textContent='Koneksi atau sesi belum tersedia. Gunakan Periksa kembali.';}
   if(box.isConnected)setTimeout(poll,3000);
  }if(box.dataset.weeklyPreparing!=='WORKER_REQUIRED')setTimeout(poll,1500);return;
 }
 const source=box.querySelector('[data-budget-data]');if(!source)return;
 const data=JSON.parse(source.textContent),drawer=box.querySelector('[data-budget-drawer]'),content=drawer.querySelector('[data-budget-detail-content]'),edit=drawer.querySelector('[data-budget-edit-panel]');
 const money=value=>value===null||value===undefined?'Belum tersedia':(data.currency==='IDR'?'Rp ':data.currency+' ')+formatScaledAmount(typeof value==='bigint'?value:fixed(value));
 let company='all',mode='overview',date=null,category='',returnFocus=null,selectedBank=null;
 const node=(tag,text='',className='')=>{const element=document.createElement(tag);element.textContent=text;if(className)element.className=className;return element;};
 const button=(text,action)=>{const element=node('button',text,'control-button');element.type='button';element.addEventListener('click',action);return element;};
 const group=()=>company==='all'?data.all:data.companies[company];
 function table(headers,rows){const wrapper=node('div','','control-scroll');const table=node('table');if(headers.length>4)table.className='wcw-wide-detail';const head=node('thead'),tr=node('tr');headers.forEach(x=>tr.append(node('th',x)));head.append(tr);table.append(head);const body=node('tbody');for(const row of rows){const tr=node('tr');for(const cell of row){const td=node('td');td.append(cell instanceof Node?cell:document.createTextNode(String(cell??'Belum tersedia')));tr.append(td);}body.append(tr);}if(!rows.length){const tr=node('tr'),td=node('td','Belum ada data sesuai filter.');td.colSpan=headers.length;tr.append(td);body.append(tr);}table.append(body);wrapper.append(table);return wrapper;}
 function link(label,url){const a=node('a',label,'control-link');a.href=url;a.dataset.premiumNav='';return a;}
 function pairs(title,values){const section=node('section','','wcw-transaction-detail');section.append(node('h3',title));const dl=node('dl');for(const [label,value] of values){dl.append(node('dt',label));const dd=node('dd');dd.append(value instanceof Node?value:document.createTextNode(String(value??'Belum tersedia')));dl.append(dd);}section.append(dl);return section;}
 function detailLine(line){
  content.querySelector('[data-budget-line-detail]')?.remove();const bank=group().banks.find(b=>b.id===line.bank_account_id);
  selectedBank=bank?.id||null;updateActualLink();
  let documentLink=line.schedule_snapshot_id?'Master cicilan approved / '+line.description:'Belum tersedia';if(['ar','ap'].includes(line.category)&&line.id&&line.run_id){const url=new URL('/workspace/'+line.category,location.origin);url.search=new URLSearchParams({mode:'operational',run_id:line.run_id,document_id:line.id,tab:line.category==='ar'?'Invoice':'Tagihan'});documentLink=link(line.doc_num,url.href);}
  const panel=pairs('Detail Transaksi '+(mode==='receipt'?'Penerimaan':'Pengeluaran'),[['Perusahaan',data.companies[line.company_id]?.name],['Customer / Penerima',line.partner||line.payee||'Belum ditetapkan'],['Kategori',data.categories[line.category]||line.category],['Dokumen sumber',documentLink],['Identitas SAP',line.invoice_key||'Non-AP lokal'],['Outstanding',line.outstanding===undefined?'Tidak berlaku':money(line.outstanding)],['Nominal rencana',money(line.amount)],['Tanggal rencana',line.date],['Jatuh tempo',line.due_date||'Belum tersedia'],['Rekening',bank?bank.bank+' •'+bank.account+' · '+data.currency:'Belum tersedia'],['Status sumber (snapshot)',line.schedule_snapshot_id?'APPROVED_SCHEDULE':line.source_status],['Data sumber',line.source_id?'SAP mirror #'+line.source_id:line.schedule_snapshot_id?'Master cicilan FAROS approved':'FAROS manual'],['Versi jadwal sumber',line.schedule_snapshot_id||'Tidak berlaku'],['Identitas cicilan',line.installment_id||'Tidak berlaku'],['As-of sumber',line.as_of||'Belum tersedia'],['Status rencana',line.planning_status],['Approval',line.planning_status==='approved'?'APPROVED':'Belum approved'],['Actual',line.actual_status],['Bukti actual','Lihat atribusi bukti tervalidasi di Budget vs Actual'],['PIC',line.pic||'Belum ditetapkan'],['Catatan',line.note||'—']]);panel.dataset.budgetLineDetail='';content.append(panel);panel.scrollIntoView({block:'nearest',behavior:'smooth'});
 }
 function render(){
  const g=group();if(!g)return;drawer.querySelector('h2').textContent='Detail Budget Mingguan — '+g.name;content.replaceChildren();edit.hidden=true;content.hidden=false;drawer.classList.remove('wcw-editor-open');
  if(!g.banks.some(b=>b.id===selectedBank))selectedBank=g.banks[0]?.id||null;updateActualLink();
  if(date){const filterNote=node('div','','wcw-toolbar');filterNote.append(node('span','Tanggal '+date),button('Tampilkan seminggu',()=>{date=null;render();}));content.append(filterNote);}
  drawer.querySelectorAll('[data-budget-pane]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.budgetPane===mode)));
  if(['receipt','payment'].includes(mode)){
   const summary=node('section','','wcw-drawer-summary');content.append(summary);const controls=node('div','','wcw-drawer-search'),search=node('input');search.type='search';search.placeholder='Cari customer / invoice / referensi';search.setAttribute('aria-label','Cari transaksi rencana');const filter=node('select');filter.setAttribute('aria-label','Filter kategori');filter.append(new Option('Semua kategori',''));for(const [key,label] of Object.entries(data.categories))filter.append(new Option(label,key));filter.value=category;controls.append(search,filter);content.append(controls);
   const list=node('div');content.append(list);
   function rows(){const lines=g.lines.filter(l=>l.direction===mode&&(!date||l.date===date)&&(!filter.value||l.category===filter.value)&&(!search.value||(l.partner+' '+l.doc_num+' '+(l.description||'')).toLocaleLowerCase().includes(search.value.toLocaleLowerCase())));const amount=lines.reduce((n,l)=>n+fixed(l.amount),0n);summary.replaceChildren(node('small','Total '+(mode==='receipt'?'Penerimaan':'Pengeluaran')+' Direncanakan'),node('strong',money(amount)),node('small',lines.length+' transaksi'+(date?' · '+date:'')));list.replaceChildren(table(['Tanggal Rencana','Customer / Sumber / Penerima','Kategori','Nominal'],lines.map(l=>[l.date,button(l.partner||l.payee||l.doc_num,()=>detailLine(l)),data.categories[l.category]||l.category,money(l.amount)])));if(lines.length)detailLine(lines[0]);}
   // Stored line directions are singular; tabs use the same canonical names.
   search.addEventListener('input',rows);filter.addEventListener('change',()=>{category=filter.value;rows();});rows();
  }else if(['opening','overview'].includes(mode)){
   content.append(node('p','Saldo bank dan kandidat ditampilkan terpisah. Nomor rekening menampilkan enam digit terakhir.','control-caption'));
   content.append(table(['Bank / Rekening','Cut-off / Bukti','Kas operasional','KMK digunakan','Saldo sumber','Kandidat','Validasi','GL / Selisih'],g.banks.map(b=>[b.bank+' •'+b.account,b.date?link(b.date,b.bank_url):'Belum tersedia',money(b.cash_balance??(b.liquidity_type==='kmk'?null:b.balance)),money(b.kmk_used??'0'),money(b.balance),money(b.candidate),b.status+' · '+b.reason,link('Lihat Bank-to-GL',b.bank_url)])));
   if(!g.banks.length)content.append(node('p','Perusahaan belum memiliki rekening aktif dalam scope.','control-error'));
  }else{
   const last=g.days.at(-1);content.append(pairs(mode==='need'?'Kebutuhan funding per hari':mode==='surplus'?'Dana bebas sepanjang minggu':'Breakdown proyeksi kas',[['Kebutuhan sebelum funding',money(g.need)],['Tanggal kebutuhan pertama',g.earliest||'Tidak ada / belum lengkap'],['Surplus minimum harian',money(g.surplus)],['Saldo sebelum funding',money(last?.before_funding)],['Kas setelah funding',money(last?.ending)],['KMK digunakan',money(last?.kmk_used)],['Tambahan KMK (limit belum diverifikasi)',money(g.kmk_additional)],['Minimum cash',money(last?.reserve)],['Restricted cash (bagian minimum)',money(last?.restricted_cash)],['Kelengkapan',g.complete?'Sumber dan rencana tersedia':'INCOMPLETE — periksa saldo, rencana dan minimum cash']]));
   content.append(table(['Tanggal','Penerimaan','Pengeluaran','Sebelum funding','Kas setelah funding','KMK digunakan','Perubahan KMK','Minimum'],g.days.filter(d=>!date||d.date===date).map(d=>[button(d.date||'Belum tersedia',()=>{date=d.date;mode='payment';render();}),money(d.receipts),money(d.payments),money(d.before_funding),money(d.ending),money(d.kmk_used),money(d.kmk_change),money(d.reserve)])));
   content.append(node('p','Surplus tidak otomatis menutup rekening lain. Funding approved tetap rencana bersyarat sampai bukti penerimaan holding tersedia.','control-caption'));
  }
 }
 function open(nextCompany,nextMode,nextDate=null,nextCategory=''){returnFocus=document.activeElement;company=String(nextCompany);selectedBank=null;mode=nextMode==='reserve'?'projection':nextMode;date=nextDate;category=nextCategory;drawer.hidden=false;box.classList.add('wcw-drawer-visible');render();requestAnimationFrame(fitMoney);drawer.focus({preventScroll:true});}
 box.querySelectorAll('[data-budget-open]').forEach(b=>b.addEventListener('click',()=>open(b.dataset.company,b.dataset.budgetOpen,b.dataset.date||null)));
 drawer.querySelectorAll('[data-budget-pane]').forEach(b=>b.addEventListener('click',()=>{mode=b.dataset.budgetPane;category='';render();}));
 function close(){drawer.hidden=true;box.classList.remove('wcw-drawer-visible');requestAnimationFrame(fitMoney);returnFocus?.focus({preventScroll:true});}
 drawer.querySelector('[data-budget-close]').addEventListener('click',close);drawer.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();close();}});
 drawer.querySelector('[data-budget-edit]').addEventListener('click',()=>{
  const g=group(),banks=g.banks;if(!banks.length){content.append(node('p','Tidak ada rekening yang dapat diedit.','control-error'));return;}
  const bank=banks.find(b=>b.id===selectedBank)||banks[0],desired=mode==='payment'?'ap':mode==='receipt'?'ar':data.module;
  if(data.catalog_requested&&bank.id===data.focus_bank&&box.querySelector('[data-weekly-inline-planning]')){close();box.querySelector('[data-weekly-inline-invoices="'+desired+'"]')?.scrollIntoView({block:'start',behavior:'smooth'});return;}
  if(!data.catalog_requested||bank.id!==data.focus_bank||desired!==data.module){const url=new URL(bank.url);url.searchParams.set('invoice_module',desired);const a=link('Buka editor',url.href);a.hidden=true;box.append(a);a.click();a.remove();return;}
  edit.hidden=false;content.hidden=true;drawer.classList.add('wcw-editor-open');
 });
 function updateActualLink(){const a=drawer.querySelector('[data-budget-actual]'),bank=group()?.banks.find(b=>b.id===selectedBank);if(!a)return;if(!bank){a.removeAttribute('href');a.setAttribute('aria-disabled','true');return;}const url=new URL(bank.url);url.searchParams.set('tab','Budget vs Actual');url.searchParams.delete('drawer');a.href=url.href;a.textContent='Verifikasi Actual · '+bank.bank+' •'+bank.account;a.removeAttribute('aria-disabled');}
 function charts(){
  const target=box.querySelector('[data-budget-chart]');if(!target)return;const days=data.all.days,valid=days.flatMap(d=>[d.ending,d.reserve,d.before_funding]).filter(v=>v!==null&&v!==undefined).map(fixed);
  target.replaceChildren();if(!valid.length){target.append(node('p','Proyeksi belum tersedia. Lengkapi saldo, rencana, dan minimum cash.','ops-empty'));}else{
   let low=valid.reduce((a,b)=>a<b?a:b),high=valid.reduce((a,b)=>a>b?a:b);if(low>0n)low=0n;const range=high-low||10000n;
   const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 620 190');svg.setAttribute('role','img');svg.setAttribute('aria-label','Proyeksi saldo harian sebelum dan setelah funding');
   const y=v=>165-Number((fixed(v)-low)*14000n/range)/100;
   for(const [key,color,dash] of [['before_funding','#8bb8a1','4 3'],['ending','#00a843',''],['reserve','#c09219','3 3']]){
    for(let i=1;i<7;i++){if(days[i-1][key]===null||days[i][key]===null)continue;const line=document.createElementNS(ns,'line');for(const [k,v] of Object.entries({x1:25+(i-1)*95,x2:25+i*95,y1:y(days[i-1][key]),y2:y(days[i][key]),stroke:color,'stroke-width':2,'stroke-dasharray':dash}))line.setAttribute(k,String(v));svg.append(line);}
   }
   days.forEach((day,i)=>{if(day.ending!==null){const dot=document.createElementNS(ns,'circle');dot.setAttribute('cx',25+i*95);dot.setAttribute('cy',y(day.ending));dot.setAttribute('r','5');dot.setAttribute('fill','#00a843');const title=document.createElementNS(ns,'title');title.textContent=day.date+' · '+money(day.ending);dot.append(title);svg.append(dot);}const text=document.createElementNS(ns,'text');text.setAttribute('x',25+i*95);text.setAttribute('y','186');text.setAttribute('text-anchor','middle');text.textContent=day.date?.slice(5)||'—';svg.append(text);});target.append(svg);
  }
  const controls=node('div','','wcw-chart-dates');days.forEach(d=>{if(d.date)controls.append(button(d.date.slice(5),()=>open('all','projection',d.date)));});target.append(controls,node('small','Hijau: setelah funding · hijau pucat: sebelum funding · putus: saldo minimum'));
  const composition=box.querySelector('[data-budget-composition]');composition.replaceChildren();const values=Object.entries(data.all.categories),total=values.reduce((n,[,v])=>n+fixed(v),0n);
  if(!values.length){composition.append(node('p','Belum ada pengeluaran yang dipilih.','ops-empty'));return;}
  const ring=node('div',money(total),'wcw-budget-donut');let start=0;const palette=['#00b746','#f4cc00','#4f9af0','#a56cf0','#d4b0fa','#409a8a','#ed9b69'],stops=[];values.forEach(([key,value],i)=>{const share=total===0n?0:Number(fixed(value)*10000n/total)/100;stops.push(`${palette[i%palette.length]} ${start}% ${start+share}%`);start+=share;});ring.style.background='conic-gradient('+stops.join(',')+')';composition.append(ring);values.forEach(([key,value],i)=>{const b=button((data.categories[key]||key)+' · '+money(value),()=>open('all','payment',null,key));b.style.borderLeft='4px solid '+palette[i%palette.length];composition.append(b);});
 }
 function aggregate(groups){
  const result={days:[],lines:groups.flatMap(g=>g.lines),categories:{},complete:groups.length>0&&groups.every(g=>g.complete),earliest:groups.map(g=>g.earliest).filter(Boolean).sort()[0]||null};
  const plain=n=>n===null?null:(n<0n?'-':'')+(n<0n?-n:n)/10000n+'.'+((n<0n?-n:n)%10000n).toString().padStart(4,'0');
  for(const key of ['need','surplus','kmk_additional'])result[key]=groups.length?plain(sum(groups.map(g=>g[key]))):null;
  for(let i=0;i<7;i++){const day={date:groups.find(g=>g.days[i]?.date)?.days[i].date||null};for(const key of ['opening','receipts','payments','ap','expense','funding_in','funding_out','before_funding','ending','reserve','restricted_cash','free','signed_opening','signed_before_funding','signed_ending','kmk_used','kmk_change'])day[key]=groups.length?plain(sum(groups.map(g=>g.days[i][key]))):null;result.days.push(day);}
  for(const g of groups)for(const [key,value] of Object.entries(g.categories))result.categories[key]=plain(fixed(result.categories[key]||'0')+fixed(value));return result;
 }
 box.addEventListener('weekly-budget-changed',event=>{
  try{
   const {state,bank}=event.detail,entry=data.all.banks.find(b=>b.id===bank);if(!entry||!data.accounts[bank])return;
   const previous=data.accounts[bank],reserve=state.minimum_cash===null?null:fixed(state.minimum_cash),plain=n=>n===null?null:(n<0n?'-':'')+(n<0n?-n:n)/10000n+'.'+((n<0n?-n:n)%10000n).toString().padStart(4,'0');
   let before=entry.balance===null?null:fixed(entry.balance),balance=before,need=before===null||reserve===null?null:0n,surplus=need,earliest=null;const days=[],lines=[],categories={};
   for(let i=0;i<7;i++){
    const old=previous.days[i],date=old.date;let receipt=0n,ap=0n,expense=0n;
    for(const l of state.selections.filter(l=>l.date===date)){if(l.module==='ar')receipt+=fixed(l.amount);else{ap+=fixed(l.amount);categories.ap=plain(fixed(categories.ap||'0')+fixed(l.amount));}lines.push({...l,direction:l.module==='ar'?'receipt':'payment',category:l.module,key:l.module+'|'+l.invoice_key,bank_account_id:bank,company_id:entry.company_id??data.focus_company,planning_status:'draft · belum tersimpan / diverifikasi',source_status:'OPEN',actual_status:'Belum diperiksa di panel ini'});}
    for(const l of (state.receipts||[]).filter(l=>l.date===date)){receipt+=fixed(l.amount);lines.push({...l,direction:'receipt',doc_num:l.reference,partner:l.payee,key:'receipt:'+l.id,bank_account_id:bank,company_id:entry.company_id??data.focus_company,planning_status:'draft · belum tersimpan / diverifikasi',source_status:'NON_AR',actual_status:'Belum diperiksa di panel ini'});}
    for(const l of state.expenses.filter(l=>l.date===date)){expense+=fixed(l.amount);categories[l.category]=plain(fixed(categories[l.category]||'0')+fixed(l.amount));lines.push({...l,direction:'payment',doc_num:l.description,partner:l.payee,key:'expense:'+l.id,bank_account_id:bank,company_id:entry.company_id??data.focus_company,planning_status:'draft · belum tersimpan / diverifikasi',source_status:'NON_AP',actual_status:'Belum diperiksa di panel ini'});}
    const opening=balance;before=before===null?null:before+receipt-ap-expense;balance=balance===null||old.funding_in===null||old.funding_out===null?null:balance+receipt-ap-expense+fixed(old.funding_in)-fixed(old.funding_out);const preFree=before===null||reserve===null?null:before-reserve;
    if(preFree!==null){const shortfall=preFree<0n?-preFree:0n,available=preFree>0n?preFree:0n;if(shortfall>0n){earliest??=date;if(shortfall>need)need=shortfall;}if(i===0||available<surplus)surplus=available;}
    days.push({date,opening:plain(opening),receipts:plain(receipt),payments:plain(ap+expense),ap:plain(ap),expense:plain(expense),funding_in:old.funding_in,funding_out:old.funding_out,before_funding:plain(before),ending:plain(balance),reserve:plain(reserve),restricted_cash:state.restricted_cash??null,free:plain(balance===null||reserve===null?null:balance-reserve)});
   }
   // Same split as AccountLiquidity: incoming cash repays utilized KMK first.
   const isKmk=entry.liquidity_type==='kmk',cash=v=>v===null?null:(isKmk&&fixed(v)<0n?'0.0000':v),used=v=>v===null?null:(isKmk&&fixed(v)<0n?plain(-fixed(v)):'0.0000');
   const initialUsed=used(entry.balance);let extra=initialUsed===null?null:0n;need=reserve===null||entry.balance===null?null:0n;surplus=need;earliest=null;
   days.forEach((day,i)=>{for(const key of ['opening','before_funding','ending']){day['signed_'+key]=day[key];day[key]=cash(day[key]);}
    day.kmk_used=used(day.signed_ending);const startUsed=used(day.signed_opening);day.kmk_change=day.kmk_used===null||startUsed===null?null:plain(fixed(day.kmk_used)-fixed(startUsed));
    day.free=day.ending===null||reserve===null?null:plain(fixed(day.ending)-reserve);
    const preFree=day.before_funding===null||reserve===null?null:fixed(day.before_funding)-reserve,beforeUsed=used(day.signed_before_funding);
    if(beforeUsed!==null&&initialUsed!==null){const increment=fixed(beforeUsed)-fixed(initialUsed);if(increment>extra)extra=increment;}
    if(preFree!==null){const shortfall=preFree<0n?-preFree:0n,available=preFree>0n?preFree:0n;if(shortfall>0n){earliest??=day.date;if(shortfall>need)need=shortfall;}if(i===0||available<surplus)surplus=available;}
   });
   data.accounts[bank]={days,lines,categories,complete:entry.balance!==null&&reserve!==null&&(extra===null||extra===0n),need:plain(need),surplus:plain(surplus),earliest,kmk_additional:plain(extra)};

   for(const g of Object.values(data.companies))Object.assign(g,aggregate(g.banks.map(b=>data.accounts[b.id])));Object.assign(data.all,aggregate(Object.values(data.companies)));
   for(const [id,g] of Object.entries(data.companies)){const row=box.querySelector('[data-budget-company-row="'+id+'"]');if(!row)continue;const last=g.days[6],receipts=sum(g.days.map(d=>d.receipts)),payments=sum(g.days.map(d=>d.payments));for(const [kind,value] of Object.entries({receipt:receipts,payment:payments,projection:last.before_funding,reserve:last.reserve})){const element=row.querySelector('[data-budget-open="'+kind+'"]');if(element)element.textContent=money(value);}const free=row.querySelector('[data-budget-open=need],[data-budget-open=surplus]');if(free){const hasNeed=g.need!==null&&fixed(g.need)>0n;free.dataset.budgetOpen=hasNeed?'need':'surplus';free.textContent=(hasNeed?'Kebutuhan ':'')+money(hasNeed?g.need:g.surplus);}row.querySelector('.wcw-badge').textContent='Draft preview · '+(g.complete?'tersusun':'INCOMPLETE');}
   for(const [kind,value] of Object.entries({receipt:sum(data.all.days.map(d=>d.receipts)),payment:sum(data.all.days.map(d=>d.payments)),projection:data.all.days[6].ending,surplus:data.all.surplus,need:data.all.need})){const element=box.querySelector('[data-budget-kpi="'+kind+'"]');if(element)element.textContent=money(value);}
   box.querySelectorAll('.wcw-daily-table tbody tr').forEach((row,i)=>{const d=data.all.days[i];if(!d)return;const net=d.funding_in===null||d.funding_out===null?null:fixed(d.funding_in)-fixed(d.funding_out);[d.opening,d.receipts,d.payments,d.before_funding,net,d.ending,d.kmk_change,d.kmk_used,d.reserve,d.restricted_cash].forEach((value,k)=>{if(row.cells[k+1])row.cells[k+1].textContent=money(value);});});
   const footer=box.querySelector('.wcw-company-table tfoot tr');if(footer){const last=data.all.days[6];for(const [index,value] of [[3,sum(data.all.days.map(d=>d.receipts))],[4,sum(data.all.days.map(d=>d.payments))],[5,last.before_funding],[6,last.reserve]])if(footer.cells[index])footer.cells[index].textContent=money(value);if(footer.cells[7])footer.cells[7].textContent=money(data.all.surplus)+' / Kebutuhan '+money(data.all.need);if(footer.lastElementChild)footer.lastElementChild.textContent='Draft preview - '+(data.all.complete?'tersusun':'INCOMPLETE');}
   const creditPreview=box.querySelector('[data-kmk-additional] strong');if(creditPreview)creditPreview.textContent=money(data.all.kmk_additional);
   charts();requestAnimationFrame(fitMoney);if(!drawer.hidden&&!content.hidden)render();
  }catch{/* Original editor displays validation errors; never coerce invalid money. */}
 });
 charts();const initial=new URL(location.href).searchParams.get('drawer');if(initial==='edit'&&box.querySelector('[data-weekly-inline-planning]')){box.querySelector('[data-weekly-inline-invoices="'+data.module+'"]')?.scrollIntoView({block:'start'});return;}if(initial){open(initial==='edit'?(data.focus_company||'all'):'all',initial==='edit'?(data.module==='ap'?'payment':'receipt'):initial);if(initial==='edit')drawer.querySelector('[data-budget-edit]').click();}
}
