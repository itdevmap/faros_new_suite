// Runs in Node or an isolated browser page. All HTTP, DOM and timers are synthetic.
const browser = typeof document !== 'undefined';
const source = browser
    ? await (await fetch('/faros-app/public/js/bank-workbench.js')).text()
    : await (await import('node:fs/promises')).readFile(new URL('../faros-app/public/js/bank-workbench.js', import.meta.url), 'utf8');
const compile = new Function('window', 'document', 'location', 'MutationObserver', 'fetch', 'setTimeout', 'clearTimeout', source.replace('export function', 'function') + '\nreturn mountBankWorkbench;');
const assert = (condition, message) => { if (!condition) throw new Error(message); };
const settle = async () => { for (let i = 0; i < 30; i++) await Promise.resolve(); };
const response = (data = {}, status = 200, type = 'application/json') => ({
    ok: status >= 200 && status < 300, status, redirected: false,
    headers: {get: () => type}, json: async () => ({source_revision: 'scope-1', ...data}),
});
const pending = signal => new Promise((resolve, reject) => {
    signal.addEventListener('abort', () => reject(new DOMException('signal is aborted without reason', 'AbortError')), {once: true});
});
function harness(dataset = {}, handler = () => response({status: 'running', total: null})) {
    const timers = new Map(), events = new Map(), calls = [];
    let nextTimer = 0, click, changed, selected, refreshes = 0, reloads = 0, disconnected = false;
    const message = {textContent: ''}, spinner = {hidden: false}, retry = {hidden: true, addEventListener: (name, fn) => { click = fn; }};
    const panel = {hidden: true, classList: {toggle() {}}, querySelector: () => spinner};
    const page = {isConnected: true, dataset: {autoEnabled: '1', autoState: 'queued', autoRun: '/status/original', sourceRevision: 'scope-1', autoUrl: '/start', candidateUrl: '/candidates', account: '1', snapshot: 'qa', cutoff: '2026-12-22', ...dataset},
        querySelector: selector => ({'[data-auto-progress]': panel, '[data-auto-message]': message, '[data-auto-retry]': retry})[selector]};
    selected = page;
    const root = {isConnected: true, querySelector: selector => selector === '[data-bank-workbench]' ? page : {click() { refreshes++; }}};
    const mount = compile({addEventListener: (name, fn) => events.set(name, fn), removeEventListener: name => events.delete(name)},
        {documentElement: {}, querySelector: selector => selector === '[data-bank-workbench]' ? selected : {content: 'synthetic-csrf'}},
        {reload() { reloads++; }}, class {constructor(fn) { changed = fn; } observe() {} disconnect() { disconnected = true; }},
        async (url, options) => { const call = {url, method: options.method || 'GET', retry: options.body?.get('retry'), signal: options.signal}; calls.push(call); return handler(call, calls.length); },
        (fn, delay) => { const id = ++nextTimer; timers.set(id, {fn, delay}); return id; }, id => timers.delete(id));
    mount(root);
    return {calls, retry, message, panel, spinner, page, mount, root,
        click: () => click(), hide: () => events.get('pagehide')?.(),
        detach() { selected = null; page.isConnected = false; changed(); },
        fire(delay) { const entry = [...timers].find(([, timer]) => timer.delay === delay); assert(entry, `Missing timer ${delay}`); timers.delete(entry[0]); entry[1].fn(); },
        get refreshes() { return refreshes; }, get reloads() { return reloads; }, get timers() { return timers.size; }, get disconnected() { return disconnected; }};
}
const results = [];
async function test(name, run) {
    try { await run(); results.push({name, passed: true}); }
    catch (error) { results.push({name, passed: false, error: error.message}); }
}
await test('Status timeout retries the same GET with a fresh signal and refreshes on completion', async () => {
    const h = harness({}, (call, n) => n === 1 ? pending(call.signal) : response({status: 'completed', automation: {status: 'completed'}}));
    h.fire(25000); await settle();
    assert(h.calls[0].signal.aborted && !h.retry.hidden, 'Timeout must expose retry');
    assert(h.message.textContent.includes('terlalu lama') && !h.message.textContent.includes('signal'), 'Friendly timeout required');
    h.click(); h.click(); await settle();
    assert(h.calls.length === 2 && h.calls.every(c => c.method === 'GET' && c.url === '/status/original'), 'Retry must only read the original run once');
    assert(h.calls[1].signal !== h.calls[0].signal && !h.calls[1].signal.aborted, 'Retry signal must be fresh');
    assert(h.refreshes === 1 && h.reloads === 0 && h.timers === 0, 'Completed run refreshes once');
});
await test('Unconfirmed initial POST retains retry=0 without automatic replay', async () => {
    const h = harness({autoNeedRequest: '1'}, (call, n) => n === 1 ? pending(call.signal) : response(call.method === 'POST' ? {status_url: '/status/existing'} : {status: 'running', total: null}));
    h.fire(25000); await settle();
    assert(h.calls.length === 1 && h.message.textContent.includes('belum terkonfirmasi'), 'No automatic write replay');
    h.click(); h.click(); await settle();
    assert(h.calls.length === 3 && h.calls.filter(c => c.method === 'POST').every(c => c.retry === '0'), 'Retry must use normal idempotent start');
    assert(h.calls[2].url === '/status/existing', 'Must follow the returned run'); h.hide();
});
await test('Confirmed failed run permits an explicit retry', async () => {
    const h = harness({}, (call, n) => response(n === 1 ? {status: 'failed'} : call.method === 'POST' ? {status_url: '/status/new'} : {status: 'running', total: null}));
    await settle(); h.click(); await settle();
    assert(h.calls[1].method === 'POST' && h.calls[1].retry === '1', 'Confirmed failure can retry explicitly'); h.hide();
});
await test('Initial blocked automation permits an explicit retry', async () => {
    const h = harness({autoState: 'blocked'}, call => response(call.method === 'POST' ? {status_url: '/status/new'} : {status: 'running', total: null}));
    h.click(); await settle(); assert(h.calls[0].retry === '1', 'Known blocked automation can retry'); h.hide();
});
await test('Timeout after an explicit retry resumes normally rather than forcing another run', async () => {
    const h = harness({autoState: 'blocked'}, (call, n) => n === 1 ? pending(call.signal) : response(call.method === 'POST' ? {status_url: '/status/recovered'} : {status: 'running', total: null}));
    h.click(); h.fire(25000); await settle(); h.click(); await settle();
    assert(h.calls[0].retry === '1' && h.calls[1].retry === '0', 'Uncertain explicit retry must not force a second run'); h.hide();
});
for (const event of ['hide', 'detach']) await test(`Page ${event} cancels silently and cleans up`, async () => {
    const h = harness({}, call => pending(call.signal)); h[event](); await settle();
    assert(h.calls[0].signal.aborted && h.retry.hidden && h.timers === 0 && h.disconnected, 'Disposed page must cancel without an error or remaining timers');
    h.click(); assert(h.calls.length === 1 && h.reloads === 0, 'Disposed page must not restart');
});
await test('Changed source revision requires reload without replaying a write', async () => {
    const h = harness({}, () => response({source_revision: 'scope-2', status: 'running'}));
    await settle(); h.click(); assert(h.reloads === 1 && h.calls.length === 1, 'Scope changes must require reload'); h.hide();
});
await test('Expired session HTML requires reload', async () => {
    const h = harness({}, () => response({}, 200, 'text/html'));
    await settle(); h.click(); assert(h.reloads === 1 && h.calls.length === 1, 'Session HTML must not become an infinite poll'); h.hide();
});
await test('Network failure retries status without exposing browser error', async () => {
    const h = harness({}, (call, n) => { if (n === 1) throw new TypeError('Failed to fetch'); return response({status: 'running', total: null}); });
    await settle(); assert(h.message.textContent.includes('Koneksi terputus'), 'Normalize network errors');
    h.click(); await settle(); assert(h.calls.length === 2 && h.calls.every(c => c.method === 'GET'), 'Network retry must preserve run'); h.hide();
});
await test('Manual search status remains readable without automatic write permission', async () => {
    const h = harness({autoEnabled: '0', autoState: '', autoRun: '', searchRun: '/status/manual'}, () => response({status: 'completed'}));
    await settle(); assert(h.calls.length === 1 && h.calls[0].url === '/status/manual' && h.refreshes === 1, 'Read-only manual search must finish');
});
await test('Failed manual read-only search requires reload rather than an unauthorized POST', async () => {
    const h = harness({autoEnabled: '0', autoState: '', autoRun: '', searchRun: '/status/manual'}, () => response({status: 'failed'}));
    await settle(); h.click(); assert(h.reloads === 1 && h.calls.length === 1, 'Read-only user must not POST'); h.hide();
});
await test('Queued polling continues on one timer and mounting is idempotent', async () => {
    const h = harness({}, () => response({status: 'queued'})); await settle(); h.mount(h.root);
    assert(h.calls.length === 1 && h.timers === 1, 'Only one poll timer');
    h.fire(3000); await settle(); assert(h.calls.length === 2 && h.timers === 1, 'Normal polling continues'); h.hide();
});
const output = {scope: 'Synthetic request recovery; no database or financial operations', runtime: browser ? 'browser' : 'node', tests: results.length, passed: results.filter(r => r.passed).length, results};
if (browser) { window.__recoveryResults = output; document.body.textContent = JSON.stringify(output, null, 2); }
else { console.log(JSON.stringify(output, null, 2)); if (output.passed !== output.tests) process.exitCode = 1; }
