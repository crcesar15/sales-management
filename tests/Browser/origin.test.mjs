import assert from 'node:assert/strict';
import test from 'node:test';

test('browser origin stays on the selected loopback port', async t => {
  const original = process.env.PW_TEST_PORT;
  t.after(() => {
    if (original === undefined) delete process.env.PW_TEST_PORT;
    else process.env.PW_TEST_PORT = original;
  });
  delete process.env.PW_TEST_PORT;
  assert.equal((await import('./origin.ts')).browserPort, 31847);
  for (const port of ['80', '31861', '65535']) {
    process.env.PW_TEST_PORT = port;
    const { browserHost, browserOrigin } = await import(`./origin.ts?port=${port}`);
    assert.equal(browserHost, `127.0.0.1:${port}`);
    assert.equal(new URL('/login', browserOrigin).origin, browserOrigin);
    assert.notEqual(new URL(`http://localhost:${port}`).origin, browserOrigin);
    assert.notEqual(new URL(`https://${browserHost}`).origin, browserOrigin);
  }
  for (const port of ['', '0', '65536', '31861.5', 'localhost:31861', '80/path']) {
    process.env.PW_TEST_PORT = port;
    await assert.rejects(import(`./origin.ts?bad=${encodeURIComponent(port)}`), /PW_TEST_PORT/);
  }
});
