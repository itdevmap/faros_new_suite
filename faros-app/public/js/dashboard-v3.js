import {mount as mountGlobalSource} from './global-source.js';
/* UI-01 presentation only. No mutations, SAP clients, company permissions or finance persistence. */
export function mount(root, preview) {
    mountGlobalSource(root);
    if (root.dataset.ready === 'true') return;
    const $ = (selector) => root.querySelector(selector);
    const num = (v) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(v);
    const money = (v) => v === null || v === undefined ? 'Belum tersedia' : `${v < 0 ? '−' : ''}Rp ${num(Math.abs(v))}`;
    const esc = (v) => String(v).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let mode = 'cash';

    function chart() {
        const width = Math.max(280, $('[data-v3-chart]').clientWidth);
        const height = $('[data-v3-chart]').clientHeight;
        $('[data-v3-chart] svg').setAttribute('viewBox', `0 0 ${width} ${height}`);
        const left = 44, right = width - 10, bottom = height - 34, top = 20;
        const weeks = preview.weeks.slice(0, Number($('[data-v3-chart-window]').value));
        const plans = weeks.map(w => mode === 'cash' ? w.projected_ending_balance : w[mode === 'ar' ? 'planned_ar' : 'planned_ap']);
        const actual = weeks.map(w => mode === 'cash' ? (w.actual_ar === null || w.actual_ap === null ? null : w.beginning_balance + w.actual_ar - w.actual_ap + w.funding) : w[mode === 'ar' ? 'actual_ar' : 'actual_ap']);
        const values = [...plans,...actual].filter(v => v !== null);
        const tick = mode === 'cash' ? 500000000 : 250000000;
        const low = Math.max(0, Math.floor(Math.min(...values) * .85 / tick) * tick);
        const high = Math.ceil(Math.max(...values) * 1.08 / tick) * tick;
        const xy = (v,i) => [left + i * (right-left) / (weeks.length - 1 || 1), bottom - (v - low) / (high - low || 1) * (bottom-top)];
        let svg = '';
        for (let i=0;i<6;i++) {
            const y = bottom - i * (bottom-top) / 5;
            svg += `<line x1="${left}" y1="${y}" x2="${right}" y2="${y}" stroke="#ccddd4" stroke-dasharray="2 2"/><text x="${left-6}" y="${y+4}" text-anchor="end" fill="#1c3728">${((low+(high-low)*i/5)/1e9).toLocaleString('id-ID',{maximumFractionDigits:2})} M</text>`;
        }
        svg += `<text x="0" y="12" fill="#173b27">Rp</text><path d="M${left} ${top}V${bottom}H${right}" fill="none" stroke="#b3cbbd"/>`;
        const points = plans.map(xy);
        svg += `<path d="M${points.map(p=>p.join(',')).join(' L')}L${right},${bottom}L${left},${bottom}Z" fill="url(#v3-cash-fill)"/><path d="M${points.map(p=>p.join(',')).join(' L')}" fill="none" stroke="#0a9d37" stroke-width="2.5" stroke-dasharray="5 4"/>`;
        let actualPath = '', continuous = false;
        actual.forEach((v,i)=>{if(v===null){continuous=false;return;}const p=xy(v,i);actualPath+=`${continuous?' L':' M'}${p.join(',')}`;continuous=true;});
        svg += `<path d="${actualPath}" fill="none" stroke="#007b29" stroke-width="2.8"/>`;
        weeks.forEach((w,i)=>{
            const [x,y] = points[i];
            svg += `<circle data-v3-chart-point="${i}" cx="${x}" cy="${y}" r="4" fill="white" stroke="#0a9235" stroke-width="2" tabindex="0" role="img" aria-label="${esc(w.week_id)}: rencana ${esc(money(plans[i]))}; actual ${esc(money(actual[i]))}"><title>${esc(w.week_id)}: rencana ${esc(money(plans[i]))}; actual ${esc(money(actual[i]))}</title></circle>`;
            if(actual[i]!==null){const [ax,ay]=xy(actual[i],i);svg+=`<circle cx="${ax}" cy="${ay}" r="3.5" fill="#007d32"/>`;}
            svg += `<text x="${x}" y="${height-16}" text-anchor="middle" fill="#123521">${esc(w.week_id.slice(5))}</text><text x="${x}" y="${height-2}" text-anchor="middle" fill="#587162" font-size="10">${esc(w.start.slice(8))}/${esc(w.start.slice(5,7))}</text>`;
        });
        $('[data-v3-chart-content]').innerHTML = svg;
        $('[data-v3-chart] svg').setAttribute('aria-label', `${mode==='cash'?'Saldo Kas Actual vs Forecast':mode==='ar'?'Penerimaan AR':'Pembayaran AP'} contoh ${weeks[0].week_id}–${weeks.at(-1).week_id}; actual W47+ belum tersedia.`);
        $('[data-v3-actual-label]').textContent = mode==='cash'?'Saldo Kas Actual':mode==='ar'?'Actual Penerimaan AR':'Actual Pembayaran AP';
        $('[data-v3-plan-label]').textContent = mode==='cash'?'Proyeksi Saldo Kas':'Rencana';
        root.querySelectorAll('[data-v3-chart-mode]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.v3ChartMode===mode)));
    }

    function budget() {
        const w = preview.weeks.find(w=>w.week_id===$('[data-v3-budget-week]').value);
        if(!w) return;
        const plan = w.budget_ar + w.budget_ap;
        const actual = w.actual_ar===null||w.actual_ap===null ? null : w.actual_ar+w.actual_ap;
        const percent = actual===null||plan===0 ? null : actual/plan*100;
        $('[data-v3-budget]').textContent=money(plan);
        $('[data-v3-actual]').textContent=money(actual);
        $('[data-v3-absorption]').textContent=percent===null?'Belum tersedia':percent.toLocaleString('id-ID',{maximumFractionDigits:1})+'%';
        $('[data-v3-absorption]').classList.toggle('v3-absorption',percent!==null);
        $('[data-v3-remaining]').textContent=actual===null?'Sisa Budget: Belum tersedia':`${plan-actual<0?'Melebihi Budget':'Sisa Budget'}: ${money(Math.abs(plan-actual))}`;
        const bar=$('[data-v3-budget-progress]');bar.hidden=percent===null;
        if(percent!==null){bar.setAttribute('aria-valuenow',String(Math.min(100,percent)));bar.setAttribute('aria-valuetext',percent.toLocaleString('id-ID',{maximumFractionDigits:1})+'% total budget AR + AP');bar.firstElementChild.style.width=Math.min(100,percent)+'%';}
    }

    function toggle(button, panel) {
        const target=$(panel); target.hidden=!target.hidden; button.setAttribute('aria-expanded',String(!target.hidden));
    }
    function closeProfile(restoreFocus=false) {
        $('#v3-profile-menu').hidden=true;$('[data-v3-profile-toggle]').setAttribute('aria-expanded','false');
        if(restoreFocus) $('[data-v3-profile-toggle]').focus();
    }
    function closeMobile() {
        root.classList.remove('v3-mobile-open');$('[data-v3-sidebar-scrim]').hidden=true;
        $('#v3-sidebar').inert = true;
        $('[data-v3-sidebar-toggle]').setAttribute('aria-expanded','false');
        $('[data-v3-sidebar-toggle]').focus();
    }
    root.addEventListener('click',event=>{
        const button=event.target.closest('button,a');if(!button)return;
        if(button.matches('[data-v3-profile-toggle]'))toggle(button,'#v3-profile-menu');
        else if(!button.closest('#v3-profile-menu'))closeProfile();
        if(button.matches('[data-v3-sidebar-toggle]')){
            const mobile=matchMedia('(max-width:760px)').matches;
            if(mobile){root.classList.toggle('v3-mobile-open');const open=root.classList.contains('v3-mobile-open');$('[data-v3-sidebar-scrim]').hidden=!open;$('#v3-sidebar').inert=!open;button.setAttribute('aria-expanded',String(open));if(open) $('.v3-nav').focus();}
            else{root.classList.toggle('v3-collapsed');button.setAttribute('aria-expanded',String(!root.classList.contains('v3-collapsed')));button.setAttribute('aria-label',root.classList.contains('v3-collapsed')?'Perluas navigasi':'Ciutkan navigasi');}
        }
        if(button.matches('[data-v3-sidebar-scrim]'))closeMobile();
        if(button.matches('[data-v3-chart-mode]')){mode=button.dataset.v3ChartMode;chart();}
        if(button.matches('[data-v3-budget-toggle]'))toggle(button,'#v3-budget-details');
        if(button.matches('[data-v3-chart-table-toggle]'))toggle(button,'#v3-chart-data');
        if(button.matches('[data-v3-alert-details]'))toggle(button,'#v3-alert-explanation');
        if(button.matches('[data-v3-activity-details]'))toggle(button,'#v3-activity-explanation');
        if(button.matches('[data-v3-reference-toggle]')){event.preventDefault();const target=$('#v3-reference-info');target.hidden=!target.hidden;if(!target.hidden)target.scrollIntoView({block:'nearest'});}
    });
    root.addEventListener('change',event=>{
        if(event.target.matches('[data-v3-chart-window]'))chart();
        if(event.target.matches('[data-v3-budget-week]'))budget();
    });
    // Bound to this root, so removed shells do not leave document listeners behind.
    root.addEventListener('keydown',event=>{if(event.key==='Escape'){if(!$('#v3-profile-menu').hidden)closeProfile(true);if(root.classList.contains('v3-mobile-open'))closeMobile();}});
    $('[data-v3-sidebar-toggle]').setAttribute('aria-expanded',String(!matchMedia('(max-width:760px)').matches));
    let previousWidth = 0;
    const observer = new ResizeObserver(() => {
        if(!root.isConnected){observer.disconnect();return;}
        const mobile=matchMedia('(max-width:760px)').matches;
        $('#v3-sidebar').inert=mobile&&!root.classList.contains('v3-mobile-open');
        if(!mobile){root.classList.remove('v3-mobile-open');$('[data-v3-sidebar-scrim]').hidden=true;}
        $('[data-v3-sidebar-toggle]').setAttribute('aria-expanded',String(mobile?root.classList.contains('v3-mobile-open'):!root.classList.contains('v3-collapsed')));
        const width=$('[data-v3-chart]').clientWidth;
        if(width!==previousWidth){previousWidth=width;chart();}
    });
    observer.observe($('[data-v3-chart]'));
    chart();budget();root.dataset.ready='true';
}
