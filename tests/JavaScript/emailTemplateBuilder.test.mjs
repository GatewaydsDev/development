import assert from 'node:assert/strict';
import test from 'node:test';
import { createServer } from 'vite';

const server = await createServer({
    configFile: false,
    server: { middlewareMode: true },
    optimizeDeps: { noDiscovery: true },
    appType: 'custom',
});

let builder;
try {
    builder = await server.ssrLoadModule('/resources/js/lib/emailTemplateBuilder.ts');
} finally {
    await server.close();
}

test('legacy template html becomes one editable text section', () => {
    const sections = builder.parseTemplateBody('<p>Hello {{contact_first_name}}</p>');

    assert.equal(sections.length, 1);
    assert.equal(sections[0].type, 'text');
    assert.match(sections[0].body, /contact_first_name/);
});

test('rendered sections stay email-safe tables and round-trip', () => {
    const sections = [
        builder.createSection('header'),
        builder.createSection('cta'),
        builder.createSection('footer'),
    ];
    const html = builder.renderTemplateBody(sections);

    assert.match(html, /role="presentation"/);
    assert.match(html, /data-gw-section=/);
    assert.match(html, /font-family:Arial,Helvetica,sans-serif/);
    assert.equal(builder.parseTemplateBody(html).map((section) => section.type).join(','), 'header,cta,footer');
});

test('sample preview fills merge tokens without dropping unknown ones', () => {
    const html = builder.applySamplePreview('Hi {{contact_first_name}} {{missing_token}}', builder.flattenSamplePreview());

    assert.equal(html, 'Hi Sam {{missing_token}}');
});
