#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

bash tests/test-clean-runner.sh

if [[ ! -f tests/.runtime/setup-complete ]]; then
    echo "Run bash tests/setup-ddev.sh first." >&2
    exit 1
fi

ddev start
bash tests/build-package.sh
ddev exec env HTTP_HOST=vd-regression.ddev.site php tests/.runtime/site/cli/joomla.php \
    extension:install --path=/var/www/html/tests/.runtime/pkg_virtualdomains.zip --no-interaction

if ! ddev exec curl --fail --silent --retry 10 --retry-delay 1 --retry-connrefused \
    --retry-all-errors --output /dev/null https://vd-regression.ddev.site/_vd/hostcheck; then
    echo "The isolated Joomla site did not become ready." >&2
    exit 1
fi

if [[ ! -x vendor/bin/phpunit ]]; then
    ddev composer install --no-interaction --no-scripts
fi

ddev exec vendor/bin/phpunit -c tests/phpunit.ddev.xml "$@"
