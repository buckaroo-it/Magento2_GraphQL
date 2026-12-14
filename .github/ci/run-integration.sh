#!/usr/bin/env bash
# Runs this module's integration tests in a shop built by build-magento.sh.
# Usage: run-integration.sh <shop dir>
# DB_HOST, DB_USER, DB_PASSWORD, DB_NAME: an empty MySQL/MariaDB database. SEARCH_HOST, SEARCH_PORT: OpenSearch.
# The Magento test framework installs a fresh shop into that database before the tests.
set -euo pipefail

CI_DIR="$(cd "$(dirname "$0")" && pwd)"
SHOP_DIR="$(cd "$1" && pwd)"
cd "$SHOP_DIR"

# Magento 2.4.7's test framework fails a test on every warning raised while its fixtures run, also on warnings
# suppressed with @. colinmollenhour/cache-backend-file 1.4.9 raises one when a cache tag file does not exist yet;
# 1.4.8 checks for the file first. Later Magento versions ignore suppressed warnings there.
FRAMEWORK="$(composer show magento/framework 2>/dev/null || true)"
if grep -qE '^versions : \* 103\.0\.7(-p[0-9]+)?$' <<< "$FRAMEWORK"; then
    composer require --no-interaction --no-progress "colinmollenhour/cache-backend-file:1.4.8"
    # Newer libxml builds reject 2.4.7's esconfig.xsd as not deterministic; 2.4.8 rewrote it and 2.4.7's
    # esconfig.xml is valid against the new one.
    cp "$CI_DIR/magento-2.4.7/esconfig.xsd" vendor/magento/module-elasticsearch/etc/esconfig.xsd
fi

cd "$SHOP_DIR/dev/tests/integration"

cat > etc/install-config-mysql.php <<PHP
<?php
return [
    'db-host' => '${DB_HOST:-127.0.0.1}',
    'db-user' => '${DB_USER:-root}',
    'db-password' => '${DB_PASSWORD:-root}',
    'db-name' => '${DB_NAME:-magento_integration_tests}',
    'db-prefix' => '',
    'backend-frontname' => 'backend',
    'search-engine' => 'opensearch',
    'opensearch-host' => '${SEARCH_HOST:-127.0.0.1}',
    'opensearch-port' => ${SEARCH_PORT:-9200},
    'admin-user' => \Magento\TestFramework\Bootstrap::ADMIN_NAME,
    'admin-password' => \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD,
    'admin-email' => \Magento\TestFramework\Bootstrap::ADMIN_EMAIL,
    'admin-firstname' => \Magento\TestFramework\Bootstrap::ADMIN_FIRSTNAME,
    'admin-lastname' => \Magento\TestFramework\Bootstrap::ADMIN_LASTNAME,
    'disable-modules' => 'Magento_TwoFactorAuth,Magento_AdminAdobeImsTwoFactorAuth',
];
PHP

php -d memory_limit=-1 ../../../vendor/bin/phpunit -c phpunit.xml.dist \
    ../../../vendor/buckaroo/magento2graphql/Test/Integration
