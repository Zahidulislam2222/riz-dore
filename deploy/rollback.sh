#!/usr/bin/env bash
# Go back to the release before. Orders and settings stay. Usage: rollback.sh
. "$(dirname "$0")/lib.sh"
now="$(current_release)"; before="$(cat "$RD_HOME/previous" 2>/dev/null || true)"
[ -n "$before" ] && [ -d "$RD_HOME/releases/$before" ] || stop "there is no earlier release here"
docker image inspect "riz-dore:$before" >/dev/null || stop "the image of $before is gone"
site "$before" up -d --wait
echo "$before" > "$RD_HOME/current"; echo "$now" > "$RD_HOME/previous"
echo "Running: $before"
