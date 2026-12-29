#!/usr/bin/env bash
# Tries every live script in production mode with a throw-away site.
# Usage: rehearse.sh RELEASE_FOLDER ENV_FILE [OLDER_RELEASE_FOLDER]
# ENV_FILE is copied; COMPOSE_NAME must end in -rehearsal. With an older release, the upgrade from it is tried first.
set -euo pipefail
source_folder="$1"; env_file="$2"; older_folder="${3:-}"
export RD_HOME="${RD_HOME:-$(mktemp -d)}"
grep -q '^COMPOSE_NAME=.*-rehearsal$' "$env_file" || { echo "COMPOSE_NAME must end in -rehearsal" >&2; exit 1; }
mkdir -p "$RD_HOME/releases" "$RD_HOME/shared"
[ "$env_file" -ef "$RD_HOME/shared/.env" ] || cp "$env_file" "$RD_HOME/shared/.env"
one="$(basename "$source_folder")"; two="$one-second"; broken="$one-broken"
[ "$source_folder" -ef "$RD_HOME/releases/$one" ] || cp -r "$source_folder" "$RD_HOME/releases/"
. "$RD_HOME/releases/$one/lib.sh"

say() { echo; echo "== $*"; }
must() { "$@" || { echo "FAILED: $*" >&2; exit 1; }; }
wp() { site "$(current_release)" run --rm -T --no-deps setup wp "$@" 2>/dev/null | tr -d '\r'; }
healthy() { site "$(current_release)" exec -T web curl -fsS http://localhost/wp-json/rd/v1/health >/dev/null; }
clean() { site "$one" down -v --remove-orphans >/dev/null 2>&1 || true; docker image rm "riz-dore:$two" "riz-dore:$broken" >/dev/null 2>&1 || true; }
[ "${KEEP:-}" = 1 ] || trap clean EXIT

# Another release from the first one, with one changed line.
make_release() {
  local folder="$RD_HOME/releases/$1"
  rm -rf "$folder"; cp -r "$RD_HOME/releases/$one" "$folder"
  printf 'FROM riz-dore:%s\nRUN %s\n' "$one" "$2" | docker build -q -t "riz-dore:$1" - >/dev/null
  docker save "riz-dore:$1" | gzip -1 > "$folder/image.tar.gz"
  (cd "$folder" && rm SHA256SUMS && sums="$(sha256sum -- *)" && echo "$sums" > SHA256SUMS)
}

if [ -n "$older_folder" ]; then
  older="$(basename "$older_folder")"
  [ "$older_folder" -ef "$RD_HOME/releases/$older" ] || cp -r "$older_folder" "$RD_HOME/releases/"
  say "the older release, with an order and a price the owner changed"
  # Releases before 30 December 2026 did not do this themselves.
  chmod 755 "$RD_HOME/releases/$older/init-db.sh"
  must bash "$RD_HOME/releases/$older/install.sh"
  before="$(wp eval '$order = wc_create_order(); $order->set_billing_email( "person@example.com" ); $order->set_status( "processing" ); $order->save(); $dish = wc_get_products( array( "limit" => 1, "orderby" => "ID", "order" => "ASC" ) )[0]; $dish->set_regular_price( "19.87" ); $dish->save(); echo $order->get_id() . " " . $dish->get_id();')"
  read -r before_order before_dish <<< "$before"
  must test "$before_dish" -gt 0
fi

say "install"
must bash "$RD_HOME/releases/$one/install.sh"
must healthy
if [ -n "$older_folder" ]; then
  must test "$(wp eval "echo wc_get_order( $before_order ) ? 1 : 0;")" = 1
  must test "$(wp eval "echo wc_get_product( $before_dish )->get_regular_price();")" = 19.87
  echo "the order and the owner's price are still there"
fi

say "sign-in, tracking and panel"
answer() { site "$one" exec -T web curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "Host: $(setting SITE_URL | sed 's#^[a-z]*://##')" "http://localhost$1"; }
for page in /compte/ /en/account/ /suivi/ /en/track/; do
  [ "$(answer "$page")" = "200 " ] || { echo "FAILED: $page answers $(answer "$page")" >&2; exit 1; }
done
case "$(answer /gestion/)" in 30?*compte*) echo "a stranger is sent to the sign-in page" ;; *) echo "FAILED: /gestion/ answers $(answer /gestion/)" >&2; exit 1 ;; esac
order() { wp eval "\$order = wc_create_order(); \$order->set_billing_email( 'person@example.com' ); \$order->set_date_created( time() - DAY_IN_SECONDS * $1 ); \$order->set_status( 'processing' ); \$order->save(); echo \$order->get_id();"; }
kept="$(order 0)"; old="$(order 40)"
must test "$kept" -gt 0
must test "$old" -gt "$kept"

