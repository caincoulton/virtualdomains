#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
runtime="$PWD/tests/.runtime"
site="$runtime/site"

if [[ -f "$runtime/setup-complete" ]]; then
    echo "The isolated test site is already installed. Use bash tests/run-ddev.sh to run the tests."
    exit 0
fi

if [[ -e "$site" ]]; then
    echo "An incomplete test installation exists in tests/.runtime; see the reset instructions in README.md." >&2
    exit 1
fi

mkdir -p "$site"
curl -fL --retry 2 -o "$runtime/joomla.zip" \
    'https://downloads.joomla.org/cms/joomla5/5-4-3/Joomla_5-4-3-Stable-Full_Package.zip'
echo "addd9d6142f9127c4c2ad63708e71ef8b2805906a892fe47789c7fd5d33c5cfb  $runtime/joomla.zip" | shasum -a 256 -c
unzip -q "$runtime/joomla.zip" -d "$site"

curl -fL --retry 2 -o "$runtime/fr.zip" \
    'https://downloads.joomla.org/language-packs/translations-joomla5/downloads/joomla5-french/5-4-3-1/fr-fr_joomla_lang_full_5-4-3v1-zip?format=zip'
echo "fbd0ee53c791b9915633645f5709327a2db07ab8fb5621532f5de580f5064a69  $runtime/fr.zip" | shasum -a 256 -c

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
ddev exec env HTTP_HOST=vd-regression.ddev.site php tests/.runtime/site/cli/joomla.php \
    extension:install --path=/var/www/html/tests/.runtime/pkg_virtualdomains.zip --no-interaction

# The package currently installs its legacy schema on fresh Joomla installs.
if [[ "$(ddev mysql -N -e "SHOW TABLES LIKE 'vdtest_virtualdomain'")" == 'vdtest_virtualdomain' ]]; then
    echo "Applying the package's existing migrations to its fresh-install schema."
    for migration in 20230522 20261209 20261210 20261211 20261215; do
        sed 's/#__/vdtest_/g' "com_virtualdomains/admin/sql/updates/$migration.sql" | ddev mysql
    done
fi

ddev exec php tests/.runtime/site/cli/joomla.php extension:install \
    --path=/var/www/html/tests/.runtime/fr.zip --no-interaction
ddev mysql < tests/fixtures/site.sql

touch "$runtime/setup-complete"
echo "Isolated Joomla fixture installed. Run: bash tests/run-ddev.sh"
