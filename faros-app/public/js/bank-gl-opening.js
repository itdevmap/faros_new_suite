import {createDisplayPoller} from './display-poller.js';

export function mountBankGlOpening(scope) {
    const root = scope.querySelector('[data-gl-opening]');
    if (!root || root.dataset.bound) return;
    root.dataset.bound = 'true';
    if (!['queued', 'running'].includes(root.dataset.status)) return;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const current = () => root.isConnected && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
    const poller = createDisplayPoller({current, attempts: 300, failed: () => {
        if (current()) root.querySelector('[data-gl-opening-label]').textContent = 'Progres belum dapat diperbarui. Pemeriksaan tetap berjalan di worker; muat ulang untuk memeriksa status.';
    }, read: async signal => {
        const response = await fetch(root.dataset.statusUrl, {method: 'GET', headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store', signal});
        if (!current()) return false;
        if (!response.ok || response.redirected) throw new Error('status');
        const state = await response.json();
        if (!current()) return false;
        if (['completed', 'failed'].includes(state.status)) { location.reload(); return false; }
        root.querySelector('[data-gl-opening-label]').textContent = (state.status === 'queued' ? 'Menunggu worker SAP' : 'Membaca riwayat jurnal SAP') + ' · ' + (state.progress || 0) + '%' + (state.through ? ' · hingga ' + state.through : '');
        const progress = root.querySelector('[data-gl-opening-progress]'); if (progress) progress.value = state.progress || 0;
        return true;
    }});
    poller.start();
}
