import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/closing.js', import.meta.url), 'utf8');

function observer() {
    let now = 0, nextTimer = 0, fetches = 0, status = 'PREPARING', redirect = null;
    let stalled = false, releaseFetch = null, requestSignal = null;
    const timers = new Map();
    const node = () => ({dataset: {}, textContent: '', addEventListener() {}, replaceChildren() {}, querySelectorAll: () => []});
    const title = node(), message = node(), preparing = node();
    preparing.querySelector = selector => selector === 'strong' ? title : message;
    const input = {tab: 'cash-flow', end_month: '2026-11', currency: 'IDR', coa: []};
    const page = {...node(), isConnected: true, matches: () => true, dataset: {statusUrl: '/closing/status', reportUrl: '/closing'}};
    page.querySelector = selector => {
        if (selector === '[data-closing-state]') return {textContent: JSON.stringify({input})};
        if (selector === '[data-closing-preparing]') return preparing;
        if (selector === '[data-closing-chart]') return null;
        return node();
    };
    const document = {hidden: false};
    const context = vm.createContext({
        document, Date: {now: () => now}, URL, URLSearchParams, AbortController,
        location: {href: 'http://localhost/closing', pathname: '/closing', replace: value => redirect = value},
        setTimeout(callback, delay) {const id = ++nextTimer; timers.set(id, {callback, at: now + delay}); return id;},
        clearTimeout: id => timers.delete(id),
        async fetch(url, options) {
            fetches++;
            requestSignal = options.signal;
            if (stalled) await new Promise(resolve => releaseFetch = resolve);
            return {ok: true, status: 200, redirected: false, headers: {get: () => 'application/json'}, json: async () => ({status})};
        },
    });
    vm.runInContext(source.replace('export function mountClosing', 'function mountClosing') + '\nglobalThis.mount = mountClosing;', context);
    context.mount(page);
    return {
        document, preparing, page,
        get fetches() {return fetches;},
        get redirect() {return redirect;},
        set status(value) {status = value;},
        set stalled(value) {stalled = value;},
        get requestAborted() {return requestSignal?.aborted ?? false;},
        finishRequest() {releaseFetch();},
        elapse(milliseconds) {
            now += milliseconds;
            for (const [id, timer] of [...timers]) {
                if (timer.at <= now) {timers.delete(id); timer.callback();}
            }
        },
        async tick() {
            assert.ok(timers.size, 'observer should still be scheduled');
            const [id, timer] = [...timers].sort((a, b) => a[1].at - b[1].at)[0];
            timers.delete(id); now = Math.max(now + 15000, timer.at);
            await timer.callback();
        },
        get timerCount() {return timers.size;},
    };
}

const long = observer();
for (let i = 0; i < 200; i++) await long.tick();
assert.equal(long.fetches, 200, 'preparation keeps polling beyond 30 minutes and 150 polls');
assert.equal(long.preparing.dataset.closingPreparationStopped, undefined);
long.status = 'READY';
await long.tick();
assert.equal(new URL(long.redirect).searchParams.get('end_month'), '2026-11');
assert.equal(new URL(long.redirect).searchParams.get('tab'), 'cash-flow');

const slow = observer();
slow.stalled = true;
const pending = slow.tick();
await Promise.resolve();
slow.elapse(45000);
assert.equal(slow.requestAborted, false, 'a slow database status response is not cancelled after 15 seconds');
slow.finishRequest();
await pending;
assert.equal(slow.fetches, 1, 'no overlapping status request is launched');
assert.equal(slow.preparing.dataset.closingPreparationStopped, undefined);

const hidden = observer();
hidden.document.hidden = true;
await hidden.tick();
assert.equal(hidden.fetches, 0, 'hidden tabs do not request preparation status');
hidden.document.hidden = false;
await hidden.tick();
assert.equal(hidden.fetches, 1);
hidden.page.isConnected = false;
await hidden.tick();
assert.equal(hidden.fetches, 1, 'navigation stops the observer');
assert.equal(hidden.timerCount, 0);

const failure = observer();
failure.status = 'FAILED';
await failure.tick();
assert.equal(failure.preparing.dataset.closingPreparationStopped, 'FAILED');
assert.equal(failure.timerCount, 0, 'terminal worker failures remain visible instead of polling forever');
console.log('Closing polling: long preparation, slow GET, exact reload, hidden tab, navigation and terminal failure checks passed.');
