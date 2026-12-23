import assert from 'node:assert/strict';
import test from 'node:test';
import register from '../../.pi/extensions/context-handoff.js';

function session(id, branch = []) {
    const hooks = new Map();
    register({ on: (event, handler) => hooks.set(event, handler) });
    return (percent) => {
        const prior = { type: 'custom', customType: 'another-extension' };
        const notices = [];
        const result = hooks.get('turn_end')({ entries: [prior] }, {
            getContextUsage: () => percent === undefined ? undefined : { percent },
            sessionManager: { getSessionId: () => id, getBranch: () => branch },
            hasUI: true,
            ui: { notify: (text, level) => notices.push([text, level]) },
        });
        if (!result) {
            assert.deepEqual(notices, []);
            return;
        }
        const message = result.entries[1];
        assert.deepEqual(result, { entries: [prior, message] });
        assert.equal(message.type, 'custom_message');
        assert.equal(message.display, false);
        assert.deepEqual(notices, [[message.content, 'warning']]);
        branch.push(message);
        return message;
    };
}

test('each session receives its own alerts at 70 and 85 without requesting another turn', () => {
    const first = session('first');
    const second = session('second');
    assert.equal(first(69.99), undefined);
    assert.deepEqual(first(70).details.thresholds, [70]);
    assert.deepEqual(second(70).details.thresholds, [70]);
    assert.equal(first(84.99), undefined);
    assert.deepEqual(first(85).details.thresholds, [85]);
    assert.equal(first(90), undefined);
});

test('a jump combines both alerts and resuming the same branch does not repeat them', () => {
    const branch = [];
    const turn = session('jump', branch);
    assert.equal(turn(69), undefined);
    const alert = turn(90);
    assert.deepEqual(alert.details.thresholds, [70, 85]);
    assert.match(alert.content, /70.*85/);
    assert.equal(session('jump', branch)(90), undefined);
});

test('only a persisted compaction rearms alerts; missing usage does not count', () => {
    const branch = [];
    const turn = session('compact', branch);
    turn(85);
    assert.equal(turn(undefined), undefined);
    assert.equal(turn(85), undefined);
    branch.push({ type: 'compaction' });
    assert.equal(turn(null), undefined);
    assert.deepEqual(turn(70).details.thresholds, [70]);
});
