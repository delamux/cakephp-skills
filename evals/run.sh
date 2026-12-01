#!/usr/bin/env bash
# Eval harness entry point. Runs by hand only (it costs money); see evals/bin/run.php --help.
set -euo pipefail

SELF="$0"
HOPS=0
while [ -L "$SELF" ]; do
    HOPS=$((HOPS + 1))
    if [ "$HOPS" -gt 40 ]; then
        echo "Kit path has a symlink loop" >&2
        exit 1
    fi
    LINK="$(readlink "$SELF")"
    case "$LINK" in
        /*) SELF="$LINK" ;;
        *) SELF="$(dirname "$SELF")/$LINK" ;;
    esac
done
KIT="$(CDPATH='' cd -- "$(dirname -- "$SELF")/.." >/dev/null && pwd -P)"

exec php "$KIT/evals/bin/run.php" "$@"
