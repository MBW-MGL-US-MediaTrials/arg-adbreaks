import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeRespondentTool } from '../resources/js/respondent-tool.js';

function element(properties = {}) {
    return {
        value: '', textContent: '', disabled: false, hidden: true, listeners: new Map(),
        addEventListener(name, callback) { this.listeners.set(name, callback); },
        setAttribute(name, value) { this[name] = value; },
        removeAttribute(name) { delete this[name]; },
        ...properties,
    };
}

function fixture() {
    const form = (action, fields, selectors) => {
        const nodes = new Map(selectors.map((name) => [name, element()]));
        return element({
            action,
            elements: { namedItem: (name) => fields[name] },
            querySelector: (selector) => nodes.get(selector),
        });
    };
    const shared = ['[data-submit]', '[data-request-json]', '[data-response-status]', '[data-response-json]'];
    const fields = {
        id: element({ value: 'synthetic+one&panel=b' }),
        list: element(),
        test_cell: element({ value: 'test1' }),
        content_id: element({ value: 'love_is_blind' }),
    };
    const lookup = { field: element({ value: 'id' }), value: element() };
    const intake = form('https://app.test/api/v1/media-experiences', fields, [...shared, '[data-payload-preview]', '[data-watch-link]']);
    const stats = form('https://app.test/api/v1/pause-creative-stats', lookup, shared);
    const pending = [];
    const browser = element({ setTimeout: (callback) => pending.push(callback) });
    initializeRespondentTool({
        ownerDocument: { defaultView: browser },
        querySelector: (selector) => selector === '[data-intake-form]' ? intake : stats,
    });
    return { intake, stats, fields, lookup, browser, pending, watch: intake.querySelector('[data-watch-link]') };
}

const submit = (form) => form.listeners.get('submit')({ preventDefault() {} });
const json = (data, status = 200) => new Response(JSON.stringify(data), { status });
const created = {
    experience: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    watch_url: 'https://app.test/respondent/01ARZ3NDEKTSV4RRFFQ69G5FAV/watch',
};

test('the payload preview catches form values restored after the history pageshow event', () => {
    const { intake, fields, browser, pending } = fixture();
    browser.listeners.get('pageshow')();
    fields.content_id.value = 'bridgerton';
    fields.test_cell.value = 'restored-cell';
    pending.shift()();

    const preview = JSON.parse(intake.querySelector('[data-payload-preview]').textContent);
    assert.equal(preview.content_id, 'bridgerton');
    assert.equal(preview.test_cell, 'restored-cell');
});

test('the tool sends the survey payload, preserves the exchange, and queries stats by ID or exact experience', async (t) => {
    const calls = [];
    const statsResponse = { pause_creative_appeared: true, pause_creative_visible_seconds: 4.25 };
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        calls.push({ url, options });
        return options.method === 'POST' ? json(created, 201) : json(statsResponse);
    });
    const { intake, stats, fields, lookup, watch } = fixture();
    assert.equal('list' in JSON.parse(intake.querySelector('[data-payload-preview]').textContent), false);
    fields.list.value = 'synthetic-panel';
    intake.listeners.get('input')();

    await submit(intake);

    const expected = { id: 'synthetic+one&panel=b', list: 'synthetic-panel', test_cell: 'test1', content_id: 'love_is_blind' };
    assert.equal(calls[0].url, intake.action);
    assert.deepEqual(JSON.parse(calls[0].options.body), expected);
    assert.equal(calls[0].options.headers['Content-Type'], 'application/json');
    assert.deepEqual(JSON.parse(intake.querySelector('[data-response-json]').textContent), created);
    assert.match(intake.querySelector('[data-response-status]').textContent, /HTTP 201/);
    assert.equal(watch.href, created.watch_url);
    assert.equal(watch.hidden, false);

    fields.id.value = 'synthetic-next';
    intake.listeners.get('input')();
    assert.deepEqual(JSON.parse(intake.querySelector('[data-request-json]').textContent), expected);
    await submit(stats);
    assert.deepEqual([...new URL(calls[1].url).searchParams], [['id', expected.id]]);
    assert.deepEqual(JSON.parse(stats.querySelector('[data-response-json]').textContent), statsResponse);
    lookup.field.value = 'experience';
    lookup.field.listeners.get('change')();
    await submit(stats);
    assert.deepEqual([...new URL(calls[2].url).searchParams], [['experience', created.experience]]);
});

test('an optional blank list stays omitted and HTTP validation errors hide stale playback links', async (t) => {
    const error = { message: 'The test cell is invalid.', errors: { test_cell: ['Choose a playable test cell.'] } };
    const fetch = t.mock.method(globalThis, 'fetch', async () => json(error, 422));
    const { intake, watch } = fixture();
    watch.href = created.watch_url;
    watch.hidden = false;

    await submit(intake);

    assert.equal('list' in JSON.parse(fetch.mock.calls[0].arguments[1].body), false);
    assert.deepEqual(JSON.parse(intake.querySelector('[data-response-json]').textContent), error);
    assert.equal(intake.querySelector('[data-response-status]').role, 'alert');
    assert.match(intake.querySelector('[data-response-status]').textContent, /HTTP 422/);
    assert.equal(watch.hidden, true);
    assert.equal(watch.href, undefined);
    assert.equal(intake.querySelector('[data-submit]').disabled, false);
    assert.equal(fetch.mock.callCount(), 1);
});

test('a non-JSON failure is shown as raw text with the HTTP status', async (t) => {
    t.mock.method(globalThis, 'fetch', async () => new Response('<h1>Unavailable</h1>', { status: 503 }));
    const { stats } = fixture();

    await submit(stats);

    assert.equal(stats.querySelector('[data-response-json]').textContent, '<h1>Unavailable</h1>');
    assert.match(stats.querySelector('[data-response-status]').textContent, /HTTP 503.*not valid JSON/);
    assert.equal(stats.querySelector('[data-response-status]').role, 'alert');
});

test('network failures are explicit and never automatically retry non-idempotent intake', async (t) => {
    const fetch = t.mock.method(globalThis, 'fetch', async () => { throw new Error('offline'); });
    const { intake, watch } = fixture();

    await submit(intake);

    assert.match(intake.querySelector('[data-response-status]').textContent, /Request failed: offline/);
    assert.equal(intake.querySelector('[data-response-status]').role, 'alert');
    assert.equal(intake.querySelector('[data-submit]').disabled, false);
    assert.equal(watch.hidden, true);
    assert.equal(fetch.mock.callCount(), 1);
});

test('a second submit while intake is in flight cannot create a duplicate experience', async (t) => {
    let respond;
    const fetch = t.mock.method(globalThis, 'fetch', () => new Promise((resolve) => { respond = resolve; }));
    const { intake } = fixture();

    const pending = submit(intake);
    await submit(intake);
    assert.equal(fetch.mock.callCount(), 1);
    respond(json(created, 201));
    await pending;

    assert.equal(intake.querySelector('[data-submit]').disabled, false);
});
