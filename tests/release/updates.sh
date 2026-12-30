#!/usr/bin/env bash
# Tries the password-free updates on a throw-away Ubuntu server inside Docker, with a real release.
# Usage: updates.sh RELEASE_FOLDER    (KEEP=1 leaves the server running)
set -euo pipefail
cd "$(dirname "$0")/../.."
export MSYS_NO_PATHCONV=1
folder="$(cd "$1" && { pwd -W 2>/dev/null || pwd; })"; name="${NAME:-riz-dore-updates-test}"
here="$(pwd -W 2>/dev/null || pwd)"; out=".local/updates-test"; mkdir -p "$out"
bash deploy/server/make.sh "$1" "$out/setup.sh"
docker build -q -t "$name" - > /dev/null <<'DOCKER'
FROM ubuntu:24.04
RUN apt-get update -q && DEBIAN_FRONTEND=noninteractive apt-get install -qy --no-install-recommends docker.io docker-compose-v2 docker-buildx sudo python3 gnupg curl iptables ca-certificates openssl openssh-server >/dev/null && useradd -m deploy && rm -rf /var/lib/docker
VOLUME /var/lib/docker
DOCKER
clean() { docker rm -fv "$name" > /dev/null 2>&1 || true; }
clean; [ "${KEEP:-}" = 1 ] || trap clean EXIT
docker run -d --privileged --name "$name" -v "$folder:/release/$(basename "$1"):ro" -v "$here:/project:ro" "$name" sleep infinity > /dev/null
docker exec "$name" bash /project/tests/release/updates-inside.sh "$(basename "$1")"
