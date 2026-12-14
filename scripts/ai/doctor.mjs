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

requirePath("AGENTS.md");
requirePath(".opencode/rules");
requirePath(".opencode/skills/commit/SKILL.md");
requirePath("node_modules/.bin/skills");
requirePath("node_modules/@primevue/mcp/package.json");
requirePath("vendor/autoload.php");

function readManifest(path) {
  requirePath(path);
  return existsSync(path) ? JSON.parse(readFileSync(path, "utf8")) : {};
}

const lockedSkills = Object.keys(readManifest("skills-lock.json").skills ?? {});
const boostSkills = readManifest("boost.json").skills ?? [];
for (const skill of new Set([...lockedSkills, ...boostSkills, "impeccable"])) {
  requirePath(`.agents/skills/${skill}/SKILL.md`);
}

for (const path of [".agents/skills", ".ai/skills"]) {
  if (existsSync(path) && lstatSync(path).isSymbolicLink()) {
    failures.push(`${path} must be a directory, not a symlink.`);
  }
}

requireCommand("npx", ["--no-install", "skills", "list"]);
requireCommand("php", ["artisan", "boost:list-skills", "--no-interaction"]);

if (failures.length > 0) {
  console.error("AI setup is incomplete:");
  for (const failure of failures) {
    console.error(`- ${failure}`);
  }
  process.exit(1);
}

console.log("AI setup is ready.");
