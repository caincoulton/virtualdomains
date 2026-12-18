#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
runtime="$PWD/tests/.runtime"
site="$runtime/site"
source tests/joomla-release.sh
suffix="${VD_TEST_SUFFIX:-}"
if [[ -n "$suffix" && ! "$suffix" =~ ^[a-z0-9]+$ ]]; then
    echo "Invalid fixture host suffix." >&2
    exit 1
fi
host="vd-regression${suffix:+-$suffix}.ddev.site"

if [[ -n "${VD_JOOMLA_MAJOR:-}" ]]; then
    load_joomla_release "$VD_JOOMLA_MAJOR"
else
    version=5.4.3
    checksum=addd9d6142f9127c4c2ad63708e71ef8b2805906a892fe47789c7fd5d33c5cfb
    url='https://downloads.joomla.org/cms/joomla5/5-4-3/Joomla_5-4-3-Stable-Full_Package.zip'
    language_checksum=fbd0ee53c791b9915633645f5709327a2db07ab8fb5621532f5de580f5064a69
    language_url='https://downloads.joomla.org/language-packs/translations-joomla5/downloads/joomla5-french/5-4-3-1/fr-fr_joomla_lang_full_5-4-3v1-zip?format=zip'
fi

if [[ -f "$runtime/setup-complete" ]]; then
    if [[ -n "${VD_JOOMLA_MAJOR:-}" ]] && \
        [[ ! -f "$runtime/setup-version" || "$(cat "$runtime/setup-version")" != "$version" ]]; then
        echo "The existing fixture does not match Joomla $version; use a separate fixture or reset it first." >&2
        exit 1
    fi
    echo "The isolated test site is already installed. Use bash tests/run-ddev.sh to run the tests."
    exit 0
fi

if [[ -e "$site" ]]; then
    echo "An incomplete test installation exists in tests/.runtime; see the reset instructions in README.md." >&2
    exit 1
fi

mkdir -p "$site"
fetch_joomla_archive "$runtime/joomla.zip" "$checksum" "$url"
unzip -q "$runtime/joomla.zip" -d "$site"

fetch_joomla_archive "$runtime/fr.zip" "$language_checksum" "$language_url"

ddev start
ddev exec php tests/.runtime/site/installation/joomla.php install \
    --site-name='VD regression' --admin-user='VD test admin' \
    --admin-username=vdtest --admin-password="$(openssl rand -hex 18)" \
    --admin-email=admin@example.invalid --db-type=mysqli --db-host=db \
    --db-user=db --db-pass=db --db-name=db --db-prefix=vdtest_ --no-interaction

cp "$site/htaccess.txt" "$site/.htaccess"
php -r '
$path = $argv[1];
$config = file_get_contents($path);
foreach (["sef_rewrite", "sef_suffix"] as $option) {
    $old = "\$" . $option . " = false;";
    if (substr_count($config, $old) !== 1) {
        throw new RuntimeException("Unexpected Joomla configuration: " . $option);
    }
    $config = str_replace($old, "\$" . $option . " = true;", $config);
}
file_put_contents($path, $config);
' "$site/configuration.php"

bash tests/build-package.sh
ddev exec env HTTP_HOST="$host" php tests/.runtime/site/cli/joomla.php \
    extension:install --path=/var/www/html/tests/.runtime/pkg_virtualdomains.zip --no-interaction
ddev exec php tests/.runtime/site/cli/joomla.php extension:install \
    --path=/var/www/html/tests/.runtime/fr.zip --no-interaction
if [[ -n "$suffix" ]]; then
    sed -e "s/vd-alpha\\.ddev\\.site/vd-alpha-$suffix.ddev.site/g" \
        -e "s/vd-beta\\.ddev\\.site/vd-beta-$suffix.ddev.site/g" \
        -e "s/vd-multi\\.ddev\\.site/vd-multi-$suffix.ddev.site/g" \
        tests/fixtures/site.sql | ddev mysql
else
    ddev mysql < tests/fixtures/site.sql
fi

printf '%s\n' "$version" > "$runtime/setup-version"
touch "$runtime/setup-complete"
echo "Isolated Joomla $version fixture installed. Run: bash tests/run-ddev.sh"
