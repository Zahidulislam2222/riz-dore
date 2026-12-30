# Going live and running the site

The commands on the server. What they are for, backups, watching and incidents: [operations](../docs/operations.md).

Upload as the deploy user, then work as root: only root may use Docker and Caddy there. The folder belongs to root after the first installation, because root runs scripts from it every night. `/srv/apps/riz-dore` holds `releases/`, `shared/.env`, `backups/` and the files `current` and `previous`.

## First time

1. On the PC, with everything committed: `bash deploy/build.sh`. Copy the folder it names to `/srv/apps/riz-dore/releases/` on the server.
2. Write `/srv/apps/riz-dore/shared/.env` from `.env.example`, readable by root only. Every password is new; nothing from the PC is reused. Stripe **test** keys only.
3. `bash /srv/apps/riz-dore/releases/RELEASE/install.sh`
4. Copy `riz-dore.caddy` to `/etc/caddy/sites.d/`, check with `caddy validate`, reload Caddy, then add the DNS record.
5. In the Stripe test account add the message address `https://riz-dore.zahidul-islam.com/?wc-api=wc_stripe`, put its secret in `shared/.env`, and run `docker compose up -d` for the release again.
6. Copy `riz-dore-backup.service` and `riz-dore-backup.timer` to `/etc/systemd/system/`, then `systemctl enable --now riz-dore-backup.timer` and `systemctl start riz-dore-backup.service`. The health answer says `"backup": false` until the first copy exists.
7. Point an alarm at `/wp-json/rd/v1/health`: warn when the answer is not 200 or when `"ok"` is not `true`.
8. Sign in at `/compte/`. A code arrives by email at each sign-in of a manager or owner. In the panel, `Équipe`, add the restaurant's owner and staff: each gets a link to choose a password. The WordPress dashboard at `/wp-admin/` is for upkeep only.
9. Order once with a Stripe test card, once with cash. Accept both on the kitchen screen. Read both emails.

## Every next release

**Without the root password**, when only our theme, plugin, `config/` or `content/` changed: merge to `main`, `bash deploy/build.sh`, rehearse when the database changed too, then `bash deploy/publish.sh RELEASE`. It sends only those files, saves the data, starts the release, goes back by itself when the start fails, and compares every file on the server with the tested image. The deploy user may also run `status`, `files`, `back` and `repair` of `riz-dore-release` through `sudo -n`.

This needs one permission from the owner, given once as root: `bash deploy/server/make.sh LIVE_RELEASE_FOLDER FILE`, then run FILE on the server. What the permission allows, and what it never allows, stands at the top of `deploy/server/riz-dore-release`. Try it first: `bash tests/release/updates.sh RELEASE_FOLDER`.

**As root**, when `docker/`, `compose.live.yaml` or a server script changed, and then the permission once more, because the base is another one: `build.sh` on the PC, copy, `install.sh` on the server. Rehearse first on the PC, with the release that runs now as the third value: `bash tests/release/rehearse.sh NEW ENV OLD`. `install.sh` saves the data, starts the new release and goes back by itself when the start fails.

| Need | Command, from the folder of the running release |
|---|---|
| Go back one release | `bash rollback.sh` |
| Copy of the data now | `bash backup.sh LABEL` |
| Put a copy back | `bash restore.sh FILE --replace-data` |
| Tell the site that a refund was already paid in Stripe or in cash | In the panel: open the order, `Déjà remboursé autrement` |
| Read the logs | `. ./lib.sh; site "$(current_release)" logs --tail 100 web jobs` |

A restore tries the file in a spare database first, saves the present data, then replaces it. Personal data older than 30 days is deleted again before the site opens.

Orders typed in by hand in the dashboard have no reserved time and do not reach the kitchen screen. The order gets a note that says so.

## When something is wrong

| The health answer says | Look at |
|---|---|
| `database: false` | the `db` container and free disk space |
| `jobs: false` | the `jobs` container: emails, alarms and deletions wait |
| `emails: false` | the mail settings; the kitchen screen still shows every order |
| `orders_seen: false` | nobody accepts orders: is the kitchen tablet on and signed in? |
| `backup: false` | `journalctl -u riz-dore-backup` |
| `disk: false` | less than 1 GB free |
