#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
source tests/joomla-release.sh
if [[ $# -ne 1 ]]; then
    echo "Usage: bash tests/run-matrix-version.sh MAJOR" >&2
    exit 1
fi
load_joomla_release "$1"

root="$PWD"
work="$(mktemp -d "${TMPDIR:-/tmp}/vd-matrix-XXXXXXXX")"
work="$(cd "$work" && pwd -P)"
suffix="$(printf '%s' "${work##*/vd-matrix-}" | tr '[:upper:]' '[:lower:]')"
project="vd-regression-$suffix"

project_owner() {
    ddev list -j | php -r '
        $data = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        foreach ($data["raw"] as $item) {
            if ($item["name"] === $argv[1]) {
                echo realpath($item["approot"]) === realpath($argv[2]) ? "owned" : "foreign";
                exit;
            }
        }
        echo "none";
    ' "$project" "$work"
}

cleanup() {
    local status=$? owner
    trap - EXIT
    if ! owner="$(project_owner)"; then
        echo "Could not check the matrix DDEV project; preserve $work for manual cleanup." >&2
        exit 1
    fi
    if [[ "$owner" == owned ]]; then
        if ! (cd "$work" && ddev delete "$project" --omit-snapshot --yes --clean-containers=false); then
            echo "Could not delete matrix project $project; preserve $work for manual cleanup." >&2
            exit 1
        fi
    elif [[ "$owner" != none ]]; then
        echo "Project name belongs to another directory; preserve $work and do not delete $project." >&2
        exit 1
    fi
    if [[ ! -d "$work" || -L "$work" || "$work" != "${work%/vd-matrix-*}/vd-matrix-"* ]]; then
        echo "Refusing to remove unexpected matrix directory: $work" >&2
        exit 1
    fi
    rm -rf "$work"
    exit "$status"
}
trap cleanup EXIT

if [[ ! "$suffix" =~ ^[a-z0-9]{8}$ || "$(project_owner)" != none ]]; then
    echo "Matrix project name is invalid or already registered: $project" >&2
    exit 1
fi

rsync -a "$root/com_virtualdomains" "$root/lib_virtualdomains" "$root/plg_system_virtualdomains" \
    "$root/plg_virtualdomains_custom" "$root/plg_virtualdomains_mail" "$root/plg_virtualdomains_metadata" \
    "$root/plg_virtualdomains_favicons" "$root/plg_virtualdomains_opengraph" "$root/plg_virtualdomains_analytics" "$root/scripts" "$work/"
rsync -a --exclude='/.runtime/' "$root/tests/" "$work/tests/"
cp "$root/pkg_virtualdomains.xml" "$root/composer.json" "$root/composer.lock" "$work/"
if [[ -d "$root/vendor" ]]; then
    rsync -a "$root/vendor" "$work/"
fi
mkdir -p "$work/.ddev" "$work/tests/.runtime"
cat > "$work/.ddev/config.yaml" <<EOF
name: $project
type: php
docroot: tests/.runtime/site
php_version: "$php_version"
webserver_type: apache-fpm
performance_mode: none
database:
  type: mariadb
  version: "10.11"
additional_fqdns:
  - vd-alpha-$suffix.ddev.site
  - vd-beta-$suffix.ddev.site
  - vd-multi-$suffix.ddev.site
EOF
if [[ -f "$root/tests/.runtime/joomla-$version.zip" ]]; then
    cp "$root/tests/.runtime/joomla-$version.zip" "$work/tests/.runtime/joomla.zip"
fi
if [[ -f "$root/tests/.runtime/fr-$version.zip" ]]; then
    cp "$root/tests/.runtime/fr-$version.zip" "$work/tests/.runtime/fr.zip"
fi

cd "$work"
echo "Setting up Joomla $version in isolated project $project"
VD_JOOMLA_MAJOR="$major" VD_TEST_SUFFIX="$suffix" bash tests/setup-ddev.sh
if [[ ! -x vendor/bin/phpunit ]]; then
    ddev composer install --no-interaction --no-scripts
fi
if ! ddev exec curl --fail --silent --retry 10 --retry-delay 1 --retry-connrefused \
    --retry-all-errors --output /dev/null "https://$project.ddev.site/_vd/hostcheck"; then
    echo "The Joomla $version fixture did not become ready." >&2
    ddev exec curl --silent --show-error --include "https://$project.ddev.site/_vd/hostcheck" >&2
    exit 1
fi
ddev exec env VD_TEST_SUFFIX="$suffix" vendor/bin/phpunit -c tests/phpunit.ddev.xml
