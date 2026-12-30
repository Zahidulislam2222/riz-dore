#!/usr/bin/env bash
# Runs inside the throw-away server of updates.sh. Never on a real server.
set -euo pipefail
[ -d /release ] && [ -f /.dockerenv ] || { echo "only inside updates.sh" >&2; exit 1; }
base="$1"; S=/srv/apps/riz-dore; C=/usr/local/sbin/riz-dore-release; n=0
say() { echo; echo "== $*"; }
ok() { n=$((n + 1)); echo "ok $n: $*"; }
bad() { echo "FAILED: $*" >&2; tail -n 30 /var/log/riz-dore-release.log >&2 || true; exit 1; }
as() { runuser -u deploy -- sudo -n "$C" "$@"; }
served() { curl -s -H "Host: rd.test" -H 'X-Forwarded-Proto: https' "http://127.0.0.1:18138$1"; }
code() { curl -s -o /dev/null -w '%{http_code}' -H "Host: rd.test" -H 'X-Forwarded-Proto: https' "http://127.0.0.1:18138$1"; }
shows() { grep -q "$1" <<< "$(served /en/menu/)"; }   # no pipe: grep would stop curl too early
state() { cat "$S/current" "$S/previous" 2>/dev/null; docker ps -q | sort; ls -A "$S/releases" /srv/apps; }
refused() { # $1 = what, $2 = words expected in the answer, rest = command; nothing may change
  local what="$1" words="$2" before answer; shift 2; before="$(state)"
  if answer="$("$@" 2>&1)"; then bad "$what was accepted"; fi
  grep -qi -- "$words" <<< "$answer" || bad "$what: other answer: $answer"
  [ "$before" = "$(state)" ] || bad "$what changed something"
  ok "refused: $what"
}
send() { as install "$1" "${3:-$(sha256sum < "$2" | cut -d' ' -f1)}" < "$2"; }

say "server"
mkdir -p /sys/fs/cgroup/init; xargs -rn1 < /sys/fs/cgroup/cgroup.procs > /sys/fs/cgroup/init/cgroup.procs 2>/dev/null || true
sed -e 's/ / +/g' -e 's/^/+/' < /sys/fs/cgroup/cgroup.controllers > /sys/fs/cgroup/cgroup.subtree_control || true
dockerd > /var/log/dockerd.log 2>&1 &
for _ in $(seq 60); do docker info > /dev/null 2>&1 && break; sleep 1; done
docker info --format 'Docker {{.ServerVersion}}'
install -d -m 1770 -o root -g deploy /srv/apps; umask 077; mkdir -p "$S/releases" "$S/shared"
cp -r "/release/$base" "$S/releases/"
r() { openssl rand -hex 24; }
sed -e 's/\r$//' -e "s/=change-me$/=@/" /project/.env.example | while read -r line; do echo "${line/=@/=$(r)}"; done > "$S/shared/.env"
sed -i -e 's#^SITE_URL=.*#SITE_URL=https://rd.test#' -e "s#^BACKUP_ENCRYPTION_KEY=.*#BACKUP_ENCRYPTION_KEY=$(r)#" "$S/shared/.env"
bash "$S/releases/$base/install.sh" > /var/log/first.log 2>&1 || { tail -n 40 /var/log/first.log; bad "the first installation"; }
[ "$(code /en/menu/)" = 200 ] && ok "the present release runs" || bad "the menu answers $(code /en/menu/)"

say "before the permission"
if runuser -u deploy -- sudo -n "$C" status > /dev/null 2>&1; then bad "deploy may do it already"; fi
ok "deploy may do nothing"

say "the owner's one command"
ids="$(docker ps -q | sort)"
sed 's/^deploy ALL=.*/deploy ALL=((root/' /project/.local/updates-test/setup.sh > /tmp/broken-rule.sh
if bash /tmp/broken-rule.sh > /tmp/answer 2>&1; then bad "a wrong permission was accepted"; fi
[ ! -e "$C" ] && [ ! -e /etc/sudoers.d/riz-dore-release ] || bad "a stopped setup left something"
ok "a wrong permission changes nothing"
head -c 9000 /project/.local/updates-test/setup.sh | bash -s > /dev/null 2>&1 || true
[ ! -e "$C" ] && ok "a cut connection changes nothing" || bad "half a setup did something"
bash -s < /project/.local/updates-test/setup.sh || bad "setup"
[ "$ids" = "$(docker ps -q | sort)" ] && ok "no container was touched" || bad "containers changed"
bash -s < /project/.local/updates-test/setup.sh > /dev/null && ok "it can run twice" || bad "second setup"

