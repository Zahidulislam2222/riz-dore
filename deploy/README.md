# Going live and running the site

Upload as the deploy user, then work as root: only root may use Docker and Caddy there. The folder belongs to root after the first installation, because root runs scripts from it every night. `/srv/apps/riz-dore` holds `releases/`, `shared/.env`, `backups/` and the files `current` and `previous`.

## First time

1. On the PC, with everything committed: `bash deploy/build.sh`. Copy the folder it names to `/srv/apps/riz-dore/releases/` on the server.
2. Write `/srv/apps/riz-dore/shared/.env` from `.env.example`, readable by root only. Every password is new; nothing from the PC is reused. Stripe **test** keys only.
3. `bash /srv/apps/riz-dore/releases/RELEASE/install.sh`
4. Copy `riz-dore.caddy` to `/etc/caddy/sites.d/`, check with `caddy validate`, reload Caddy, then add the DNS record.
5. In the Stripe test account add the message address `https://riz-dore.zahidul-islam.com/?wc-api=wc_stripe`, put its secret in `shared/.env`, and run `docker compose up -d` for the release again.
6. Copy `riz-dore-backup.service` and `riz-dore-backup.timer` to `/etc/systemd/system/`, then `systemctl enable --now riz-dore-backup.timer` and `systemctl start riz-dore-backup.service`. The health answer says `"backup": false` until the first copy exists.
7. Point an alarm at `/wp-json/rd/v1/health`: warn when the answer is not 200 or when `"ok"` is not `true`.
8. Sign in at `/wp-admin/` and turn on the second sign-in step. The dashboard stays closed until then.
9. Order once with a Stripe test card, once with cash. Accept both on the kitchen screen. Read both emails.

## Every next release

`build.sh` on the PC, copy, `install.sh` on the server. It saves the data, starts the new release and goes back by itself when the start fails.

| Need | Command, from the folder of the running release |
|---|---|
| Go back one release | `bash rollback.sh` |
| Copy of the data now | `bash backup.sh LABEL` |
| Put a copy back | `bash restore.sh FILE --replace-data` |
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
