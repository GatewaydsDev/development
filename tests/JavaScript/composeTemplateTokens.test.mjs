import assert from 'node:assert/strict';
import test from 'node:test';
import { createServer } from 'vite';

const server = await createServer({
    configFile: false,
    server: { middlewareMode: true },
    optimizeDeps: { noDiscovery: true },
    appType: 'custom',
});

let tokens;
try {
    tokens = await server.ssrLoadModule('/resources/js/lib/composeTemplateTokens.ts');
} finally {
    await server.close();
}

test('compose tokens stay intact until values are filled', () => {
    const source = '<p>Hello {{lead_contact_name}} at {{lead_company}} in {{lead_city}}.</p>';

    assert.deepEqual(tokens.extractTemplateTokens(source), ['lead_contact_name', 'lead_company', 'lead_city']);
    assert.equal(
        tokens.fillTemplateTokens(source, { lead_company: 'SRX enterprises' }),
        '<p>Hello {{lead_contact_name}} at SRX enterprises in {{lead_city}}.</p>',
    );
    assert.deepEqual(tokens.unfilledTemplateTokens(tokens.fillTemplateTokens(source, { lead_company: 'SRX enterprises' })), [
        'lead_contact_name',
        'lead_city',
    ]);
});

test('a removed variable is left out of the unfilled check', () => {
    const source = '<p>Hello {{lead_contact_name}} at {{lead_company}} in {{lead_city}}.</p>';
    const withoutCity = tokens.removeTemplateToken(source, 'lead_city');

    assert.equal(withoutCity, '<p>Hello {{lead_contact_name}} at {{lead_company}} in .</p>');
    assert.deepEqual(tokens.unfilledTemplateTokens(source, '', ['lead_city']), [
        'lead_contact_name',
        'lead_company',
    ]);
});

test('replacing filled values keeps the rest of the template', () => {
    const previous = { company_name: 'Old Co', current_user_name: 'Ricardo Scarpim' };
    const next = { company_name: 'Harbor Builders', current_user_name: 'Ricardo Scarpim' };
    const filled = '<table data-gw-section="header"><tr><td>Hello Ricardo Scarpim at Old Co</td></tr></table>';

    assert.equal(
        tokens.replaceTemplateValues(filled, previous, next),
        '<table data-gw-section="header"><tr><td>Hello Ricardo Scarpim at Harbor Builders</td></tr></table>',
    );
});

test('saving a filled draft restores template tokens', () => {
    const filled = '<p>Hello Ada Lopez at SRX enterprises.</p>';

    assert.equal(
        tokens.restoreTemplateTokens(filled, {
            lead_contact_name: 'Ada Lopez',
            lead_company: 'SRX enterprises',
        }),
        '<p>Hello {{lead_contact_name}} at {{lead_company}}.</p>',
    );
});
