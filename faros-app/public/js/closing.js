// Monetary aggregation stays on the server (exact decimals). Numbers below position SVG marks only.
export function mountClosing(root = document) {
    const page = root.matches?.('[data-closing]') ? root : root.querySelector('[data-closing]');
    if (!page || page.dataset.mounted) return;
    page.dataset.mounted = '1';
    const state = JSON.parse(page.querySelector('[data-closing-state]').textContent);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const money = v => {
        if (v === null || v === undefined) return 'N/A';
        const negative = String(v).startsWith('-'), parts = String(v).replace('-', '').split('.');
        const cents = BigInt(parts[0] || '0') * 100n + BigInt(((parts[1] || '') + '00').slice(0, 2)) + (Number((parts[1] || '')[2] || '0') >= 5 ? 1n : 0n);
        const text = (cents / 100n).toLocaleString('id-ID') + ',' + String(cents % 100n).padStart(2, '0');
        return negative && cents ? '(' + text + ')' : text;
    };
    const form = page.querySelector('[data-closing-filters]');
    const tags = page.querySelector('[data-closing-tags]');
    function updateSelections() {
        tags.replaceChildren();
        page.querySelectorAll('[data-closing-select]').forEach(select => {
            const checked = [...select.querySelectorAll('input[type=checkbox]:checked')];
            select.querySelector('[data-closing-selected-count]').textContent = checked.length + ' dipilih';
            if (select.dataset.closingSelect !== 'coa') return;
            checked.forEach(input => {
                const label = input.closest('label').querySelector('span').firstChild.textContent;
                const tag = document.createElement('span'); tag.className = 'closing-tag';
                const name = document.createElement('span'); name.textContent = label; tag.append(name);
                const remove = document.createElement('button'); remove.type = 'button'; remove.textContent = '×'; remove.setAttribute('aria-label', 'Hapus ' + label);
                remove.addEventListener('click', () => {
                    const picker = page.querySelector('[data-closing-select="coa"]');
                    const current = [...picker.querySelectorAll('input[type=checkbox]')].find(option => option.value === input.value);
                    if (current) { current.checked = false; current.dispatchEvent(new Event('change',{bubbles:true})); }
                }); tag.append(remove); tags.append(tag);
            });
        });
    }
    page.querySelectorAll('[data-closing-select]').forEach(select => {
        select.addEventListener('change', e => { if (e.target.matches('input[type=checkbox]')) updateSelections(); });
        select.querySelector('[data-closing-select-all]')?.addEventListener('click', () => { select.querySelectorAll('input[type=checkbox]').forEach(i => i.checked = true); updateSelections(); });
        const catalog = select.querySelector('[data-closing-choice-catalog]');
        if (catalog) {
            const options = JSON.parse(catalog.textContent);
            const selected = new Set([...select.querySelectorAll('input[type=checkbox]:checked')].map(input => input.value));
            const list = select.querySelector('.closing-choices');
            select.querySelector('[data-closing-choice-search]').addEventListener('input', e => {
                selected.clear();
                select.querySelectorAll('input[type=checkbox]:checked').forEach(input => selected.add(input.value));
                const term = e.target.value.toLocaleLowerCase('id-ID');
                const matches = options.filter(option => [option.label, option.note, ...(option.udf || [])].join(' ').toLocaleLowerCase('id-ID').includes(term));
                const visible = matches.slice(0,100), shown = new Set(visible.map(option => String(option.value)));
                const retained = options.filter(option => selected.has(String(option.value)) && !shown.has(String(option.value)));
                const fragment = document.createDocumentFragment();
                [...visible,...retained].forEach(option => {
                    const label = document.createElement('label'), input = document.createElement('input'), text = document.createElement('span');
                    label.dataset.closingChoice = ''; label.hidden = !shown.has(String(option.value));
                    input.type = 'checkbox'; input.name = 'coa[]'; input.value = option.value; input.checked = selected.has(String(option.value));
                    text.append(document.createTextNode(option.label));
                    [option.note,...(option.udf || [])].filter(Boolean).forEach(note => { const small = document.createElement('small'); small.textContent = note; text.append(small); });
                    label.append(input,text); fragment.append(label);
                });
                list.replaceChildren(fragment);
                select.querySelector('[data-closing-choice-empty]').hidden = matches.length !== 0;
                select.querySelector('[data-closing-choice-count]').textContent = 'Menampilkan '+visible.length+' dari '+matches.length+' hasil ('+options.length+' akun). Pilihan yang tersimpan tetap dipertahankan.';
                updateSelections();
            });
            return;
        }
        select.querySelector('[data-closing-choice-search]').addEventListener('input', e => {
            let found = 0;
            select.querySelectorAll('[data-closing-choice]').forEach(label => { label.hidden = !label.textContent.toLocaleLowerCase('id-ID').includes(e.target.value.toLocaleLowerCase('id-ID')); if (!label.hidden) found++; });
            select.querySelector('[data-closing-choice-empty]').hidden = found !== 0;
        });
    });
    updateSelections();
    form.addEventListener('submit', e => {
        const data = new FormData(form), error = page.querySelector('[data-closing-filter-error]'); let message = '';
        if (data.get('start_month') > data.get('end_month')) message = 'Periode awal harus sebelum atau sama dengan akhir.';
        if (data.getAll('coa[]').length > 20) message = 'Pilih maksimal 20 COA.';
        if (!data.getAll('company_ids[]').length) message = 'Pilih minimal satu SBU.';
        if (message) { e.preventDefault(); error.textContent = message; error.hidden = false; return; }
        error.hidden = true; const button = form.querySelector('[type=submit]'); button.textContent = 'Memuat…'; button.setAttribute('aria-busy', 'true');
    });
    const closedGroups=new Set(),closedNodes=new Set();
    function updateHierarchy(){page.querySelectorAll('[data-closing-parent]').forEach(row=>{row.hidden=closedGroups.has(row.dataset.closingParent)||JSON.parse(row.dataset.closingAncestors||'[]').some(key=>closedNodes.has(key));});}
    page.querySelectorAll('[data-closing-group],[data-closing-node]').forEach(button => button.addEventListener('click', () => {
        const expanded = button.getAttribute('aria-expanded') === 'true'; button.setAttribute('aria-expanded', String(!expanded)); button.textContent = expanded ? '›' : '⌄';
        const set=button.hasAttribute('data-closing-node')?closedNodes:closedGroups,key=button.dataset.closingNode||button.dataset.closingGroup;expanded?set.add(key):set.delete(key);updateHierarchy();
    }));
    const panel = page.querySelector('[data-closing-detail]'), body = page.querySelector('[data-closing-body]');
    const loading = page.querySelector('[data-closing-detail-loading]'), results = page.querySelector('[data-closing-detail-results]');
    const error = page.querySelector('[data-closing-detail-error]'), pagination = page.querySelector('[data-closing-detail-pagination]');
    const journal = page.querySelector('[data-closing-journal]');
    let context = null, abort = null, journalAbort = null, currentResult = null, detailTab = 'transactions', trigger = null;
    function params(extra = {}) {
        const p = new URLSearchParams();
        Object.entries({...state.input, ...extra}).forEach(([k,v]) => { if (v === null || v === undefined || v === '') return; if (Array.isArray(v)) v.forEach(x => p.append(k+'[]', x)); else p.set(k, v); });
        return p;
    }
    async function get(url, p, controller) {
        const cancelled = () => { if (!page.isConnected || controller.signal.aborted) throw new DOMException('Aborted','AbortError'); };
        const wait = ms => new Promise((resolve,reject) => {
            const stop = () => { clearTimeout(timer); reject(new DOMException('Aborted','AbortError')); };
            const timer = setTimeout(() => { controller.signal.removeEventListener('abort',stop); resolve(); },ms);
            if (controller.signal.aborted) stop(); else controller.signal.addEventListener('abort',stop,{once:true});
        });
        let polls=0, failures=0, visibleWait=0, lastCheck=Date.now(), lastProgress=-1, progressAt=0, hasProgress=false;
        while (true) {
            cancelled();
            const now=Date.now();
            if (document.hidden) { lastCheck=now; await wait(1000); continue; }
            visibleWait+=now-lastCheck; lastCheck=now;
            if (++polls>(hasProgress?150:60) || visibleWait>=(hasProgress?1800000:600000) || (hasProgress&&visibleWait-progressAt>=600000)) {
                throw new Error('Persiapan belum selesai atau kemajuannya berhenti. Klik Cari untuk memeriksa kembali; periksa layanan worker bila berulang.');
            }
            // A request timeout cancels this GET only. The parent belongs to the
            // selected drawer and is cancelled exclusively by navigation/close.
            const request=new AbortController(), stop=()=>request.abort(); let timedOut=false, retry=false;
            controller.signal.addEventListener('abort',stop,{once:true});
            const timer=setTimeout(()=>{timedOut=true;request.abort();},25000);
            try {
                const response=await fetch(url+'?'+p,{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:request.signal});
                cancelled();
                if (response.redirected || [401,419].includes(response.status)) throw new Error('Sesi berubah atau berakhir. Muat ulang laporan dan masuk kembali.');
                if (response.status===423) throw new Error('Sesi sedang memproses permintaan lain. Tunggu, lalu coba lagi.');
                if (response.status===403) throw new Error('Akses rincian ditolak. Periksa permission dan akses SBU.');
                if ([502,503,504].includes(response.status)) { retry=true; throw new Error('STATUS_UNAVAILABLE'); }
                if (response.status===409) {
                    const data=response.headers.get('Content-Type')?.includes('application/json')?await response.json():{};
                    const code=/^[A-Z0-9_]{1,80}$/.test(data.code||'')?' Kode: '+data.code+'.':'';
                    throw new Error((data.status==='WORKER_REQUIRED'?'Worker rincian belum tersedia.':data.status==='FAILED'?'Persiapan rincian gagal.':'Data atau konteks belum tersedia. Muat ulang laporan dan periksa sumber/mapping.')+code);
                }
                if (!response.ok || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error('Rincian gagal dimuat. Muat ulang laporan atau coba lagi.');
                const data=await response.json(); cancelled();
                if (response.status!==202) return data;
                if (!['PREPARING','SUPERSEDED'].includes(data.status)) throw new Error('Status rincian tidak valid. Muat ulang laporan.');
                if (data.phase==='SOURCE_PREPARATION' && Number.isInteger(data.progress?.ready) && Number.isInteger(data.progress?.total) && data.progress.ready>=0 && data.progress.total>0 && data.progress.ready<=data.progress.total && data.progress.ready>lastProgress) {
                    lastProgress=data.progress.ready;progressAt=visibleWait;hasProgress=data.progress.ready>0;
                }
                failures=0;
            } catch (e) {
                cancelled();
                if (!timedOut && !retry && !(e instanceof TypeError)) throw e;
                if (++failures>=3) throw new Error('Rincian tidak dapat diperiksa setelah tiga percobaan koneksi. Klik Cari untuk mencoba kembali.');
            } finally { clearTimeout(timer); controller.signal.removeEventListener('abort',stop); }
            await wait(visibleWait>=120000?15000:5000);
        }
    }
    const preparing=page.querySelector('[data-closing-preparing]');
    function stopPreparation(message, status) {
        if (!preparing || !page.isConnected) return;
        preparing.querySelector('strong').textContent = 'Laporan belum dapat ditampilkan';
        preparing.querySelector('[data-closing-preparing-message]').textContent = message;
        preparing.querySelectorAll('.closing-skeleton').forEach(item => item.hidden = true);
        preparing.dataset.closingPreparationStopped = status;
    }
    if (preparing) {
        let polls=0, failures=0, visibleWait=0, lastCheck=Date.now(), lastProgress=-1, progressAt=0, hasProgress=false;
        const poll=async()=>{
            if(!page.isConnected)return;
            const now=Date.now();
            if(document.hidden){lastCheck=now;setTimeout(poll,5000);return;}
            visibleWait+=now-lastCheck;lastCheck=now;
            // A valid cold preparation can outlive two minutes. Keep observing
            // the bounded worker window; reduce polling while the read continues.
            if(++polls>(hasProgress?150:60) || visibleWait>=(hasProgress?1800000:600000) || (hasProgress&&visibleWait-progressAt>=600000)){stopPreparation('Persiapan belum selesai atau kemajuannya berhenti. Gunakan Periksa kembali untuk melihat status terbaru; periksa layanan worker bila berulang.','WAIT_EXCEEDED');return;}
            if(visibleWait>=120000&&!hasProgress)preparing.querySelector('[data-closing-preparing-message]').textContent='Verifikasi histori SAP masih berlangsung. Hasil akan muncul otomatis setelah selesai; Anda dapat tetap membuka halaman ini.';
            const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),15000);
            try{
                // One bounded status request per poll. Detail's 202 retry loop
                // must not hide session redirects or retry a status indefinitely.
                const response=await fetch(page.dataset.statusUrl+'?'+params(),{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:controller.signal});
                if(response.redirected || [401,403,409,419,422].includes(response.status)){
                    stopPreparation('Sesi, pilihan sumber, filter, atau hak akses berubah. Gunakan Periksa kembali dan terapkan ulang sumber yang berwenang.','CONTEXT_CHANGED');return;
                }
                if(!response.ok || !response.headers.get('Content-Type')?.includes('application/json'))throw new Error('STATUS_UNAVAILABLE');
                const status=await response.json();
                if(!page.isConnected)return;
                if(status.status==='READY'){
                    // Reload the exact prepared filters, even when Global Apply
                    // arrived at /closing without explicit default query values.
                    const target=new URL(page.dataset.reportUrl||location.pathname,location.href);target.search=params().toString();location.replace(target.href);return;
                }
                if(status.status==='FAILED'||status.status==='WORKER_REQUIRED'){
                    const message=status.status==='WORKER_REQUIRED'?'Worker persiapan belum tersedia. Gunakan Periksa kembali setelah layanan siap.':(status.code==='CLOSING_PREPARATION_TIMEOUT'?'Verifikasi melewati batas waktu worker. Gunakan Periksa kembali; periksa layanan worker bila berulang.':'Persiapan laporan gagal. Gunakan Periksa kembali untuk melihat kebutuhan sumber dan status terbaru.');
                    stopPreparation(message+(/^[A-Z0-9_]{1,80}$/.test(status.code||'')?' Kode: '+status.code+'.':''),status.status);
                    return;
                }
                if(!['PREPARING','SUPERSEDED'].includes(status.status))throw new Error('STATUS_INVALID');
                if(status.phase==='SOURCE_PREPARATION' && Number.isInteger(status.progress?.ready) && Number.isInteger(status.progress?.total) && status.progress.ready>=0 && status.progress.total>0 && status.progress.ready<=status.progress.total){
                    if(status.progress.ready>lastProgress){lastProgress=status.progress.ready;progressAt=visibleWait;hasProgress=status.progress.ready>0;}
                    preparing.querySelector('[data-closing-preparing-message]').textContent='Menyiapkan sumber SAP: '+status.progress.ready+' dari '+status.progress.total+' publikasi selesai dipersiapkan. Hasil akan muncul otomatis setelah pemeriksaan laporan selesai.';
                }
                failures=0;
            }catch{
                if(!page.isConnected)return;
                if(++failures>=3){stopPreparation('Status laporan tidak dapat diperiksa setelah tiga percobaan. Gunakan Periksa kembali; periksa sesi dan layanan FAROS bila berulang.','STATUS_UNAVAILABLE');return;}
            }finally{clearTimeout(timer);}
            setTimeout(poll,visibleWait>=120000?15000:5000);
        };
        setTimeout(poll,5000);
    }
    function contextLabel() {
        page.querySelector('[data-closing-detail-context]').innerHTML = `<strong>${esc(context.label)}</strong>${esc(context.period || state.input.start + ' – ' + state.input.end)} · ${context.detail_company ? 'SBU terpilih' : 'Total SBU terpilih'} · ${esc(state.input.currency)}`;
    }
    function render() {
        if (!currentResult) return;
        const d = currentResult;
        if (detailTab === 'companies') {
            results.innerHTML = '<table><thead><tr><th>SBU</th><th>Nilai '+esc(state.input.currency)+'</th></tr></thead><tbody>' + d.per_company.map(c => `<tr><th>${esc(c.company)}</th><td class="closing-numeric"><button class="closing-amount" type="button" data-detail-company="${c.company_id}">${money(c.amount)}</button></td></tr>`).join('') + '</tbody></table>';
            results.querySelector('table').style.minWidth = '100%'; pagination.replaceChildren(); return;
        }
        results.innerHTML = '<table><thead><tr><th>Tgl. Posting</th><th>SBU / COA</th><th>Jurnal / Dokumen</th><th>Partner / Referensi</th><th>Debit</th><th>Kredit</th><th>Nilai ('+esc(state.input.currency)+')</th></tr></thead><tbody>' + d.rows.map(r => `<tr><td>${esc(r.date)}</td><td>${esc(r.company)}<small>${esc(r.code)} · ${esc(r.account_name)}</small></td><td><button class="closing-journal-link" type="button" data-journal="${esc(r.journal)}" data-journal-source="${r.source_id}">Lihat Jurnal ${esc(r.journal)}</button><small>${esc(r.document_type)} · ${esc(r.document)} · baris ${esc(r.line_id)}</small></td><td>${esc(r.partner)}<small>${esc(r.reference)} ${esc(r.description)}</small></td><td class="closing-numeric">${money(r.debit)}</td><td class="closing-numeric">${money(r.credit)}</td><td class="closing-numeric">${money(r.amount)}</td></tr>`).join('') + `</tbody><tfoot><tr><th colspan="6">Subtotal halaman</th><td class="closing-numeric">${money(d.page_subtotal)}</td></tr><tr><th colspan="6">Total hasil pencarian · ${d.count} baris</th><td class="closing-numeric">${money(d.filtered_total)}</td></tr></tfoot></table>`;
        if (!d.rows.length) { const empty = document.createElement('p'); empty.className = 'closing-empty'; empty.textContent = 'Tidak ada transaksi untuk pencarian dan konteks ini.'; results.append(empty); }
        pagination.innerHTML = `<span>${d.count} baris · halaman ${d.page} / ${d.pages}</span><div><button type="button" data-detail-page="${d.page-1}" ${d.page<=1?'disabled':''}>‹ Sebelumnya</button><button type="button" data-detail-page="${d.page+1}" ${d.page>=d.pages?'disabled':''}>Berikutnya ›</button></div>`;
    }
    async function fetchDetail(pageNumber = 1) {
        abort?.abort(); journalAbort?.abort(); journalAbort=null; currentResult=null;
        const controller = new AbortController(); abort = controller;
        loading.hidden = false; error.hidden = true; results.replaceChildren(); pagination.replaceChildren(); journal.hidden = true;
        contextLabel(); page.querySelector('[data-closing-detail-total]').textContent='Memuat…';
        panel.setAttribute('aria-busy','true');
        try {
            const q = page.querySelector('[data-closing-detail-search] input').value;
            const d = await get(page.dataset.detailUrl, params({...context, q, page:pageNumber}), controller);
            if (!page.isConnected || controller !== abort || panel.hidden) return;
            currentResult = d; page.querySelector('[data-closing-detail-total]').textContent = state.input.currency + ' ' + money(d.report_total);
            contextLabel(); render();
        } catch (e) {
            if (controller !== abort || !page.isConnected || panel.hidden) return;
            page.querySelector('[data-closing-detail-total]').textContent='—';
            error.textContent = e.name === 'AbortError' ? 'Waktu tunggu habis. Klik Cari untuk mencoba kembali.' : e.message; error.hidden = false;
        } finally { if (controller === abort) { loading.hidden = true; panel.removeAttribute('aria-busy'); } }
    }
    function open(target, label, period, company, element) {
        if (!state.canDetail) return;
        trigger = element; context = {target, label, period:period || null, detail_company:company ? Number(company) : null};
        detailTab = 'transactions'; currentResult = null;
        page.querySelector('[data-closing-detail-search] input').value = '';
        page.querySelectorAll('[data-closing-detail-tab]').forEach(b => b.setAttribute('aria-selected',String(b.dataset.closingDetailTab === detailTab)));
        page.querySelectorAll('[data-closing-target]').forEach(b => b.classList.toggle('selected', b === element));
        panel.hidden = false; body.classList.add('has-detail'); contextLabel();
        page.querySelector('[data-closing-detail-total]').textContent = 'Memuat…';
        panel.focus({preventScroll:true}); if (innerWidth < 1150) panel.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth',block:'start'});
        fetchDetail();
    }
    function close() { abort?.abort(); journalAbort?.abort(); panel.hidden = true; body.classList.remove('has-detail'); page.querySelectorAll('.closing-amount.selected').forEach(b => b.classList.remove('selected')); trigger?.focus({preventScroll:true}); }
    page.querySelector('[data-closing-close]').addEventListener('click', close);
    panel.addEventListener('keydown',e => { if (e.key === 'Escape') close(); });
    page.addEventListener('click', e => {
        const button = e.target.closest('[data-closing-target]'); if (button && !button.disabled) open(button.dataset.closingTarget, button.dataset.label, button.dataset.period, button.dataset.company, button);
        const p = e.target.closest('[data-detail-page]'); if (p && !p.disabled) fetchDetail(Number(p.dataset.detailPage));
        const c = e.target.closest('[data-detail-company]'); if (c) { context.detail_company = Number(c.dataset.detailCompany); detailTab = 'transactions'; page.querySelectorAll('[data-closing-detail-tab]').forEach(b => b.setAttribute('aria-selected',String(b.dataset.closingDetailTab === detailTab))); fetchDetail(); }
    });
    page.querySelector('[data-closing-detail-search]').addEventListener('submit', e => { e.preventDefault(); fetchDetail(); });
    page.querySelectorAll('[data-closing-detail-tab]').forEach(b => b.addEventListener('click', () => {
        detailTab = b.dataset.closingDetailTab; page.querySelectorAll('[data-closing-detail-tab]').forEach(x => x.setAttribute('aria-selected',String(x === b)));
        if (detailTab === 'companies' && context.detail_company) { context.detail_company = null; fetchDetail(); } else render();
    }));
    results.addEventListener('click', async e => {
        const b = e.target.closest('[data-journal]'); if (!b) return;
        journalAbort?.abort(); const controller = new AbortController(); journalAbort = controller;
        journal.hidden = false; journal.textContent = 'Memuat jurnal read-only…';
        try {
            const d = await get(page.dataset.journalUrl, params({journal:b.dataset.journal, journal_source:b.dataset.journalSource}), controller);
            if (!page.isConnected || controller !== journalAbort || panel.hidden) return;
            journal.innerHTML = `<h4>Jurnal ${esc(b.dataset.journal)} · Read-only</h4><button type="button" class="closing-journal-close">Tutup jurnal</button><table><thead><tr><th>COA</th><th>Deskripsi</th><th>Debit</th><th>Kredit</th></tr></thead><tbody>${d.rows.map(r => `<tr><th>${esc(r.code)}<small>${esc(r.account_name)}</small></th><td>${esc(r.description)}</td><td>${money(r.debit)}</td><td>${money(r.credit)}</td></tr>`).join('')}</tbody></table>`;
            journal.querySelector('button').addEventListener('click', () => { journal.hidden = true; b.focus(); }); journal.focus({preventScroll:true});
        } catch(e) { if (controller === journalAbort) journal.textContent = e.name==='AbortError'?'Waktu tunggu habis.':e.message; }
    });
    const chart = page.querySelector('[data-closing-chart]'); if (!chart) return;
    if (!state.ready || !state.chart.length || !state.chart.some(s => s.values.some(v => v !== null))) { chart.innerHTML = `<p class="closing-empty">${state.input.coa.length?'Nilai tren belum tersedia untuk scope, mata uang, atau basis COA ini.':'Pilih satu atau beberapa COA, lalu klik Terapkan.'}</p>`; return; }
    const palette = ['#158454','#72ad6c','#6a7f75','#b18538','#258b93','#835a7d','#4e6b3f','#b66454'];
    const color = s => { let h=0; for (const c of s.key+':'+(s.company_id||'')) h=((h*31)+c.charCodeAt(0))>>>0; return palette[h%palette.length]; };
    const visible = new Set(state.chart.slice(0,12).map((_,i)=>i));
    const legend = page.querySelector('[data-closing-legend]');
    state.chart.forEach((s,i) => { const b=document.createElement('button'); b.type='button'; b.setAttribute('aria-pressed',String(visible.has(i))); b.innerHTML=`<i style="background:${color(s)}"></i><span>${esc(s.label)}${s.basis==='gl_closing'?' · saldo GL (debit - kredit)':(s.basis==='closing'?' · saldo akhir':' · mutasi')}</span>`; b.addEventListener('click',()=>{visible.has(i)?visible.delete(i):visible.add(i);b.setAttribute('aria-pressed',String(visible.has(i)));draw();});legend.append(b); });
    if(state.chart.length>12){const p=document.createElement('p');p.className='closing-caption';p.textContent='12 seri pertama ditampilkan. Gunakan legenda untuk memilih seri; seluruh SBU tetap tersedia pada tabel.';legend.prepend(p);}
    function draw() {
        const width=Math.max(330,chart.clientWidth-28),height=300,left=64,right=20,top=22,bottom=42;
        const values=state.chart.flatMap((s,i)=>visible.has(i)?s.values.filter(v=>v!==null).map(Number):[]);
        let min=Math.min(0,...values),max=Math.max(0,...values);if(max===min)max=min+1;
        const pad=(max-min)*.08;max+=pad;if(min<0)min-=pad;
        const x=i=>left+(width-left-right)*(state.periods.length===1?.5:i/(state.periods.length-1));
        const y=v=>top+(height-top-bottom)*(max-Number(v))/(max-min);
        const scale=Math.max(Math.abs(max),Math.abs(min))>=1e9?1e9:Math.max(Math.abs(max),Math.abs(min))>=1e6?1e6:Math.max(Math.abs(max),Math.abs(min))>=1e3?1e3:1;
        const unit=scale===1e9?'miliar':scale===1e6?'juta':scale===1e3?'ribu':'unit';
        let svg=`<svg viewBox="0 0 ${width} ${height}" role="group" aria-label="Grafik tren dalam ${esc(state.input.currency)} ${unit}"><text x="4" y="12">${esc(state.input.currency)} ${unit}</text>`;
        for(let i=0;i<=5;i++){const v=min+(max-min)*i/5,yy=y(v);svg+=`<line x1="${left}" x2="${width-right}" y1="${yy}" y2="${yy}" stroke="#e4ede7"/><text x="${left-10}" y="${yy+4}" text-anchor="end">${(v/scale).toLocaleString('id-ID',{maximumFractionDigits:1})}</text>`;}
        state.periods.forEach((p,i)=>{if(i%Math.max(1,Math.ceil(state.periods.length/(width<500?4:8)))===0||i===state.periods.length-1)svg+=`<text x="${x(i)}" y="${height-13}" text-anchor="middle">${p.slice(5)}/${p.slice(2,4)}</text>`;});
        state.chart.forEach((s,si)=>{if(!visible.has(si))return;let path='',move=true;s.values.forEach((v,i)=>{if(v===null){move=true;return;}path+=(move?'M':'L')+x(i)+' '+y(v)+' ';move=false;});svg+=`<path d="${path}" stroke="${color(s)}" stroke-width="2.5" fill="none"${si%2?' stroke-dasharray="6 3"':''}/>`;
            s.values.forEach((v,i)=>{if(v===null)return;svg+=`<circle class="closing-point" cx="${x(i)}" cy="${y(v)}" r="5" fill="${color(s)}" tabindex="${state.canDetail?'0':'-1'}" role="${state.canDetail?'button':'img'}" data-series="${si}" data-point="${i}" aria-label="${esc(s.label+' '+state.periods[i]+' '+money(v))}"><title>${esc(s.label+' · '+state.periods[i]+' · '+state.input.currency+' '+money(v))}</title></circle>`;});});
        chart.innerHTML=svg+'</svg><div class="closing-chart-tip" hidden></div>';
        const tip=chart.querySelector('.closing-chart-tip');
        chart.querySelectorAll('[data-point]').forEach(point=>{const s=state.chart[Number(point.dataset.series)],i=Number(point.dataset.point);const show=()=>{tip.innerHTML=esc(state.periods[i]+' · '+s.label)+`<strong>${esc(state.input.currency)} ${money(s.values[i])}</strong>`;tip.hidden=false;tip.style.left=Math.min(chart.clientWidth-250,Math.max(8,Number(point.getAttribute('cx'))+15))+'px';tip.style.top='30px';};point.addEventListener('mouseenter',show);point.addEventListener('focus',show);point.addEventListener('mouseleave',()=>tip.hidden=true);point.addEventListener('blur',()=>tip.hidden=true);const click=()=>open(s.key,s.label,state.periods[i],s.company_id,point);point.addEventListener('click',click);point.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();click();}});});
    }
    draw(); const observer=new ResizeObserver(()=>{requestAnimationFrame(()=>{if(page.isConnected)draw();else observer.disconnect();});});observer.observe(chart);
}
