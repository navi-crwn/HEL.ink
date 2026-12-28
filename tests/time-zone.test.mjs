import test from 'node:test';
import assert from 'node:assert/strict';
import installTimeZone, { browserZone, zoneLabel } from '../resources/js/time-zone.js';

test('a zone is written as the server writes it', () => {
    const at = new Date('2026-12-28T12:00:00Z');
    assert.equal(zoneLabel('Asia/Jakarta', at), 'Asia/Jakarta (UTC+07:00)');
    assert.equal(zoneLabel('America/New_York', at), 'America/New York (UTC-05:00)');
    assert.equal(zoneLabel('UTC', at), 'UTC (UTC+00:00)');
});

test('without a saved zone the page names and sends the one of the browser, with one it does nothing', () => {
    const field = { tagName: 'INPUT', value: 'UTC' };
    const line = { tagName: 'P', dataset: { browserZone: 'Times are in {zone}.' }, firstChild: { textContent: '' } };
    const sent = [];
    let url = null;
    globalThis.fetch = (to, options) => { sent.push([to, options.method, JSON.parse(options.body)]); return Promise.resolve(); };
    globalThis.document = {
        querySelector: (s) => (s.includes('hop-timezone-save') ? url && { content: url } : { content: 'token' }),
        querySelectorAll: () => [field, line],
    };
    installTimeZone();
    assert.deepEqual([sent.length, field.value], [0, 'UTC']);
    url = '/settings/timezone';
    installTimeZone();
    assert.equal(field.value, browserZone());
    assert.equal(line.firstChild.textContent, `Times are in ${zoneLabel(browserZone())}. `);
    assert.deepEqual(sent, [['/settings/timezone', 'PUT', { timezone: browserZone(), detected: true }]]);
});
