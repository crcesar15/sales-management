import { existsSync, lstatSync, readFileSync } from "node:fs";
import { spawnSync } from "node:child_process";

const failures = [];

function requirePath(path) {
  if (!existsSync(path)) {
    failures.push(`Missing ${path}. Run npm run ai:setup.`);
  }
}

function requireCommand(command, args) {
  const result = spawnSync(command, args, { stdio: "ignore" });

  if (result.status !== 0) {
    failures.push(`Unable to run ${command} ${args.join(" ")}.`);
  }
}

requirePath("opencode.json");
requirePath("AGENTS.md");
requirePath(".opencode/rules");
requirePath(".opencode/agent");
requirePath(".opencode/skills/commit/SKILL.md");
requirePath(".opencode/skills/impeccable/SKILL.md");
requirePath("node_modules/.bin/skills");
requirePath("node_modules/.bin/openspec");
requirePath("node_modules/@primevue/mcp/package.json");
requirePath("openspec/config.yaml");
requirePath("vendor/autoload.php");

function readManifest(path) {
  requirePath(path);
  return existsSync(path) ? JSON.parse(readFileSync(path, "utf8")) : {};
}

const lockedSkills = Object.keys(readManifest("skills-lock.json").skills ?? {});
const boostSkills = readManifest("boost.json").skills ?? [];
const openSpecSkills = {
  propose: "openspec-propose",
  explore: "openspec-explore",
  apply: "openspec-apply-change",
  update: "openspec-update-change",
  sync: "openspec-sync-specs",
  archive: "openspec-archive-change",
  verify: "openspec-verify-change",
};
for (const skill of new Set([...lockedSkills, ...boostSkills])) {
  requirePath(`.agents/skills/${skill}/SKILL.md`);
}
for (const workflow of readManifest("scripts/ai/openspec-profile.json").workflows ?? []) {
  const skill = openSpecSkills[workflow];
  if (skill) {
    requirePath(`.opencode/skills/${skill}/SKILL.md`);
  } else {
    failures.push(`Unknown OpenSpec workflow in project profile: ${workflow}.`);
  }
}

if (existsSync("opencode.json")) {
  const config = JSON.parse(readFileSync("opencode.json", "utf8"));

  if (!config.mcp?.servers?.["laravel-boost"]) {
    failures.push("opencode.json does not configure the laravel-boost MCP server.");
  }

  if (!config.mcp?.servers?.primevue) {
    failures.push("opencode.json does not configure the PrimeVue MCP server.");
  }

  for (const name of ["issue", "requirement", "opsx-apply", "opsx-archive", "opsx-explore", "opsx-propose", "opsx-sync", "opsx-update", "opsx-verify"]) {
    if (config.commands?.[name]?.agent !== "the-boss") {
      failures.push(`/${name} must route to the-boss in opencode.json.`);
    }
    if (name.startsWith("opsx-") && existsSync(`.opencode/commands/${name}.md`)) {
      failures.push(`Generated /${name} shadows opencode.json. Run npm run ai:setup:openspec.`);
    }
  }
}

for (const path of [".agents/skills", ".ai/skills"]) {
  if (existsSync(path) && lstatSync(path).isSymbolicLink()) {
    failures.push(`${path} must be a directory, not a symlink.`);
  }
}

requireCommand("npx", ["--no-install", "skills", "list"]);
requireCommand("php", ["artisan", "boost:list-skills", "--no-interaction"]);
requireCommand("npx", ["--no-install", "openspec", "list", "--json"]);

if (failures.length > 0) {
  console.error("AI setup is incomplete:");
  for (const failure of failures) {
    console.error(`- ${failure}`);
  }
  process.exit(1);
}

console.log("AI setup is ready.");
