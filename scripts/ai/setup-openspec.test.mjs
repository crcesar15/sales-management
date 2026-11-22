import assert from "node:assert/strict";
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { spawnSync } from "node:child_process";
import { test } from "node:test";
import { fileURLToPath } from "node:url";

const setupPath = fileURLToPath(new URL("./setup-openspec.mjs", import.meta.url));
const commands = ["apply", "archive", "explore", "propose", "sync", "update", "verify"];
const skills = [
  "openspec-apply-change",
  "openspec-archive-change",
  "openspec-explore",
  "openspec-propose",
  "openspec-sync-specs",
  "openspec-update-change",
  "openspec-verify-change",
];

test("OpenSpec setup generates all seven actions without changing user or project configuration", () => {
  const fixture = mkdtempSync(join(tmpdir(), "sales-openspec-test-"));

  try {
    const project = join(fixture, "project");
    const globalHome = join(fixture, "user-config");
    const globalDirectory = join(globalHome, "openspec");
    mkdirSync(join(project, "openspec"), { recursive: true });
    mkdirSync(globalDirectory, { recursive: true });

    // Deliberately incompatible user preferences must not affect project setup.
    const globalConfig = JSON.stringify({ profile: "custom", delivery: "commands", workflows: ["onboard"] });
    const projectConfig = "schema: spec-driven\ncontext: Preserve this project's custom context.\n";
    const globalPath = join(globalDirectory, "config.json");
    const projectPath = join(project, "openspec/config.yaml");
    writeFileSync(globalPath, globalConfig);
    writeFileSync(projectPath, projectConfig);

    const snapshots = [];

    for (let attempt = 0; attempt < 2; attempt += 1) {
      const result = spawnSync(process.execPath, [setupPath], {
        cwd: project,
        encoding: "utf8",
        env: {
          ...process.env,
          XDG_CONFIG_HOME: globalHome,
          XDG_DATA_HOME: join(fixture, "user-data"),
          TMPDIR: fixture,
          OPENSPEC_TELEMETRY: "0",
          OPENSPEC_NO_UPDATE_CHECK: "1",
          CI: "true",
        },
      });

      assert.equal(result.status, 0, `${result.stdout}\n${result.stderr}`);
      assert.equal(readFileSync(globalPath, "utf8"), globalConfig);
      assert.equal(readFileSync(projectPath, "utf8"), projectConfig);
      assert.deepEqual(readdirSync(join(project, ".opencode/commands")).sort(), commands.map((name) => `opsx-${name}.md`));
      assert.deepEqual(readdirSync(join(project, ".opencode/skills")).sort(), skills);
      assert.equal(readdirSync(fixture).some((name) => name.startsWith("sales-openspec-")), false);

      snapshots.push([
        ...commands.map((name) => readFileSync(join(project, `.opencode/commands/opsx-${name}.md`), "utf8")),
        ...skills.map((name) => readFileSync(join(project, `.opencode/skills/${name}/SKILL.md`), "utf8")),
      ]);
    }

    assert.deepEqual(snapshots[1], snapshots[0], "Repeated setup should generate identical integration files.");
  } finally {
    rmSync(fixture, { recursive: true, force: true });
  }
});
