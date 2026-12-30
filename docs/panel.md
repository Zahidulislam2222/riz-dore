# Guide for the restaurant team

Everybody signs in at [`/compte/`](https://riz-dore.zahidul-islam.com/compte/) (English: `/en/account/`) and arrives at their own screen. The top of the screen shows the role in words and in its own color. "Français" and "English" change the language. Everything works on a phone.

| Role | Screen | Color |
|---|---|---|
| Kitchen | kitchen screen only | grey |
| Staff | panel: orders and menu | blue |
| Manager | panel: also money, hours, texts and customers | purple |
| Owner | panel: everything, and the team | dark brown |

On the live site, managers and owners get a code by email at each sign-in.

## Kitchen screen

![Kitchen screen with four columns](img/kitchen.webp)

1. Open the screen on a tablet and tap **Start the shift with sound**. Browsers play sound only after one tap.
2. A new order appears by itself, with sound. Tap **Accept**. The customer sees it at once.
3. Tap **It is ready**, then **Handed over**. For a delivery: **Out for delivery**, then **Delivered**.

| Need | Button or sign |
|---|---|
| More time | **+ 10 minutes**, up to 60. The customer sees the new time |
| It cannot be made | **Refuse the order**, with a reason. Only before it was accepted. An online payment goes back |
| Paper | **Print** |
| Money at the counter or door | **Collect: amount** stands on the order. **Paid online** needs nothing |
| A payment came too late for its time | **To confirm: call the customer** |
| Note the number of the certified billing system | **Recorded in the billing system** |
| "Connection lost" | new orders do not arrive on this screen: check the Wi-Fi and the emails |
| "Cancelled, do not cook" | the customer or the restaurant cancelled |

Two tablets can be used together. If both tap the same button, the second reads "Another screen already did it".

## Panel

![List of orders in the panel](img/panel-orders.webp)

| Part | Who | What it does |
|---|---|---|
| Today | staff | what is in progress, and **Pause orders** when the kitchen is too full |
| Orders | staff | find by number, name, email, phone, day or status; move on, cancel, send an email again. Managers also refund |
| Dishes | staff | add, change, copy, hide, **Mark sold out**, move, delete and bring back |
| Categories | staff | names and order of the groups |
| Choices and extras | staff | sides, spice levels, sauces, with an extra price and allergens |
| Home page photos | staff | pictures of the home page |
| Promo codes | manager | percent or amount, last day, number of uses |
| Hours | manager | up to two periods a day, holidays, places for each quarter of an hour, preparation time |
| Delivery | manager | pickup and delivery on or off, areas by postal code, fee, smallest order, highest order that may be paid in cash |
| Restaurant details | manager | name, phone, address, map, logo, links, announcement, privacy contact, address for order emails |
| Site texts | manager | words of the home page and the privacy page, in both languages |
| Sales | manager | orders, sales, refunds, taxes, best dishes, and a file for a spreadsheet |
| Customers | manager | find a person and their orders, delete their data |
| Team | owner | invite a person, change the role, remove access |
| Change log | manager | who changed what in the last 90 days |
| Help | staff | short answers to daily questions |

![Dishes in the panel](img/panel-dishes.webp)

## Daily questions

| Question | Answer |
|---|---|
| A dish is sold out | Dishes, **Mark sold out**. **Make available** when it is back |
| Add a dish | Dishes, **Add a dish**: name in both languages, price before tax, allergens, photo |
| Which photo? | JPG, PNG or WebP, 15 MB at most. Square and from above looks best. A phone photo is made smaller by itself, and the place where it was taken is removed |
| Allergens | nothing ticked means "ask us" on the site. Tick "none" only when you are certain |
| "Halal" | shown only with the full name of the certifier |
| Cancel an order | open it, **Cancel the order**. Everything paid online goes back and the customer gets an email |
| Give a part back | manager: open the order, **Refund an amount**. For cash, hand the money back and record it there |
| A refund did not go through | look in Stripe first. Then **Try the refund again**, or **Already refunded another way** |
| Close for a holiday | Hours, first and last closed day |
| Somebody leaves | Team, remove their access the same day |
| Forgotten password | sign-in page, **Forgotten password** |

Changes are visible on the site at once. Orders that were placed before a price change keep their price.
