# Roadmap

Everything on this page is planned. What exists today is in the [change list](../CHANGELOG.md). Order matters more than dates; no date is promised.

| Step | What | Why | Done when |
|---|---|---|---|
| 1 | Safe operation: outside check with an alarm, backup copy in a second place, restore practised on a server | a fault must be seen and undone quickly | a test copy of the site that is stopped raises an alarm within 10 minutes, and a restore was done within the [target time](scale-and-uptime.md#uptime) |
| 2 | Real people and devices: phones, a kitchen tablet for a whole shift, a screen reader, five people who order for the first time, a professional French reader, emails to the large mail providers | tests cannot replace people | all five finish an order alone, the tablet misses no order, no open serious finding |
| 3 | First load test on a copy of the live server: 1,000 people at once | a number instead of an estimate | proof of [stage 1](scale-and-uptime.md#stages-and-what-must-be-proven-at-each) |
| 4 | Outside security test, and a page rule that allows only known scripts | needed before real cards | no open serious finding |
| 5 | Ready for a real restaurant: everything in [law and privacy](legal.md) that the restaurant adds, own name and pictures, sending service for emails, live payments | each row must be true for that business | a lawyer and an accountant confirmed the list, and a first real order was paid, billed, cooked, handed over and one was paid back |
| 6 | Connection to the certified billing system | today the kitchen notes the number of the bill by hand | an order arrives there by itself, tested with the maker of that system |
| 7 | Table orders by QR code, and orders to a hotel room | the same kitchen screen for guests in the house | a guest orders without an account and the order names the table or room |
| 8 | Stock by portions, preparation time by dish | "sold out" by itself, better times | the last portion is sold once, with 20 people at the same moment |
| 9 | Several restaurants in one system, each with its own team, money and data | a group or a hotel runs all of them in one place | no way to read another restaurant's data, tested for every address |
| 10 | Growth stages 2 to 4, up to 1,000,000+ people at once | scale | the proof listed for each stage |
| 11 | Other provinces, then the EU and the US | larger market | taxes tested against official examples, and the rows in [law and privacy](legal.md#other-countries-later) are true |

## What will not change

- The server decides every price.
- An allergen nobody filled in is never shown as "none".
- Ordering works without an account.
- No advertising trackers, no sale of data.
- The AI guide never changes an order.
