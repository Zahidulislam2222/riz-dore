#!/usr/bin/env bash
# One encrypted file with the database, the pictures and the users' rights. Usage: backup.sh [label]
. "$(dirname "$0")/lib.sh"
release="$(current_release)"; [ -n "$release" ] || stop "no release is running"
key="$(setting BACKUP_ENCRYPTION_KEY)"; [ "${#key}" -ge 32 ] || stop "BACKUP_ENCRYPTION_KEY needs 32 characters or more"
keep="$(setting BACKUP_KEEP_DAYS)"; [[ "$keep" =~ ^[0-9]+$ ]] || stop "BACKUP_KEEP_DAYS must be a number"
mkdir -p "$RD_BACKUPS"
work="$(mktemp -d "$RD_BACKUPS/.work.XXXXXX")"; trap 'rm -rf "$work"' EXIT
name="riz-dore-$(date -u +%Y%m%dT%H%M%SZ)${1:+-$1}"

site "$release" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb-dump -uroot --single-transaction --routines --triggers --hex-blob "$DB_NAME"' > "$work/database.sql"
tail -n 1 "$work/database.sql" | grep -q "Dump completed" || stop "the database copy is not complete"
# A one-time container, so this also works while the site is stopped.
site "$release" run --rm -T --no-deps setup tar -C /usr/src/wordpress/wp-content -cf - --exclude=uploads/wc-logs uploads > "$work/uploads.tar"
echo "$release" > "$work/release"
(cd "$work" && sha256sum database.sql uploads.tar release > SHA256SUMS)
tar -C "$work" -czf - database.sql uploads.tar release SHA256SUMS |
  gpg --batch --yes --quiet --symmetric --cipher-algo AES256 --pinentry-mode loopback --passphrase-fd 3 -o "$RD_BACKUPS/$name.part" 3<<<"$key"
mv "$RD_BACKUPS/$name.part" "$RD_BACKUPS/$name.tar.gz.gpg"

# Old copies go only after a good new one exists. Half a day less, because the nightly copy is not made at the same second.
minutes=$((keep * 1440 - 720))
find "$RD_BACKUPS" -maxdepth 1 -name 'riz-dore-*.tar.gz.gpg' -mmin "+$minutes" -delete
target="$(setting BACKUP_TARGET)"
if [ -n "$target" ]; then
  # user@computer:/folder
  scp -q -B "$RD_BACKUPS/$name.tar.gz.gpg" "$target/" || stop "saved here, but the copy to the other place failed"
  ssh -o BatchMode=yes "${target%%:*}" "find '${target#*:}' -maxdepth 1 -name 'riz-dore-*.tar.gz.gpg' -mmin +$minutes -delete" || stop "copied, but old copies in the other place were not deleted"
fi
site "$release" run --rm -T --no-deps setup wp option update rd_backup_seen "$(date +%s)" --quiet --autoload=no
echo "$RD_BACKUPS/$name.tar.gz.gpg"
