import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, symlinkSync, writeFileSync } from "node:fs";
import { createServer } from "node:net";
import { tmpdir } from "node:os";
import { delimiter, dirname, join } from "node:path";
import test from "node:test";

const owned = ["commit", "mobile-preview", "primevue-v4", "vue-visual-context"];
const skills = ["laravel-best-practices", "vue-best-practices", "pest-testing", "impeccable", ...owned];

test("CodeGraph MCP uses the checkout launcher and stays in Code Mode", () => {
  const { mcpServers: { codegraph } } = JSON.parse(readFileSync(new URL("../../.pi/mcp.json", import.meta.url)));
  assert.deepEqual(codegraph, {
    command: "bash",
    args: ["scripts/ai/codegraph.sh", "serve", "--mcp", "--no-telemetry", "--path", "."],
    cwd: ".",
    exposure: "codemode",
  });
});

test("CodeGraph excludes dependencies without hiding first-party Vendor resources", () => {
  const { exclude } = JSON.parse(readFileSync(new URL("../../codegraph.json", import.meta.url)));
  assert.ok(exclude.includes("/vendor/") && !exclude.includes("vendor/"));
  const ignore = readFileSync(new URL("../../.gitignore", import.meta.url), "utf8");
  assert.match(ignore, /^!\/app\/Http\/Resources\/Vendor\/$/m);
});

