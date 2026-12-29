# Shared by install, rollback, backup and restore. Used with ".", never run alone.
# RD_HOME holds releases/, shared/.env, backups/ and the link "current".
set -euo pipefail
umask 077
RD_HOME="${RD_HOME:-/srv/apps/riz-dore}"
RD_ENV="${RD_ENV:-$RD_HOME/shared/.env}"
RD_BACKUPS="${RD_BACKUPS:-$RD_HOME/backups}"

stop() { echo "STOPPED: $*" >&2; exit 1; }

# One value from the .env file, without running the file.
setting() { sed -n "s/^$1=//p" "$RD_ENV" | tail -n 1 | tr -d '\r'; }

# Docker Compose for one release.
site() {
  local release="$1"; shift
  RELEASE="$release" docker compose --env-file "$RD_ENV" -f "$RD_HOME/releases/$release/compose.live.yaml" "$@"
}

current_release() { cat "$RD_HOME/current" 2>/dev/null || true; }

[ -f "$RD_ENV" ] || stop "$RD_ENV is missing"
