import assert from 'node:assert/strict';
import test from 'node:test';
import { createServer } from 'vite';

const server = await createServer({
    configFile: false,
    server: { middlewareMode: true },
    optimizeDeps: { noDiscovery: true },
    appType: 'custom',
});

let watch;
try {
    watch = await server.ssrLoadModule('/resources/js/lib/appVersionWatch.ts');
} finally {
    await server.close();
}

test('polling stays at 15 seconds until an update or a failed check', () => {
    assert.equal(watch.nextPollDelay(false, false), 15_000);
    assert.equal(watch.nextPollDelay(true, false), 3_000);
    assert.equal(watch.nextPollDelay(false, true), 3_000);
});

test('the updating notice waits for consecutive failed checks', () => {
    assert.equal(watch.shouldShowUpdatingNotice(false, 1), false);
    assert.equal(watch.shouldShowUpdatingNotice(false, 2), true);
    assert.equal(watch.shouldShowUpdatingNotice(true, 0), true);
});

test('the page reloads after updating ends or the version changes', () => {
    assert.equal(watch.shouldReloadAfterUpdate(true, 'bbb', 'aaa', true), false);
    assert.equal(watch.shouldReloadAfterUpdate(false, 'aaa', 'aaa', false), false);
    assert.equal(watch.shouldReloadAfterUpdate(false, 'bbb', 'aaa', false), true);
    assert.equal(watch.shouldReloadAfterUpdate(false, 'aaa', 'aaa', true), true);
});
