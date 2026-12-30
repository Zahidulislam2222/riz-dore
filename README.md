# Riz Doré

An ordering website for a small chicken and rice restaurant in Montréal: menu, cart, pickup, delivery, payment, order tracking, customer accounts, an owner and staff panel, and a kitchen screen, in French and English.

**Live: <https://riz-dore.zahidul-islam.com>** (English: <https://riz-dore.zahidul-islam.com/en/>)

Independent project. Test payments only, nothing is prepared or delivered. Riz Doré is an example restaurant, not a business. The food pictures are made with AI.

## What it does

- **Order in a few taps.** "+" adds a dish without leaving the page. Side, spice level, the "2 meals for 1 price" offer and notes are chosen in a small window.
- **A real time for each order.** Every 15 minutes has a fixed number of places. The place is reserved before payment, so two people never get the last one.
- **The server owns every price.** Dish, choices, offer, delivery fee, minimum and both taxes are calculated again on the server at each step.
- **Three ways to pay.** Card through Stripe (test mode), PayPal sandbox (built, not tested yet), and cash at pickup or at the door.
- **Order tracking.** Each order has its own page that updates by itself, without an account. Customers can cancel until the kitchen accepts.
- **Accounts, if you want one.** Saved address, orders, "order again", and a password reset by email. Ordering as a guest always works.
- **Panel for the owner and the team.** At `/gestion/` (`/en/manage/`), made for a phone: orders, refunds, dishes, photos, choices, promo codes, hours, holidays, delivery areas, texts, sales and team. Phone photos are made smaller before they are sent, and a deleted dish can come back. No WordPress screens needed.
- **Allergens that never guess.** Every dish and option lists them. One that nobody has filled in says "ask us", never "none".
- **Kitchen screen.** New orders appear by themselves with sound, large buttons for each stage, more time or a refusal with a reason, printing, and a warning when the connection is lost.
- **Menu guide.** An AI assistant answers questions about dishes, allergens, hours and delivery from the site's own facts. It takes no actions, has a spending limit, and a free rule-based guide takes over when it is off.
- **French first.** `/` is French and `/en/` is English: pages, checkout, errors and emails.
- **Privacy.** Order data is deleted after 30 days, again after every restored backup. No tracking, and no outside request before it is needed.

## Who can do what

| Role | Place | Rights |
|---|---|---|
| Customer | `/compte/` | own orders and details |
| Kitchen | `/cuisine/` | accept, finish, delay and refuse orders |
| Staff | `/gestion/` | kitchen, orders, dishes, photos, choices, sold out, pause |
| Manager | `/gestion/` | staff, and refunds, codes, hours, delivery, texts, sales, customers |
| Owner | `/gestion/` | everything, and the team |

Everybody signs in at `/compte/`. On a live site managers and owners also get a code by email.

## How it is built

WordPress and WooCommerce, with a theme (`wp-content/themes/riz-dore`) that only shows, and a plugin (`wp-content/plugins/riz-dore-ordering`) that holds every restaurant rule. No page builder and no paid plugin. MariaDB, Docker Compose, a little TypeScript (under 5 KB compressed on public pages).

| Folder | Holds |
|---|---|
| `config/` | first values for hours, delivery areas and texts (the owner changes them in the panel), taxes, limits |
| `content/` | every text in both languages, dishes, pictures |
| `frontend/` | TypeScript, CSS, design values (`tokens.json`), browser tests |
| `tests/` | PHP tests on a real database, guide questions, load test, release rehearsal |
| `deploy/` | live compose file, proxy settings, install, backup, restore, rollback |

## Start it

Needs Docker, Node 24 and Python 3.

```sh
python tools/make_env.py
docker run --rm -v "$PWD:/app" -w /app composer:2 install
cd frontend && npm ci && npm run build && cd ..
docker compose up -d --build --wait
```

The shop is at <http://localhost:8101>, the test mailbox at <http://127.0.0.1:8125>. Users and passwords are in `.env`. For card payments put Stripe **test** keys there; live keys are refused.

## Check it

```sh
docker compose run --rm test                  # PHP tests on MariaDB
cd frontend && npm run check && npm run lint && npm test && npm run e2e
node tests/load/load.mjs 150 90 30            # 150 visitors, 90 seconds, a step every 30 seconds
bash deploy/build.sh                          # a release folder
bash tests/release/rehearse.sh FOLDER ENV     # install, backup, restore, failed upgrade, rollback
```

## Limits

One server, so one point of failure. The numbers for load and speed were measured on one PC, not on a live server. Not a legal or tax tool: a restaurant in Québec needs its own certified billing system. The French text has not been read by a professional translator.
