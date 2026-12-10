// Display uses Indonesian separators; all finance payloads retain canonical four decimals.
export function formatScaledAmount(value) {
    let scaled = BigInt(value);
    const negative = scaled < 0n;
    if (negative) scaled = -scaled;
    const cents = (scaled + 50n) / 100n;
    return (negative && cents !== 0n ? '-' : '') + (cents / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + (cents % 100n).toString().padStart(2, '0');
}

function canonical(value, negative = false) {
    const text = String(value).trim();
    if (!(negative ? /^-?\d{1,16}(?:\.\d{1,4})?$/ : /^\d{1,16}(?:\.\d{1,4})?$/).test(text)) {
        throw Error('Gunakan nominal positif, pemisah desimal koma, maksimal 4 angka desimal.');
    }
    const [whole, fraction = ''] = text.split('.');
    return whole + '.' + fraction.padEnd(4, '0');
}

export function parseAmountInput(value) {
    let text = String(value).trim().replace(/^(?:Rp|IDR|USD)\s*/i, '');
    if (text === '') return '';
    if (text.includes(',')) {
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+),\d{1,4}$/.test(text)) throw Error('Format nominal tidak valid. Contoh: 1.234.567,89.');
        text = text.replaceAll('.', '').replace(',', '.');
    } else if (/^\d{1,3}(?:\.\d{3})+$/.test(text)) {
        text = text.replaceAll('.', '');
    }
    return canonical(text);
}

export function formatAmount(value) {
    if (value === null || value === undefined || value === '') return '';
    const exact = canonical(value, true);
    const negative = exact.startsWith('-');
    const [whole, fraction] = exact.replace('-', '').split('.');
    return formatScaledAmount((BigInt(whole) * 10000n + BigInt(fraction)) * (negative ? -1n : 1n));
}

export function setAmountInput(input, value) {
    const raw = value === null || value === undefined || value === '' ? '' : canonical(value);
    input.dataset.amountRaw = raw;
    input.dataset.amountDisplay = formatAmount(raw);
    input.dataset.amountEdited = '0';
    input.value = input.dataset.amountDisplay;
    input.setCustomValidity('');
}

function editingAmount(raw) {
    if (raw === '') return '';
    const [whole, fraction] = raw.split('.');
    return whole + ',' + fraction.replace(/0+$/, '').padEnd(2, '0');
}

export function amountInputValue(input) {
    if (input.dataset.amountEdited !== '1' && input.dataset.amountRaw !== undefined && (input.value === input.dataset.amountDisplay || input.value === editingAmount(input.dataset.amountRaw))) {
        return input.dataset.amountRaw;
    }
    return parseAmountInput(input.value);
}

export function refreshAmountInputs(root) {
    for (const input of root.querySelectorAll('[data-wc-amount]')) {
        if (input.dataset.amountRaw === undefined) setAmountInput(input, input.value);
    }
}

export function mountAmountInputs(box) {
    refreshAmountInputs(box);
    const isAmount = event => event.target.matches('[data-wc-amount]');
    box.addEventListener('focusin', event => {
        if (!isAmount(event)) return;
        const input = event.target;
        // Reveal original precision while editing; never reparse a rounded display as source.
        if (input.dataset.amountEdited !== '1') input.value = editingAmount(input.dataset.amountRaw);
    });
    box.addEventListener('input', event => {
        if (isAmount(event)) { event.target.dataset.amountEdited = '1'; event.target.setCustomValidity(''); }
    });
    box.addEventListener('change', event => {
        if (!isAmount(event)) return;
        try { setAmountInput(event.target, amountInputValue(event.target)); }
        catch (error) { event.target.setCustomValidity(error.message); }
    }, true);
    box.addEventListener('focusout', event => {
        if (!isAmount(event)) return;
        try { setAmountInput(event.target, amountInputValue(event.target)); }
        catch (error) { event.target.setCustomValidity(error.message); }
    });
    // Covers native submissions and existing fetch(new FormData(form)) without changing APIs.
    box.addEventListener('formdata', event => {
        for (const input of event.target.querySelectorAll('[data-wc-amount][name]')) {
            try { event.formData.set(input.name, amountInputValue(input)); }
            catch { event.formData.set(input.name, input.value); }
        }
    }, true);
}
