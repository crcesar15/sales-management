---
name: mobile-preview
description: "Trigger: Tailscale mobile preview, levantar el servidor para el celular, detener la vista móvil. Start or stop a temporary single-device sales-management preview only on explicit request."
---

## Activation Contract

Require a fresh owner request for each VPN preview. Never start or renew one for a responsive check, approval or previous grant. For stop requests, go directly to shutdown.

## Hard Rules

Use only an isolated checkout and synthetic data. Never use operational environments, expose Vite, bind wildcard addresses, change Tailscale Serve, Funnel, firewall or GPUI, or restart services. Stop if remote access could be disrupted. Never persist addresses, credentials or proxy details in memory or Git.

## Decision Gates

Check `tailscale ip -4`, filtered `tailscale status --json` and `ss -ltn`. Require an online host, a unique authorized online mobile peer belonging to the owner and free ports. Ask if device identity is ambiguous. Never dump peer lists or take over a listener.

## Execution Steps

1. Verify the checkout, current `public/build/manifest.json` and absence of `public/hot`. Rebuild with `npm run build` if needed.
2. Run `node tests/Browser/serve.mjs` with minimal environment on `127.0.0.1:31847`. Use its verified temporary SQLite sandbox. Select only the needed fixture, e.g. `PW_TIMEZONE_FIXTURE=1` for Settings.
3. Supervise launcher and temporary HTTP proxy together. Enforce automatic shutdown within 30 minutes or the shorter requested duration. Bind only the host Tailscale IPv4 on a free port (prefer 8085). Reject mismatched socket peer IP, Host including port, or supplied Origin. Ignore forwarded identity headers. Preserve Host; proxy only to the fixed loopback launcher.
4. Verify login, built assets, unauthorized denial and GPUI continuity before sharing. On failure, expiry or stop, close only this proxy and its connections, terminate its launcher gracefully for sandbox cleanup and verify both ports released. Never infer shutdown from job status.

## Output Contract

Give the owner the private URL and expiry. Distinguish host checks from phone confirmation. Report shutdown evidence or blockers.

## References

See `docs/workflow/testing.md` (Browser validation) and `tests/Browser/setup.php`.
