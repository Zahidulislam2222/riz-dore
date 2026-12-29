#!/usr/bin/env bash
# Put a backup back. The present data is replaced. Usage: restore.sh FILE --replace-data
. "$(dirname "$0")/lib.sh"
file="${1:-}"; [ -f "$file" ] || stop "usage: restore.sh FILE --replace-data"
[ "${2:-}" = "--replace-data" ] || stop "this replaces all present orders and settings; add --replace-data to go on"
release="$(current_release)"; [ -n "$release" ] || stop "install a release first"
key="$(setting BACKUP_ENCRYPTION_KEY)"
mkdir -p "$RD_BACKUPS"
work="$(mktemp -d "$RD_BACKUPS/.restore.XXXXXX")"; trap 'rm -rf "$work"' EXIT
gpg --batch --quiet --decrypt --pinentry-mode loopback --passphrase-fd 3 "$file" 3<<<"$key" | tar -C "$work" -xzf -
(cd "$work" && sha256sum --quiet -c SHA256SUMS) || stop "the backup is damaged"

site "$release" stop web jobs
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "DROP DATABASE \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"'
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot "$DB_NAME"' < "$work/database.sql"
site "$release" run --rm -T --no-deps --user 0:0 setup sh -c 'find wp-content/uploads -mindepth 1 -delete; tar -C wp-content -xf - && chown -R 33:33 wp-content/uploads' < "$work/uploads.tar"
# Update the tables to this release, then keep the promise on personal data before anyone can visit.
site "$release" run --rm -T setup
site "$release" run --rm -T --no-deps setup wp rizdore privacy
site "$release" up -d --wait
echo "Restored from $(basename "$file"), written by release $(cat "$work/release")."
