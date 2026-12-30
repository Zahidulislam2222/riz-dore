# Architecture

```mermaid
flowchart TB
  customer[Customer's phone] --> cf[Cloudflare]
  team[Panel: owner, manager, staff] --> cf
  kitchen[Kitchen tablet] --> cf
  cf --> caddy[Caddy: certificate, visitor address]
  subgraph release[One release, one image]
    web[Web container: WordPress, WooCommerce, theme, plugin]
    jobs[Jobs container: emails, expired holds, deletion]
    db[(MariaDB, internal network only)]
    web --> db
    jobs --> db
  end
  caddy --> web
  web --> stripe[Stripe, test mode]
  web --> ai[Anthropic: menu guide, optional]
  jobs --> mail[Mail server]
```

| Part | Does | Never does |
|---|---|---|
| Theme `riz-dore` | shows pages | decides a rule |
| Plugin `riz-dore-ordering` | holds every restaurant rule | changes files of WordPress, WooCommerce or an add-on |
| WooCommerce | products, cart, taxes, orders, job queue | knows time slots, delivery areas or the kitchen |
| Browser code | shows the server's answer | calculates a price that counts |

The theme may read from the plugin, never the other way. Only `Slots` writes the slot tables, and only `Choices` changes a cart price.

## Parts of the plugin

| Folder in `src/` | Responsible for |
|---|---|
| `Config`, `Language` | settings, opening hours, clock, texts, addresses in both languages |
| `Menu`, `Choices`, `Media` | dishes, allergens, choice groups and the two-meal offer, photos |
| `Fulfilment`, `Slots` | pickup and delivery, areas, fees, minimum, time slots |
| `Payment`, `Orders` | payment methods, refunds, tracking, cancellation, order again |
| `Kitchen` | the kitchen screen and the steps of an order |
| `Panel`, `Staff`, `Account` | panel, roles, customer accounts, passwords |
| `Mail`, `Reports` | email jobs, sales figures |
| `Guide` | menu guide: AI, and the free one with fixed rules |
| `Privacy`, `Http`, `Setup` | deletion, protection, limits, health, installation |

## One order

```mermaid
sequenceDiagram
  participant C as Customer
  participant W as Server
  participant D as Database
  participant S as Stripe
  participant K as Kitchen
  C->>W: dishes, choices, pickup or delivery, time
  W->>W: price, offer, area, fee, minimum, taxes
  C->>W: place order
  W->>D: take a place in the time slot, only if one is free
  C->>S: card number, straight to Stripe
  S-->>W: signed message "paid"
  W->>D: place is confirmed, order goes to the kitchen
  K->>W: asks for new orders every 10 seconds
  K->>W: accept, ready, handed over
  W-->>C: tracking page and emails
```

The rules are checked while the order is still a draft. A refused order leaves nothing behind: no order in the customer's list, no lost place, no used promo code.

| If this happens | Then |
|---|---|
| The browser sends a changed price or choice | it is ignored or refused; the server prices again at each step |
| The last place goes to someone else | the customer reads it before paying and chooses another time |
| The card is declined | order and place stay for the next try, until 30 minutes are over |
| The browser is closed after the bank's confirmation | Stripe's signed message alone finishes the order |
| The payment arrives after the place ran out | the place is taken again if it is free; if not, the kitchen screen asks the restaurant to call |
| The same message arrives again | nothing changes |
| Two people work on the same order | the second gets the present state, nothing happens twice |

## Time slots

Each quarter of an hour has a number of places for pickup and for delivery, 6 each at the start. Taking a place is one conditional database update:

```sql
UPDATE rd_slot SET reserved = reserved + 1
WHERE id = ? AND closed = 0 AND reserved < capacity
```

No row changed means full. The change of the hold and of the count happen in one transaction, which is repeated as a whole after a conflict. A test with 20 processes at the same moment gives the last place to exactly one of them.

| Hold goes from | to | when | Places |
|---|---|---|---|
| none or released | held | order is sent | +1 |
| held | held, other time | customer changes the time | -1 and +1 |
| held | confirmed | paid, or a cash order was placed | 0 |
| held | released | cancelled, or 30 minutes passed | -1 |
| released | confirmed | late payment, room left | +1 |
| released | needs a call | late payment; the slot is full, closed or already over | 0 |
| confirmed | released | cancelled, or fully refunded | -1 |
| held | needs a call | the order changed between the check and the payment | -1 |
| needs a call | released | cancelled | 0 |

## Data

| Truth about | Lives in |
|---|---|
| dishes, prices, photos | WooCommerce products, both languages on the same dish |
| orders | WooCommerce's own order tables ([HPOS](https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/)), with a copy of names, choices, prices, language and time |
| places in time slots | `rd_slot`, `rd_slot_hold` |
| steps in the kitchen | `rd_kitchen`, `rd_kitchen_log` |
| emails that must be sent | `rd_email_job` |
| sales figures without personal data | `rd_sales` |
| who changed what | `rd_activity` |
| limits per visitor, monthly cost of the guide | `rd_rate`, `rd_guide_month` |
| hours, areas, texts, choices | first values in `config/` and `content/`; the owner's changes lie over them in the database, and a release never overwrites them |
| paid or not | Stripe |

Money is calculated in whole cents. Times are stored in UTC and shown in Montréal time. Database changes are numbered files in `migrations/`; the website's own database user may not change the structure, only the setup step may.

## Background work

A second container looks for due work every 20 seconds. Once a minute it sends emails, releases expired holds, finishes interrupted cancellations and warns about orders nobody accepted. Once a day it creates new time slots and deletes old data. Order emails have their own table with one row for each order and kind. An email is tried up to 17 times in about a day, confirmations first, and one that is no longer true is dropped.

## Speed

Public pages of visitors without a cart are kept as finished HTML for a short time and emptied when the owner changes something. Cart, checkout, account, panel and kitchen are never kept. Scripts of Stripe load on the order page only.

## Menu guide

It says that it is an AI and that the question goes to Anthropic. It gets the site's own facts (dishes, prices, allergens, hours, areas) and up to three earlier questions, has no tools and cannot change an order. A price that is not in the facts is refused. Before each question 0.07 USD is reserved in the database; the limit is 5 USD a month. When it is off, over the limit or failing, a free guide with fixed rules answers.

## Why it was built this way

| Decision | Reason | Price of it |
|---|---|---|
| WordPress and WooCommerce | orders, taxes and refunds exist and many people can maintain them | more to protect and to update |
| Own theme and one own plugin, no page builder | exact design, no yearly fees, no conflicts between plugins | more own code |
| Pages made on the server | fast on slow phones, readable for search engines, the menu works without scripts | - |
| Official Stripe add-on | card handling should not be home-made | its updates must be watched |
| Two languages in one installation | one dish, one price, one order list | own code for addresses and texts |
| Own panel instead of the WordPress dashboard | a cook and an owner see only their work, on a phone | more screens to maintain |
| One server, no extra cache or queue service | the kitchen is the real limit: 24 orders an hour for each mode | one point of failure; see [scale](scale-and-uptime.md) |
| The whole site in one image | the release that was tested is the release that runs | WordPress cannot update itself; updates are releases |
