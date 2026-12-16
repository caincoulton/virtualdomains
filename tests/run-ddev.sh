#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

if [[ ! -f tests/.runtime/setup-complete ]]; then
    echo "Run bash tests/setup-ddev.sh first." >&2
    exit 1
fi

ddev start
bash tests/build-package.sh
ddev exec env HTTP_HOST=vd-regression.ddev.site php tests/.runtime/site/cli/joomla.php \
    extension:install --path=/var/www/html/tests/.runtime/pkg_virtualdomains.zip --no-interaction

if [[ ! -x vendor/bin/phpunit ]]; then
    ddev composer install --no-interaction --no-scripts
fi

ddev exec vendor/bin/phpunit -c tests/phpunit.ddev.xml "$@"
