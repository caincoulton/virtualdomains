#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
runner=(bash tests/run-matrix-version.sh)
label="Regression tests"
if [[ "${1:-}" == --clean ]]; then
    runner=(bash tests/run-clean-ddev.sh --version)
    label="Clean installation"
    shift
fi
versions=("$@")
if [[ ${#versions[@]} -eq 0 ]]; then
    while IFS=$'\t' read -r major _; do
        [[ -n "$major" ]] && versions+=("$major")
    done < tests/joomla-releases.tsv
fi
if [[ ${#versions[@]} -eq 0 ]]; then
    echo "No Joomla releases are configured." >&2
    exit 1
fi

failed=()
for major in "${versions[@]}"; do
    if ! "${runner[@]}" "$major"; then
        failed+=("$major")
    fi
done
if [[ ${#failed[@]} -ne 0 ]]; then
    echo "$label failed for Joomla major versions: ${failed[*]}" >&2
    exit 1
fi
echo "$label passed for Joomla major versions: ${versions[*]}"
