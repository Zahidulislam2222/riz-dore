#!/bin/sh
# Runs once per start with the migration user. Safe to repeat.
set -eu
export RD_DB_ROLE=migration
cd /usr/src/wordpress
if ! wp core is-installed 2>/dev/null; then
  # A throw-away password goes on the command line. The real one is read from the environment inside PHP,
  # so it never shows up in a log or a process list.
  wp core install --url="$SITE_URL" --title="Riz Doré" --admin_user="$ADMIN_USER" \
    --admin_email="$ADMIN_EMAIL" --admin_password="$(head -c 48 /dev/urandom | base64 | tr -d '\n')" --skip-email
  wp eval 'wp_set_password( getenv( "ADMIN_PASSWORD" ), 1 );'
fi
wp core update-db --quiet
for plugin in woocommerce woocommerce-gateway-stripe two-factor riz-dore-ordering; do
  wp plugin is-active "$plugin" 2>/dev/null || wp plugin activate "$plugin"
  wp plugin is-active "$plugin"
done
# PayPal is loaded only when its sandbox values are there. Without them it would call PayPal for nothing.
if [ -n "${PAYPAL_CLIENT_ID:-}" ] && [ -n "${PAYPAL_CLIENT_SECRET:-}" ]; then
  wp plugin is-active woocommerce-paypal-payments || wp plugin activate woocommerce-paypal-payments
elif wp plugin is-active woocommerce-paypal-payments; then
  wp plugin deactivate woocommerce-paypal-payments
fi
wp theme activate riz-dore --quiet
wp rizdore install
if wp plugin is-active woocommerce-paypal-payments; then
  wp rizdore paypal
fi
