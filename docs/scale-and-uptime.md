# Scale and uptime

Three words are used strictly here. **Measured**: a run described below. **Target**: a goal. **Planned**: designed, not built.

## Where it stands

| | Today | Goal | State |
|---|---|---|---|
| Restaurants | 1 | 12,500 | planned |
| People at the same time | 150 measured, on one PC | 1,000,000+ | planned, in the [stages](#stages-and-what-must-be-proven-at-each) below |
| Uptime | not measured from outside yet | 99% a month, then 99.9% | target; a percentage needs an outside check and 30 full days |

## Measured

All on one PC with invented visitors; load and page times with the release image, 29 December 2026, unless another place is named.

| What | Result |
|---|---|
| 150 visitors for 90 seconds, a step about every 30 seconds | no errors. Menu page 21 ms, adding a dish 779 ms (95 of 100) |
| Menu page with 20 visitors who never pause, middle value | 31 ms with the page cache, 1,484 ms without it |
| Last place in a time slot, 20 processes at the same moment | given once |
| Home page on a slow phone, simulated (Lighthouse, middle of 3) | 99 of 100 points; largest picture or text after 2.1 to 2.3 s |
| Own script on public pages, 31 December 2026 | 4.7 KB compressed |
| Restore of a backup in the rehearsal, 30 December 2026 | 132 seconds |

There has been no load test on the live server. That is part of stage 1.

## What really limits one restaurant

The kitchen. With 6 places for each quarter of an hour, one restaurant takes 24 pickup and 24 delivery orders an hour. A million people looking at one menu would fill the time slots in the first moment; everyone else reads that no time is left. So a million people at the same time means **many restaurants**, and the plan grows in that direction.

## The goal in numbers

Assumptions for planning, not measurements: a visit lasts 5 minutes, opens 4 pages and asks for live data 6 times (cart, time, tracking); 1 visit of 20 ends in an order; the peak is twice the average; each restaurant takes 48 orders an hour.

| People at the same time | Pages each second | Live requests each second | Orders each second | Restaurants needed | Planned peak of live requests |
|---|---|---|---|---|---|
| 1,000 | 13 | 20 | 0.17 | 13 | 40 |
| 10,000 | 133 | 200 | 1.7 | 125 | 400 |
| 100,000 | 1,333 | 2,000 | 17 | 1,250 | 4,000 |
| 1,000,000 | 13,333 | 20,000 | 167 | 12,500 | 40,000 |

Restaurants are counted for the average. At the peak of twice that, later times fill up first; serving it without waiting would need 25,000.

Kitchen tablets come on top: 12,500 of them, each asking every 10 seconds, are 1,250 more requests a second.

## Planned design for that size

```mermaid
flowchart TB
  people[Visitors] --> edge[Cloudflare network: menus and pictures, attack protection, waiting room]
  edge --> router[Directory: which restaurant lives in which cell]
  router --> c1
  router --> c2
  router --> c3[... 50 cells in several regions]
  subgraph c1[Cell 1: about 250 restaurants]
    w1[Web containers, as many as needed] --> r1[(Shared cache)]
    w1 --> p1[(Primary database)]
    p1 --> s1[(Copy for reading and for failure)]
    j1[Workers for emails and payments] --> p1
  end
  subgraph c2[Cell 2]
    w2[the same]
  end
  c1 --> files[Object storage: pictures, encrypted backups]
```

A **cell** is a complete copy of the system for a group of restaurants. At a million people, one of 50 cells carries about 20,000 people, 400 live requests and 3 orders a second, with twice that at the peak. A cell that fails touches 2 of 100 restaurants, not all of them. Growing means adding cells of a size that was already proven.

| Today | Change needed to grow |
|---|---|
| The web container keeps no order or sign-in in its own memory | already fits several containers |
| Places, kitchen steps, refunds and emails are conditional database changes that may arrive twice | already fits several containers and workers |
| One release is one image with all versions fixed | already fits: every container of every cell is identical |
| Hours, areas, texts and prices are data, not code | already fits many restaurants |
| Finished pages are files inside one container | kept at the edge of the [network](https://developers.cloudflare.com/cache/concepts/default-cache-behavior/), emptied when a menu changes |
| Pictures are in a folder of one server | object storage |
| One worker looks for due work every 20 seconds | several workers that share the job list |
| Limits per visitor are database rows | shared cache |
| One database | a primary for writing and copies for reading, with [automatic routing](https://mariadb.com/docs/maxscale/reference/maxscale-routers/maxscale-readwritesplit); cart, time slots and payments always ask the primary |
| The kitchen screen asks every 10 seconds | the server tells the screen when something changed |
| One restaurant for each installation | a directory that creates a restaurant, gives it an address and moves it between cells |

| Outside limit | Number | Consequence |
|---|---|---|
| [Stripe](https://docs.stripe.com/rate-limits) | 100 requests a second for one account in live mode, 25 in test mode | each restaurant has its own Stripe account, so 167 orders a second are spread over thousands of accounts |
| Mailbox used today | about 10 emails an hour and 20 a day | enough for tests only; a real restaurant needs a sending service |
| Menu guide | 5 USD a month | when it is used up, the free guide answers. Visitors cannot make it expensive |

## Stages, and what must be proven at each

No date is promised. A stage counts only when its proof exists.

| Stage | People at once | Design | Proof |
|---|---|---|---|
| 0, today | 150 measured on a PC | one server, page cache, one database | the table "Measured" |
| 1 | 1,000 | outside alarm, backup in a second place, menus at the edge, sending service for emails | one hour at full load on a copy of the live server: 95 of 100 live requests under 800 ms, less than 1 error in 1,000; a restore within the target time |
| 2 | 10,000 | several web containers behind a load balancer, shared cache, database copy, object storage, several workers. This is the first cell | the same, plus one container and then the primary database switched off during the load without a lost or doubled order |
| 3 | 100,000 | many restaurants, directory, 5 cells, [waiting room](https://developers.cloudflare.com/waiting-room/) | the same, plus a new restaurant ready in minutes, one restaurant moved between cells, one cell switched off without effect on the others, and no way to read another restaurant's data |
| 4 | 1,000,000+ | about 50 cells in several regions | full load for an hour, loss of one region, and a known cost for each restaurant |

Load tests run only against a copy, with a stand-in for Stripe, and only after their price is known.

## Uptime

**Target: 99% a month.** That [allows](https://sre.google/sre-book/availability-table/) 7.2 hours a month in which the site does not work. A real restaurant should aim for 99.9%, which is 43 minutes.

"Works" means all of this from outside, checked every few minutes: the menu opens, `/wp-json/rd/v1/health` answers with 200, and the certificate is valid for 14 more days.

| Target | This site | A real restaurant |
|---|---|---|
| Works, each month | 99% | 99.9% |
| Page from the server, 95 of 100 | 600 ms | 600 ms |
| Adding a dish, 95 of 100 | 800 ms | 800 ms |
| Data that may be lost | 24 hours | 15 minutes |
| Time until it works again | 8 hours | 1 hour |

All of these are targets.

| If this stops | What still works |
|---|---|
| Stripe | cash at pickup and at the door |
| Mail | the order page shows the confirmation; emails are tried for about a day; the kitchen reads "not sent" |
| Menu guide's AI | the free guide |
| Kitchen tablet | the restaurant gets each order by email; the screen itself warns |
| Database | a page in both languages with the phone number; it comes back by itself |
| A bad release | the start fails, and the release before comes back by itself |
| The server | nothing. One server is one point of failure; stage 2 ends that |

What exists towards the target: a health address with six checks, encrypted backups every night, practised restore and return to an older release in a rehearsal, a comparison of every file after each release. What is missing: an outside check with an alarm, a backup copy in a second place, and a restore on the live server. They are the [first step of the roadmap](roadmap.md).

When a month misses its target, new features wait until the cause is fixed.
