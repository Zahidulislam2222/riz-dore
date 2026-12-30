# Third-party licenses

State of 31 December 2026. Each package stays under its own license; the [license of this project](../LICENSE) does not change it.

## Part of the site

| Package | Use | License |
|---|---|---|
| WordPress 7.2.0 | pages, accounts | GPL-2.0-or-later |
| WooCommerce 11.4.1 | cart, taxes, orders | GPL-3.0 |
| WooCommerce Stripe Gateway 11.3.0 | card payment in test mode | GPL-3.0 |
| Two Factor 0.17.0 | second sign-in step | GPL-2.0-or-later |
| WooCommerce PayPal Payments 4.2.3 | in the image, but not loaded and not offered | GPL-2.0 |
| French language packs of WordPress, WooCommerce and Stripe Gateway | texts | as their packages |
| `content/shop-words.json`: words of WooCommerce, its add-ons and Two Factor, with translations | texts that the language packs miss | as their packages |
| Gabarito | typeface, served by the site itself | OFL-1.1 |
| MariaDB 11.4 | database | GPL-2.0 |
| PHP 8.4, Apache | run the site | PHP License, Apache-2.0 |

Versions and checksums are fixed in `docker/Dockerfile` and `.env.example`. None of these files is changed.

## Only for building and testing

| Group | License |
|---|---|
| esbuild, ESLint, typescript-eslint, type packages | MIT |
| TypeScript, Playwright | Apache-2.0 |
| axe-core for Playwright | MPL-2.0 |
| PHPUnit | BSD-3-Clause |
| PHPStan, WordPress coding standards, WordPress and WooCommerce stubs | MIT |
| Mailpit, test mailbox | MIT |

They are not sent to visitors.

## Services

Cloudflare, Stripe, Anthropic, OpenStreetMap and GitHub are used under their own terms. Map data © OpenStreetMap contributors, ODbL. Names of products and companies belong to their owners, who have not checked or recommended this project.

## Own work

Theme, plugin, texts and design were made for this project. The food pictures were made with AI for this project; the recipe of each one is in `content/pictures.json`. They show no people and no brands.
