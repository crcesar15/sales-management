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

test("OpenSpec setup restores seven skills without shadowing project-owned commands", () => {
  const fixture = mkdtempSync(join(tmpdir(), "sales-openspec-test-"));

  try {
    const project = join(fixture, "project");
    const globalHome = join(fixture, "user-config");
    const globalDirectory = join(globalHome, "openspec");
    mkdirSync(join(project, "openspec"), { recursive: true });
    mkdirSync(join(project, ".opencode/commands"), { recursive: true });
    mkdirSync(globalDirectory, { recursive: true });

    // Deliberately incompatible user preferences must not affect project setup.
    const globalConfig = JSON.stringify({ profile: "custom", delivery: "commands", workflows: ["onboard"] });
    const projectConfig = "schema: spec-driven\ncontext: Preserve this project's custom context.\n";
    const globalPath = join(globalDirectory, "config.json");
    const projectPath = join(project, "openspec/config.yaml");
    writeFileSync(globalPath, globalConfig);
    writeFileSync(projectPath, projectConfig);
    const opencodeConfig = readFileSync(new URL("../../opencode.json", import.meta.url), "utf8");
    const configuredCommands = JSON.parse(opencodeConfig).commands;
    const opencodePath = join(project, "opencode.json");
    writeFileSync(opencodePath, opencodeConfig);
    for (const name of commands) {
      writeFileSync(join(project, `.opencode/commands/opsx-${name}.md`), "Legacy generated command");
    }
    writeFileSync(join(project, ".opencode/commands/custom.md"), "Unrelated command");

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
      assert.equal(readFileSync(opencodePath, "utf8"), opencodeConfig);
      assert.deepEqual(readdirSync(join(project, ".opencode/commands")), ["custom.md"]);
      assert.ok(commands.every((name) => configuredCommands[`opsx-${name}`]?.agent === "the-boss"));
      assert.equal(readFileSync(join(project, ".opencode/commands/custom.md"), "utf8"), "Unrelated command");
      assert.deepEqual(readdirSync(join(project, ".opencode/skills")).sort(), skills);
      assert.equal(readdirSync(fixture).some((name) => name.startsWith("sales-openspec-")), false);

      snapshots.push(skills.map((name) => readFileSync(join(project, `.opencode/skills/${name}/SKILL.md`), "utf8")));
    }

    assert.deepEqual(snapshots[1], snapshots[0], "Repeated setup should generate identical integration files.");
  } finally {
    rmSync(fixture, { recursive: true, force: true });
  }
});
