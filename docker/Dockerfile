# Everything WordPress needs is baked into the image, so a release is one immutable unit.
FROM wordpress:cli-php8.4@sha256:7da175c88b14338ff0ca9ae97171681b4c6254bec45a0c74fc8e939381835165 AS cli

FROM wordpress:7.2.0-php8.4-apache@sha256:0e2cddfaa14243973d6954a01d82f73e6c493cb350b4458a1a9230694118b311 AS base
ADD --checksum=sha256:6070f03b539574e8f74e1fecbe46f310f8319bdc5b75e67f2c080c1f0834b478 https://downloads.wordpress.org/plugin/woocommerce.11.4.1.zip /tmp/zips/woocommerce.zip
ADD --checksum=sha256:8b3ee8319147efacbb152c4c5792a34b023f04c9f5f0dab4e1bba4f9ae86de6b https://downloads.wordpress.org/plugin/woocommerce-gateway-stripe.11.3.0.zip /tmp/zips/stripe.zip
ADD --checksum=sha256:980c90cca48817696e2c45b7f55dccc10db9fd37e256a88a48097c5e15120e8e https://downloads.wordpress.org/plugin/woocommerce-paypal-payments.4.2.3.zip /tmp/zips/paypal.zip
ADD --checksum=sha256:4d1b0f8e5d82e24876c2b4e86f119122e28a8dbaf76dfde495173226c3356f37 https://downloads.wordpress.org/plugin/two-factor.0.17.0.zip /tmp/zips/two-factor.zip
COPY docker/languages/ /tmp/languages/
COPY --from=cli /usr/local/bin/wp /usr/local/bin/wp
WORKDIR /usr/src/wordpress
RUN set -eux; \
    find /etc/apache2 -name '*.conf' -type f -exec sed -ri -e "s!/var/www/html!$PWD!g" -e "s!Directory /var/www/!Directory $PWD!g" '{}' +; \
    rm -rf wp-content/plugins/* wp-content/themes/* xmlrpc.php readme.html license.txt wp-config-docker.php wp-config-sample.php; \
    unpack() { php -r '$z = new ZipArchive(); if ($z->open($argv[1]) !== true || !$z->extractTo($argv[2])) { exit(1); }' "$1" "$2"; }; \
    for zip in /tmp/zips/*.zip; do unpack "$zip" wp-content/plugins; done; \
    mkdir -p wp-content/languages/plugins wp-content/uploads; \
    unpack /tmp/languages/core.zip wp-content/languages; \
    unpack /tmp/languages/woocommerce.zip wp-content/languages/plugins; \
    unpack /tmp/languages/stripe.zip wp-content/languages/plugins; \
    rm -rf /tmp/zips /tmp/languages; \
    chown -R www-data:www-data wp-content/uploads; \
    sed -ri 's!^(\s*CustomLog\s+\S+\s+)combined!\1rd!' /etc/apache2/sites-available/*.conf; \
    sed -ri 's!^CustomLog.*!# replaced by the site log!' /etc/apache2/conf-available/other-vhosts-access-log.conf; \
    a2enmod headers expires >/dev/null
COPY docker/wp-config.php ./wp-config.php
COPY docker/page-cache.php ./wp-content/advanced-cache.php
COPY docker/down.php ./wp-content/db-error.php
COPY docker/down.php ./wp-content/php-error.php
COPY docker/php.ini /usr/local/etc/php/conf.d/riz-dore.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/riz-dore.conf
COPY docker/setup.sh docker/jobs.sh /usr/local/bin/
RUN chmod 0755 /usr/local/bin/setup.sh /usr/local/bin/jobs.sh
ENTRYPOINT ["docker-php-entrypoint"]
CMD ["apache2-foreground"]

FROM base AS release
# No compilers or kernel headers on the live site. The check stops the build if PHP lost a library with them.
RUN set -eux; \
    echo 'opcache.validate_timestamps = 0' >> /usr/local/etc/php/conf.d/riz-dore.ini; \
    apt-get purge -y --auto-remove $PHPIZE_DEPS linux-libc-dev; \
    if find /usr/local/lib/php/extensions /usr/local/bin /usr/lib/apache2/modules -type f -exec ldd '{}' ';' 2>/dev/null | grep 'not found'; then exit 1; fi; \
    test "$(php -m 2>&1 | grep -icE '^(gd|imagick|intl|mysqli|zip|exif|bcmath|curl|mbstring|openssl)$')" -eq 10; \
    curl --version >/dev/null
COPY config/ /usr/src/riz-dore/config/
COPY content/ /usr/src/riz-dore/content/
COPY wp-content/themes/riz-dore/ wp-content/themes/riz-dore/
COPY wp-content/plugins/riz-dore-ordering/ wp-content/plugins/riz-dore-ordering/
