# For developers

Start the project as described in the [README](README.md#run-it). [Architecture](docs/architecture.md) explains the parts.

## Rules that hold

- Restaurant rules live in the plugin. The theme only shows.
- The server decides every price, choice, offer, fee, time and permission. The browser shows the answer.
- Whole cents in calculations. UTC in the database, Montréal time on screen.
- Taking or giving back a place is one conditional database change inside a transaction. Never read first and write later.
- French and English in the same change. French is written first.
- Values belong in `config/`, words in `content/`, design values in `frontend/tokens.json`. The owner's changes lie over them.
- Escape on output, check right and nonce on every write, prepared queries only.
- Use documented hooks. Never edit WordPress, WooCommerce or an add-on.
- A new package needs a reason and nothing existing that does the job.
- Allergens: "unknown" is never shown as "none".
- No pork and no alcohol, in dishes, pictures and texts.

## Before a pull request

```sh
docker compose run --rm test
docker run --rm -v "$PWD:/app" -w /app composer:2 vendor/bin/phpcs -q
docker run --rm -v "$PWD:/app" -w /app composer:2 vendor/bin/phpstan analyse --memory-limit=2G --no-progress
cd frontend && npx playwright install chromium && npm run build && npm run check && npm run lint && npm test && npm run e2e
```

GitHub runs the same checks and scans for keys and unsafe patterns. A fault that was fixed gets a test that fails on the old code. A change of a screen is looked at on a phone size, in both languages.

## Database changes

A new numbered file in `wp-content/plugins/riz-dore-ordering/migrations/`. The release before must still work with it, because a failed start goes back by itself. Try it with `tests/release/rehearse.sh`, which also upgrades from an older release.

## Terms

Code you send is accepted under GPL-2.0-or-later, as described in [LICENSE](LICENSE). For texts and pictures you allow this project to use, change and publish them. Send only what is yours.
