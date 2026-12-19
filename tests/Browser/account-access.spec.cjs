'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const { withProvisionedServer, withRememberedPositiveControl } = require('../Support/auth01-browser-launcher.cjs');

/*
 * Layered evidence, not direct observation of a prior-session rejection:
 * - 2.1: Remember success below; eligibility checks separately; inspect the
 *   installed gate and its ordering. A denial does not identify its channel.
 * - 2.3: tests/Unit/AccountAccessGenerationTest.php covers the pure decision;
 *   AdministrativeSessionInvalidationTest.php covers credential invariants and
 *   the two edit options; the browser controls below cover positive channels.
 *   Independently inspect actual middleware use, ordering, fresh binding and
 *   absence of rebinding. AUTH-02 integration is a separate dependency.
 * No prior-session HTTP rejection is directly observed for either option:
 * web bound/unbound, Sanctum bound/unbound, and remembered authentication.
 * A seal is not execution evidence, and missing layers are not a pass.
 */

async function assertObservedFixtureEffects(lease) {
    // These are bounded fixture observations, not a claim that all protected
    // writes across the application are absent.
    assert.deepEqual(await lease.observeEffects(), {
        shift_open: true,
        assigned_cashier: true,
        shift_unchanged: true,
        history_present: true,
        history_unchanged: true,
        preferences_unchanged: true,
    });
}

async function openSanctumControls(lease, contexts) {
    assert.equal(contexts.length, 2);
    const affected = contexts.find(({ alias }) => alias === 'affected');
    const unchanged = contexts.find(({ alias }) => alias === 'unchanged');
    assert.ok(affected && unchanged);
    assert.notEqual(affected.context, unchanged.context);
    assert.notEqual(lease.fixtures.affected.id, lease.fixtures.unchanged.id);
    assert.deepEqual(await lease.observeAccounts(), {
        affected: { active: true, archived: false },
        unchanged: { active: true, archived: false },
    });
    await assertObservedFixtureEffects(lease);

    const pages = [];
    for (const { alias, context } of [affected, unchanged]) {
        try {
            const page = await context.newPage();
            const loginPage = await page.goto(`${lease.origin}/login`);
            assert.equal(loginPage.status(), 200);
            await page.locator('#username').fill(lease.fixtures[alias].username);
            await page.locator('#password').fill(lease.fixtures[alias].password);
            const [login] = await Promise.all([
                page.waitForResponse((response) => response.url() === `${lease.origin}/login` &&
                    response.request().method() === 'POST'),
                page.locator('form button[type="submit"]').click(),
            ]);
            assert.ok(login.status() >= 200 && login.status() < 300);
            await page.waitForURL(`${lease.origin}/home`);
            pages.push({ alias, page });
        } catch {
            // Do not let browser errors print filled credentials or request details.
            throw new Error('Positive-control web login was not established.');
        }
    }

    for (const { alias, page } of pages) {
        const observed = await page.evaluate(async () => {
            const response = await fetch('/api/user', { headers: { Accept: 'application/json' } });
            if (!response.ok) return { status: response.status, id: null };
            const identity = await response.json();
            return { status: response.status, id: identity.id };
        }).catch(() => { throw new Error('Positive-control identity request unavailable.'); });
        assert.equal(observed.status, 200);
        assert.equal(observed.id, lease.fixtures[alias].id);
    }
    await assertObservedFixtureEffects(lease);
    return pages;
}

test('AUTH-01 positive control: distinct web logins establish isolated Sanctum identities', async () => {
    await withProvisionedServer((lease) => lease.withBrowserContexts(async (contexts) => {
        await openSanctumControls(lease, contexts);
    }));
});

test('AUTH-01 positive control: another account retains its stateful Sanctum identity after replacement', async () => {
    await withProvisionedServer((lease) => lease.withBrowserContexts(async (contexts) => {
        const pages = await openSanctumControls(lease, contexts);
        const unchanged = pages.find(({ alias }) => alias === 'unchanged').page;

        // The service fixture selects the affected account from the verified
        // marker and checks the other account's generation and credential.
        assert.deepEqual(await lease.prepareReplacementAffected(), {
            generation_changed: true,
            current_credential_stored: true,
            other_generation_unchanged: true,
            other_credential_unchanged: true,
        });
        await assertObservedFixtureEffects(lease);
        assert.deepEqual(await lease.observeAccounts(), {
            affected: { active: true, archived: false },
            unchanged: { active: true, archived: false },
        });
        const observed = await unchanged.evaluate(async () => {
            const response = await fetch('/api/user', { headers: { Accept: 'application/json' } });
            if (!response.ok) return { status: response.status, id: null };
            return { status: response.status, id: (await response.json()).id };
        }).catch(() => { throw new Error('Unaffected identity response unavailable.'); });
        assert.equal(observed.status, 200);
        assert.equal(observed.id, lease.fixtures.unchanged.id);
        await assertObservedFixtureEffects(lease);
    }));
});

