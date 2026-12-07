/* Exact decimal display for an unsaved draft. Backend evidence remains authoritative. */
export function mountAllocationEditor(root) {
    const form = root.querySelector('[data-bank-allocation-form]');
    if (!form) return;
    const rows = form.querySelector('[data-allocation-rows]');
    const parse = text => {
        if (!/^\d{1,16}(?:\.\d{1,4})?$/.test(text)) return null;
        const [whole, fraction = ''] = text.split('.');
        return BigInt(whole) * 10000n + BigInt(fraction.padEnd(4, '0'));
    };
    const format = value => {
        const sign = value < 0n ? '-' : '';
        const digits = (value < 0n ? -value : value).toString().padStart(5, '0');
        return sign + digits.slice(0, -4).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + digits.slice(-4);
    };
    function update() {
        let total = 0n, complete = true, used = false;
        const banks = new Map();
        [...rows.children].forEach((row, index) => {
            row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace(/allocations\[\d+\]/, `allocations[${index}]`);
            });
            row.querySelector('[data-remove-allocation]').disabled = rows.children.length === 1;
            const bank = row.querySelector('select');
            const amount = row.querySelector('input[name$="[amount]"]').value.trim();
            const key = row.querySelector('input[name$="[gl_key]"]').value.trim();
            if (!amount && !key) return;
            used = true;
            const value = parse(amount);
            if (value === null || value <= 0n || !bank.value || !key) { complete = false; return; }
            total += value;
            banks.set(bank.value, parse(bank.selectedOptions[0]?.dataset.remaining || ''));
        });
        const known = used && complete && [...banks.values()].every(v => v !== null);
        const capacity = known ? [...banks.values()].reduce((a, b) => a + b, 0n) : null;
        const remaining = capacity === null ? null : capacity - total;
        form.querySelector('[data-allocation-total]').textContent = complete ? format(total) : 'Periksa baris alokasi';
        form.querySelector('[data-allocation-remaining]').textContent = remaining === null ? 'Belum tersedia' : format(remaining);
        const message = form.querySelector('[data-allocation-validation]');
        message.classList.toggle('ops-form-error', !complete || (remaining !== null && remaining < 0n));
        message.textContent = !complete ? 'Lengkapi transaksi, baris GL dan nominal positif dengan maksimal 4 desimal.'
            : remaining !== null && remaining < 0n ? 'Alokasi draft melebihi sisa mutasi terpilih. Periksa sebelum menyimpan.'
            : 'Pratinjau draft; currency, arah, kapasitas GL dan bukti diperiksa ulang oleh server. Sisa nol bukan approval.';
    }
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('reset', () => queueMicrotask(update));
    form.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove-allocation]');
        if (remove && rows.children.length > 1) { remove.closest('.ops-allocation-row').remove(); update(); }
    });
    form.addEventListener('allocation:changed', update);
    update();
}
