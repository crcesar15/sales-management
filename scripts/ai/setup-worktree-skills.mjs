import {
  cpSync, existsSync, lstatSync, mkdirSync, mkdtempSync, readFileSync,
  realpathSync, renameSync, rmSync,
} from "node:fs";
import { dirname, join } from "node:path";

function readJson(root, file) {
  return JSON.parse(readFileSync(join(root, file), "utf8"));
}

function sameFile(first, second) {
  return existsSync(first) && existsSync(second)
    && readFileSync(first).equals(readFileSync(second));
}

function ensureSkillFolder(root, folder) {
  let path = root;
  for (const part of folder.split("/")) {
    path = join(path, part);
    mkdirSync(path, { recursive: true });
    if (realpathSync(path) !== path) {
      throw new Error(`Refusing to write skills through a symlink: ${path}`);
    }
  }
}

function copySkill(sourceRoot, targetRoot, folder, name, optional) {
  if (typeof name !== "string" || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(name)) {
    throw new Error(`Invalid skill name: ${name}`);
  }

  const source = join(sourceRoot, folder, name);
  const target = join(targetRoot, folder, name);
  const sourceSkill = join(source, "SKILL.md");
  if (!existsSync(sourceSkill)) {
    const message = `${name} is not installed in ${sourceRoot}.`;
    if (!optional) {
      throw new Error(message);
    }
    console.warn(`[worktree skills] Skipping ${message}`);
    return;
  }
  if (realpathSync(source) !== source) {
    throw new Error(`Refusing to reuse a skill through a symlink: ${source}`);
  }

  ensureSkillFolder(targetRoot, folder);
  if (existsSync(target)) {
    if (realpathSync(target) !== target || !sameFile(sourceSkill, join(target, "SKILL.md"))) {
      throw new Error(`Existing ${name} differs; leaving ${target} untouched.`);
    }
    return;
  }

  const temporary = mkdtempSync(join(dirname(target), ".worktree-skill-"));
  try {
    const copy = join(temporary, name);
    cpSync(source, copy, {
      recursive: true,
      filter(path) {
        if (lstatSync(path).isSymbolicLink()) {
          throw new Error(`Cannot reuse a skill containing a symlink: ${path}`);
        }
        return true;
      },
    });
    renameSync(copy, target);
  } finally {
    rmSync(temporary, { recursive: true, force: true });
  }
}

try {
  if (!process.argv[2]) {
    throw new Error("Pass the path to the main checkout with installed project skills.");
  }
  const source = realpathSync(process.argv[2]);
  const target = realpathSync(process.cwd());
  if (source === target) {
    throw new Error("Run this from a separate worktree, not the main checkout.");
  }
  const locked = readJson(target, "skills-lock.json");
  const boost = readJson(target, "boost.json");
  const profile = readJson(target, "scripts/ai/openspec-profile.json");
  const specSkills = {
    propose: "openspec-propose",
    explore: "openspec-explore",
    apply: "openspec-apply-change",
    update: "openspec-update-change",
    sync: "openspec-sync-specs",
    archive: "openspec-archive-change",
    verify: "openspec-verify-change",
  };
  const groups = [
    { label: "locked", folder: ".agents/skills", inputs: ["skills-lock.json"], names: Object.keys(locked.skills) },
    { label: "Boost", folder: ".agents/skills", inputs: ["boost.json", "composer.lock"], names: boost.skills, optional: true },
    {
      label: "Impeccable", folder: ".opencode/skills",
      inputs: ["scripts/ai/setup.mjs"],
      packageName: "impeccable",
      names: ["impeccable"],
      optional: true,
    },
    {
      label: "OpenSpec", folder: ".opencode/skills",
      inputs: ["scripts/ai/openspec-profile.json", "scripts/ai/setup-openspec.mjs"],
      packageName: "@fission-ai/openspec",
      names: profile.workflows.map((workflow) => specSkills[workflow]),
    },
  ];

  for (const { label, folder, inputs, packageName, names, optional } of groups) {
    try {
      const changed = inputs.find((file) => !sameFile(join(source, file), join(target, file)));
      if (changed) {
        throw new Error(`${changed} differs from the main checkout; skipping ${label} skills.`);
      }
      if (packageName) {
        const packageKey = `node_modules/${packageName}`;
        const sourcePackage = readJson(source, "package-lock.json").packages[packageKey];
        const targetPackage = readJson(target, "package-lock.json").packages[packageKey];
        if (!sourcePackage || !targetPackage || sourcePackage.version !== targetPackage.version) {
          throw new Error(`The ${label} version is missing or differs from the main checkout; skipping ${label} skills.`);
        }
      }
      for (const name of names) {
        copySkill(source, target, folder, name, optional);
      }
    } catch (error) {
      console.error(`[worktree skills] ${error.message}`);
      process.exitCode = 1;
    }
  }
  if (process.exitCode) {
    console.error("[worktree skills] Use a compatible prepared checkout or run npm run ai:setup in this worktree when needed.");
  } else {
    console.log("[worktree skills] Reused compatible project skills. Application dependencies were not installed.");
  }
} catch (error) {
  console.error(`[worktree skills] ${error.message}`);
  process.exitCode = 1;
}
