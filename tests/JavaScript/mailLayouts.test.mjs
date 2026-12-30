import assert from 'node:assert/strict';
import test from 'node:test';
import { createServer } from 'vite';

const server = await createServer({
    configFile: false,
    server: { middlewareMode: true },
    optimizeDeps: { noDiscovery: true },
    appType: 'custom',
});

let layouts;
try {
    layouts = await server.ssrLoadModule('/resources/js/Pages/Email/mailLayouts.ts');
} finally {
    await server.close();
}

test('plain introduction text is not treated as a designed layout', () => {
    assert.equal(layouts.hasTemplateLayout('Hi {{contact_first_name}},<br />'), false);
});

test('letter stationery keeps the logo and footer colors', () => {
    const html = layouts.buildLayout('letter', {
        header: '<p><img src="/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems"></p>',
        footer: '<table role="presentation"><tr><td bgcolor="#065f46" style="background:#065f46;">&nbsp;</td></tr></table>',
        signatures: [],
        newSignatureId: null,
        replySignatureId: null,
    }, '<p>Hi there,</p>');

    assert.equal(layouts.hasTemplateLayout(html), true);
    assert.match(html, /Gateway_Door_Systems_Logo\.png/);
    assert.match(html, /bgcolor="#065f46"/);
    assert.match(html, /Hi there,/);
});

test('designed template html keeps background colors and images', () => {
    const html = '<table data-gw-section="header" style="background-color:#065f46;"><tr><td><img src="/images/Gateway_Door_Systems_Logo.png" alt=""><p>Hello</p></td></tr></table>';

    assert.equal(layouts.hasTemplateLayout(html), true);
    assert.match(layouts.previewHtml(html), /background-color:#065f46/);
    assert.match(layouts.previewHtml(html), /<img /);
});
