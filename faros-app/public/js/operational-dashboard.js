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
        const width = Math.max(280, $('[data-live-chart]').clientWidth), height = 218;
        const svg = $('[data-live-chart] svg'); svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        const left = 44, right = width - 10, top = 20, bottom = height - 34;
        const low = values.length ? Math.min(0, ...values) : 0, high = values.length ? Math.max(1, ...values) : 1;
        const xy = (v,i) => [left+i*(right-left)/(weeks.length-1||1), bottom-(Number(v)-low)/(high-low||1)*(bottom-top)];
        let content = '';
        for(let i=0;i<6;i++) {
            const y=bottom-i*(bottom-top)/5;
            content+=`<line x1="${left}" y1="${y}" x2="${right}" y2="${y}" stroke="#ccddd4" stroke-dasharray="2 2"/>`;
        }
        if(!values.length) content+=`<text x="${width/2}" y="${height/2}" text-anchor="middle" fill="#5d776c">Belum tersedia</text>`;
        for(const [series,dashed] of [[planned,true],[actual,false]]) {
            let path='', continuous=false;
            series.forEach((v,i)=>{if(v===null){continuous=false;return;} const [x,y]=xy(v,i);path+=`${continuous?' L':' M'}${x},${y}`;continuous=true;content+=`<circle cx="${x}" cy="${y}" r="3.5" fill="${dashed?'white':'#078647'}" stroke="#078647"/>`;});
            content+=`<path d="${path}" fill="none" stroke="#078647" stroke-width="2.5" ${dashed?'stroke-dasharray="5 4"':''}/>`;
        }
        // Labels contain generated ISO dates only. Monetary values never change server evidence.
        weeks.forEach((w,i)=>{const [x]=xy(0,i);content+=`<text x="${x}" y="${height-12}" text-anchor="middle" fill="#315044">${w.start.slice(5)}</text>`;});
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
    const observer=new ResizeObserver(()=>{if(!root.isConnected)observer.disconnect();else chart();});observer.observe($('[data-live-chart]'));
    chart();budget();root.querySelector('[data-live-dashboard]').dataset.mounted='true';
}
