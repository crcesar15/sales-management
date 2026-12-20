#!/usr/bin/env bash
set -euo pipefail

fail() { printf 'CodeGraph: %s\n' "$*" >&2; exit 1; }

repo=$(CDPATH= cd -P -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
cwd=$(pwd -P)
case $cwd in
    "$repo"|"$repo"/*) ;;
    *) fail 'start inside this checkout.' ;;
esac

bwrap=$(type -P bwrap) || fail 'Linux Bubblewrap (bwrap) is required; no unsandboxed fallback.'
node=$(type -P node) && node=$(readlink -e -- "$node") && [[ -f $node ]] ||
    fail 'a Linux Node.js executable on PATH is required.'
[[ ${HOME:-} = /* ]] || fail 'HOME must be an absolute path.'
tool_home=$(cd -P -- "$HOME" && pwd -P) || fail 'could not resolve HOME.'
modules=$tool_home/.local/share/codegraph/node_modules
cli=$(readlink -e -- "$modules/.bin/codegraph") &&
    [[ $cli = "$modules"/* && -f $cli && -x $cli ]] ||
    fail 'a trusted local CodeGraph CLI is required under $HOME/.local/share/codegraph/node_modules.'

sand=(--unshare-all --die-with-parent --clearenv --new-session
      --ro-bind /usr /usr --ro-bind "$node" /bin/node --symlink /usr/bin/sh /bin/sh
      --ro-bind "$modules" /tool/node_modules
      --proc /proc --dev /dev --tmpfs /tmp --dir /tmp/home
      --setenv PATH /bin:/usr/bin --setenv HOME /tmp/home
      --setenv CODEGRAPH_TELEMETRY 0 --setenv DO_NOT_TRACK 1
      # A detached daemon cannot outlive its PID namespace.
      --setenv CODEGRAPH_NO_DAEMON 1)
for lib in /lib /lib64; do
    if [[ -L $lib ]]; then
        sand+=(--symlink "$(readlink -- "$lib")" "$lib")
    elif [[ -e $lib ]]; then
        fail "unsupported Linux layout: $lib is not a symlink into /usr."
    fi
done

unsafe() { fail "unsafe checkout path: $1"; }

# Do not follow a symlink when mounting an allowlisted path or exposing its tree.
check_tree() {
    local path=$1 bad
    # The local MCP daemon leaves its Unix socket in the index between launches.
    bad=$(find -P "$repo/$path" ! -type d ! -type f \
        ! \( -type s -path "$repo/.codegraph/daemon.sock" \) -print -quit) ||
        fail "could not inspect checkout path: $path"
    [[ -z $bad ]] || unsafe "${bad#"$repo/"}"
}

for dir in database bootstrap public; do
    [[ ! -L $repo/$dir && ( ! -e $repo/$dir || -d $repo/$dir ) ]] || unsafe "$dir"
done
for dir in app routes config resources tests scripts lang database/{migrations,seeders,factories}; do
    [[ ! -L $repo/$dir && ( ! -e $repo/$dir || -d $repo/$dir ) ]] || unsafe "$dir"
    [[ -d $repo/$dir ]] || continue
    check_tree "$dir"
    sand+=(--ro-bind "$repo/$dir" "/repo/$dir")
done

# First-party root entry points/configs, not generated helpers or transient build configs.
for file in bootstrap/app.php public/index.php codegraph.json .gitignore \
            artisan .php-cs-fixer.php eslint.config.js playwright.config.ts rector.php \
            tailwind.config.js test-eslint.js vite.config.ts; do
    [[ ! -L $repo/$file && ( ! -e $repo/$file || -f $repo/$file ) ]] || unsafe "$file"
    [[ -f $repo/$file ]] || continue
    sand+=(--ro-bind "$repo/$file" "/repo/$file")
done
[[ -f $repo/codegraph.json && -f $repo/.gitignore ]] || fail 'codegraph.json and .gitignore are required.'

index=$repo/.codegraph
[[ ! -L $index && ( ! -e $index || -d $index ) ]] || unsafe .codegraph
if [[ -d $index ]]; then
    check_tree .codegraph
    # A hard-linked index file could otherwise write to an inode shared outside the checkout.
    linked=$(find -P "$index" -type f -links +1 -print -quit) ||
        fail 'could not inspect checkout path: .codegraph'
    [[ -z $linked ]] || unsafe "${linked#"$repo/"}"
else
    mkdir -m 700 -- "$index"
fi
exec "$bwrap" "${sand[@]}" --bind "$index" /repo/.codegraph --remount-ro / \
    --chdir "/repo${cwd#"$repo"}" -- /tool/node_modules/.bin/codegraph "$@"
