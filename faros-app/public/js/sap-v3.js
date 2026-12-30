import {mountRuntimeProcesses} from './runtime-processes.js';

export function mount(root){
    mountRuntimeProcesses(root);
    mountWorker(root);
    const controller=new AbortController();let timer;
    const state=root.querySelector('[data-sap-poll-state]');
    const statusLabels=JSON.parse(root.querySelector('[data-sap-status-labels]')?.dataset.sapStatusLabels || '{}');
    async function poll(){
        if(!root.isConnected){controller.abort();clearTimeout(timer);return;}
        const rows=[...root.querySelectorAll('[data-sap-run]')];if(!rows.length)return;
        try{
            await Promise.all(rows.map(async row=>{
                const response=await fetch(row.dataset.sapRun,{headers:{Accept:'application/json'},cache:'no-store',signal:controller.signal});
                if(!response.ok)throw new Error('status');const data=await response.json();
                row.querySelector('[data-sap-count]').textContent=data.fetched_count;
                const badge=row.querySelector('[data-sap-status]');
                badge.dataset.state = data.status;
                badge.textContent = statusLabels[data.status] ?? data.status;
                row.querySelector('[data-sap-progress]').textContent=`${data.completed_objects}/${data.total_objects} objek`;
                row.querySelector('[data-sap-error]').textContent=data.error_message||data.error_code||'';
                row.querySelector('[data-sap-storage-bytes]').textContent = data.storage?.payload_label
                    ? `${data.storage.payload_label} payload baru` : (data.status === 'completed' ? 'Ukuran belum tercatat' : '');
                row.querySelector('[data-sap-storage-versions]').textContent = data.storage?.version_label ?? '';
                const snapshotLink = row.querySelector('[data-sap-open-snapshot]');
                if (snapshotLink) snapshotLink.hidden = data.status !== 'completed';
                if(['completed','failed'].includes(data.status))delete row.dataset.sapRun;
            }));
            state.textContent=root.querySelector('[data-sap-run]')?'Memantau progres aktual…':'Proses selesai. Hasil sesuai status server.';
        }catch(error){if(error.name==='AbortError')return;state.textContent='Status gagal dimuat. Memeriksa ulang dalam 5 detik; refresh halaman untuk mencoba sekarang.';}
        timer=setTimeout(poll,5000);
    }
    poll();
}

function mountWorker(root) {
    const panel = root.querySelector('[data-sap-worker]');
    if (!panel || panel.dataset.mounted) return;
    panel.dataset.mounted = 'true';
    const controller = new AbortController();
    const badge = panel.querySelector('[data-worker-badge]');
    const message = panel.querySelector('[data-worker-message]');
    const feedback = panel.querySelector('[data-worker-feedback]');
    const start = panel.querySelector('[data-worker-start]');
    const refresh = panel.querySelector('[data-worker-refresh]');
    let timer, busy = false, canStart = start ? !start.disabled : false;
    function display(data) {
        badge.textContent = data.label;
        badge.className = 'control-pill' + (data.running ? ' yes' : '');
        message.textContent = data.message;
        panel.querySelector('[data-worker-checked]').textContent = 'Terakhir diperiksa: ' + data.checked_at;
        panel.dataset.workerState = data.state;
        canStart = data.can_start;
        const monitor = data.monitoring;
        if (monitor && panel.querySelector('[data-worker-monitoring]')) {
            const text = (key, value) => { const node = panel.querySelector('[data-monitor-' + key + ']'); if (node) node.textContent = value; };
            const date = value => value ? new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z').toLocaleString('id-ID', {timeZone: 'Asia/Jakarta'}) + ' WIB' : 'Belum ada sampel';
            text('supervisor', monitor.supervisor?.running ? 'Aktif' : (monitor.supervisor?.state === 'unresponsive' ? 'Perlu pemeriksaan' : 'Tidak aktif'));
            text('reconciliation', monitor.reconciliation?.running ? 'Aktif' : 'Tidak aktif');
            text('pending', monitor.queues.reduce((total, row) => total + row.pending, 0));
            text('failed', monitor.failed_jobs); text('slow', monitor.slow_requests);
            text('average', monitor.average_job_ms === null ? 'Belum ada sampel' : (monitor.average_job_ms / 1000).toFixed(2) + ' detik');
            text('last', date(monitor.last_processing_at)); text('sync', date(monitor.last_sync_at));
        }
    }
    async function request(form = null) {
        if (busy || !root.isConnected || (!form && document.hidden)) return;
        busy = true;
        clearTimeout(timer);
        panel.setAttribute('aria-busy', 'true');
        feedback.hidden = true;
        refresh.disabled = true;
        refresh.textContent = form ? 'Menunggu status…' : 'Memeriksa…';
        if (start) { start.disabled = true; start.textContent = form ? 'Mengaktifkan…' : 'Aktifkan Worker'; }
        try {
            const response = await fetch(form ? form.action : panel.dataset.statusUrl, {
                method: form ? 'POST' : 'GET', body: form ? new FormData(form) : undefined,
                headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.any([controller.signal, AbortSignal.timeout(15000)])
            });
            if (!response.ok || response.redirected) {
                const data = response.headers.get('content-type')?.includes('application/json') ? await response.json() : {};
                throw new Error([401,403,419].includes(response.status) || response.redirected
                    ? 'Sesi atau hak akses berubah. Muat ulang halaman sebelum melanjutkan.'
                    : (data.message || 'Status belum dapat diperiksa. Klik Periksa Status untuk mencoba lagi.'));
            }
            display(await response.json());
        } catch (error) {
            if (error.name === 'AbortError') return;
            feedback.textContent = form
                ? 'Aktivasi belum dapat dipastikan. Periksa Status sebelum mengaktifkan kembali. ' + error.message
                : error.message;
            feedback.hidden = false;
            // An uncertain POST is never replayed or represented as a stopped worker.
            if (form) canStart = false;
        } finally {
            busy = false;
            panel.removeAttribute('aria-busy');
            refresh.disabled = false;
            refresh.textContent = 'Periksa Status';
            if (start) { start.disabled = !canStart; start.textContent = 'Aktifkan Worker'; }
            if (root.isConnected && !document.hidden) timer = setTimeout(() => request(), 5000);
        }
    }
    document.addEventListener('visibilitychange', () => { clearTimeout(timer); if (!document.hidden && root.isConnected && !busy) void request(); }, {signal: controller.signal});
    panel.querySelector('[data-sap-worker-start]')?.addEventListener('submit', event => {
        event.preventDefault();
        if (start.disabled) return;
        request(event.currentTarget);
    });
    refresh.addEventListener('click', () => request());
    const observer = new MutationObserver(() => {
        if (!root.isConnected) { clearTimeout(timer); controller.abort(); observer.disconnect(); }
    });
    observer.observe(document.body, {childList: true, subtree: true});
    timer = setTimeout(() => request(), 5000);
}
