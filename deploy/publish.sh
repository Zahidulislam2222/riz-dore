#!/usr/bin/env bash
# Put a built release live, without the root password. Usage: bash deploy/publish.sh RELEASE
# Needs once: deploy/server/allow-updates.sh on the server, and .local/server.env on this PC with
#   DEPLOY_TO=user@server   DEPLOY_KEY=/path/to/key   DEPLOY_KNOWN_HOSTS=/path/to/known_hosts
set -euo pipefail
cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1
stop() { echo "STOPPED: $*" >&2; exit 1; }
release="${1:-}"; image="riz-dore:$release"; commit="${release##*-}"
settings="${SERVER_ENV:-.local/server.env}"; [ -f "$settings" ] || stop "$settings is missing"
setting() { sed -n "s/^$1=//p" "$settings" | tail -n 1 | tr -d '\r'; }
server() {
  ssh -i "$(setting DEPLOY_KEY)" -o UserKnownHostsFile="$(setting DEPLOY_KNOWN_HOSTS)" -o StrictHostKeyChecking=yes \
    -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=20 "$(setting DEPLOY_TO)" "sudo -n /usr/local/sbin/riz-dore-release $*"
}
folders=(config content wp-content/themes/riz-dore wp-content/plugins/riz-dore-ordering)
[ -f ".local/releases/$release/SHA256SUMS" ] || stop "build it first: bash deploy/build.sh"
docker image inspect "$image" > /dev/null || stop "the image $image is not on this PC"
git fetch -q origin main && git merge-base --is-ancestor "$commit" origin/main || stop "$commit is not in main on GitHub yet"

# An unhealthy site must not stop the release that repairs it: the server decides what it accepts.
status="$(server status)" || true; echo "$status"
base="$(sed -n 's/^base: //p' <<< "$status")"; [ -n "$base" ] || stop "the server did not name its base"
# These parts belong to root on the server. When they change, an owner installs the release as root.
git diff --quiet "${base##*-}" "$commit" -- docker deploy/compose.live.yaml deploy/{lib,install,rollback,backup,restore}.sh deploy/riz-dore.caddy deploy/riz-dore-backup.{service,timer} ||
  stop "the image recipe or the server scripts changed since $base: the owner installs this one"

grep -q "^command: $(tr -d '\r' < deploy/server/riz-dore-release | sha256sum | cut -d' ' -f1)$" <<< "$status" ||
  echo "NOTE: riz-dore-release on the server is not the one here. The owner can renew it with allow-updates.sh."

work="$(mktemp -d)"; trap 'rm -rf "$work"' EXIT
# Out of the image that was tested, so exactly those files go live.
docker run --rm --entrypoint tar "$image" -cf - -C /usr/src/riz-dore "${folders[@]:0:2}" -C /usr/src/wordpress "${folders[@]:2}" | gzip -9n > "$work/files.tgz"
docker run --rm --entrypoint sh "$image" -c "cd /usr/src/riz-dore && find ${folders[*]:0:2} -type f -exec sha256sum {} + && cd /usr/src/wordpress && find wp-content/themes ${folders[3]} -type f -exec sha256sum {} +" | LC_ALL=C sort -k2 > "$work/here"
if grep -qx "live: $release" <<< "$status"; then echo "$release is live already; comparing only."
else server install "$release" "$(sha256sum < "$work/files.tgz" | cut -d' ' -f1)" < "$work/files.tgz"; fi
server files > "$work/there"
diff "$work/here" "$work/there" || stop "the files on the server differ from the built ones"
echo "All $(wc -l < "$work/here") files on the server are equal to the built ones."
server status
