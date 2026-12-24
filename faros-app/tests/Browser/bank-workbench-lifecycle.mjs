import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {test} from 'node:test';

const source = await readFile(new URL('../../public/js/bank-workbench.js', import.meta.url), 'utf8');
const {mountBankWorkbench} = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
const flush = async () => { for (let i = 0; i < 8; i++) await new Promise(setImmediate); };

function fixture(dataset, responses) {
    const calls = [], listeners = {}, timers = new Map();
    let refreshed = 0, sequence = 0;
    const spinner = {hidden: false}, message = {textContent: ''};
    const retry = {hidden: true, addEventListener: (event, handler) => { listeners[event] = handler; }};
    const panel = {hidden: true, classList: {toggle() {}}, querySelector: () => spinner};
    const page = {
        isConnected: true, dataset: {candidateEnabled: '1', sourceRevision: 'revision', account: '1', snapshot: 'snapshot', cutoff: '2026-12-22', candidateUrl: '/matching', ...dataset},
        querySelector: selector => ({'[data-auto-progress]': panel, '[data-auto-message]': message, '[data-auto-retry]': retry})[selector],
    };
    const root = {isConnected: true, querySelector: selector => selector === '[data-bank-workbench]' ? page : {click() { refreshed++; }}};
    globalThis.document = {documentElement: {}, querySelector: selector => selector === '[data-bank-workbench]' ? page : {content: 'csrf'}};
    globalThis.window = {addEventListener() {}, removeEventListener() {}};
    globalThis.MutationObserver = class { observe() {} disconnect() {} };
    globalThis.setTimeout = (handler, delay) => { const id = ++sequence; timers.set(id, {handler, delay}); return id; };
    globalThis.clearTimeout = id => timers.delete(id);
    globalThis.fetch = async (url, options) => {
        calls.push({url, ...options});
        const data = responses.shift();
        assert.ok(data, 'Unexpected request: '+url);
        return {ok: true, status: 200, redirected: false, headers: {get: () => 'application/json'}, json: async () => ({source_revision: 'revision', ...data})};
    };
    mountBankWorkbench(root);
    return {calls, message, retry, timers, click: () => listeners.click(), get refreshed() { return refreshed; }};
}

test('opening matching or returning after dismissal does not request matching', async () => {
    const view = fixture({}, []);
    await flush();
    assert.equal(view.calls.length, 0);
});

test('paused worker explains the queue and retry checks the same run without POST', async () => {
    const view = fixture({candidateRunState: 'queued', autoRun: '/status/existing'}, [
        {status: 'queued', worker_state: 'paused'},
        {status: 'completed', automation: {status: 'not_requested'}},
    ]);
    await flush();
    assert.match(view.message.textContent, /dinonaktifkan/);
    assert.equal(view.retry.hidden, false);
    assert.equal(view.timers.size, 0);
    view.click();
    await flush();
    assert.deepEqual(view.calls.map(call => [call.url, call.method ?? 'GET']), [['/status/existing', 'GET'], ['/status/existing', 'GET']]);
    assert.equal(view.refreshed, 1);
});

test('completed matching without automatic approval stops polling and refreshes results', async () => {
    const view = fixture({autoEnabled: '1', autoState: 'queued', autoRun: '/status/existing'}, [{status: 'completed', automation: {status: 'not_requested'}}]);
    await flush();
    assert.equal(view.refreshed, 1);
    assert.equal(view.timers.size, 0);
});

test('explicit retry for a single transaction keeps its transaction scope', async () => {
    const view = fixture({searchTransaction: 'selected-transaction', candidateRunState: 'running', autoRun: '/status/failed'}, [
        {status: 'failed'},
        {id: 'new-run', status_url: '/status/new-run', wait_only: true},
        {status: 'completed'},
    ]);
    await flush();
    assert.equal(view.calls.length, 1);
    view.click();
    await flush();
    const post = view.calls.find(call => call.method === 'POST');
    assert.equal(post.body.get('bank_transaction_id'), 'selected-transaction');
    assert.equal(post.body.get('run_requested'), '1');
    assert.equal(post.body.get('automatic_candidate'), '1');
    assert.equal(view.calls.filter(call => call.method === 'POST').length, 1);
    assert.equal(view.refreshed, 1);
});
