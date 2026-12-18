#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
work="$(mktemp -d "${TMPDIR:-/tmp}/vd-clean-runner.XXXXXXXX")"
trap 'rm -rf "$work"' EXIT
project="$work/project"
mkdir -p "$project/tests/.runtime/site" "$project/scripts" "$work/bin"
cp tests/run-clean-ddev.sh "$project/tests/run-clean-ddev.sh"
cp scripts/generate-update.php "$project/scripts/generate-update.php"
cp pkg_virtualdomains.xml "$project/pkg_virtualdomains.xml"
touch "$project/tests/.runtime/joomla.zip" "$project/tests/.runtime/setup-complete"
touch "$project/tests/.runtime/site/fixture"

cat > "$project/tests/build-package.sh" <<'EOF'
#!/usr/bin/env bash
echo build >> "$MOCK_LOG"
EOF
cat > "$work/bin/shasum" <<'EOF'
#!/usr/bin/env bash
exit "${MOCK_CHECKSUM_FAILURE:-0}"
EOF
cat > "$work/bin/unzip" <<'EOF'
#!/usr/bin/env bash
echo unzip >> "$MOCK_LOG"
exit "${MOCK_UNZIP_FAILURE:-0}"
EOF
cat > "$work/bin/ddev" <<'EOF'
#!/usr/bin/env bash
echo "$*" >> "$MOCK_LOG"
if [[ "$1" == mysql ]]; then
    query="${*: -1}"
    if [[ "$query" == *'SELECT COUNT(*)'* ]]; then
        echo "${MOCK_EXISTING:-0}"
    elif [[ "$query" == *'SELECT extension_id'* ]]; then
        echo 42
    elif [[ "$query" == *'SELECT TABLE_NAME'* ]]; then
        if [[ "$query" =~ \'(vdf[a-z0-9]{8}_)\' ]]; then
            echo "${BASH_REMATCH[1]}example"
        else
            exit 1
        fi
    elif [[ "$query" == 'SET FOREIGN_KEY_CHECKS=0;'* ]]; then
        exit "${MOCK_CLEANUP_FAILURE:-0}"
    fi
elif [[ "$1" == mutagen && "$2" == sync ]]; then
    exit "${MOCK_SYNC_FAILURE:-0}"
fi
EOF
chmod +x "$work/bin/shasum" "$work/bin/unzip" "$work/bin/ddev"
export PATH="$work/bin:$PATH" MOCK_LOG="$work/log"

assert_no_fresh_directory() {
    local paths=("$project"/tests/.runtime/fresh-*)
    [[ ! -e "${paths[0]}" ]] || { echo "Temporary site was not removed" >&2; exit 1; }
    [[ -f "$project/tests/.runtime/site/fixture" ]] || { echo "Existing fixture was changed" >&2; exit 1; }
}

run_clean() {
    bash "$project/tests/run-clean-ddev.sh" > "$work/output" 2>&1
}

run_clean
assert_no_fresh_directory
grep -q '^mutagen sync$' "$MOCK_LOG"
grep -q 'extension:remove 42' "$MOCK_LOG"
grep -q 'DROP TABLE `vdf[a-z0-9]*_example`;' "$MOCK_LOG"

: > "$MOCK_LOG"
if MOCK_EXISTING=1 run_clean; then
    echo "Expected an existing prefix to fail" >&2
    exit 1
fi
assert_no_fresh_directory
if grep -q 'DROP TABLE' "$MOCK_LOG"; then
    echo "Existing prefix was cleaned up" >&2
    exit 1
fi

: > "$MOCK_LOG"
if MOCK_UNZIP_FAILURE=1 run_clean; then
    echo "Expected a failed extraction to fail the test" >&2
    exit 1
fi
assert_no_fresh_directory
grep -q 'DROP TABLE `vdf[a-z0-9]*_example`;' "$MOCK_LOG"

: > "$MOCK_LOG"
if MOCK_CLEANUP_FAILURE=1 run_clean; then
    echo "Expected a failed cleanup to fail the test" >&2
    exit 1
fi
grep -q 'Could not remove clean-test tables' "$work/output"
paths=("$project"/tests/.runtime/fresh-*)
[[ -d "${paths[0]}" ]] || { echo "Failed cleanup did not preserve the temporary site" >&2; exit 1; }
[[ -f "$project/tests/.runtime/site/fixture" ]] || { echo "Existing fixture was changed" >&2; exit 1; }

: > "$MOCK_LOG"
if MOCK_SYNC_FAILURE=1 run_clean; then
    echo "Expected a failed sync to fail the test" >&2
    exit 1
fi
grep -q 'Could not synchronize clean-test files' "$work/output"
paths=("$project"/tests/.runtime/fresh-*)
[[ ${#paths[@]} -eq 2 ]] || { echo "Failed sync did not preserve the temporary site" >&2; exit 1; }
grep -q 'DROP TABLE `vdf[a-z0-9]*_example`;' "$MOCK_LOG"
echo "Clean runner safety checks passed."