test("CodeGraph limits the sandbox to checkout sources and rejects symlinked paths", { skip: process.platform !== "linux" }, async (t) => {
  const { root, bin, env, write, copy } = fixture(t);
  const base = realpathSync(root);
  const checkout = join(base, "checkout with spaces");
  const home = join(base, "home");
  const modules = join(home, ".local/share/codegraph/node_modules");
  copy(checkout, "scripts/ai/codegraph.sh");
  copy(checkout, "codegraph.json");
  write(modules, "codegraph/cli.js", "", 0o755);
  mkdirSync(join(modules, ".bin"));
  symlinkSync("../codegraph/cli.js", join(modules, ".bin/codegraph"));
  write(bin, "node", "#!/bin/sh\nexit 99\n", 0o755);
  write(bin, "bwrap", '#!/bin/sh\n[ -z "$BWRAP_FAIL" ] || exit 73\nprintf "%s\\0" "$@"\n', 0o755);
  for (const path of ["app/Example.php", "database/migrations/example.php", "bootstrap/app.php", "public/index.php", ".gitignore", "vite.config.ts"]) write(checkout, path);
  for (const path of ["vendor/fake.php", "database/sample.sqlite", "bootstrap/cache/generated.php", "public/build/generated.js", "_ide_helper.php", "vite.config.js.timestamp-1.mjs"]) write(checkout, path);
  const outside = join(base, "outside");
  write(outside, "sentinel", "unchanged");
  const index = join(checkout, ".codegraph");

  function run(cwd = checkout, args = ["init", "--local-only", "-y"], extraEnv = {}) {
    const { status, stdout, stderr, error } = spawnSync("bash", [join(checkout, "scripts/ai/codegraph.sh"), ...args], {
      cwd, env: { ...env, HOME: home, ...extraEnv }, encoding: "utf8",
    });
    assert.ifError(error);
    return { status, stdout, stderr };
  }

  for (const path of [index, join(checkout, "config"), join(checkout, "app/linked")]) {
    symlinkSync(outside, path);
    assert.deepEqual(run(), { status: 1, stdout: "", stderr: `CodeGraph: unsafe checkout path: ${path.slice(checkout.length + 1)}\n` });
    assert.equal(readFileSync(join(outside, "sentinel"), "utf8"), "unchanged");
    assert.equal(existsSync(index), path === index);
    rmSync(path);
  }
  assert.deepEqual(run(outside), { status: 1, stdout: "", stderr: "CodeGraph: start inside this checkout.\n" });
  assert.equal(existsSync(index), false);

  const result = run();
  assert.equal(result.status, 0);
  assert.equal(result.stderr, "");
  const args = result.stdout.slice(0, -1).split("\0");
  assert.deepEqual(args.slice(0, 3), ["--unshare-all", "--die-with-parent", "--clearenv"]);
  const valuesFor = (flag) => args.flatMap((arg, i) => arg === flag ? [args.slice(i + 1, i + 3)] : []);
  assert.deepEqual(valuesFor("--bind"), [[index, "/repo/.codegraph"]]);
  assert.ok(valuesFor("--symlink").some(([src, dest]) => src === "/usr/bin/sh" && dest === "/bin/sh"));
  const mount = (path) => [join(checkout, path), `/repo/${path}`];
  assert.deepEqual(valuesFor("--ro-bind").filter(([, dest]) => dest.startsWith("/repo")), [
    "app", "scripts", "database/migrations", "bootstrap/app.php", "public/index.php", "codegraph.json", ".gitignore", "vite.config.ts",
  ].map(mount));
  assert.ok(valuesFor("--ro-bind").some(([src, dest]) => src === modules && dest === "/tool/node_modules"));
  assert.ok(valuesFor("--ro-bind").some(([src, dest]) => src === join(bin, "node") && dest === "/bin/node"));
  assert.deepEqual(valuesFor("--setenv"), [["PATH", "/bin:/usr/bin"], ["HOME", "/tmp/home"], ["CODEGRAPH_TELEMETRY", "0"], ["DO_NOT_TRACK", "1"], ["CODEGRAPH_NO_DAEMON", "1"]]);
  assert.deepEqual(args.slice(-9), ["--remount-ro", "/", "--chdir", "/repo", "--", "/tool/node_modules/.bin/codegraph", "init", "--local-only", "-y"]);
  const daemon = createServer();
  await new Promise((resolve, reject) => daemon.once("error", reject).listen(join(index, "daemon.sock"), resolve));
  t.after(() => daemon.close());
  const status = run(join(checkout, "app"), ["status"]);
  assert.equal(status.status, 0);
  assert.equal(status.stderr, "");
  assert.deepEqual(status.stdout.split("\0").slice(-6), ["--chdir", "/repo/app", "--", "/tool/node_modules/.bin/codegraph", "status", ""]);
  assert.deepEqual(run(checkout, ["files"], { BWRAP_FAIL: "1" }), { status: 73, stdout: "", stderr: "" });
});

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
    copy(base, "scripts/ai/setup.mjs");
    write(base, "skills-lock.json", JSON.stringify({ skills: { "vue-best-practices": {} } }));
    write(base, "boost.json", JSON.stringify({ agents: ["codex"], skills: ["laravel-best-practices", "pest-testing", "tailwindcss-development"] }));
    write(base, "composer.lock", "{}");
    write(base, "package-lock.json", JSON.stringify({ packages: { "node_modules/impeccable": { version: "1.0.0" }, "node_modules/tailwindcss": { version: "4.0.0" } } }));
    return base;
  }

  function seedSkills(base, names) {
    for (const name of names) write(base, `.agents/skills/${name}/SKILL.md`, name === "tailwindcss-development" ? "# Tailwind CSS v4 Specifics\n" : `${name}\n`);
  }

  function matrix(base, names = [...skills, "tailwindcss-development"]) {
    write(base, "docs/workflow/product-workflow.md", `## Skill Selection\n\n| Skill | When |\n| --- | --- |\n${names.map((name) => `| \`${name}\` | Work |`).join("\n")}\n\n## Next\n`);
  }

  function run(base, script) {
    const { status, stdout, stderr, error } = spawnSync(process.execPath, script, {
      cwd: base, env, encoding: "utf8",
    });
    assert.ifError(error);
    return { status, stdout, stderr };
  }

  return { root, bin, env, trace, write, copy, project, seedSkills, matrix, run };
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
  const { trace, write, copy, project, seedSkills, matrix, run } = fixture(t);
  const base = project("checkout");
  matrix(base);
  for (const path of ["AGENTS.md", "scripts/ai/doctor.mjs"]) copy(base, path);
  for (const path of ["docs/workflow/example.md",
    "node_modules/.bin/skills", "node_modules/@primevue/mcp/package.json", "vendor/autoload.php"]) {
    write(base, path);
  }
  const locked = JSON.parse(readFileSync(join(base, "skills-lock.json"), "utf8"));
  const boost = JSON.parse(readFileSync(join(base, "boost.json"), "utf8"));
  seedSkills(base, [...Object.keys(locked.skills), ...boost.skills, "impeccable", ...owned]);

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
  for (const path of ["AGENTS.md", "scripts/ai/doctor.mjs"]) copy(base, path);
  for (const path of [".opencode/rules/example.md", "node_modules/.bin/skills",
    "node_modules/@primevue/mcp/package.json", "vendor/autoload.php"]) write(base, path);
  const locked = JSON.parse(readFileSync(join(base, "skills-lock.json"), "utf8"));
  const boost = JSON.parse(readFileSync(join(base, "boost.json"), "utf8"));
  seedSkills(base, [...Object.keys(locked.skills), ...boost.skills, "impeccable", ...owned]);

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
  seedSkills(source, [...Object.keys(locked.skills), ...boost.skills, "impeccable", ...owned]);
  write(source, ".opencode/skills/impeccable/SKILL.md", "Legacy Impeccable\n");
  write(source, ".opencode/skills/openspec-apply-change/SKILL.md", "Legacy\n");

  const expected = { status: 0, stdout: "[worktree skills] Reused compatible project skills. Application dependencies were not installed.\n", stderr: "" };
  assert.deepEqual(run(target, ["scripts/ai/setup-worktree-skills.mjs", source]), expected);
  for (const name of skills.filter((name) => !owned.includes(name))) {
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

test("doctor detects activation matrix drift and Tailwind skill mismatch", (t) => {
  const { write, copy, project, seedSkills, matrix, run } = fixture(t);
  const base = project("checkout");
  for (const path of ["AGENTS.md", "scripts/ai/doctor.mjs"]) copy(base, path);
  for (const path of ["node_modules/.bin/skills", "node_modules/@primevue/mcp/package.json", "vendor/autoload.php"]) write(base, path);
  seedSkills(base, [...skills, "tailwindcss-development"]);
  matrix(base, [...skills.filter((name) => name !== "commit"), "impeccable", "retired", "tailwindcss-development"]);
  write(base, ".agents/skills/tailwindcss-development/SKILL.md", "# Tailwind CSS v3 Specifics\nAlways use Tailwind CSS v3.\nUse `search-docs`.\n");
  const result = run(base, ["scripts/ai/doctor.mjs"]);
  assert.equal(result.status, 1);
  assert.equal(result.stdout, "");
  assert.equal(result.stderr, [
    "AI setup is incomplete:",
    "- Missing activation row: commit.",
    "- Duplicate activation row: impeccable.",
    "- Unexpected activation row: retired.",
    "- Tailwind CSS 4 conflicts with the installed Tailwind v3 skill; regenerate the Boost skill.",
    "",
  ].join("\n"));
  assert.equal(readFileSync(join(base, ".agents/skills/tailwindcss-development/SKILL.md"), "utf8").includes("v3 Specifics"), true);
});

test("doctor accepts the project matrix with restricted Boost and reports stale skill directories", (t) => {
  const { write, copy, project, seedSkills, run } = fixture(t);
  const base = project("checkout");
  for (const path of ["AGENTS.md", "scripts/ai/doctor.mjs", "docs/workflow/product-workflow.md", "skills-lock.json", "boost.json", "package-lock.json", ".pi/mcp.json"]) copy(base, path);
  for (const path of ["node_modules/.bin/skills", "node_modules/@primevue/mcp/package.json", "vendor/autoload.php"]) write(base, path);
  const locked = JSON.parse(readFileSync(join(base, "skills-lock.json"), "utf8"));
  const boost = JSON.parse(readFileSync(join(base, "boost.json"), "utf8"));
  seedSkills(base, [...Object.keys(locked.skills), ...boost.skills, "impeccable", ...owned]);
  write(base, ".agents/skills/tailwindcss-development/SKILL.md", "## Tailwind CSS v4 Specifics\nUse `search-docs`.\n");
  write(base, ".agents/skills/playwright-skill/core/SKILL.md", "Nested guide");
  assert.deepEqual(run(base, ["scripts/ai/doctor.mjs"]), { status: 0, stdout: "AI setup is ready.\n", stderr: "" });
  seedSkills(base, ["obsolete"]);
  assert.deepEqual(run(base, ["scripts/ai/doctor.mjs"]), {
    status: 1, stdout: "", stderr: "AI setup is incomplete:\n- Unregistered project skill: obsolete. Review local changes before removal.\n",
  });
  assert.equal(readFileSync(join(base, ".agents/skills/obsolete/SKILL.md"), "utf8"), "obsolete\n");
});
