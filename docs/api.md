# Server addresses

The browser talks to WooCommerce's Store API and to a few own addresses. All own addresses start with `/wp-json/rd/v1`. Answers are JSON and are never cached. The guide answers in French; put `/en` in front for English: `/en/wp-json/rd/v1/guide`.

## Own addresses

| Method and address | Who | Sends | Gets |
|---|---|---|---|
| `GET /health` | everyone | - | `ok` and six checks, true or false. When the database does not answer: 503, usually with a plain page instead of JSON |
| `GET /track/{order}` | who has the key of the order | `key`, `language` (`fr` or `en`) | step, time, note, whether it can still be cancelled. 404 for a wrong key |
| `POST /guide` | everyone, 12 questions in 10 minutes | `question` (2 to 300 characters), `previous` | `status`, `answer`, `dishes` with id, name and price, `source` (`ai` or `rules`). 429 over the limit |
| `GET /kitchen/orders` | kitchen right | - | the board: new, in preparation, ready, done |
| `POST /kitchen/orders/{order}/move` | kitchen right | `from`, the step the person saw | the board. 409 when someone else was faster |
| `POST /kitchen/orders/{order}/delay` | kitchen right | - | 10 more minutes, 60 at most; the customer sees it |
| `POST /kitchen/orders/{order}/refuse` | kitchen right, new orders only | `reason` from a fixed list | the board; money goes back |
| `POST /kitchen/orders/{order}/billing` | kitchen right | `reference`, up to 64 characters | the number of the restaurant's own billing system is noted |

Kitchen addresses need the sign-in cookie and WordPress's `X-WP-Nonce`.

`GET /health` answers like this:

```json
{ "ok": true, "checks": { "database": true, "jobs": true, "emails": true, "orders_seen": true, "backup": true, "disk": true } }
```

## Cart and checkout

`/wp-json/wc/store/v1/` belongs to WooCommerce ([its documentation](https://developer.woocommerce.com/docs/apis/store-api/)). The plugin adds:

| Where | Field | Meaning |
|---|---|---|
| `cart/add-item` | `rd.choices`, `rd.note` | ids of the chosen options, note of up to 200 characters. Names and prices sent by a browser are not used |
| `cart/extensions`, name `riz-dore` | `mode`, `postcode`, `slot` | the cart comes back with the new fee, taxes and free times |
| `checkout` | - | area, minimum, opening hours, time and cash limit are checked before the order leaves the draft |

## Messages from Stripe

`/?wc-api=wc_stripe` accepts signed messages only. It belongs to the official Stripe add-on.

## Closed on purpose

XML-RPC, application passwords, the public list of users, author pages, comments and WooCommerce's ready-made cart links are switched off.

## Limits for one visitor

| What | Limit |
|---|---|
| Place an order | 10 tries in 10 minutes |
| Pay later (pickup or door) | 5 orders in 24 hours, 150 dollars each |
| Unpaid orders that hold a place | 3 |
| Wrong passwords | 8 in 15 minutes |
| New accounts | 5 an hour |
| Password emails | 6 an hour, and 3 for one account |
| Find an order by number and email | 10 in 10 minutes |
| Promo codes | 10 in 10 minutes |

The values are in `config/restaurant.json`. A visitor is counted by a keyed fingerprint of the internet address, not by the address itself.
