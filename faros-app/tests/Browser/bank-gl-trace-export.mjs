import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {afterEach, test} from 'node:test';

const code = await readFile(new URL('../../public/js/bank-gl-trace-export.js', import.meta.url), 'utf8');
const {mountBankTraceExport} = await import(`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`);
const original = Object.fromEntries(['document', 'window', 'navigator', 'fetch'].map(key => [key, globalThis[key]]));
afterEach(() => { for (const [key, value] of Object.entries(original)) globalThis[key] = value; });

function fixture({clipboard = true, statusCode = 200, changeSource = false} = {}) {
    const text = 'Mutasi\tNominal\r\nBiaya\t-2500.0000\r\n';
    const events = {}, dialogEvents = {}, copied = [], calls = [];
    const status = {hidden: true, textContent: ''}, content = {value: '', focus() {}, select() {}};
    const source = {dataset: {sourceRevision: 'one'}};
    const dialog = {opened: false, showModal() { this.opened = true; }, addEventListener: (name, callback) => { dialogEvents[name] = callback; },
        querySelector: selector => selector === '[data-bank-gl-copy-text]' ? content : {addEventListener() {}}};
    const panel = {querySelector: selector => selector === '[data-bank-gl-copy-dialog]' ? dialog : status};
    const button = {dataset: {copyUrl: '/bank/gl-trace/export?format=tsv&gl_trace_status=matched'}, disabled: false, isConnected: true,
        closest: selector => selector === '#bank-gl-trace' ? panel : {dataset: {sourceRevision: 'one'}},
        addEventListener: (name, callback) => { assert.equal(events[name], undefined, 'Duplicate handler'); events[name] = callback; }};
    globalThis.navigator = {clipboard: {writeText: async value => { if (!clipboard) throw new Error('denied'); copied.push(value); }}};
    globalThis.document = {activeElement: null, body: {append() {}}, querySelector: () => source,
        createElement: () => ({style: {}, select() {}, remove() {}}), execCommand: () => false};
    globalThis.window = {addEventListener() {}, removeEventListener() {}};
    globalThis.fetch = async (url, options) => {
        calls.push({url, options});
        if (changeSource) source.dataset.sourceRevision = 'two';
        return {ok: statusCode === 200, status: statusCode, redirected: false,
            headers: {get: () => 'text/tab-separated-values; charset=UTF-8'}, text: async () => text};
    };
    const root = {querySelectorAll: () => [button]};
    mountBankTraceExport(root);
    mountBankTraceExport(root);
    return {text, status, content, dialog, copied, calls, button, click: events.click, close: () => dialogEvents.close()};
}

test('copies the filtered server export with no page limit and restores the button', async () => {
    const view = fixture();
    await view.click();
    assert.deepEqual(view.copied, [view.text]);
    assert.equal(view.calls[0].url, '/bank/gl-trace/export?format=tsv&gl_trace_status=matched');
    assert.equal(view.calls[0].options.cache, 'no-store');
    assert.match(view.status.textContent, /tersalin/);
    assert.equal(view.button.disabled, false);
});

test('clipboard restrictions on LAN offer selectable text and clear it on close', async () => {
    const view = fixture({clipboard: false});
    await view.click();
    assert.equal(view.dialog.opened, true);
    assert.equal(view.content.value, view.text);
    view.close();
    assert.equal(view.content.value, '');
});

test('denied exports show a message without copying an error page', async () => {
    const view = fixture({statusCode: 403});
    await view.click();
    assert.deepEqual(view.copied, []);
    assert.match(view.status.textContent, /izin ekspor/);
    assert.equal(view.button.disabled, false);
});

test('a response from a previous global source is never copied', async () => {
    const view = fixture({changeSource: true});
    await view.click();
    assert.deepEqual(view.copied, []);
    assert.equal(view.dialog.opened, false);
});
