#!/usr/bin/env bash
# Build a release folder on this PC. Usage: bash deploy/build.sh   ->   .local/releases/<release>/
set -euo pipefail
cd "$(dirname "$0")/.."
[ -z "$(git status --porcelain)" ] || { echo "Commit first: a release is built from committed files only." >&2; exit 1; }
release="$(git show -s --format=%cd --date=format:%Y%m%d-%H%M HEAD)-$(git rev-parse --short HEAD)"
out=".local/releases/$release"
[ ! -e "$out" ] || { echo "$out exists already." >&2; exit 1; }
(cd frontend && npm ci --silent && npm run -s build)
docker build -q --target release -f docker/Dockerfile -t "riz-dore:$release" .
mkdir -p "$out"
cp deploy/{compose.live.yaml,lib.sh,install.sh,rollback.sh,backup.sh,restore.sh,riz-dore.caddy,riz-dore-backup.service,riz-dore-backup.timer} docker/init-db.sh "$out/"
docker save "riz-dore:$release" | gzip -6 > "$out/image.tar.gz"
(cd "$out" && sums="$(sha256sum -- *)" && echo "$sums" > SHA256SUMS)
echo "$out"
