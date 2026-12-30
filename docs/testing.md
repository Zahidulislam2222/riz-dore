# Testing

Every number here comes from a run. What was not tried is listed at the end. Dates are in the builder's time zone, UTC+6.

## Automatic checks

| Check | Result | Date |
|---|---|---|
| PHP tests on MariaDB | 216 passed, 3,629 single checks, on GitHub | 31 December 2026 |
| Browser tests (Chromium, 360 and 1280 pixels, both languages) | 42 passed, on GitHub | 31 December 2026 |
| Types, lint, coding standard, static analysis | clean | 31 December 2026 |
| Scans for keys and unsafe patterns | no finding | 31 December 2026 |
| Known faults in packages | 0 | 31 December 2026 |
| Menu guide, 40 written questions in two languages | AI 40 of 40, free rules 39 of 40 | 29 December 2026 |
| Release rehearsal in live mode | upgrade, backup, loss of all orders and pictures, restore, failed start, return: passed | 30 December 2026 |

GitHub runs the first five for every pull request.

## What the tests prove

| Area | Examples |
|---|---|
| Prices | forged choices and prices, the two-meal offer, delivery fee, both taxes to the cent against a table made by hand |
| Time slots | 20 processes want the last place; both days of the clock change; closed days; late payment |
| Payment | closed browser, declined card, message twice, forged message, payment after the time ran out, every other way to pay an order |
| Refunds | four refunds at the same moment never pass the price; a lost answer from Stripe is not paid twice |
| Kitchen | two tablets at once, lost connection, ended session, sound |
| Roles | one journey each for customer, kitchen, staff, manager and owner; closed parts are refused by the server |
| Emails | right language, one for each event, tries for a day, outdated ones dropped |
| Allergens | "unknown" never looks like "none", in dishes, options, the offer and the guide |
| Privacy | deletion after the promised time, also after a restore; no request to other companies before it is needed |
| Pages | both languages, automatic accessibility check for WCAG 2.2 AA, order by keyboard alone, menu without scripts |

The database in the tests is the same engine and version as on the live site.

## Tried on the live site, 30 and 31 December 2026

| Who | What |
|---|---|
| Visitor | all public pages in both languages on phone and computer size, menu guide, map, closed staff pages |
| Customer | address, offer, promo code (right, wrong, switched off), delivery fee by postal code, order, tracking that follows the kitchen, order again, cancellation, French order |
| Card | declined test card, accepted test card, part and full refund, too large a refund refused |
| Kitchen | sound, accept, ten more minutes, ready, on its way, delivered, picked up, refuse with a reason |
| Staff | dish with photo from start to deletion and back, choices, home photos, orders; money and team stay closed |
| Manager | codes, hours, holidays, delivery, sales, customers, refunds; team stays closed |
| Owner | pause, prices, details, announcement, texts, privacy page, sales file, team names, change log |
| Emails | confirmation, copy for the restaurant, late warning, on its way, cancelled, refund: read in the real mailbox |

The owner of the project signed in for every role and typed the test cards; a scripted browser did most of the other steps. After the last release all 157 files on the server were identical to the tested ones.

## Speed

| What | Measured | Limit |
|---|---|---|
| Largest picture or text visible, slow phone simulated | 2.1 to 2.3 s | 2.5 s |
| Jumping of the page (CLS) | 0 | 0.1 |
| Own script on public pages, compressed, 31 December | 4.7 KB | 60 KB, stops the build |
| Lighthouse, middle of 3 | home 99, menu 100; accessibility, best practice and search engines 100 | - |

Measured on one PC on 29 December 2026, unless another day is named. The load test is in [scale and uptime](scale-and-uptime.md#measured).

## Repeat it

```sh
docker compose run --rm test
cd frontend && npx playwright install chromium
npm run check && npm run lint && npm test && npm run e2e && cd ..
node tests/load/load.mjs 150 90 30
bash tests/release/rehearse.sh FOLDER ENV
```

`FOLDER` is a release made by `deploy/build.sh`. `ENV` is a settings file made for the rehearsal; its `COMPOSE_NAME` must end in `-rehearsal`. The load numbers above need the release image with `PAGE_CACHE_SECONDS=60`; the local copy has no page cache and is slower.

`tests/guide/ask.php` asks the menu guide the 40 questions. With the real AI this costs about 0.20 USD.

## Not tried yet

| What | Planned in |
|---|---|
| Restore on the live server, alarm from outside | [roadmap](roadmap.md), step 1 |
| Real iPhones and Android phones, a real kitchen tablet, a screen reader, people who order for the first time, a professional French reader | step 2 |
| Load on a server | step 3 |
| A security test by an outside company | step 4 |
| The email "ready for pickup" in a real mailbox | step 2 |
