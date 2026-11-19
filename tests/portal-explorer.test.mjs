import assert from 'node:assert/strict';
import test from 'node:test';
import { initializePortalExplorer } from '../resources/js/portal-explorer.js';

test('a study area link previews on focus without canceling its navigation', () => {
    const attributes = new Map();
    const trigger = Object.assign(new EventTarget(), {
        dataset: { explorerTrigger: 'dev-menu' },
        setAttribute: (name, value) => attributes.set(name, value),
    });
    const panel = { id: 'dev-menu', querySelector: () => ({ focus() {} }) };
    const idle = {};
    const root = Object.assign(new EventTarget(), {
        querySelectorAll: (selector) => selector === '[data-explorer-trigger]' ? [trigger] : [panel],
        querySelector: () => idle,
        classList: { add() {} },
    });

    initializePortalExplorer(root);
    assert.equal(panel.hidden, true);

    trigger.dispatchEvent(new Event('focus'));
    assert.equal(panel.hidden, false);
    assert.equal(attributes.get('aria-expanded'), 'true');
    assert.equal(attributes.has('role'), false);
    assert.equal(trigger.dispatchEvent(new Event('click', { cancelable: true })), true);
});
