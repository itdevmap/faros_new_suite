/* Shared workspace navigation and server-backed module mounting. */
(() => {
    'use strict';
    let navigating = false;
    let activeBankSelection = false;
    let pendingBankSelection = null;
    let retryUrl = null;
    const $ = (selector) => document.querySelector(selector);

    function toast(text, error = false) {
        const target = $('[data-preview-toast]');
        target.replaceChildren();
        const message = document.createElement('span');
        message.textContent = text;
        const close = document.createElement('button');
        close.type = 'button';
        close.dataset.dismissToast = '';
        close.setAttribute('aria-label', 'Tutup notifikasi');
        close.textContent = '×';
        target.append(message, close);
        target.classList.toggle('error', error);
        target.hidden = false;
        // No timer-based processing claims. Message remains until the next interaction.
    }

    function requestState(text, error = false, retryLabel = 'Coba lagi') {
        const target = $('[data-request-status]');
        target.replaceChildren();
        if (!error) {
            const spinner = document.createElement('span');
            spinner.className = 'premium-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            target.append(spinner);
        }
        target.append(document.createTextNode(text));
        target.classList.toggle('error', error);
        target.hidden = false;
        if (error) {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.dataset.retryPreview = '';
            retry.textContent = retryLabel;
            target.append(retry);
        }
    }

    function openLogin() {
        location.assign($('meta[name="faros-login-url"]').content);
    }

    async function navigate(url, push = true, refreshed = false, postForm = null) {
        const destination = new URL(url, location.href);
        if (destination.origin !== location.origin) return;
        const bankSelection = !postForm && destination.pathname === '/workspace/bank' && destination.searchParams.get('tab') === 'Matching' && destination.searchParams.has('bank_transaction_id');
        if (navigating) {
            if (activeBankSelection && bankSelection) pendingBankSelection = {url: destination.href, push, refreshed};
            if (postForm) toast('Tunggu sampai halaman selesai dimuat.');
            return;
        }
        navigating = true;
        activeBankSelection = bankSelection;
        retryUrl = postForm ? null : destination.href;
        const shell = $('#premium-shell');
        shell.classList.add('premium-shell-loading');
        shell.classList.toggle('premium-bank-selecting', bankSelection);
        shell.setAttribute('aria-busy', 'true');
        document.querySelectorAll('[data-refresh-preview]').forEach((button) => { button.disabled = true; });
        if(postForm){postForm.querySelector('button').disabled=true;postForm.querySelector('button').textContent='Menerapkan…';$('#main-content').inert=true;}
        requestState('Memuat data FAROS…');
        const monitoredView = !postForm && /^\/(?:dashboard(?:\/konsolidasi-saldo-bank)?|workspace\/(?:statements|bank|ar|ap))\/?$/.test(destination.pathname);
        const budget = Number($('meta[name="faros-view-budget-ms"]')?.content);
        const waitNotice = monitoredView && budget > 0
            ? window.setTimeout(() => {
                if (shell.isConnected && !pendingBankSelection) {
                    requestState('Halaman masih dimuat. Data akan tampil setelah siap.');
                }
            }, budget)
            : undefined;
        try {
            const response = await fetch(destination, { method:postForm?'POST':'GET', body:postForm?new FormData(postForm):undefined, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
            if (response.status === 401 || response.headers.get('X-Faros-Session-Expired') === '1') {
                pendingBankSelection = null;
                openLogin();
                return;
            }
            if (response.status === 419) {
                pendingBankSelection = null;
                retryUrl = location.href;
                requestState('Sesi formulir telah berakhir. Muat ulang halaman sebelum melanjutkan.', true, 'Muat ulang');
                $('[data-request-status]')?.setAttribute('role', 'alert');
                return;
            }
            if((response.status===423&&response.headers.get('X-Faros-Session-Busy')==='1')||(response.status===503&&response.headers.get('X-Faros-Resource-Busy')==='1')){
                requestState(postForm?'Permintaan masih menunggu. Pilihan belum dikirim ulang; tunggu lalu terapkan kembali.':'Permintaan masih menunggu. Tunggu beberapa saat lalu klik Coba lagi.',!postForm);
                $('[data-request-status]')?.setAttribute('role','alert');
                return;
            }
            // Finish the serialized server request, but never replace the page with a superseded selection.
            if (pendingBankSelection?.url === destination.href) pendingBankSelection = null;
            if (pendingBankSelection) return;
            if (!response.ok && ![403,404,429,500,503].includes(response.status)) throw new Error('HTTP ' + response.status);
            const markup = await response.text();
            if (pendingBankSelection) return;
            const page = new DOMParser().parseFromString(markup, 'text/html');
            const next = page.querySelector('#premium-shell');
            if (!next) { location.assign(response.url); return; }
            shell.replaceWith(next);
            document.title = page.title;
            if (push) window.history.pushState({}, '', response.url);
            initialize();
            $('#main-content').focus({ preventScroll: true });
            if (refreshed) toast('Data FAROS berhasil dimuat ulang.');
        } catch (error) {
            if (pendingBankSelection) return;
            if(postForm){location.assign('/context');return;}
            requestState('Tampilan gagal dimuat. Data sebelumnya tetap ditampilkan; silakan coba lagi.', true);
            $('[data-request-status]').setAttribute('role', 'alert');
        } finally {
            window.clearTimeout(waitNotice);
            if(postForm && postForm.isConnected){postForm.querySelector('button').disabled=false;postForm.querySelector('button').textContent='Terapkan Global';$('#main-content').inert=false;}
            $('#premium-shell')?.classList.remove('premium-shell-loading', 'premium-bank-selecting');
            $('#premium-shell')?.removeAttribute('aria-busy');
            document.querySelectorAll('[data-refresh-preview]').forEach((button) => { button.disabled = false; });
            navigating = false;
            activeBankSelection = false;
            if (pendingBankSelection) {
                const next = pendingBankSelection;
                pendingBankSelection = null;
                void navigate(next.url, next.push, next.refreshed);
            }
        }
    }

    document.addEventListener('faros:source-change',event=>navigate(event.detail.form.action,true,false,event.detail.form));
    document.addEventListener('faros:session-expired', openLogin);

    function initialize() {
        const control = $('[data-control-v3]');
        if (control) {
            import(control.dataset.controlModule).then(({ mount }) => {
                if (control.isConnected) mount(control);
            }).catch(() => {
                if (control.isConnected) { retryUrl = location.href; requestState('Komponen Otorisasi & Audit gagal dimuat. Coba lagi.', true); }
            });
        }
    }

    document.addEventListener('click', (event) => {
        const target = event.target.closest('button,a,input');
        if (!target) return;
        if (target.matches('[data-dismiss-toast]')) { $('[data-preview-toast]').hidden = true; return; }
        $('[data-preview-toast]').hidden = true;
        const link = target.closest('a[data-premium-nav]');
        if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey && event.button === 0) { event.preventDefault(); navigate(link.href); return; }
        if (target.matches('[data-alerts-toggle]')) {
            const notice = $('[data-preview-notice]'); notice.hidden = !notice.hidden;
            target.setAttribute('aria-expanded', String(!notice.hidden));
        }
        if (target.matches('[data-refresh-preview]')) navigate(location.href, false, true);
        if (target.matches('[data-retry-preview]') && retryUrl) navigate(retryUrl, true, true);
    });

    window.addEventListener('popstate', () => { if ($('#premium-shell')) navigate(location.href, false); });
    initialize();
})();
