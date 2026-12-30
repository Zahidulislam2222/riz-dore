# Operations

For the person who runs the site. The exact commands on the server are in [deploy/README.md](../deploy/README.md).

## Two places

| | Local | Live |
|---|---|---|
| Use | development and automatic tests | the public site |
| Files | mounted from the project | inside one image for each release |
| Emails | caught by a test mailbox | really sent |
| Sign-in code for managers and owners | off | on |
| Page cache | off | 60 seconds |
| Stripe | test mode | test mode; live keys are refused |

A third one is built for a short time by `tests/release/rehearse.sh`: the live setup on the developer's own computer, to practise a release.

## Settings

| What | Where | Who changes it |
|---|---|---|
| Hours, places, areas, fees, texts, dishes, highest cash order | the panel | the restaurant |
| First values, taxes, limits, retry times | `config/` | a release |
| Model, limits and price of the menu guide | `config/guide.json` | a release |
| Passwords, keys, mail server, time until deletion | `.env` on the server, readable by root only | the person with root access |

Every value of `.env` is listed in [`.env.example`](../.env.example). Secrets are never in the code.

## Release

1. A pull request; GitHub runs all checks.
2. `bash deploy/build.sh` makes a release from the exact state of Git. Its name carries the date and the commit.
3. Practise it with `tests/release/rehearse.sh` when the database, the image or a server script changed.
4. `bash deploy/publish.sh RELEASE` sends the files. The server saves the data, starts the release and checks it.
5. Every file on the server is compared with the tested image.

If the start fails, the release before comes back by itself. `riz-dore-release back` returns to it by hand; the database stays, so each database change has to work with the release before.

A change of the image, the ports, the server scripts or the web server file cannot go this way. It needs the person with root access.

## Backups

| | |
|---|---|
| What | database, pictures, and the name of the release, in one file encrypted with AES-256 |
| When | every night, and before each release |
| Kept | 14 days |
| Restore | tried in a spare database first; then the present data is saved and replaced; personal data older than 30 days is deleted again before the site opens |
| Practised | yes, in the rehearsal on 30 December 2026: 132 seconds. Not yet on the live server |
| Second place | the script can copy to another computer; none is connected yet |

The key of the backups must be kept somewhere else than the server. Without it, no copy can be opened.

## Watching

`GET /wp-json/rd/v1/health` tells `ok` and six checks. An outside service should ask every few minutes and warn when the answer is not 200 or `ok` is not `true`.

| `false` at | Means |
|---|---|
| `database`, or 503 with a plain page | the site cannot work; visitors see a page with the phone number |
| `jobs` | the background work has stood still for 5 minutes: emails, alarms and deletions wait |
| `emails` | an email has waited longer than 15 minutes |
| `orders_seen` | an order has not been accepted: is the kitchen tablet on? |
| `backup` | no backup for 26 hours |
| `disk` | less than 1 GB free |

| When | What |
|---|---|
| Every shift | kitchen tablet on, plugged in, sound started |
| Every day | the first page of the panel: open orders, refunds that did not go through |
| Every week | sales file, health, cost of the menu guide |
| Every month | updates of WordPress, WooCommerce, add-ons and base images as a new release; people who left are removed from the team |
| Every three months | practise a restore |

## Incident

1. Is it the site, Cloudflare, Stripe or the mail server? The health address and the status pages of the companies tell.
2. Is money, safety or personal data involved? **Pause orders** in the panel. Visitors can still read the menu.
3. Go back to the release before, or fix and release.
4. Call the customers with open orders; the orders list has their numbers. For personal data follow [the steps](legal.md#if-data-is-lost-or-seen-by-a-stranger).
5. Write down the cause and add a test that would have caught it.

| Sign | First look |
|---|---|
| Paid orders stay "Waiting for payment" | Stripe's list of messages: are they refused? |
| No emails | the limit of the mailbox, then the mail settings. The kitchen screen still shows every order |
| No free times | hours, holidays, places for each quarter of an hour, pause |
| A customer cannot order for delivery | postal code outside the areas, or below the smallest order |
| "Too many tries" for a whole house | many people behind one address; the limits are in `config/restaurant.json` |

## For another restaurant

What belongs to one restaurant is not in the program: name, phone, hours, areas, taxes and limits in `config/`, words, dishes and pictures in `content/`, colors in `frontend/tokens.json`. The name, texts, pictures and look of Riz Doré are reserved, see [LICENSE](../LICENSE).

## Leaving

Sales can be downloaded as a file. Orders, dishes and accounts are in ordinary WordPress and WooCommerce tables, which common tools can export. Before a server is given back: last backup, deletion of all data, end of the keys at Stripe, Anthropic and the mail server.
