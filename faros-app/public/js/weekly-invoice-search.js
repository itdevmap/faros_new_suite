// Read-only list refresh. Keep the editor, focus and its draft state mounted.
export function mountWeeklyInvoiceSearch(box, {beforeRequest, beforeReplace, afterReplace}) {
    const filter = box.querySelector('[data-weekly-invoice-filter]');
    const status = box.querySelector('[data-weekly-search-status]');
    const input = filter?.elements.namedItem('search');
    if (!input || !status) return;
    let timer, generation = 0, active = false, queued = null, composing = false;
    const module=filter.elements.namedItem('invoice_module').value;
    const selector='[data-weekly-invoice-results][data-module="'+module+'"]';
    const results = () => box.querySelector(selector);
    const report = (text, error = false) => {
        status.textContent = text;
        status.classList.toggle('control-error', error);
    };
    const urlForFilter = () => {
        const url = new URL(filter.action || location.href);
        const selected = new URL(location.href).searchParams.get('selected_only');
        url.search = new URLSearchParams(new FormData(filter)).toString();
        if (selected === '1') url.searchParams.set('selected_only', '1');
        url.searchParams.delete('invoice_page');
        return url;
    };
    async function refresh(job) {
        if (!box.isConnected) return;
        if (active) { queued = job; return; }
        active = true;
        try {
            if (box.querySelector('[data-weekly-invoice][data-invalid]')) {
                throw Error('Perbaiki baris invoice yang ditandai, lalu ulangi pencarian.');
            }
            // Existing edits retain the same save-before-filter contract as the GET form.
            // A search with no edited draft never creates a financial workflow.
            await beforeRequest();
            if (job.id !== generation || !box.isConnected) return;
            let response = await fetch(job.url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store'});
            if (job.id !== generation || !box.isConnected) return;
            if (!response.ok || response.redirected) throw Error('Pencarian belum berhasil. Periksa sesi/koneksi, lalu tekan Terapkan untuk mencoba kembali.');
            let page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (page.querySelector('[data-weekly-preparing]')) {
                report('Menyiapkan halaman invoice melalui worker; pilihan draft dipertahankan.');
                let ready = false;
                for (let attempt = 0; attempt < 90; attempt++) {
                    await new Promise(resolve => setTimeout(resolve, 3000));
                    if (job.id !== generation || !box.isConnected) return;
                    const progress = await fetch(job.url, {headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store'});
                    if (!progress.ok || progress.redirected) throw Error('Sesi/sumber berubah. Muat ulang sebelum melanjutkan.');
                    const state = await progress.json();
                    if (state.status === 'WORKER_REQUIRED' || state.status === 'FAILED') throw Error('Worker belum menyelesaikan verifikasi. Pilihan draft tetap tersimpan; periksa kesehatan antrean.');
                    if (state.status === 'READY') { ready = true; break; }
                }
                if (!ready) throw Error('Persiapan invoice belum selesai. Coba Terapkan kembali.');
                response = await fetch(job.url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store'});
                if (!response.ok || response.redirected) throw Error('Halaman invoice belum tersedia.');
                page = new DOMParser().parseFromString(await response.text(), 'text/html');
            }
            if (job.id !== generation || !box.isConnected) return;
            const next = page.querySelector(selector);
            const previous = results();
            if (!next || !previous || ['account', 'module', 'run'].some(key => next.dataset[key] !== previous.dataset[key])) {
                throw Error('Sumber invoice berubah. Muat ulang halaman sebelum melanjutkan.');
            }
            // Validate again after the network wait: an edited invalid line must remain visible.
            if (box.querySelector('[data-weekly-invoice][data-invalid]')) {
                throw Error('Perbaiki baris invoice yang ditandai, lalu ulangi pencarian.');
            }
            beforeReplace(previous);
            previous.replaceWith(next);
            afterReplace(next);
            history.replaceState(history.state, '', job.url);
            report((next.querySelector('[data-weekly-result-count]')?.dataset.count ?? '0') + ' invoice sesuai filter.');
        } catch (error) {
            if (job.id === generation && box.isConnected) report(error.message, true);
        } finally {
            active = false;
            if (job.id === generation && results()) {
                results().removeAttribute('aria-busy');
                results().inert = false;
            }
            if (queued) { const next = queued; queued = null; void refresh(next); }
        }
    }
    function request(url, delay = 0) {
        clearTimeout(timer);
        queued = null;
        const job = {url, id: ++generation};
        results()?.setAttribute('aria-busy', 'true');
        if (results()) results().inert = true;
        report('Mencari invoice…');
        timer = setTimeout(() => void refresh(job), delay);
    }
    input.addEventListener('compositionstart', () => { composing = true; clearTimeout(timer); generation++; queued = null; });
    input.addEventListener('compositionend', () => { composing = false; request(urlForFilter(), 350); });
    input.addEventListener('input', event => { if (!composing && !event.isComposing) request(urlForFilter(), 350); });
    filter.addEventListener('submit', event => { event.preventDefault(); request(urlForFilter()); });
    // Capture pagination locally: it must retain the same filter and mounted editor.
    box.addEventListener('click', event => {
        const link = event.target.closest('.wcw-invoice-pager a, [data-weekly-invoice-results] > .wcw-toolbar a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if(link.closest('[data-weekly-invoice-results]')?.dataset.module!==module){
            void beforeRequest().then(()=>{if(!box.isConnected)return;const next=document.createElement('a');next.href=link.href;next.dataset.premiumNav='';next.hidden=true;box.append(next);next.click();next.remove();}).catch(error=>report(error.message,true));return;
        }
        request(new URL(link.href));
    }, true);
}
