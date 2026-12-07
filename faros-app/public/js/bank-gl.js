export function mount(root) {
    root.querySelectorAll('[data-bank-account-form]').forEach(form => {
        const company = form.elements.company_id;
        const environment = form.elements.environment;
        const source = form.elements.sap_data_source_id;
        const currency = form.elements.currency_code;
        const gl = form.querySelector('[data-bank-gl]');
        const search = form.querySelector('[data-gl-search]');
        const reload = form.querySelector('[data-gl-reload]');
        const status = form.querySelector('[data-gl-status]');
        const save = form.querySelector('[data-bank-save]');
        const details = form.closest('details');
        let rows = [], request = null, generation = 0;
        function reset(message) {
            rows = []; search.value = ''; search.disabled = true;
            gl.replaceChildren(new Option(message, '')); gl.disabled = true;
            gl.removeAttribute('aria-busy'); gl.required = !!source.value;
            status.textContent = message;
            save.disabled = !!source.value;
        }
        function render() {
            const previous = gl.value, term = search.value.trim().toLocaleLowerCase();
            gl.replaceChildren(new Option('Pilih Bank GL dari SAP', ''));
            rows.filter(row => (row.code + ' ' + row.display_code + ' ' + row.name).toLocaleLowerCase().includes(term)).forEach(row => {
                gl.add(new Option(row.display_code + ' · ' + row.name + ' · ' + (row.currency === '##' ? 'Semua mata uang' : row.currency), row.code));
            });
            if ([...gl.options].some(option => option.value === previous)) gl.value = previous;
            save.disabled = !!source.value && !gl.value;
        }
        async function load() {
            const current = ++generation;
            request?.abort();
            if (details && !details.open) {
                request = null;
                reset('Buka formulir untuk mengambil Bank GL dari SAP.');
                return;
            }
            reset(source.value ? 'Memuat Bank GL dari SAP…' : 'Rekening belum dipetakan ke SAP.');
            reload.disabled = !source.value;
            if (!source.value) return;
            if (!company.value || !/^[A-Z]{3}$/.test(currency.value)) {
                status.textContent = 'Pilih perusahaan dan isi tiga huruf mata uang sebelum mengambil GL.';
                return;
            }
            request = new AbortController(); reload.disabled = true; gl.setAttribute('aria-busy', 'true');
            try {
                const body = new FormData();
                for (const name of ['_token', 'company_id', 'environment', 'sap_data_source_id', 'currency_code']) body.set(name, form.elements[name].value);
                const response = await fetch(form.dataset.glUrl, {method: 'POST', body, headers: {Accept: 'application/json'}, cache: 'no-store', signal: request.signal});
                const data = await response.json();
                if (current !== generation || !root.isConnected) return;
                if (!response.ok) {
                    const error = new Error('catalog');
                    error.userMessage = response.status === 422 ? data.message : 'Bank GL belum dapat dimuat. Periksa hak akses atau sesi login, lalu coba lagi.';
                    throw error;
                }
                rows = data.accounts;
                render(); gl.disabled = rows.length === 0; search.disabled = rows.length === 0;
                status.textContent = rows.length ? rows.length + ' Bank GL terbaca dari SAP. Pilih akun yang sesuai; akan diperiksa ulang saat menyimpan.' : 'Tidak ada Bank GL yang memenuhi filter. Periksa penanda Cash Account, akun posting, pembekuan dan mata uang di SAP.';
            } catch (error) {
                if (error.name !== 'AbortError' && current === generation && root.isConnected) reset(error.userMessage || 'Koneksi gagal. Gunakan Ambil Ulang Bank GL.');
            } finally {
                if (current === generation) { reload.disabled = !source.value; gl.removeAttribute('aria-busy'); }
            }
        }
        function scope() {
            const matches = [];
            [...source.options].slice(1).forEach(option => {
                option.hidden = option.disabled = option.dataset.company !== company.value || option.dataset.environment !== environment.value;
                if (!option.disabled) matches.push(option);
            });
            if (!matches.some(option => option.value === source.value)) source.value = '';
            if (!source.value && matches.length === 1) source.value = matches[0].value;
            load();
        }
        company.addEventListener('change', scope);
        environment.addEventListener('change', scope);
        source.addEventListener('change', load);
        currency.addEventListener('change', () => { currency.value = currency.value.trim().toUpperCase(); load(); });
        reload.addEventListener('click', load);
        search.addEventListener('input', render);
        gl.addEventListener('change', () => { save.disabled = !!source.value && !gl.value; });
        details?.addEventListener('toggle', () => { if (details.open && !rows.length && !request) load(); });
        form.addEventListener('submit', event => {
            if (source.value && (gl.disabled || !gl.value)) { event.preventDefault(); status.textContent = 'Pilih Bank GL dari SAP sebelum menyimpan.'; }
        });
        scope();
    });
}
