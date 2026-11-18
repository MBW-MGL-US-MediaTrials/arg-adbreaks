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

function fixture({ returnedState, storage = new Map() } = {}) {
    const form = (action, fields, selectors, dataset = {}) => {
        const nodes = new Map(selectors.map((name) => [name, element()]));
        return element({
            action,
            dataset,
            elements: { namedItem: (name) => fields[name] },
            querySelector: (selector) => nodes.get(selector),
        });
    };
    const shared = ['[data-submit]', '[data-request-json]', '[data-response-status]', '[data-response-json]'];
    const fields = {
        respondent_id: element({ value: 'synthetic+one&panel=b' }),
        state: element({ value: 'synthetic state&x' }),
        list: element(),
        test_cell: element({ value: 'test1' }),
        content_id: element({ value: 'love_is_blind' }),
    };
    const lookup = { field: element({ value: 'respondent_id' }), value: element() };
    const intake = form('https://app.test/api/v1/store-media-experience', fields, [...shared, '[data-payload-preview]', '[data-entry-link]'], {
        entryUrl: 'https://app.test/experience',
    });
    const stats = form('https://app.test/api/v1/get-media-experience-data', lookup, shared);
    const pending = [];
    const sessionStorage = { getItem: (key) => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) };
    const browser = element({ setTimeout: (callback) => pending.push(callback), sessionStorage });
    initializeRespondentTool({
        dataset: returnedState ? { returnedState } : {},
        ownerDocument: { defaultView: browser },
        querySelector: (selector) => selector === '[data-intake-form]' ? intake : stats,
    });
    return { intake, stats, fields, lookup, browser, pending, storage, entry: intake.querySelector('[data-entry-link]') };
}

const submit = (form) => form.listeners.get('submit')({ preventDefault() {} });
const json = (data, status = 200) => new Response(JSON.stringify(data), { status });
const created = { experience_id: '01ARZ3NDEKTSV4RRFFQ69G5FAV' };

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

test('the tool sends the survey payload, builds the survey entry link, and queries stats by respondent or exact experience', async (t) => {
    const calls = [];
    const statsResponse = { pause_creative_appeared_in_time_window: true, pause_creative_visible_seconds: 4.25 };
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        calls.push({ url, options });
        return options.method === 'POST' ? json(created, 201) : json(statsResponse);
    });
    const { intake, stats, fields, lookup, entry } = fixture();
    assert.equal('list' in JSON.parse(intake.querySelector('[data-payload-preview]').textContent), false);
    fields.list.value = 'synthetic-panel';
    intake.listeners.get('input')();

    await submit(intake);

    const expected = { respondent_id: 'synthetic+one&panel=b', list: 'synthetic-panel', test_cell: 'test1', content_id: 'love_is_blind' };
    assert.equal(calls[0].url, intake.action);
    assert.deepEqual(JSON.parse(calls[0].options.body), expected);
    assert.equal(calls[0].options.headers['Content-Type'], 'application/json');
    assert.deepEqual(JSON.parse(intake.querySelector('[data-response-json]').textContent), created);
    assert.match(intake.querySelector('[data-response-status]').textContent, /HTTP 201/);
    assert.equal(entry.href, 'https://app.test/experience?uuid=synthetic%2Bone%26panel%3Db&state=synthetic+state%26x');
    assert.equal(entry.hidden, false);

    fields.respondent_id.value = 'synthetic-next';
    intake.listeners.get('input')();
    assert.deepEqual(JSON.parse(intake.querySelector('[data-request-json]').textContent), expected);
    await submit(stats);
    assert.deepEqual([...new URL(calls[1].url).searchParams], [['respondent_id', expected.respondent_id]]);
    assert.deepEqual(JSON.parse(stats.querySelector('[data-response-json]').textContent), statsResponse);
    lookup.field.value = 'experience_id';
    lookup.field.listeners.get('change')();
    await submit(stats);
    assert.deepEqual([...new URL(calls[2].url).searchParams], [['experience_id', created.experience_id]]);
});

test('returning with the state of an experience sent from this tab prefills the stats lookup', async (t) => {
    t.mock.method(globalThis, 'fetch', async () => json(created, 201));
    const { intake, storage } = fixture();
    await submit(intake);

    const returned = fixture({ returnedState: 'synthetic state&x', storage });
    assert.equal(returned.lookup.value.value, 'synthetic+one&panel=b');
    returned.lookup.field.value = 'experience_id';
    returned.lookup.field.listeners.get('change')();
    assert.equal(returned.lookup.value.value, created.experience_id);
    assert.equal(fixture({ returnedState: 'unknown-state', storage }).lookup.value.value, '');
});

test('an optional blank list stays omitted and HTTP validation errors hide stale entry links', async (t) => {
    const error = { message: 'The test cell is invalid.', errors: { test_cell: ['Choose a playable test cell.'] } };
    const fetch = t.mock.method(globalThis, 'fetch', async () => json(error, 422));
    const { intake, entry } = fixture();
    entry.href = 'https://app.test/experience?uuid=old';
    entry.hidden = false;

    await submit(intake);

    assert.equal('list' in JSON.parse(fetch.mock.calls[0].arguments[1].body), false);
    assert.deepEqual(JSON.parse(intake.querySelector('[data-response-json]').textContent), error);
    assert.equal(intake.querySelector('[data-response-status]').role, 'alert');
    assert.match(intake.querySelector('[data-response-status]').textContent, /HTTP 422/);
    assert.equal(entry.hidden, true);
    assert.equal(entry.href, undefined);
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
    const { intake, entry } = fixture();

    await submit(intake);

    assert.match(intake.querySelector('[data-response-status]').textContent, /Request failed: offline/);
    assert.equal(intake.querySelector('[data-response-status]').role, 'alert');
    assert.equal(intake.querySelector('[data-submit]').disabled, false);
    assert.equal(entry.hidden, true);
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
