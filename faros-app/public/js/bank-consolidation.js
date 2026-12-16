import {createDisplayPoller} from './display-poller.js';

export function mountBankConsolidation(root) {
    const panel = root.querySelector('[data-bank-consolidation]');
    if (!panel || panel.dataset.mounted) return;
    panel.dataset.mounted = '1';
    const details = [...panel.querySelectorAll('.d2-detail')];
    const all = panel.querySelector('[data-d2-expand]');
    function updateExpandAll() {
        if (!all) return;
        const expanded = details.every(row => !row.hidden);
        all.setAttribute('aria-expanded', String(expanded));
        all.textContent = expanded ? 'Tutup semua rekening' : 'Buka semua rekening';
    }
    function expand(id, open) {
        const row = panel.querySelector(`#d2-company-${CSS.escape(id)}`);
        if (!row) return;
        row.hidden = !open;
        panel.querySelectorAll(`[data-d2-company="${CSS.escape(id)}"]`).forEach(b => b.setAttribute('aria-expanded', String(open)));
    }
    panel.querySelectorAll('[data-d2-company]').forEach(button => button.addEventListener('click', () => {
        expand(button.dataset.d2Company, button.getAttribute('aria-expanded') !== 'true');
        updateExpandAll();
    }));
    all?.addEventListener('click', () => {
        const open = all.getAttribute('aria-expanded') !== 'true';
        details.forEach(row => expand(row.id.replace('d2-company-', ''), open));
        updateExpandAll();
    });
    panel.querySelector('[data-d2-finalization]')?.addEventListener('click', () => { panel.querySelector('#d2-finalization').open = true; });
    const pendingStates = ['PREPARING', 'REFRESHING', 'WAITING_MEMORY'];
    if (!pendingStates.includes(panel.dataset.displayStatus)) return;
    const href = location.href;
    const page = location.pathname + location.search;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const retry = panel.querySelector('[data-d2-retry]');
    const message = panel.querySelector('[data-d2-message]');
    const waitingMemory = panel.dataset.displayStatus === 'WAITING_MEMORY';
    const poller = createDisplayPoller({attempts:waitingMemory ? 40 : 120, delay:waitingMemory ? 15000 : 5000, timeout:25000,
        current: () => panel.isConnected && location.pathname + location.search === page && !document.querySelector('#premium-shell[aria-busy="true"]') && revision === document.querySelector('[data-global-source]')?.dataset.sourceRevision,
        read: async signal => {
            const url = new URL(panel.dataset.refreshUrl || href, href);
            url.searchParams.set('refresh', '1');
            const response = await fetch(url, {signal, credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('display');
            const state = await response.json();
            if (state.revision && state.revision !== panel.dataset.displayRevision) { location.reload(); return false; }
            if (['READY','FAILED','WORKER_REQUIRED'].includes(state.status)) { location.reload(); return false; }
            if (!pendingStates.includes(state.status)) throw new Error('preparation');
            if ((state.status === 'WAITING_MEMORY') !== waitingMemory) {
                location.reload();
                return false;
            }
            return true;
        },
        failed: reason => {
            message.textContent = reason === 'limit'
                ? (waitingMemory ? 'Antrean tetap tersimpan. Pilih Coba lagi untuk memeriksa apakah memori server sudah tersedia.' : 'Pemeriksaan masih menunggu worker. Pilih Coba lagi untuk melanjutkan pemantauan, atau periksa worker di System.')
                : 'Koneksi pembaruan terputus. Pilih Coba lagi untuk memeriksa hasil tanpa mengubah data.';
            if (retry) retry.hidden = false;
        }
    });
    retry?.addEventListener('click', () => {
        retry.hidden = true;
        message.textContent = 'Memeriksa hasil worker. Halaman diperbarui setelah siap.';
        poller.start(true);
    });
    poller.start();
}
