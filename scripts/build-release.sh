#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
if [[ $# -ne 1 ]]; then
    echo "Usage: bash scripts/build-release.sh vMAJOR.MINOR.PATCH" >&2
    exit 1
fi

tag="$1"
mkdir -p dist
feed="$(mktemp dist/.vd-update-XXXXXXXX)"
trap 'rm -f "$feed"' EXIT
php scripts/generate-update.php "$tag" > "$feed"
bash tests/build-package.sh
cp tests/.runtime/pkg_virtualdomains.zip "dist/pkg_virtualdomains-${tag#v}.zip"
mv "$feed" dist/vd-update.xml
echo "Built dist/pkg_virtualdomains-${tag#v}.zip and dist/vd-update.xml"
