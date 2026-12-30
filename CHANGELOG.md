# Changes

Newest first. Dates are in the builder's time zone, UTC+6.

## 31 December 2026: public documents

- Documents for restaurants and developers: architecture, server addresses, team guide, security, law and privacy, scale and uptime, operations, testing, roadmap, third-party licenses.
- License: GPL-2.0-or-later for the code; name, texts, pictures and design are reserved.

## 31 December 2026: after the live test in every role

- A refused order leaves nothing behind. Before, it could stay in the customer's list as "waiting for the payment" and use up a promo code.
- Unsent emails are tried for about a day instead of an hour. Confirmations go first, outdated messages are dropped, and the kitchen is told after about an hour.
- A new dish added in the English panel keeps its French name on the French menu.
- The black WordPress bar no longer covers the restaurant's own screens.
- The street address reads as one clean line in the kitchen and in emails.

## 30 December 2026: a look for each role, updates without the root password

- Every role has its own color and its name on the screen.
- The language stays the same after the sign-in code.
- New releases go through one locked server command that accepts only the site's own files, saves the data first and goes back by itself when a start fails.

## 30 December 2026: live

- The site is online with its own certificate, nightly encrypted backups and real emails.

## 30 December 2026: panel, accounts and tracking

- Panel with 16 parts for owner, manager and staff, made for a phone.
- Customer accounts, password reset by email, order tracking, "order again", cancellation.
- Refunds in full or in part, promo codes, sales, change log, photos from a phone.
- Allergens that nobody filled in say "ask us" everywhere.

## 29 December 2026: the ordering site

- Menu, choices, "2 meals for 1 price", cart, time slots, pickup and delivery by postal code, GST and QST.
- Card through Stripe in test mode, cash at pickup and at the door.
- Kitchen screen with sound, confirmation emails, menu guide with AI and with fixed rules.
- French and English, deletion of personal data after 30 days, backup, restore and rollback scripts.
