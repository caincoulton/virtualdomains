#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
runtime="$PWD/tests/.runtime"
archive="$runtime/joomla.zip"
checksum="addd9d6142f9127c4c2ad63708e71ef8b2805906a892fe47789c7fd5d33c5cfb"

if [[ ! -f "$runtime/setup-complete" ]]; then
    echo "Run bash tests/setup-ddev.sh first; the clean test uses its DDEV project." >&2
    exit 1
fi

if [[ $# -ne 0 ]]; then
    if [[ $# -ne 2 || "$1" != "--version" || ! "$2" =~ ^[0-9]+$ ]]; then
        echo "Usage: bash tests/run-clean-ddev.sh [--version MAJOR]" >&2
        exit 1
    fi
    source tests/joomla-release.sh
    load_joomla_release "$2"
    archive="$runtime/joomla-$version.zip"
    fetch_joomla_archive "$archive" "$checksum" "$url"
    echo "Testing Joomla $version"
elif [[ ! -f "$archive" ]]; then
    echo "The original Joomla archive is missing; rerun the isolated setup." >&2
    exit 1
fi

echo "$checksum  $archive" | shasum -a 256 -c
ddev start
if [[ ! -x vendor/bin/phpunit ]]; then
    ddev composer install --no-interaction --no-scripts
fi
bash tests/build-package.sh

fresh="$(mktemp -d "$runtime/fresh-XXXXXXXX")"
suffix="${fresh##*/fresh-}"
prefix="vdf$(printf '%s' "$suffix" | tr '[:upper:]' '[:lower:]')_"
container_site="/var/www/html/tests/.runtime/fresh-$suffix"
owns_tables=0

cleanup() {
    local status=$? tables table sql
    trap - EXIT

    if (( owns_tables )); then
        if ! tables="$(ddev mysql --batch --skip-column-names -e \
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, ${#prefix}) = '$prefix'")"; then
            echo "Could not list clean-test tables; preserve $fresh and remove tables beginning with $prefix manually." >&2
            exit 1
        fi

        sql='SET FOREIGN_KEY_CHECKS=0;'
        while IFS= read -r table; do
            [[ -z "$table" ]] && continue
            if [[ "$table" != "$prefix"* || "$table" == *[!a-zA-Z0-9_]* ]]; then
                echo "Unexpected table name during clean-test cleanup: $table" >&2
                exit 1
            fi
            sql+=" DROP TABLE \`$table\`;"
        done <<< "$tables"
        if ! ddev mysql -e "$sql"; then
            echo "Could not remove clean-test tables; preserve $fresh and remove tables beginning with $prefix manually." >&2
            exit 1
        fi
    fi

    if ! ddev mutagen sync; then
        echo "Could not synchronize clean-test files; preserve $fresh for manual cleanup." >&2
        exit 1
    fi
    if [[ ! -d "$fresh" || -L "$fresh" || "$fresh" != "$runtime/fresh-$suffix" ]]; then
        echo "Refusing to remove unexpected clean-test directory: $fresh" >&2
        exit 1
    fi
    rm -rf "$fresh"
    if ! ddev mutagen sync; then
        echo "Could not synchronize removal of $fresh; check for leftover files." >&2
        exit 1
    fi
    if [[ -e "$fresh" || -L "$fresh" ]]; then
        echo "Clean-test directory still exists after cleanup: $fresh" >&2
        exit 1
    fi
    exit "$status"
}
trap cleanup EXIT

if [[ ! "$suffix" =~ ^[a-zA-Z0-9]{8}$ ]]; then
    echo "Unexpected temporary directory name: $fresh" >&2
    exit 1
fi
existing="$(ddev mysql --batch --skip-column-names -e \
    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, ${#prefix}) = '$prefix'")"
if [[ "$existing" != 0 ]]; then
    echo "Clean-test table prefix already exists: $prefix" >&2
    exit 1
fi
owns_tables=1

chmod 755 "$fresh"
unzip -q "$archive" -d "$fresh"
ddev mutagen sync
ddev exec php "$container_site/installation/joomla.php" install \
    --site-name='VD clean regression' --admin-user='VD test admin' \
    --admin-username=vdtest --admin-password="$(openssl rand -hex 18)" \
    --admin-email=admin@example.invalid --db-type=mysqli --db-host=db \
    --db-user=db --db-pass=db --db-name=db --db-prefix="$prefix" --no-interaction

install_package() {
    ddev exec env HTTP_HOST=vd-regression.ddev.site php "$container_site/cli/joomla.php" \
        extension:install --path=/var/www/html/tests/.runtime/pkg_virtualdomains.zip --no-interaction
}

install_package
ddev exec php tests/clean-install-check.php "$container_site" installed
ddev exec env VD_PLUGIN_TEST_SITE="$container_site" vendor/bin/phpunit -c tests/phpunit.ddev.xml --filter PluginExtensionTest
version="$(php -r '$manifest = simplexml_load_file("pkg_virtualdomains.xml"); if ($manifest === false) { exit(1); } echo $manifest->version;')"
php scripts/generate-update.php "v$version" > "$fresh/vd-update.xml"
ddev mutagen sync
ddev exec php tests/update-check.php "$container_site" "$container_site/vd-update.xml" /var/www/html/tests/.runtime/pkg_virtualdomains.zip
package_id="$(ddev mysql --batch --skip-column-names -e \
    "SELECT extension_id FROM \`${prefix}extensions\` WHERE type = 'package' AND element = 'pkg_virtualdomains'")"
if [[ ! "$package_id" =~ ^[0-9]+$ ]]; then
    echo "Expected exactly one installed Virtual Domains package, got: $package_id" >&2
    exit 1
fi
printf 'yes\n' | ddev exec env HTTP_HOST=vd-regression.ddev.site php "$container_site/cli/joomla.php" \
    extension:remove "$package_id"
ddev exec php tests/clean-install-check.php "$container_site" removed
install_package
ddev exec php tests/clean-install-check.php "$container_site" reinstalled
echo "Clean package install, removal and reinstall passed."
