#!/bin/bash -p
# Owner only, as root. Lets the deploy user update the Riz Doré site without a password, and nothing else.
# deploy/server/make.sh fills in the values between @ signs and puts riz-dore-release inside.
# Changes no container and no other project. Safe to run again, and needed again after an owner installs a new base.
# Undo: rm /etc/sudoers.d/riz-dore-release /usr/local/sbin/riz-dore-release /srv/apps/riz-dore/update-base
set -euo pipefail
main() {
  umask 077
  cd /
  base=@BASE@ site=/srv/apps/riz-dore command=/usr/local/sbin/riz-dore-release rule=/etc/sudoers.d/riz-dore-release saved=
  stop() { echo "STOPPED: $*. Nothing was changed." >&2; exit 1; }
  [ "$(id -u)" = 0 ] || stop "run this as root"
  id deploy > /dev/null 2>&1 || stop "there is no user deploy"
  [ "$(stat -c '%u %a' "$site")" = "0 700" ] && [ ! -L "$site" ] || stop "$site must belong to root only"
  [ "$(cat "$site/current")" = "$base" ] || stop "the live release is $(cat "$site/current"), not $base"
  echo "@SUMS@  $site/releases/$base/SHA256SUMS" | sha256sum --quiet -c || stop "the live release is not the one that was built"
  (cd "$site/releases/$base" && sha256sum --quiet -c SHA256SUMS) || stop "files of the live release were changed"
  image="$(docker image inspect "riz-dore:$base" --format '{{.Id}}')" || stop "the image of $base is missing"
  container="$(docker ps -q --filter label=com.docker.compose.project=riz-dore --filter label=com.docker.compose.service=web)"
  [ -n "$container" ] && [ "$(docker inspect "$container" --format '{{.Image}}')" = "$image" ] || stop "the site does not run $base"

  work="$(mktemp -d)"; mkdir "$work/old"
  finish() {  # until everything passed, put back what was there before
    if [ "$saved" = 1 ]; then
      for file in "$command" "$site/update-base" "$rule"; do
        if [ -e "$work/old/${file//\//_}" ]; then cp -p "$work/old/${file//\//_}" "$file"; else rm -f "$file"; fi
      done
    fi
    rm -rf "$work"
  }
  trap finish EXIT; trap 'exit 1' HUP INT TERM PIPE
  cat > "$work/command" <<'RIZ_DORE_COMMAND'
@COMMAND@
RIZ_DORE_COMMAND
  echo "@COMMAND_SHA@  $work/command" | sha256sum --quiet -c || stop "the command did not arrive complete"
  cat > "$work/rule" <<'RIZ_DORE_RULE'
Defaults!/usr/local/sbin/riz-dore-release env_reset, secure_path="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
deploy ALL=(root) NOPASSWD: /usr/local/sbin/riz-dore-release status, /usr/local/sbin/riz-dore-release files, /usr/local/sbin/riz-dore-release install *, /usr/local/sbin/riz-dore-release back, /usr/local/sbin/riz-dore-release repair
RIZ_DORE_RULE
  visudo -cqf "$work/rule" || stop "the permission is not valid"
  echo "$base $image" > "$work/base"

  for file in "$command" "$site/update-base" "$rule"; do
    if [ -e "$file" ]; then cp -p "$file" "$work/old/${file//\//_}"; fi
  done
  saved=1
  install -m 755 -o root -g root "$work/command" "$command"
  install -m 600 -o root -g root "$work/base" "$site/update-base"
  install -m 440 -o root -g root "$work/rule" "$rule"
  visudo -cq || stop "the server's permissions would not be valid"
  runuser -u deploy -- sudo -n "$command" status || stop "the check at the end failed"
  saved=0
  echo; echo "ALL DONE: Riz Dore can now be updated without your password."
}
main "$@" < /dev/null
