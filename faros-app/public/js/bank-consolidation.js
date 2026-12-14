import {createDisplayPoller} from './display-poller.js';

export function mountBankConsolidation(root) {
    const panel = root.querySelector('[data-bank-consolidation]');
    if (!panel || panel.dataset.mounted) return;
    panel.dataset.mounted = '1';
    function expand(id, open) {
        const row = panel.querySelector(`#d2-company-${CSS.escape(id)}`);
        if (!row) return;
        row.hidden = !open;
        panel.querySelectorAll(`[data-d2-company="${CSS.escape(id)}"]`).forEach(b => b.setAttribute('aria-expanded', String(open)));
    }
    panel.querySelectorAll('[data-d2-company]').forEach(button => button.addEventListener('click', () => expand(button.dataset.d2Company, button.getAttribute('aria-expanded') !== 'true')));
    const all = panel.querySelector('[data-d2-expand]');
    all?.addEventListener('click', () => {
        const open = !all.dataset.expanded;
        panel.querySelectorAll('.d2-detail').forEach(row => expand(row.id.replace('d2-company-', ''), open));
        all.dataset.expanded = open ? '1' : '';
        all.textContent = open ? 'Saldo per Perusahaan' : 'Saldo per Rekening';
    });
    panel.querySelector('[data-d2-finalization]')?.addEventListener('click', () => { panel.querySelector('#d2-finalization').open = true; });
    if (!['PREPARING','REFRESHING'].includes(panel.dataset.displayStatus)) return;
    const href = location.href;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const retry = panel.querySelector('[data-d2-retry]');
    const message = panel.querySelector('[data-d2-message]');
    const poller = createDisplayPoller({attempts:120, delay:5000,
        current: () => panel.isConnected && location.href === href && !document.querySelector('#premium-shell[aria-busy="true"]') && revision === document.querySelector('[data-global-source]')?.dataset.sourceRevision,
        read: async signal => {
            const url = new URL(href); url.searchParams.set('refresh','1');
            const response = await fetch(url, {signal, credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('display');
            const state = await response.json();
            if (state.revision && state.revision !== panel.dataset.displayRevision) { location.reload(); return false; }
            if (['READY','FAILED','WORKER_REQUIRED'].includes(state.status)) { location.reload(); return false; }
            if (!['PREPARING','REFRESHING'].includes(state.status)) throw new Error('preparation');
            return true;
        },
        failed: reason => {
            message.textContent = reason === 'limit'
                ? 'Pemeriksaan masih menunggu worker. Pilih Coba lagi untuk melanjutkan pemantauan, atau periksa worker di System.'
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
