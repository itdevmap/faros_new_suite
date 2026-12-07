export function mountBankGlOpening(scope) {
    const root = scope.querySelector('[data-gl-opening]');
    if (!root || root.dataset.bound) return;
    root.dataset.bound = 'true';
    if (!['queued', 'running'].includes(root.dataset.status)) return;
    let attempts = 0;
    const poll = async () => {
        if (!document.contains(root)) return;
        try {
            const response = await fetch(root.dataset.statusUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', cache: 'no-store'});
            if (!response.ok) throw new Error('status');
            const state = await response.json();
            if (['completed', 'failed'].includes(state.status)) { location.reload(); return; }
            root.querySelector('[data-gl-opening-label]').textContent = (state.status === 'queued' ? 'Menunggu worker SAP' : 'Membaca riwayat jurnal SAP') + ' · ' + (state.progress || 0) + '%' + (state.through ? ' · hingga ' + state.through : '');
            const progress = root.querySelector('[data-gl-opening-progress]');
            if (progress) progress.value = state.progress || 0;
        } catch (_) {
            root.querySelector('[data-gl-opening-label]').textContent = 'Progres belum dapat diperbarui. Pemeriksaan tetap berjalan di worker; muat ulang untuk memeriksa status.';
        }
        if (++attempts < 300) setTimeout(poll, 3000);
    };
    setTimeout(poll, 3000);
}
