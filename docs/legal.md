# Law and privacy

Written for restaurant owners and developers. Sources were checked on 31 December 2026. This page describes engineering and responsibilities. It is not legal advice, and no certification or legal approval is claimed.

**Where it stands:** Riz Doré is an independent project. Payments are tests, no money is taken and nothing is prepared or delivered. The site is built the way a restaurant in Québec would need it. This page says what is in place and what a restaurant must add before real orders. A lawyer and an accountant have to confirm the list for each business.

## Québec and Canada

| Rule | What it asks for | In place now | What the restaurant adds |
|---|---|---|---|
| [Mandatory billing](https://www.revenuquebec.ca/en/businesses/sector-specific-measures/mandatory-billing/mandatory-billing-restaurant-sector/), Revenu Québec | each sale goes through a certified sales recording system that works with the WEB-SRM, and the customer gets its bill. Orders through a [digital platform](https://www.revenuquebec.ca/en/businesses/sector-specific-measures/mandatory-billing/mandatory-billing-restaurant-sector/mandatory-billing-information-specific-to-the-restaurant-sector/) are named as an own kind of service | **this site is not a certified system.** Its emails are confirmations and never called a bill; the kitchen can note the number of the bill on each order | a certified system, used for every order of this site too; ask Revenu Québec how to enter them |
| Privacy act for businesses, [P-39.1](https://www.legisquebec.gouv.qc.ca/en/document/cs/p-39.1), changed by Law 25 | a named person in charge, a clear policy, an assessment for new systems and before data leaves Québec, a register of incidents, access, correction, deletion | privacy page in both languages with the person in charge; correction and deletion in the account; deletion after 30 days; no tracking | own person in charge, written assessment, contracts with the service companies, incident register |
| [PIPEDA](https://www.priv.gc.ca/en/privacy-topics/privacy-laws-in-canada/the-personal-information-protection-and-electronic-documents-act-pipeda/pipeda_brief/), Canada | applies when personal data crosses a border in business | same controls | steps for reporting a breach |
| Consumer Protection Act, [P-40.1](https://www.legisquebec.gouv.qc.ca/en/document/cs/p-40.1), distance contracts | seller's identity and all costs before the order, a chance to correct mistakes, a copy | total with fee and both taxes before the order; everything can be changed until the last step; confirmation on screen and by email; cancellation until the kitchen accepts | legal name, street address, phone; a lawyer confirms how the rules apply to freshly made meals |
| [Tips](https://www.opc.gouv.qc.ca/en/consumer/topic/price-discount/tips), since 7 May 2025 | a suggested tip is calculated before taxes and shown neutrally | the site asks for no tip | the same rule on its own payment terminal |
| [Prices that can really be paid](https://competition-bureau.canada.ca/en/guide-2022-amendments-competition-act), Competition Act | no fixed extra charge that appears only at the end | delivery fee and minimum are shown in the cart; there is no other fee | confirm its own fees |
| [French language](https://www.oqlf.gouv.qc.ca/francisation/droits_linguistiques/droits/produits-information-services-en-francais.html), Charter | site, menu and customer papers in French, at least as good as in English | French is the first language: pages, errors, checkout and emails | approve its own French texts |
| [Allergens](https://www.quebec.ca/sante/alimentation/allergies-alimentaires/gestion-allergies-alimentaires-industrie-commercants), Government of Québec | restaurants have a duty to tell customers about allergens in their food | allergens on every dish and every option; "ask us" when nobody filled them in, never "none" | true and current data for each recipe, trained staff |
| ["Halal"](https://gazette.gc.ca/rp-pr/p2/2014/2014-04-23/html/sor-dors76-eng.html), Food and Drug Regulations | the claim needs the name of the person or body that certified the food | the site shows the word only when the claim and the certifier's name are both filled in | a valid certificate |
| [Restaurant permit](https://www.quebec.ca/entreprises-et-travailleurs-autonomes/permis-certifications/permis-restauration-vente-detail) | permission to prepare and sell food | - | the permit, for its own kitchen and delivery |
| Sales tax | GST 5% and QST 9.975% | both calculated on dishes and delivery, to the cent, tested against a table made by hand | registration numbers; confirm special cases with an accountant |
| Anti-spam law | consent and a way to unsubscribe for advertising | only emails about an order or an account | consent before any newsletter |

Some official pages, among them those of Revenu Québec, LégisQuébec and the consumer office, refuse automatic reading. Their content was checked through a search service, not word by word. Open the links for the full text.

## Other countries, later

| Rule | When it matters | What it would mean |
|---|---|---|
| EU GDPR ([text](https://eur-lex.europa.eu/eli/reg/2016/679/oj)) | the site aims at people in the EU | legal basis for each use, contracts with processors, transfer terms, representative, breach steps |
| EU [food information for distance selling](https://food.ec.europa.eu/food-safety/labelling-and-nutrition/food-information-consumers-legislation/distance-selling_en) | food offered online in the EU | allergen information in the form each country asks for; the site already keeps it for each dish |
| US [menu labeling](https://www.fda.gov/food/nutrition-food-labeling-and-critical-foods/menu-labeling-requirements), FDA | chains of 20 or more locations under one name | calories on the menu; the site has no calorie field yet |
| US states and cities | sales in a state | own sales taxes, privacy laws and delivery rules for each place |

## Everywhere

| Rule | In place now | Before real payments |
|---|---|---|
| Card rules, PCI DSS ([Stripe's guide](https://stripe.com/guides/pci-compliance)) | card numbers are typed into Stripe's own fields and never reach this server; live keys are refused | yearly self-assessment. The [short form SAQ A](https://blog.pcisecuritystandards.org/important-updates-announced-for-merchants-validating-to-self-assessment-questionnaire-a) also asks for protection of the payment page against foreign scripts; a stricter script rule is on the [roadmap](roadmap.md) |
| People must know that they talk to an AI, [EU AI Act, Article 50](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-50) | the guide says it before the first question and names the company that gets the question | - |
| Accessibility, [WCAG 2.2](https://www.w3.org/TR/WCAG22/) | target AA; automatic checks on the pages, order by keyboard alone | a check with a screen reader and an outside audit |

## What is stored, and for how long

| What | Why | Deleted |
|---|---|---|
| Order: name, phone, email, address for a delivery, dishes, time, notes | to prepare it and reach the customer | after 30 days |
| Account: email, name, and what the customer adds | optional, wanted by the customer | by the customer at any time, or after 24 months without a visit |
| Encrypted backup copies | against loss | 14 days later |
| Server log with a shortened internet address, no names, no order keys | to find faults | after 7 days |
| Fingerprint of the internet address | limits against abuse | counters: within about a day after the limit ends; beside an order: with the order, after 30 days |
| Who in the team changed what | to explain a change | after 90 days |
| Sales figures for each day, without names | bookkeeping overview | they stay |
| Questions to the menu guide | - | not stored by the site. Anthropic [deletes them within 30 days](https://privacy.claude.com/en/articles/7996866-how-long-do-you-store-my-organization-s-data), longer if they break its rules |

A money refund that is still owed keeps its order until it is settled. After a restored backup, the deletion runs before the site opens.

The site's own cookies are for the cart and for signing in only. Stripe adds its own on the order page to prevent fraud. There is no advertising and no audience measurement. The words for visitors are on the [privacy page](https://riz-dore.zahidul-islam.com/en/privacy/).

A restaurant with real sales has to keep its invoices for years. That belongs in its certified billing system; the 30 days here are for personal data of the site.

## Rights and how they work here

| A person asks to | What happens |
|---|---|
| see their data | the account shows details and orders; others write to the person in charge |
| correct it | in the account |
| delete it | "Delete my account", or a manager deletes everything of a person in the panel. Orders of a deleted account disappear after their 30 days, or at once when a manager deletes the person. An order in preparation is finished first |
| complain | at the [Commission d'accès à l'information](https://www.cai.gouv.qc.ca) |

## Companies that process data

| Company | For what | What it receives |
|---|---|---|
| Cloudflare | protection of the site | the visitor's internet address and the traffic |
| Hosting company in Europe | server, database, mail | everything the site stores |
| Stripe, test mode | card payment | card data typed into its fields, amount, contact details of the order |
| Anthropic | menu guide, when a question is asked | the question and up to three earlier ones; no name, no order |
| OpenStreetMap | map, only after a click | the visitor's internet address |

The server is in Europe, so data leaves Québec. A restaurant decides after its own assessment whether to host in Canada instead; the site runs on any server with Docker.

## If data is lost or seen by a stranger

1. Stop the leak: pause orders, close the access, change passwords and keys.
2. Write down what happened, when, which data and how many people. This is the incident register.
3. Judge the risk of serious harm with the person in charge. If there is one, tell the Commission and the people concerned without delay.
4. Repair, test, and write down the lesson.
