import test from 'node:test';
import assert from 'node:assert/strict';
import { createOutbox } from '../../resources/js/outbox.js';

const banner = {};
globalThis.document = { querySelector: () => banner };
const key = 'faltou:reports:pending:water';

function fixture({ online = false, writable = true, send = () => ({ id: 5 }) } = {}) {
    const queue = { key, type: 'water', path: '/reports', cache() {} };
    const entries = [];
    const calls = [];
    const statuses = [];
    Object.defineProperty(globalThis, 'navigator', { value: { onLine: online }, configurable: true });
    const outbox = createOutbox({
        queues: [queue],
        showToast() {},
        setStatus: (_, message, tone) => statuses.push(tone),
        within24h: item => Date.now() - item.createdAt < 86400000,
        apiRequest: async (path, { body }) => {
            calls.push(JSON.parse(body));
            return send();
        },
        storage: {
            read: () => [...entries],
            write: (_, data) => {
                if (!writable) return false;
                entries.splice(0, entries.length, ...data);
                return true;
            },
        },
    });
    const submit = id => outbox.submit(key, { id, createdAt: Date.now(), lat: 41, lng: -8 }, null, 'Aviso');
    return { entries, calls, statuses, submit, sync: outbox.sync };
}

test('reconnect sends unexpired items once with original ID and time', async () => {
    const { entries, calls, submit, sync } = fixture();
    assert.equal(await submit('first'), true);
    assert.equal(banner.hidden, false);
    assert.equal(calls.length, 0);
    const created = entries[0].createdAt;
    entries.push({ id: 'expired', createdAt: Date.now() - 86400001 });
    navigator.onLine = true;
    await Promise.all([sync(), sync()]);
    assert.deepEqual(calls, [{ type: 'water', client_id: 'first', created_ms: created, lat: 41, lng: -8 }]);
    assert.deepEqual(entries, []);
    assert.equal(banner.hidden, true);
});

test('failure to persist while offline keeps form input and reports an error', async () => {
    const { statuses, submit } = fixture({ writable: false });
    assert.equal(await submit('first'), false);
    assert.deepEqual(statuses, ['error']);
});

test('a late response does not erase another queued item', async () => {
    let finish;
    const { entries, submit } = fixture({
        online: true,
        send: () => new Promise(resolve => { finish = resolve; }),
    });
    const sending = submit('first');
    navigator.onLine = false;
    await submit('second');
    finish({ id: 5 });
    await sending;
    assert.deepEqual(entries.map(row => row.id), ['second']);
});

test('rate limiting retains the item and honours retry-after', async () => {
    const { calls, entries, submit, sync } = fixture({
        online: true,
        send: () => { throw { status: 429, retryAfter: 30 }; },
    });
    await submit('first');
    await sync();
    assert.equal(calls.length, 1);
    assert.equal(entries.length, 1);
});

test('invalid submissions are not retried', async () => {
    const { entries, submit, sync } = fixture({
        online: true,
        send: () => { throw { status: 422 }; },
    });
    assert.equal(await submit('first'), false);
    assert.equal(await sync(), false);
    assert.deepEqual(entries, []);
});
