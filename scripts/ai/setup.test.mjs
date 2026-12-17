import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { delimiter, dirname, join } from "node:path";
import test from "node:test";

const skills = ["laravel-best-practices", "vue-best-practices", "pest-testing", "impeccable"];
const manifests = ["skills-lock.json", "boost.json", "composer.lock", "package-lock.json"];

function fixture(t) {
  const root = mkdtempSync(join(tmpdir(), "sales-ai-setup-"));
  t.after(() => rmSync(root, { recursive: true, force: true }));
  const bin = join(root, "bin");
  const trace = join(root, "invocations");
  const env = { ...process.env, PATH: `${bin}${delimiter}${process.env.PATH}`, AI_TRACE: trace };

  function write(base, path, content = "", mode) {
    const target = join(base, path);
    mkdirSync(dirname(target), { recursive: true });
    writeFileSync(target, content, { mode });
  }

  const shim = '#!/bin/sh\nprintf "%s %s\\n" "${0##*/}" "$*" >> "$AI_TRACE"\ncase "$*" in *openspec*) exit 47;; esac\n';
  for (const command of ["npx", "php"]) write(bin, command, shim, 0o755);

  function copy(base, path) {
    const target = join(base, path);
    mkdirSync(dirname(target), { recursive: true });
    cpSync(new URL(`../../${path}`, import.meta.url), target);
  }

  function project(name) {
    const base = join(root, name);
    for (const path of [...manifests, "scripts/ai/setup.mjs"]) copy(base, path);
    return base;
  }

  function seedSkills(base, names) {
    for (const name of names) write(base, `.agents/skills/${name}/SKILL.md`, `${name}\n`);
  }

  function run(base, script) {
    const { status, stdout, stderr, error } = spawnSync(process.execPath, script, {
      cwd: base, env, encoding: "utf8",
    });
    assert.ifError(error);
    return { status, stdout, stderr };
  }

  return { trace, write, copy, project, seedSkills, run };
}

test("full setup restores project skills without an OpenCode provider", (t) => {
  const { trace, write, project, run } = fixture(t);
  const base = project("checkout");
  write(base, "node_modules/.bin/skills");
  write(base, "vendor/autoload.php");
  write(base, "scripts/ai/setup-openspec.mjs", "process.exit(47);\n");
  write(base, "openspec/specs/example/spec.md", "Approved requirement\n");

  assert.deepEqual(run(base, ["scripts/ai/setup.mjs"]), { status: 0, stdout: "", stderr: "" });
  assert.equal(readFileSync(trace, "utf8"), [
    "npx --no-install skills install --agent universal --frozen-lockfile",
    "npx --no-install impeccable install --providers=codex --project --no-hooks --yes --force",
    "php artisan boost:install --skills --no-interaction",
    "",
  ].join("\n"));
  const boost = JSON.parse(readFileSync(join(base, "boost.json"), "utf8"));
  assert.deepEqual(boost.agents, ["codex"]);
  assert.equal(readFileSync(join(base, "openspec/specs/example/spec.md"), "utf8"), "Approved requirement\n");
});

test("doctor passes without OpenCode configuration and diagnoses each missing required skill", (t) => {
  const { trace, write, copy, project, seedSkills, run } = fixture(t);
  const base = project("checkout");
  for (const path of ["AGENTS.md", ".agents/skills/commit/SKILL.md", "scripts/ai/doctor.mjs"]) copy(base, path);
  for (const path of ["docs/workflow/example.md",
    "node_modules/.bin/skills", "node_modules/@primevue/mcp/package.json", "vendor/autoload.php"]) {
    write(base, path);
  }
  const locked = JSON.parse(readFileSync(join(base, "skills-lock.json"), "utf8"));
  const boost = JSON.parse(readFileSync(join(base, "boost.json"), "utf8"));
  seedSkills(base, [...Object.keys(locked.skills), ...boost.skills, "impeccable"]);

  assert.deepEqual(run(base, ["scripts/ai/doctor.mjs"]), { status: 0, stdout: "AI setup is ready.\n", stderr: "" });
  for (const name of skills) {
    const path = `.agents/skills/${name}/SKILL.md`;
    rmSync(join(base, path));
    assert.deepEqual(run(base, ["scripts/ai/doctor.mjs"]), {
      status: 1,
      stdout: "",
      stderr: `AI setup is incomplete:\n- Missing ${path}. Run npm run ai:setup.\n`,
    });
    assert.equal(existsSync(join(base, path)), false);
    seedSkills(base, [name]);
  }
  assert.equal(readFileSync(trace, "utf8"), [
    "npx --no-install skills list",
    "php artisan boost:list-skills --no-interaction",
    "",
  ].join("\n").repeat(skills.length + 1));
});

test("doctor diagnoses a missing workflow directory even when legacy rules exist", (t) => {
  const { write, copy, project, seedSkills, run } = fixture(t);
  const base = project("checkout");
  for (const path of ["AGENTS.md", ".agents/skills/commit/SKILL.md", "scripts/ai/doctor.mjs"]) copy(base, path);
  for (const path of [".opencode/rules/example.md", "node_modules/.bin/skills",
    "node_modules/@primevue/mcp/package.json", "vendor/autoload.php"]) write(base, path);
  const locked = JSON.parse(readFileSync(join(base, "skills-lock.json"), "utf8"));
  const boost = JSON.parse(readFileSync(join(base, "boost.json"), "utf8"));
  seedSkills(base, [...Object.keys(locked.skills), ...boost.skills, "impeccable"]);

  assert.deepEqual(run(base, ["scripts/ai/doctor.mjs"]), {
    status: 1,
    stdout: "",
    stderr: "AI setup is incomplete:\n- Missing docs/workflow. Run npm run ai:setup.\n",
  });
  assert.equal(existsSync(join(base, "docs/workflow")), false);
});

test("worktree preparation copies compatible skills without dependencies or legacy integration", (t) => {
  const { trace, write, copy, project, seedSkills, run } = fixture(t);
  const source = project("source");
  const target = project("worktree");
  copy(target, "scripts/ai/setup-worktree-skills.mjs");
  const locked = JSON.parse(readFileSync(join(source, "skills-lock.json"), "utf8"));
  const boost = JSON.parse(readFileSync(join(source, "boost.json"), "utf8"));
  seedSkills(source, [...Object.keys(locked.skills), ...boost.skills, "impeccable"]);
  write(source, ".opencode/skills/impeccable/SKILL.md", "Legacy Impeccable\n");
  write(source, ".opencode/skills/openspec-apply-change/SKILL.md", "Legacy\n");

  const expected = { status: 0, stdout: "[worktree skills] Reused compatible project skills. Application dependencies were not installed.\n", stderr: "" };
  assert.deepEqual(run(target, ["scripts/ai/setup-worktree-skills.mjs", source]), expected);
  for (const name of skills) {
    const path = `.agents/skills/${name}/SKILL.md`;
    assert.equal(readFileSync(join(target, path), "utf8"), `${name}\n`);
    assert.equal(readFileSync(join(source, path), "utf8"), `${name}\n`);
  }
  for (const path of [".opencode/skills/impeccable", ".opencode/skills/openspec-apply-change", ".opencode/commands", "node_modules", "vendor"]) {
    assert.equal(existsSync(join(target, path)), false, path);
  }
  assert.equal(existsSync(trace), false);
  assert.deepEqual(run(target, ["scripts/ai/setup-worktree-skills.mjs", source]), expected);
});