exec 8>/run/riz-dore-release.lock; flock 8
if bash -s < /project/.local/updates-test/setup.sh > /dev/null 2>&1; then bad "a setup without a check at the end passed"; fi
exec 8>&-
as status > /dev/null && [ -e "$S/update-base" ] && ok "a stopped second setup keeps the permission from before" || bad "the permission is gone"

say "what deploy may and may not do"
grep -q '"ok"' <<< "$(as status)" && ok "status answers" || bad "status"
for other in "cat /etc/shadow" "bash" "docker ps" "$C status extra" "$C" "$C shell" "rm $C"; do
  # shellcheck disable=SC2086
  if runuser -u deploy -- sudo -n $other > /dev/null 2>&1; then bad "deploy may run: $other"; fi
done; ok "nothing else is allowed"
if runuser -u deploy -- docker ps > /dev/null 2>&1 || runuser -u deploy -- ls "$S" > /dev/null 2>&1; then bad "deploy sees too much"; fi; ok "no Docker and no look into the site's folder"
refused "own settings from outside" "sudo" runuser -u deploy -- sudo -n RD_HOME=/tmp RELEASE=x "$C" status

say "a good update"
W=/tmp/files; mkdir "$W"; docker run --rm --entrypoint tar "riz-dore:$base" -cf - -C /usr/src/riz-dore config content -C /usr/src/wordpress wp-content/themes/riz-dore wp-content/plugins/riz-dore-ordering | tar -C "$W" -xf - --no-same-owner
chmod -R a+rX "$W"
pack() { tar -C "${2:-$W}" -czf "$1" config content wp-content; chmod 644 "$1"; }
order="$(docker exec -u 33 riz-dore-web-1 wp --path=/usr/src/wordpress eval '$o = wc_create_order(); $o->set_status( "processing" ); $o->save(); echo $o->get_id();' 2>/dev/null)"
sed -i 's/<footer/<!-- update-one --><footer/' "$W/wp-content/themes/riz-dore/footer.php"
mkdir "$W/wp-content/themes/other"; echo x > "$W/wp-content/themes/other/x.php"
pack /tmp/other-theme.tgz; rm -r "$W/wp-content/themes/other"; pack /tmp/one.tgz
one=20270101-0101-aaaaaaa; two=20270101-0202-bbbbbbb; three=20270101-0303-ccccccc
refused "a file outside our theme" "plain set" send "$one" /tmp/other-theme.tgz
send "$one" /tmp/one.tgz || bad "the good update"
shows update-one && ok "visitors see the update" || bad "the update is not visible"
[ "$(docker exec -u 33 riz-dore-web-1 wp --path=/usr/src/wordpress eval "echo wc_get_order( $order )->get_status();" 2>/dev/null)" = processing ] && ok "the order is still there" || bad "the order is gone"
compgen -G "$S/backups/*before-$one*" > /dev/null && ok "the data was saved first" || bad "no copy of the data"
as files > /tmp/there
(cd "$W" && find config content wp-content -type f -exec sha256sum {} +) | LC_ALL=C sort -k2 | diff - /tmp/there > /dev/null && ok "all $(wc -l < /tmp/there) files are equal" || bad "files differ"
[ "$(docker inspect riz-dore-web-1 --format '{{.HostConfig.Memory}} {{json .HostConfig.SecurityOpt}}')" = '1073741824 ["no-new-privileges:true"]' ] && ok "limits and protection stay" || bad "limits changed"

