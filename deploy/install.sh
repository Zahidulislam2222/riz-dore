#!/usr/bin/env bash
# Start the release this file belongs to. A failed start goes back to the release before.
# Usage: releases/<release>/install.sh
. "$(dirname "$0")/lib.sh"
here="$(cd "$(dirname "$0")" && pwd)"; release="$(basename "$here")"
[ "$here" = "$(cd "$RD_HOME" && pwd)/releases/$release" ] || stop "put this folder in $RD_HOME/releases first"
(cd "$here" && sha256sum --quiet -c SHA256SUMS) || stop "files differ from the ones that were built"
# The database container reads this file as its own user.
chmod 755 "$here/init-db.sh"
previous="$(current_release)"
[ "$previous" != "$release" ] || stop "$release is already running"

docker load -q -i "$here/image.tar.gz"
docker image inspect "riz-dore:$release" >/dev/null || stop "the image file does not hold riz-dore:$release"
if [ -n "$previous" ]; then
  saved="$(RD_HOME="$RD_HOME" RD_ENV="$RD_ENV" bash "$here/backup.sh" "before-$release" | tail -n 1)"
  echo "Data saved: $saved"
fi
if site "$release" up -d --wait --remove-orphans; then
  [ -z "$previous" ] || echo "$previous" > "$RD_HOME/previous"
  echo "$release" > "$RD_HOME/current"
  echo "Running: $release"
  exit 0
fi
site "$release" logs --tail 60 setup web >&2 || true
if [ -n "$previous" ]; then
  if site "$previous" up -d --wait; then
    stop "$release did not start; $previous is running again. If it misbehaves, the data from before is in $saved"
  fi
  stop "$release did not start and $previous did not come back either: THE SITE IS DOWN. Data from before: $saved"
fi
stop "$release did not start"
