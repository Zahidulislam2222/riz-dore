#!/usr/bin/env bash
# Put a backup back. The present data is replaced. Usage: restore.sh FILE --replace-data [--without-backup]
# --without-backup is only for a database that is too broken to copy.
. "$(dirname "$0")/lib.sh"
file="${1:-}"; [ -f "$file" ] || stop "usage: restore.sh FILE --replace-data"
[ "${2:-}" = "--replace-data" ] || stop "this replaces all present orders and settings; add --replace-data to go on"
release="$(current_release)"; [ -n "$release" ] || stop "install a release first"
key="$(setting BACKUP_ENCRYPTION_KEY)"
mkdir -p "$RD_BACKUPS"
work="$(mktemp -d "$RD_BACKUPS/.restore.XXXXXX")"; trap 'rm -rf "$work"' EXIT
gpg --batch --quiet --decrypt --pinentry-mode loopback --passphrase-fd 3 "$file" 3<<<"$key" | tar -C "$work" -xzf -
(cd "$work" && sha256sum --quiet -c SHA256SUMS) || stop "the backup is damaged"

# Try the file in a spare database first. A bad file must not cost the present data.
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "DROP DATABASE IF EXISTS \`${DB_NAME}_try\`; CREATE DATABASE \`${DB_NAME}_try\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"'
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot "${DB_NAME}_try"' < "$work/database.sql" || stop "the backup does not load; nothing was changed"
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "DROP DATABASE \`${DB_NAME}_try\`"'
saved=""
if [ "${3:-}" != "--without-backup" ]; then
  saved="$(bash "$(dirname "$0")/backup.sh" before-restore | tail -n 1)" || stop "the present data could not be saved first; nothing was changed"
  echo "Present data saved: $saved"
fi

trap 'echo "The restore stopped half-way. The data from before is in: ${saved:-nowhere, no copy was made}" >&2; rm -rf "$work"' ERR
site "$release" stop web jobs
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "DROP DATABASE \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"'
site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot "$DB_NAME"' < "$work/database.sql"
site "$release" run --rm -T --no-deps --user 0:0 setup sh -c 'find wp-content/uploads -mindepth 1 -delete; tar -C wp-content -xf - && chown -R 33:33 wp-content/uploads' < "$work/uploads.tar"
# Update the tables to this release, then keep the promise on personal data before anyone can visit.
site "$release" run --rm -T setup
site "$release" run --rm -T --no-deps setup wp rizdore privacy
site "$release" up -d --wait
trap - ERR
# The old database remembers an old backup time; the copy above is newer.
[ -z "$saved" ] || site "$release" exec -T --user 33:33 web wp option update rd_backup_seen "$(date +%s)" --quiet --autoload=no
echo "Restored from $(basename "$file"), written by release $(cat "$work/release")."
