import { copyFileSync, existsSync, mkdirSync, mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { spawnSync } from "node:child_process";
import { fileURLToPath } from "node:url";

const cliPath = fileURLToPath(new URL("../../node_modules/@fission-ai/openspec/bin/openspec.js", import.meta.url));

if (!existsSync(cliPath)) {
  throw new Error("Run npm ci before setting up OpenSpec.");
}

// OpenSpec 1.13.1 reads custom workflow selections from its global config.
// Scope that config to this invocation rather than changing the user's settings.
const configHome = mkdtempSync(join(tmpdir(), "sales-openspec-"));

try {
  const configDirectory = join(configHome, "openspec");
  mkdirSync(configDirectory);
  // OpenCode commands are owned by opencode.json. Skills-only delivery removes
  // OpenSpec's legacy command files, which would otherwise override them.
  copyFileSync(new URL("./openspec-profile.json", import.meta.url), join(configDirectory, "config.json"));

  const result = spawnSync(
    process.execPath,
    [cliPath, "init", "--tools", "opencode", "--profile", "custom", "--no-animation"],
    {
      stdio: "inherit",
      env: {
        ...process.env,
        XDG_CONFIG_HOME: configHome,
        OPENSPEC_TELEMETRY: "0",
        OPENSPEC_NO_UPDATE_CHECK: "1",
      },
    },
  );

  if (result.error) {
    throw new Error(`Unable to run OpenSpec: ${result.error.message}`);
  }

  process.exitCode = result.status ?? 1;
} finally {
  rmSync(configHome, { recursive: true, force: true });
}