say "attacks"
evil() { python3 - "$1" "$2" <<'PY'
import io, sys, tarfile
kind, out = sys.argv[1:]
with tarfile.open("/tmp/one.tgz") as old, tarfile.open(out, "w:gz") as new:
    for m in old:
        if kind == "missing" and m.name.endswith("style.css"):
            continue
        new.addfile(m, old.extractfile(m) if m.isreg() else None)
    def add(name, data=b"x", **more):
        t = tarfile.TarInfo(name); t.size = len(data)
        for k, v in more.items(): setattr(t, k, v)
        new.addfile(t, io.BytesIO(data))
    T = "wp-content/themes/riz-dore/"
    if kind == "up": add(T + "../../../../../../etc/cron.d/x")
    if kind == "absolute": add("/etc/cron.d/x")
    if kind == "hidden": add(T + ".htaccess")
    if kind == "recipe": add("Dockerfile")
    if kind == "script": add("install.sh")
    if kind == "newline": add(T + "a\nb.php")
    if kind == "link": add(T + "x.php", b"", type=tarfile.SYMTYPE, linkname="/srv/apps/riz-dore/shared/.env")
    if kind == "hardlink": add(T + "x.php", b"", type=tarfile.LNKTYPE, linkname="/etc/shadow")
    if kind == "device": add(T + "x.php", b"", type=tarfile.BLKTYPE, devmajor=8)
    if kind == "twice": add("content/ui.json", b"{}")
    if kind == "bomb": add("content/big.json", b"0" * 210_000_000)
PY
chmod 644 "$2"; }
for kind in up absolute hidden recipe script newline link hardlink device twice bomb missing; do
  evil "$kind" /tmp/evil.tgz; refused "upload: $kind" "plain set" send "$two" /tmp/evil.tgz
done
head -c 61000000 /dev/urandom > /tmp/large; chmod 644 /tmp/large
refused "a too large upload" "too large" send "$two" /tmp/large
refused "another file than announced" "not the one" send "$two" /tmp/one.tgz "$(printf '0%.0s' $(seq 64))"
refused "a cut upload" "not the one" bash -c "head -c 5000 /tmp/one.tgz | runuser -u deploy -- sudo -n $C install $two $(sha256sum < /tmp/one.tgz | cut -d' ' -f1)"
refused "the same name again" "already" send "$one" /tmp/one.tgz
for id in ../../etc "$two/../x" "20270101-0202-bbbbbbb;id" "" latest; do refused "name '$id'" "release name" send "$id" /tmp/one.tgz; done
exec 8>/run/riz-dore-release.lock; flock 8; refused "two updates at once" "another update" as status; exec 8>&-
echo "20270101-0909-9999999 sha256:0" > /tmp/base; cp -p "$S/update-base" /tmp/kept-base; cp -r "$S/releases/$base" "$S/releases/20270101-0909-9999999"; cat /tmp/base > "$S/update-base"
refused "another base than the owner's" "base" send "$two" /tmp/one.tgz
cat /tmp/kept-base > "$S/update-base"; rm -r "$S/releases/20270101-0909-9999999"
mv "$S/releases/$one" "$S/releases/kept"; ln -s "$S/releases/kept" "$S/releases/$one"; refused "a link instead of a release" "folder of root" as status; rm "$S/releases/$one"; mv "$S/releases/kept" "$S/releases/$one"
[ ! -e /etc/cron.d/x ] && ok "nothing landed outside" || bad "a file landed in /etc"

say "a broken update"
cp -r "$W" /tmp/broken; echo '<?php this is not php' > /tmp/broken/wp-content/plugins/riz-dore-ordering/riz-dore-ordering.php; pack /tmp/broken.tgz /tmp/broken
if send "$two" /tmp/broken.tgz > /tmp/answer 2>&1; then bad "a broken update was accepted"; fi
grep -q "$one runs again" /tmp/answer && shows update-one && ok "it went back by itself" || { cat /tmp/answer; bad "it did not come back"; }
[ "$(cat "$S/current" "$S/previous" | tr '\n' ' ')" = "$one $base " ] && [ ! -e "$S/releases/$two" ] && ok "nothing is left of it" || bad "leftovers"

say "an update that hangs"
cp "$C" /tmp/kept-command; sed -i 's/^JOB_SECONDS=600.*/JOB_SECONDS=75/' "$C"
cp -r "$W" /tmp/hangs; sed -i '0,/^declare( strict_types=1 );/s//&\nif ( "cli" === PHP_SAPI ) { sleep( 9999 ); }/' /tmp/hangs/wp-content/plugins/riz-dore-ordering/riz-dore-ordering.php
grep -q 9999 /tmp/hangs/wp-content/plugins/riz-dore-ordering/riz-dore-ordering.php || bad "the hanging update does not hang"; pack /tmp/hangs.tgz /tmp/hangs
if send "$two" /tmp/hangs.tgz > /tmp/answer 2>&1; then bad "a hanging update was accepted"; fi
grep -q "$one runs again" /tmp/answer && shows update-one && ok "it was stopped and the site came back" || { cat /tmp/answer; bad "it did not come back"; }
cat /tmp/kept-command > "$C"
[ ! -e "$S/releases/$two" ] && as status > /dev/null && ok "nothing is left of it and nothing is locked" || bad "leftovers"
mkdir -m 755 "$S/releases/$two"; echo "$base" > "$S/releases/$two/base"; chmod 755 "$S/releases/$two"   # as after a power cut; the next update uses this name

