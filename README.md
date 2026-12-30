# Riz Doré

An online ordering site for a chicken and rice restaurant in Montréal: menu, cart, pickup, delivery, payment, order tracking, customer accounts, a panel for the owner and the team, and a kitchen screen. French and English.

**[Open the site](https://riz-dore.zahidul-islam.com)** &nbsp; | &nbsp; [In English](https://riz-dore.zahidul-islam.com/en/) &nbsp; | &nbsp; [Documents](docs/README.md) &nbsp; | &nbsp; [Changes](CHANGELOG.md)

Independent project by Zahidul Islam. Test payments only, nothing is prepared or delivered. The restaurant name, menu and texts were made for this project, and the food pictures are made with AI.

![Home page in French: a plate of golden rice and braised chicken reaches over the edge of a yellow panel](docs/img/home.webp)

## What it does

| For customers | |
|---|---|
| ![Window of one dish with side, spice level, allergens and price](docs/img/dish.webp) | **Order in a few taps.** "+" adds a dish without leaving the menu. Side, spice level, the "2 meals for 1 price" offer and notes are chosen in a small window, with the allergens beside them. |
| ![Cart with pickup or delivery, day, time, taxes and total](docs/img/cart.webp) | **A real time for each order.** Every 15 minutes has a fixed number of places. The place is taken before payment, so two people never get the last one. Total with fee and both taxes before the checkout. |
| ![Home page, menu and order tracking on a phone](docs/img/phones.webp) | **Made for a phone.** Card through Stripe, or cash at pickup and at the door. Then one page follows the order by itself, without an account. |

- An optional account: saved address, orders, "order again", password reset by email.
- Allergens never guess: what nobody has filled in says "ask us", never "none".
- A menu guide answers questions from the site's own facts. It says that it is an AI, cannot change anything and has a spending limit. A free guide with fixed rules takes over when it is off.
- French first: pages, checkout, errors and emails exist in both languages.

| For the restaurant | |
|---|---|
| ![Kitchen screen with new orders, orders in preparation, ready and done](docs/img/kitchen.webp) | **Kitchen screen** at `/cuisine/`. New orders appear by themselves with sound. Large buttons for each step, ten more minutes, a refusal with a reason, printing, and a warning when the connection is lost. |
| ![Orders in the panel with status, customer, time and total](docs/img/panel-orders.webp) | **Panel** at `/gestion/` (`/en/manage/`), also made for a phone: orders, refunds, dishes, photos, choices, promo codes, hours, holidays, delivery areas, texts, sales and team. No WordPress screens needed. The [team guide](docs/panel.md) explains it. |

| Role | Works at | May do |
|---|---|---|
| Customer | `/compte/` | own orders and details |
| Kitchen | `/cuisine/` | accept, finish, delay and refuse orders |
| Staff | `/gestion/` | kitchen, orders, dishes, photos, choices, sold out, pause |
| Manager | `/gestion/` | staff, and refunds, codes, hours, delivery, texts, sales, customers |
| Owner | `/gestion/` | everything, and the team |

Everybody signs in at `/compte/`. On the live site, managers and owners also need a code from an email.

## How it is built

| Part | Choice |
|---|---|
| Pages | WordPress 7.2 with its own theme that only shows. Finished on the server, the menu works without scripts |
| Rules | its own plugin, `riz-dore-ordering`: menu, choices, time slots, delivery, kitchen, panel, emails, privacy |
| Shop | WooCommerce 11.4: cart, taxes, orders |
| Browser code | TypeScript without a framework, under 5 KB compressed on public pages |
| Data | MariaDB 11.4 |
| Payments | official Stripe add-on in test mode; live keys are refused |
| Running it | Docker Compose behind Caddy and Cloudflare; one release is one image |

No page builder and no paid plugin. The server decides every price, fee, tax, time and permission. More: [architecture](docs/architecture.md) and [server addresses](docs/api.md).

| Folder | Holds |
|---|---|
| `wp-content/themes/riz-dore/` | the look |
| `wp-content/plugins/riz-dore-ordering/` | every restaurant rule, and the database changes in `migrations/` |
| `frontend/` | TypeScript, CSS, design values, browser tests |
| `config/` | first values for hours, areas, taxes and limits; the owner changes most of them in the panel |
| `content/` | every word in both languages, dishes, pictures |
| `docker/`, `deploy/` | image, live setup, release, backup, restore, rollback |
| `tests/` | PHP tests on a real database, guide questions, load test, release rehearsal |
| `docs/` | documents |

## Tested

| Check | Result |
|---|---|
| PHP tests on MariaDB | 216 passed on GitHub, 31 December 2026 |
| Browser tests in both languages, phone and computer size | 42 passed, same run |
| Live site compared with the tested release | every one of 157 files identical, 31 December 2026 |
| 150 visitors at the same time, on one PC | no errors; page 21 ms, adding a dish 779 ms (95 of 100), 29 December 2026 |

What was tried on the live site in every role, and what is still open: [testing](docs/testing.md).

## Run it

Needs Docker, Node 24 and Python 3.

```sh
python tools/make_env.py
docker run --rm -v "$PWD:/app" -w /app composer:2 install
cd frontend && npm ci && npm run build && cd ..
docker compose up -d --build --wait
```

The shop is at <http://localhost:8101>, the test mailbox at <http://127.0.0.1:8125>. Users and passwords are in `.env`, a file that Git ignores. For card payments put Stripe **test** keys there.

## Check it

```sh
docker compose run --rm test                  # PHP tests on MariaDB
cd frontend && npx playwright install chromium && npm run check && npm run lint && npm test && npm run e2e && cd ..
node tests/load/load.mjs 150 90 30            # 150 visitors, 90 seconds, a step every 30 seconds
bash deploy/build.sh                          # a release folder
```

The release rehearsal and what its values mean: [testing](docs/testing.md#repeat-it).

## Where it goes

| | Today | Goal |
|---|---|---|
| Size | one restaurant on one server | 1,000,000+ people at the same time and thousands of restaurants, in [four stages](docs/scale-and-uptime.md#stages-and-what-must-be-proven-at-each), each with its own proof |
| Uptime | a health address with six checks; no outside measurement yet | [99% a month](docs/scale-and-uptime.md#uptime), then 99.9% |
| Sales | test payments | a real restaurant, after the list in [law and privacy](docs/legal.md) |

The order of steps is on the [roadmap](docs/roadmap.md). A restaurant in Québec needs its own certified billing system beside this site; [law and privacy](docs/legal.md) explains it.

## License and security

The code is free software under GPL-2.0-or-later. The name, texts, pictures and design are reserved. Details: [LICENSE](LICENSE) and [third-party licenses](docs/third-party.md). Please report security problems [privately](SECURITY.md).