say "page cache"
page() { site "$one" exec -T web curl -s -o /dev/null -D - -H "Host: $(setting SITE_URL | sed 's#^[a-z]*://##')" "$@" http://localhost/menu/; }
page >/dev/null
if ! page | grep -qi '^x-rd-page'; then echo "FAILED: the second visit was not served from the cache" >&2; exit 1; fi
if page -H 'Cookie: woocommerce_cart_hash=1' | grep -qi '^x-rd-page'; then echo "FAILED: a visitor with a cart got a cached page" >&2; exit 1; fi

say "a change in the panel reaches visitors at once"
shown() { site "$one" exec -T web curl -s -H "Host: $(setting SITE_URL | sed 's#^[a-z]*://##')" http://localhost/en/menu/; }
shown >/dev/null
must site "$one" exec -T -u 33:33 web wp --path=/usr/src/wordpress eval '$dish = wc_get_products( array( "limit" => 1, "orderby" => "ID", "order" => "DESC" ) )[0]; $dish->set_regular_price( "17.23" ); $dish->save();' >/dev/null 2>&1
if ! shown | grep -q '17\.23'; then echo "FAILED: a visitor still sees the old price" >&2; exit 1; fi

say "backup"
file="$(bash "$RD_HOME/releases/$one/backup.sh" rehearsal | tail -n 1)"
must test -s "$file"
if tar -tzf "$file" >/dev/null 2>&1; then echo "FAILED: the backup is readable without its key" >&2; exit 1; fi
must test "$(wp eval 'echo time() - (int) get_option( "rd_backup_seen" ) < 300 ? 1 : 0;')" = 1

say "a backup that does not load changes nothing"
bad="$(mktemp -d "$RD_HOME/bad.XXXXXX")"
echo "THIS IS NOT SQL;" > "$bad/database.sql"; tar -C "$bad" -cf "$bad/uploads.tar" --files-from /dev/null; echo "$one" > "$bad/release"
(cd "$bad" && sha256sum database.sql uploads.tar release > SHA256SUMS)
tar -C "$bad" -czf - database.sql uploads.tar release SHA256SUMS | gpg --batch --yes --quiet --symmetric --cipher-algo AES256 --pinentry-mode loopback --passphrase-fd 3 -o "$RD_HOME/bad.gpg" 3<<<"$(setting BACKUP_ENCRYPTION_KEY)"
rm -r "$bad"
if bash "$RD_HOME/releases/$one/restore.sh" "$RD_HOME/bad.gpg" --replace-data; then echo "FAILED: a bad backup was accepted" >&2; exit 1; fi
must healthy
must test "$(wp eval "echo wc_get_order( $kept ) ? 1 : 0;")" = 1

say "damage: orders and pictures are gone"
wp eval 'foreach ( wc_get_orders( array( "limit" => -1 ) ) as $order ) { $order->delete( true ); }'
site "$one" exec -T web sh -c 'rm -rf /usr/src/wordpress/wp-content/uploads/*'
must test "$(wp eval 'echo count( wc_get_orders( array( "limit" => -1 ) ) );')" = 0

say "restore"
start="$(date +%s)"
must bash "$RD_HOME/releases/$one/restore.sh" "$file" --replace-data
echo "took $(( $(date +%s) - start )) seconds"
must compgen -G "$RD_HOME/backups/riz-dore-*-before-restore.tar.gz.gpg" >/dev/null
must healthy
must test "$(wp eval "echo wc_get_order( $kept ) ? 1 : 0;")" = 1
echo "the new order is back"
must test "$(wp eval "echo wc_get_order( $old ) ? 1 : 0;")" = 0
echo "the order of 40 days ago was deleted again before opening"
must site "$one" exec -T web sh -c 'test "$(find /usr/src/wordpress/wp-content/uploads -name "*.webp" | wc -l)" -gt 10'

say "a broken release goes back by itself"
make_release "$broken" "printf '#!/bin/sh\nexit 1\n' > /usr/local/bin/setup.sh"
if bash "$RD_HOME/releases/$broken/install.sh"; then echo "FAILED: a broken release was accepted" >&2; exit 1; fi
must test "$(current_release)" = "$one"
must healthy

say "a good release, then rollback"
make_release "$two" "true > /second"
must bash "$RD_HOME/releases/$two/install.sh"
must site "$two" exec -T web test -e /second
must bash "$RD_HOME/releases/$two/rollback.sh"
must healthy
if site "$one" exec -T web test -e /second; then echo "FAILED: the second release still runs" >&2; exit 1; fi
must test "$(wp eval "echo wc_get_order( $kept ) ? 1 : 0;")" = 1
say "all steps passed"
