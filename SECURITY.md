# Security

## Report a problem

Please report it privately: open the **Security** tab of this repository and choose **Report a vulnerability**, or write to the address on the site's [privacy page](https://riz-dore.zahidul-islam.com/en/privacy/). Do not open a public issue.

Say what you found, how to repeat it and what it allows. Please use only accounts and orders of your own, do not read or change other people's data, and do not run load or denial-of-service tests against the live site.

| Step | Target |
|---|---|
| We confirm that we received it | 3 working days |
| First assessment | 10 working days |
| Fix for a serious problem | 30 days, sooner if it is being used |
| Public note | together with you, after the fix |

Good-faith research inside these rules is welcome. Only the newest version is supported.

## What is protected

| Threat | Control |
|---|---|
| A changed price, choice, offer or fee | the browser sends ids only; the server prices again in the cart and at checkout. Every way to pay an order goes through the same rules |
| Card data | never reaches this server: it is typed into Stripe's own fields |
| A real charge by accident | live Stripe keys are refused; keys are never saved in the database or its backups |
| A forged or repeated payment message | the signature is checked by the official add-on; a repeated message changes nothing |
| Paying back too much | the sum is read again inside a database lock, and Stripe is asked first what it already paid back. A cancellation writes the debt down before that, so an interrupted one is finished later |
| Reading someone else's order | a tracking page needs the order's long key; it shows no phone number and no address. Search by number and email is limited, and all wrong answers look the same |
| A guessed password | 8 wrong tries in 15 minutes close the sign-in for that visitor, also for the right password; at least 10 characters; the same words for a wrong name and a wrong password |
| A stolen password of a manager or owner | a code by email at each sign-in; the technical administrator can use an authenticator app instead |
| Staff doing more than they may | each panel part, form and address checks the right on the server. Team members have no WordPress rights at all |
| Forms sent from another website | one-time codes of WordPress (nonces) on every change |
| Harmful text in a note or name | escaped wherever it is shown; 200 characters; a spreadsheet file cannot start a formula |
| Database injection | prepared queries only, checked by a coding standard on every change |
| Harmful uploads | only real pictures up to 15 MB; they are drawn again, extra data is removed, and the picture folder runs no program |
| A visitor faking another address | the address is taken from Cloudflare only when the connection really comes from Cloudflare |
| Orders that only block time slots | 3 unpaid orders at a time, holds end after 30 minutes, 5 pay-later orders a day |
| Changing the program through the website | WordPress cannot install, update or edit anything; everything is part of the image |
| A stolen update access | the upload user may run one command that belongs to root. It accepts files of our theme, plugin, settings and texts only, which run inside the containers |
| Reaching the database | internal network only. The website's database user cannot change the structure; setup uses another one |
| A tricked menu guide | no tools, no private data, checked prices, fixed budget |
| Leaked keys and unsafe packages | every commit is scanned for keys and unsafe patterns; packages are checked on every change; versions and checksums of everything in the release image are fixed |

Answers carry headers against framing, wrong file types and unencrypted connections.

## Checked by

| Check | When | Result |
|---|---|---|
| gitleaks and semgrep on GitHub, plus bandit before each commit | every change | no open finding |
| `npm audit`, `composer audit` | every change | no known fault on 31 December 2026 |
| Trivy on the release image | 29 December 2026, before going live | every known fault with a fix is fixed, except one low one in the PayPal add-on, which is not loaded. 1 critical and 117 high ones in Debian packages had no fix yet |
| Review by a separate AI reviewer who did not write the code | before each large release | every serious finding was fixed and got a test |

**Limits:** no outside company has tested the site yet; it is on the [roadmap](docs/roadmap.md). The page rules do not limit scripts yet, because WooCommerce and Stripe need several; a stricter rule comes before real payments.

What is stored and for how long: [law and privacy](docs/legal.md#what-is-stored-and-for-how-long).
