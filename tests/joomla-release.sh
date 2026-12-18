#!/usr/bin/env bash

load_joomla_release() {
    local requested="$1" release
    if [[ ! "$requested" =~ ^[0-9]+$ ]] || ! release="$(awk -F '\t' -v major="$requested" \
        '$1 == major { line = $0; count++ } END { if (count != 1) exit 1; print line }' tests/joomla-releases.tsv)"; then
        echo "Unknown or duplicate Joomla major version: $requested" >&2
        return 1
    fi
    IFS=$'\t' read -r major version checksum url language_checksum language_url php_version <<< "$release"
    if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ || "$version" != "$major."* \
        || ! "$checksum" =~ ^[a-f0-9]{64}$ || ! "$language_checksum" =~ ^[a-f0-9]{64}$ \
        || "$url" != "https://downloads.joomla.org/cms/joomla$major/"* \
        || "$language_url" != "https://downloads.joomla.org/language-packs/translations-joomla$major/"* \
        || ! "$php_version" =~ ^[0-9]+\.[0-9]+$ ]]; then
        echo "Invalid Joomla release entry for major version $major." >&2
        return 1
    fi
}

fetch_joomla_archive() {
    local path="$1" expected="$2" download_url="$3"
    if [[ ! -f "$path" ]]; then
        curl -fL --retry 2 -o "$path.part" "$download_url"
        echo "$expected  $path.part" | shasum -a 256 -c
        mv "$path.part" "$path"
    fi
    echo "$expected  $path" | shasum -a 256 -c
}
