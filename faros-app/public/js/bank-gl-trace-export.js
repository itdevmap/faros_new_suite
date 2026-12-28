async function copyText(text, panel) {
    if (navigator.clipboard?.writeText) {
        try { await navigator.clipboard.writeText(text); return true; } catch { /* LAN HTTP or clipboard permission denied. */ }
    }
    const previous = document.activeElement;
    const field = document.createElement('textarea');
    field.value = text;
    field.readOnly = true;
    field.style.position = 'fixed';
    field.style.left = '-10000px';
    document.body.append(field);
    let copied = false;
    try {
        field.select();
        copied = document.execCommand('copy');
    } catch { /* Offer a selectable dialog below. */ }
    finally { field.remove(); previous?.focus(); }
    if (copied) return true;

    const dialog = panel.querySelector('[data-bank-gl-copy-dialog]');
    const content = dialog.querySelector('[data-bank-gl-copy-text]');
    content.value = text;
    dialog.showModal();
    content.focus(); content.select();
    return false;
}

export function mountBankTraceExport(root) {
    for (const button of root.querySelectorAll('[data-bank-gl-copy]')) {
        if (button.dataset.mounted) continue;
        button.dataset.mounted = 'true';
        const panel = button.closest('#bank-gl-trace');
        const status = panel.querySelector('[data-bank-gl-copy-status]');
        const dialog = panel.querySelector('[data-bank-gl-copy-dialog]');
        const content = dialog.querySelector('[data-bank-gl-copy-text]');
        dialog.addEventListener('close', () => { content.value = ''; });
        dialog.querySelector('[data-bank-gl-copy-select]').addEventListener('click', () => { content.focus(); content.select(); });
        button.addEventListener('click', async () => {
            if (button.disabled) return;
            const revision = button.closest('[data-bank-gl-analysis]')?.dataset.sourceRevision;
            const current = () => button.isConnected && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
            const controller = new AbortController();
            const abort = () => controller.abort();
            const timeout = setTimeout(abort, 60000);
            window.addEventListener('pagehide', abort, {once: true});
            button.disabled = true;
            status.hidden = false;
            status.textContent = 'Menyiapkan seluruh baris sesuai filter…';
            try {
                const response = await fetch(button.dataset.copyUrl, {credentials: 'same-origin', cache: 'no-store',
                    headers: {Accept: 'text/tab-separated-values'}, signal: controller.signal});
                if (!current()) return;
                if (response.redirected || [401, 419].includes(response.status)) throw new Error('Sesi berubah. Muat ulang halaman sebelum menyalin.');
                if (!response.ok || !response.headers.get('content-type')?.includes('text/tab-separated-values')) {
                    throw new Error(response.status === 403 ? 'Anda tidak memiliki izin ekspor.'
                        : 'Tabel belum dapat disalin. Pastikan rincian jurnal selesai dimuat, lalu coba lagi.');
                }
                const text = await response.text();
                if (!current()) return;
                const copied = await copyText(text, panel);
                status.textContent = copied ? 'Seluruh baris sesuai filter tersalin. Tempel ke Excel atau spreadsheet.'
                    : 'Penyalinan otomatis diblokir browser. Salin teks yang dipilih pada kotak yang terbuka.';
            } catch (error) {
                if (current()) status.textContent = error.name === 'AbortError' ? 'Permintaan terlalu lama. Coba salin kembali.' : error.message;
            } finally {
                clearTimeout(timeout);
                window.removeEventListener('pagehide', abort);
                button.disabled = false;
            }
        });
    }
}
