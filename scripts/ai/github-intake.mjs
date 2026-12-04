import { spawnSync } from "node:child_process";

const repository = "crcesar15/sales-management";
const projectUrl = "https://github.com/users/crcesar15/projects/1";
const [action, value, ...options] = process.argv.slice(2);
const showOptions = ["--include-body", "--include-comments"];

function github(args) {
  const result = spawnSync("gh", args, { encoding: "utf8", timeout: 15_000, maxBuffer: 256 * 1024 });
  if (result.error || result.status !== 0) {
    const detail = result.error?.message ?? (result.stderr.trim() || `exit ${result.status}`);
    throw new Error(`GitHub lookup failed: ${detail.slice(0, 400)}`);
  }
  return JSON.parse(result.stdout);
}

function showIssue(number, includeBody, includeComments) {
  const query = `query($number:Int!) {
    repository(owner:"crcesar15", name:"sales-management") {
      issue(number:$number) {
        number title state url ${includeBody ? "body" : ""}
        ${includeComments ? `comments(last:3) {
          pageInfo { hasPreviousPage }
          nodes { url updatedAt body }
        }` : ""}
        labels(first:20) { nodes { name } }
        projectItems(first:20) {
          nodes {
            project { url }
            preparation: fieldValueByName(name:"Preparation") {
              ... on ProjectV2ItemFieldSingleSelectValue { name }
            }
            status: fieldValueByName(name:"Status") {
              ... on ProjectV2ItemFieldSingleSelectValue { name }
            }
          }
        }
      }
    }
  }`;
  const issue = github(["api", "graphql", "-f", `query=${query}`, "-F", `number=${number}`]).data?.repository?.issue;
  if (!issue) throw new Error(`Issue #${number} was not found in ${repository}.`);

  const item = issue.projectItems.nodes.find((entry) => entry.project.url === projectUrl);
  const output = {
    number: issue.number,
    title: issue.title,
    state: issue.state,
    url: issue.url,
    labels: issue.labels.nodes.map(({ name }) => name),
    preparation: item?.preparation?.name ?? null,
    status: item?.status?.name ?? null,
  };

  if (includeBody) {
    const body = issue.body ?? "";
    output.body = body.length > 6000 ? `${body.slice(0, 3500)}\n[...middle omitted...]\n${body.slice(-2500)}` : body;
    output.bodyTruncated = body.length > 6000;
  }
  if (includeComments) {
    output.comments = issue.comments.nodes.map(({ url, updatedAt, body }) => ({
      url,
      updatedAt,
      body: body.length > 3000 ? `${body.slice(0, 2000)}\n[...middle omitted...]\n${body.slice(-1000)}` : body,
      bodyTruncated: body.length > 3000,
    }));
    output.hasEarlierComments = issue.comments.pageInfo.hasPreviousPage;
  }

  return output;
}

try {
  const validShowOptions = options.every((option) => showOptions.includes(option)) && new Set(options).size === options.length;
  if (action === "show" && /^[1-9]\d{0,9}$/.test(value ?? "") && validShowOptions) {
    console.log(JSON.stringify(showIssue(value, options.includes("--include-body"), options.includes("--include-comments"))));
  } else if (action === "search" && value?.trim() && value.length <= 160 && options.length === 0) {
    console.log(JSON.stringify(github(["search", "issues", "--repo", repository, "--limit", "5", "--json", "number,title,state,url", "--", value])));
  } else {
    throw new Error("Usage: github-intake.mjs show <number> [--include-body] [--include-comments] | search <keywords>");
  }
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
