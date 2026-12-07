/* Read-only rendering of authorized decimal evidence. No provider or mutation calls. */
export function mount(root) {
    const data = JSON.parse(root.querySelector('#live-dashboard-data').textContent);
    const $ = selector => root.querySelector(selector);
    let mode = 'cash';
    const money = value => {
        if(value===null||value===undefined)return 'Belum tersedia';
        const [whole,fraction='']=String(value).split('.');const tail=fraction.replace(/0+$/,'');
        return `${data.currency==='IDR'?'Rp':data.currency} ${whole.replace(/\B(?=(\d{3})+(?!\d))/g,'.')}${tail?','+tail:''}`;
    };
    function chart() {
        const weeks = data.weeks.slice(0, Number($('[data-live-chart-window]').value));
        const planned = weeks.map(w => w[mode === 'cash' ? 'forecast' : `planned_${mode}`]);
        const actual = weeks.map(w => w[mode === 'cash' ? 'actual_cash' : `actual_${mode}`]);
        const values = [...planned, ...actual].filter(v => v !== null).map(Number).filter(Number.isFinite);
        const width = Math.max(280, $('[data-live-chart]').clientWidth), height = Math.max(180, $('[data-live-chart]').clientHeight);
        const svg = $('[data-live-chart] svg'); svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        const left = 54, right = width - 12, top = 20, bottom = height - 36;
        const min = values.length ? Math.min(...values) : 0, max = values.length ? Math.max(...values) : 1;
        const spread = Math.max(max - min, Math.abs(max) * .15, 1);
        const low = values.length ? (min >= 0 ? Math.max(0, min - spread * .2) : min - spread * .2) : 0;
        const high = values.length ? max + spread * .2 : 1;
        const scale = Math.max(Math.abs(low), Math.abs(high));
        const unit = scale >= 1e9 ? 1e9 : scale >= 1e6 ? 1e6 : scale >= 1e3 ? 1e3 : 1;
        const suffix = unit === 1e9 ? 'M' : unit === 1e6 ? 'jt' : unit === 1e3 ? 'rb' : '';
        const xy = (v,i) => [left+i*(right-left)/(weeks.length-1||1), bottom-(Number(v)-low)/(high-low||1)*(bottom-top)];
        let content = '';
        for(let i=0;i<6;i++) {
            const y=bottom-i*(bottom-top)/5;
            content+=`<line x1="${left}" y1="${y}" x2="${right}" y2="${y}" stroke="#ccddd4" stroke-dasharray="2 2"/>`;
            if(values.length) content+=`<text data-chart-axis="y" x="${left-7}" y="${y+4}" text-anchor="end" fill="#315044">${((low+i*(high-low)/5)/unit).toLocaleString('id-ID',{maximumFractionDigits:1})}${suffix}</text>`;
        }
        if(values.length) content+=`<text x="4" y="10" fill="#315044">${data.currency==='IDR'?'Rp':data.currency}</text>`;
        if(!values.length) content+=`<text x="${width/2}" y="${height/2}" text-anchor="middle" fill="#5d776c">Belum tersedia</text>`;
        for(const [series,dashed] of [[planned,true],[actual,false]]) {
            let segment=[];
            const draw=()=>{
                if(!segment.length)return;
                const path=segment.map(([x,y],i)=>`${i?'L':'M'}${x},${y}`).join(' ');
                if(segment.length>1) content+=`<path data-chart-area="${dashed?'forecast':'actual'}" d="${path} L${segment.at(-1)[0]},${bottom} L${segment[0][0]},${bottom} Z" fill="#35c766" fill-opacity="${dashed?'.10':'.22'}"/>`;
                content+=`<path d="${path}" fill="none" stroke="#078647" stroke-width="2.5" ${dashed?'stroke-dasharray="5 4"':''}/>`;
                segment.forEach(([x,y])=>{content+=`<circle cx="${x}" cy="${y}" r="3.5" fill="${dashed?'white':'#078647'}" stroke="#078647"/>`;});
                segment=[];
            };
            series.forEach((v,i)=>{if(v===null){draw();return;}segment.push(xy(v,i));});draw();
        }
        // Labels contain generated ISO dates only. Monetary values never change server evidence.
        weeks.forEach((w,i)=>{const [x]=xy(0,i);content+=`<text x="${x}" y="${height-16}" text-anchor="middle" fill="#315044">${w.label.slice(-3)}</text><text x="${x}" y="${height-3}" text-anchor="middle" font-size="9" fill="#638276">${w.start.slice(5)}</text>`;});
        $('[data-live-chart-content]').innerHTML=content;
        svg.setAttribute('aria-label',values.length?'Arus kas dalam scope terpilih; lihat angka untuk nilai exact':'Belum tersedia; tidak ada titik atau garis data contoh');
        $('[data-live-actual-label]').textContent=mode==='cash'?'Saldo Kas Actual':mode==='ar'?'Actual Penerimaan AR':'Actual Pembayaran AP';
        $('[data-live-plan-label]').textContent=mode==='cash'?'Proyeksi Saldo Kas':'Rencana';
        root.querySelectorAll('[data-live-chart-mode]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.liveChartMode===mode)));
    }
    function budget() {
        const week=data.weeks[Number($('[data-live-budget-week]').value)]; if(!week)return;
        $('[data-live-budget]').textContent=money(week.budget); $('[data-live-spent]').textContent=money(week.spent);
        $('[data-live-absorption]').textContent=week.absorption===null?'—':`${week.absorption}%`;
        $('[data-live-remaining]').textContent=`Sisa Budget: ${money(week.remaining)}`;
        const bar=$('[data-live-budget-progress]');bar.hidden=week.absorption===null;
        if(week.absorption!==null){const percent=Math.max(0,Math.min(100,Number(week.absorption)));bar.setAttribute('aria-valuenow',String(percent));bar.firstElementChild.style.width=`${percent}%`;}
    }
    root.querySelectorAll('[data-live-chart-mode]').forEach(button=>button.addEventListener('click',()=>{mode=button.dataset.liveChartMode;chart();}));
    $('[data-live-chart-window]').addEventListener('change',chart); $('[data-live-budget-week]').addEventListener('change',budget);
    root.querySelectorAll('[data-live-toggle]').forEach(button=>button.addEventListener('click',()=>{const panel=root.querySelector('#'+button.dataset.liveToggle);panel.hidden=!panel.hidden;button.setAttribute('aria-expanded',String(!panel.hidden));}));
    $('[data-dashboard-period-open]')?.addEventListener('click',()=>{const panel=$('#dashboard-period-details');if(!panel)return;panel.open=true;panel.scrollIntoView({block:'center',behavior:'smooth'});panel.querySelector('input[name=cutoff]')?.focus({preventScroll:true});});
    const observer=new ResizeObserver(()=>{if(!root.isConnected)observer.disconnect();else chart();});observer.observe($('[data-live-chart]'));
    chart();budget();root.querySelector('[data-live-dashboard]').dataset.mounted='true';
}
