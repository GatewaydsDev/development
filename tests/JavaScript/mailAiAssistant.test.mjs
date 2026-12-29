import assert from 'node:assert/strict';
import test from 'node:test';
import { forwardSubject, mailAiSourcesUseStopPropagation, replyAllRecipients, replySubject, stopMailRowAction, threadCandidates, toggleAddress } from './mailAiAssistant.helpers.mjs';

test('row AI actions stop the message card from opening or changing read state', () => {
    let stopped = false;
    let prevented = false;

    stopMailRowAction({
        stopPropagation() {
            stopped = true;
        },
        preventDefault() {
            prevented = true;
        },
    });

    assert.equal(stopped, true);
    assert.equal(prevented, false);
    assert.equal(mailAiSourcesUseStopPropagation(), true);
});

test('reply-all keeps the sender on To and the other Gateway recipients on Cc', () => {
    const recipients = replyAllRecipients({
        from: 'Buyer <buyer@gateway-ds.com>',
        to: ['Ricardo Scarpim <ricardo@gateway-ds.com>', 'Larry <larryd@gateway-ds.com>'],
        cc: ['Estimator <nick@gateway-ds.com>'],
    }, 'ricardo@gateway-ds.com');

    assert.equal(recipients.to, 'buyer@gateway-ds.com');
    assert.equal(recipients.cc, 'larryd@gateway-ds.com, nick@gateway-ds.com');
});

test('reply subjects stay normalized with a single RE prefix', () => {
    assert.equal(replySubject('GDS RFQ 1228-03'), 'RE: GDS RFQ 1228-03');
    assert.equal(replySubject('RE: Garden Spot Indoor Practice Facility'), 'RE: Garden Spot Indoor Practice Facility');
});

test('forward subjects stay normalized and recipients can be toggled', () => {
    assert.equal(forwardSubject('GDS RFQ 1228-03'), 'FW: GDS RFQ 1228-03');
    assert.equal(toggleAddress('lori@example.com', 'larryd@gateway-ds.com'), 'lori@example.com, larryd@gateway-ds.com');
    assert.equal(toggleAddress('lori@example.com, larryd@gateway-ds.com', 'lori@example.com'), 'larryd@gateway-ds.com');
    assert.deepEqual(
        threadCandidates({
            from: 'Lori Nenstiel <lori@example.com>',
            to: ['Ricardo Scarpim <ricardo@gateway-ds.com>', 'Larry <larryd@gateway-ds.com>'],
            cc: [],
        }, 'ricardo@gateway-ds.com').map((person) => person.email),
        ['lori@example.com', 'larryd@gateway-ds.com'],
    );
});