for (const state of ['inactive', 'archived']) {
    test(`AUTH-01 stateful Sanctum: ${state} account loses identity access while the other remains eligible`, async () => {
        await withProvisionedServer((lease) => lease.withBrowserContexts(async (contexts) => {
            const pages = await openSanctumControls(lease, contexts);
            const affected = pages.find(({ alias }) => alias === 'affected').page;
            const unchanged = pages.find(({ alias }) => alias === 'unchanged').page;
            const prepared = state === 'inactive'
                ? await lease.prepareInactiveAffected()
                : await lease.prepareArchivedAffected();
            const expected = {
                affected: { active: false, archived: state === 'archived' },
                unchanged: { active: true, archived: false },
            };
            assert.deepEqual(prepared, expected);
            assert.deepEqual(await lease.observeAccounts(), expected);
            await assertObservedFixtureEffects(lease);

            const denied = await affected.evaluate(async () => {
                const response = await fetch('/api/user', { headers: { Accept: 'application/json' } });
                const body = await response.json().catch(() => null);
                return {
                    status: response.status,
                    unauthenticatedOnly: body !== null && typeof body === 'object' && !Array.isArray(body) &&
                        Object.keys(body).length === 1 && body.message === 'Unauthenticated.',
                };
            }).catch(() => { throw new Error('Stateful identity response unavailable.'); });
            assert.equal(denied.status, 401);
            assert.equal(denied.unauthenticatedOnly, true);

            const other = await unchanged.evaluate(async () => {
                const response = await fetch('/api/user', { headers: { Accept: 'application/json' } });
                if (!response.ok) return { status: response.status, id: null };
                return { status: response.status, id: (await response.json()).id };
            }).catch(() => { throw new Error('Unaffected identity response unavailable.'); });
            assert.equal(other.status, 200);
            assert.equal(other.id, lease.fixtures.unchanged.id);
            assert.deepEqual(await lease.observeAccounts(), expected);
            await assertObservedFixtureEffects(lease);
        }));
    });
}

test('AUTH-01 positive control: remembered authentication restores two independent eligible accounts', async () => {
    await withRememberedPositiveControl((lease) => lease.withBrowserContexts(async (contexts) => {
        assert.equal(contexts.length, 2);
        const affected = contexts.find(({ alias }) => alias === 'affected');
        const unchanged = contexts.find(({ alias }) => alias === 'unchanged');
        assert.ok(affected && unchanged);
        assert.notEqual(affected.context, unchanged.context);
        assert.notEqual(lease.fixtures.affected.id, lease.fixtures.unchanged.id);
        await assertObservedFixtureEffects(lease);
        const pages = [];
        for (const { alias, context } of [affected, unchanged]) {
            try {
                const page = await context.newPage();
                const loginPage = await page.goto(`${lease.origin}/login`);
                assert.equal(loginPage.status(), 200);
                await page.locator('#username').fill(lease.fixtures[alias].username);
                await page.locator('#password').fill(lease.fixtures[alias].password);
                await page.locator('#remember').check();
                const [login] = await Promise.all([
                    page.waitForResponse((response) => response.url() === `${lease.origin}/login` &&
                        response.request().method() === 'POST'),
                    page.locator('form button[type="submit"]').click(),
                ]);
                assert.ok(login.status() >= 200 && login.status() < 300);
                await page.waitForURL(`${lease.origin}/home`);
                pages.push({ alias, page });
            } catch {
                throw new Error('Remembered positive-control login was not established.');
            }
        }

        // Idle beyond the fixed one-minute session lifetime; cancellation closes
        // the lease without inspecting or modifying browser authentication state.
        await new Promise((resolve, reject) => {
            if (lease.signal.aborted) return reject(new Error('Remembered positive-control lease ended.'));
            const finish = () => {
                lease.signal.removeEventListener('abort', abort);
                resolve();
            };
            const timer = setTimeout(finish, 75000);
            const abort = () => {
                clearTimeout(timer);
                lease.signal.removeEventListener('abort', abort);
                reject(new Error('Remembered positive-control lease ended.'));
            };
            lease.signal.addEventListener('abort', abort, { once: true });
        });

        for (const { alias, page } of pages) {
            let response;
            try {
                response = await page.goto(`${lease.origin}/home`);
            } catch {
                throw new Error('Remembered positive-control request unavailable.');
            }
            assert.ok(response);
            assert.equal(response.status(), 200);
            assert.equal(await response.headerValue('x-auth01-channel'), 'remembered');
            const observed = await page.evaluate(async () => {
                const result = await fetch('/api/user', { headers: { Accept: 'application/json' } });
                if (!result.ok) return { status: result.status, id: null };
                return { status: result.status, id: (await result.json()).id };
            }).catch(() => { throw new Error('Remembered positive-control identity unavailable.'); });
            assert.equal(observed.status, 200);
            assert.equal(observed.id, lease.fixtures[alias].id);
        }
        await assertObservedFixtureEffects(lease);
    }));
});
