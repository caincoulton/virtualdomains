#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
runtime="$PWD/tests/.runtime"
mkdir -p "$runtime/package"

rm -f "$runtime/package/com_virtualdomains.zip" \
    "$runtime/package/lib_virtualdomains.zip" \
    "$runtime/package/plg_system_virtualdomains.zip" \
    "$runtime/package/plg_virtualdomains_custom.zip" \
    "$runtime/package/plg_virtualdomains_mail.zip" \
    "$runtime/package/plg_virtualdomains_metadata.zip" \
    "$runtime/package/plg_virtualdomains_favicons.zip" \
    "$runtime/package/plg_virtualdomains_opengraph.zip" \
    "$runtime/package/plg_virtualdomains_analytics.zip" \
    "$runtime/pkg_virtualdomains.zip"

(cd com_virtualdomains && zip -qr "$runtime/package/com_virtualdomains.zip" . -x '*.DS_Store')
(cd lib_virtualdomains && zip -qr "$runtime/package/lib_virtualdomains.zip" . -x '*.DS_Store')
(cd plg_system_virtualdomains && zip -qr "$runtime/package/plg_system_virtualdomains.zip" . -x '*.DS_Store')
(cd plg_virtualdomains_custom && zip -qr "$runtime/package/plg_virtualdomains_custom.zip" . -x '*.DS_Store')
(cd plg_virtualdomains_mail && zip -qr "$runtime/package/plg_virtualdomains_mail.zip" . -x '*.DS_Store')
(cd plg_virtualdomains_metadata && zip -qr "$runtime/package/plg_virtualdomains_metadata.zip" . -x '*.DS_Store')
(cd plg_virtualdomains_favicons && zip -qr "$runtime/package/plg_virtualdomains_favicons.zip" . -x '*.DS_Store')
(cd plg_virtualdomains_opengraph && zip -qr "$runtime/package/plg_virtualdomains_opengraph.zip" . -x '*.DS_Store')
(cd plg_virtualdomains_analytics && zip -qr "$runtime/package/plg_virtualdomains_analytics.zip" . -x '*.DS_Store')
cp pkg_virtualdomains.xml "$runtime/package/pkg_virtualdomains.xml"
(cd "$runtime/package" && zip -q "$runtime/pkg_virtualdomains.zip" \
    pkg_virtualdomains.xml com_virtualdomains.zip lib_virtualdomains.zip plg_system_virtualdomains.zip plg_virtualdomains_custom.zip \
    plg_virtualdomains_mail.zip plg_virtualdomains_metadata.zip plg_virtualdomains_favicons.zip \
    plg_virtualdomains_opengraph.zip plg_virtualdomains_analytics.zip)
