#!/usr/bin/env bash
# Builds (or reuses) the cached base app for the eval harness and prints its path.
#
#   evals/fixture/prepare.sh [--refresh]
#
# The base is a cakephp/app skeleton pinned to evals/fixture/VERSION, with
# evals/fixture/overlay/ copied over it, migrated, and committed once (tag `base`).
# Last line of stdout is the absolute path; progress goes to stderr.
#
# vendor/ and tmp/ are git-ignored (they are not in the commit). Worktrees of the
# base therefore have no vendor/: the harness copies vendor/ into each worktree.
set -euo pipefail

HERE="$(CDPATH='' cd -- "$(dirname -- "$0")" >/dev/null && pwd -P)"
VERSION="$(tr -d '[:space:]' < "$HERE/VERSION")"
CACHE_ROOT="${XDG_CACHE_HOME:-$HOME/.cache}/cake-skills-evals"
TARGET="$CACHE_ROOT/base-$VERSION"

REFRESH=0
case "${1:-}" in
    "") ;;
    --refresh) REFRESH=1 ;;
    *) echo "usage: prepare.sh [--refresh]" >&2; exit 2 ;;
esac

log() { echo "==> $1" >&2; }

for tool in php composer git; do
    command -v "$tool" >/dev/null 2>&1 || { echo "required tool not found: $tool" >&2; exit 1; }
done

if [ "$REFRESH" = "0" ] && [ -d "$TARGET/.git" ] \
    && git -C "$TARGET" rev-parse -q --verify refs/tags/base >/dev/null 2>&1; then
    echo "$TARGET"
    exit 0
fi

mkdir -p "$CACHE_ROOT"
WORK="$(mktemp -d "$CACHE_ROOT/.build.XXXXXX")"
trap 'rm -rf "$WORK"' EXIT
APP="$WORK/app"

log "composer create-project cakephp/app:$VERSION"
(cd "$WORK" && composer create-project --no-interaction --prefer-dist "cakephp/app:$VERSION" app >&2)

log "copying overlay"
cp -R "$HERE/overlay/." "$APP/"

# The skeleton git-ignores config/app_local.php; the fixture commits its own.
grep -v '^/config/app_local.php$' "$APP/.gitignore" > "$APP/.gitignore.new"
mv "$APP/.gitignore.new" "$APP/.gitignore"

log "running migrations"
mkdir -p "$APP/tmp"
(cd "$APP" && bin/cake migrations migrate >&2)

log "committing base"
cd "$APP"
git init -q
git config user.name "Eval Fixture"
git config user.email "eval-fixture@example.invalid"
git add -A
git -c commit.gpgsign=false commit -q --no-verify -m base
git -c tag.gpgsign=false tag base

cd "$CACHE_ROOT"
rm -rf "$TARGET"
mv "$APP" "$TARGET"

log "base ready"
echo "$TARGET"
