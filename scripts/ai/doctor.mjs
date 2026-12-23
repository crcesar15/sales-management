import { existsSync, lstatSync, readdirSync, readFileSync } from "node:fs";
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
requirePath("docs/workflow");
requirePath("node_modules/.bin/skills");
requirePath("node_modules/@primevue/mcp/package.json");
requirePath("vendor/autoload.php");

function readManifest(path) {
  requirePath(path);
  return existsSync(path) ? JSON.parse(readFileSync(path, "utf8")) : {};
}

const lockedSkills = Object.keys(readManifest("skills-lock.json").skills ?? {});
const boostSkills = readManifest("boost.json").skills ?? [];
const skills = new Set([...lockedSkills, ...boostSkills, "impeccable", "commit", "mobile-preview", "primevue-v4", "vue-visual-context"]);
for (const skill of skills) {
  requirePath(`.agents/skills/${skill}/SKILL.md`);
}

const workflow = "docs/workflow/product-workflow.md";
if (existsSync("docs/workflow")) requirePath(workflow);
if (existsSync(workflow)) {
  const section = readFileSync(workflow, "utf8").split(/^## Skill Selection[ \t]*\r?$/m)[1]?.split(/^## /m)[0];
  if (section === undefined) {
    failures.push(`Missing Skill Selection section in ${workflow}.`);
  } else {
    const counts = new Map();
    for (const match of section.matchAll(/^\s*\|\s*`([^`]+)`\s*\|/gm)) {
      counts.set(match[1], (counts.get(match[1]) ?? 0) + 1);
    }
    for (const skill of skills) {
      if (!counts.has(skill)) failures.push(`Missing activation row: ${skill}.`);
    }
    for (const [skill, count] of counts) {
      if (!skills.has(skill)) failures.push(`Unexpected activation row: ${skill}.`);
      if (count > 1) failures.push(`Duplicate activation row: ${skill}.`);
    }
  }
}

const tailwindSkill = ".agents/skills/tailwindcss-development/SKILL.md";
const packageLock = readManifest("package-lock.json");
if (existsSync(tailwindSkill)) {
  const content = readFileSync(tailwindSkill, "utf8");
  const version = packageLock.packages?.["node_modules/tailwindcss"]?.version;
  if (version?.startsWith("4.") && (/Tailwind CSS v3 Specifics/i.test(content) || /always use Tailwind CSS v3/i.test(content))) {
    failures.push("Tailwind CSS 4 conflicts with the installed Tailwind v3 skill; regenerate the Boost skill.");
  }
}

const root = ".agents/skills";
if (existsSync(root) && lstatSync(root).isDirectory()) {
  for (const name of readdirSync(root)) {
    if (!skills.has(name) && existsSync(`${root}/${name}/SKILL.md`)) {
      failures.push(`Unregistered project skill: ${name}. Review local changes before removal.`);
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

if (failures.length > 0) {
  console.error("AI setup is incomplete:");
  for (const failure of failures) {
    console.error(`- ${failure}`);
  }
  process.exit(1);
}

console.log("AI setup is ready.");