say "a data copy that hangs"
printf '#!/bin/sh\nsleep 9999\n' > /usr/local/bin/scp; chmod 755 /usr/local/bin/scp
sed -i -e 's/^JOB_SECONDS=600.*/JOB_SECONDS=60/' "$C"; sed -i 's/^BACKUP_TARGET=.*/BACKUP_TARGET=nobody@nowhere:\/x/' "$S/shared/.env"
mkdir -p "$S/releases/.new.old" "$S/backups/.work.old"; echo data > "$S/backups/.work.old/database.sql"
send "$three" /tmp/one.tgz > /tmp/answer 2>&1 & client=$!
seen=; for _ in $(seq 80); do for f in "$S"/backups/.work.*/uploads.tar; do [ -e "$f" ] && seen=1; done; kill -0 "$client" 2>/dev/null || break; sleep 1; done
if wait "$client"; then bad "an update without a finished copy was accepted"; fi
[ "$seen" = 1 ] || bad "the copy never hung, so this proves nothing"
grep -q "$one runs again" /tmp/answer && shows update-one && ok "it was stopped, the site kept running" || { cat /tmp/answer; bad "the site did not keep running"; }
[ -z "$(find "$S/backups" "$S/releases" -maxdepth 1 \( -name '.work.*' -o -name '.new.*' -o -name '*.part' \))" ] && ok "no unencrypted copy and no half folder stays" || bad "$(ls -A "$S/backups" "$S/releases")"
rm /usr/local/bin/scp; sed -i 's/^BACKUP_TARGET=.*/BACKUP_TARGET=/' "$S/shared/.env"; cat /tmp/kept-command > "$C"

say "a lost connection"
sed -i 's/update-one/update-two/' "$W/wp-content/themes/riz-dore/footer.php"; pack /tmp/two.tgz
send "$two" /tmp/two.tgz > /tmp/answer 2>&1 & client=$!
for _ in $(seq 60); do grep -q "install $one -> $two" /var/log/riz-dore-release.log && break; sleep 1; done; sleep 3
pkill -HUP -f "riz-dore-release install $two" || true; sleep 1; pkill -9 -f "^sudo -n $C install" || true; wait "$client" 2>/dev/null || true
for _ in $(seq 90); do [ "$(cat "$S/current")" = "$two" ] && break; sleep 2; done; sleep 2
as status > /tmp/answer 2>&1 && grep -q "live: $two" /tmp/answer && shows update-two && ok "the update finished without us" || { cat /tmp/answer; bad "a lost connection broke the update"; }

say "back, forward, repair"
docker image rm -f "riz-dore:$one" > /dev/null
as back && shows update-one && ok "back, also when a clean-up removed the image" || bad "back"
as back && shows update-two && ok "forward again" || bad "forward"
docker rm -f riz-dore-web-1 > /dev/null; if as status > /dev/null 2>&1; then bad "status is happy without a site"; fi
as repair && as status > /dev/null && ok "repair" || bad "repair"

say "the base image is gone"
docker image rm -f "riz-dore:$base" > /dev/null; sed -i 's/update-two/update-three/' "$W/wp-content/themes/riz-dore/footer.php"; pack /tmp/three.tgz
send "$three" /tmp/three.tgz && shows update-three && ok "it came back from its own file" || bad "without the base image"

say "nightly copy still works"
bash "$S/releases/$(cat "$S/current")/backup.sh" nightly > /dev/null 2>&1 && ok "copy made" || bad "nightly copy"
if grep -qF -f <(sed -nE 's/^[A-Z_]*(PASSWORD|KEY|SALT)=(.{20,})/\2/p' "$S/shared/.env") /var/log/riz-dore-release.log; then bad "a password is in the log"; fi; ok "no password in the log"
echo; echo "all $n checks passed"
