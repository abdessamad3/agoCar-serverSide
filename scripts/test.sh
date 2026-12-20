#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
export APP_ENV=test
: "${TEST_DATABASE_NAME:?Set the exact disposable database name, for example agocar_test}"
php scripts/assert-test-database.php
php scripts/check-public-entrypoints.php
php scripts/check-private-customer-documents.php
php bin/console lexik:jwt:generate-keypair --skip-if-exists --no-interaction
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
php -d upload_max_filesize=10M -d post_max_size=12M vendor/bin/phpunit "$@"
