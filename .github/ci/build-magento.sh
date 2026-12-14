#!/usr/bin/env bash
# Builds a throwaway Magento shop with the Buckaroo plugin and this module, then compiles it.
# Usage: build-magento.sh <magento version> <module checkout> <shop dir>
# PLUGIN_REF: branch of buckaroo-it/Magento2 to install (default develop). PLUGIN_ALIAS: version it stands for.
# SKIP_COMPILE=1: stop before setup:di:compile.
set -euo pipefail

MAGENTO_VERSION="$1"
MODULE_DIR="$(cd "$2" && pwd)"
SHOP_DIR="$3"
PLUGIN_REF="${PLUGIN_REF:-develop}"
PLUGIN_ALIAS="${PLUGIN_ALIAS:-2.8.0}"
MIRROR="https://mirror.mage-os.org/"

export COMPOSER_NO_INTERACTION=1 COMPOSER_MEMORY_LIMIT=-1

composer create-project --no-install --no-progress --repository-url="$MIRROR" \
    "magento/project-community-edition=$MAGENTO_VERSION" "$SHOP_DIR"
cd "$SHOP_DIR"

# The project template points at repo.magento.com, which needs a login; the Mage-OS mirror does not.
composer config --unset repositories.0
composer config repositories.magento composer "$MIRROR"
# no-api: clone with git, so no GitHub token or API rate limit is involved.
composer config repositories.buckaroo-plugin '{"type": "vcs", "url": "https://github.com/buckaroo-it/Magento2", "no-api": true}'
composer config repositories.buckaroo-graphql "{\"type\": \"path\", \"url\": \"$MODULE_DIR\", \"options\": {\"symlink\": true}}"
composer config --no-plugins allow-plugins true
# Magento's own dependencies can carry advisories; this shop is thrown away after the job.
# block-insecure exists from Composer 2.9; older versions do not block on advisories anyway.
composer config audit.block-insecure false 2>/dev/null || true
composer config audit.abandoned ignore

composer require --no-update "buckaroo/magento2:dev-$PLUGIN_REF as $PLUGIN_ALIAS" "buckaroo/magento2graphql:*"
composer install --no-progress

bin/magento module:enable --all
# The build has no database. Two-factor auth (2.4.8-p5 and later) reads config from it as soon as the CLI loads;
# it is not needed to compile this module.
bin/magento module:disable Magento_TwoFactorAuth Magento_AdminAdobeImsTwoFactorAuth
cat > app/etc/env.php <<'PHP'
<?php
return [
    'backend' => ['frontName' => 'admin'],
    'crypt' => ['key' => '00000000000000000000000000000000'],
    'db' => ['table_prefix' => '', 'connection' => ['default' => [
        'host' => '127.0.0.1', 'dbname' => 'magento', 'username' => 'magento', 'password' => 'magento', 'active' => '1',
    ]]],
    'resource' => ['default_setup' => ['connection' => 'default']],
    'MAGE_MODE' => 'default',
    'install' => ['date' => 'Thu, 01 Jan 2026 00:00:00 +0000'],
];
PHP
if [ "${SKIP_COMPILE:-0}" = "1" ]; then
    exit 0
fi

# A class of the plugin that this module uses but that no longer exists fails here.
# Some of those errors are only written to the shop's log, so show it.
if ! bin/magento setup:di:compile; then
    echo "setup:di:compile failed; var/log/system.log:" >&2
    tail -n 30 var/log/system.log >&2 || true
    exit 1
fi
