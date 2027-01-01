import assert from 'node:assert/strict';
import test from 'node:test';
import { normalizePublicTheme } from '../../resources/js/lib/publicTheme.ts';

test('unknown public themes fall back to Gateway', () => {
    assert.equal(normalizePublicTheme('ocean'), 'ocean');
    assert.equal(normalizePublicTheme('sunset'), 'sunset');
    assert.equal(normalizePublicTheme('nope'), 'gateway');
    assert.equal(normalizePublicTheme(null), 'gateway');
});
