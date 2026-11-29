#!/usr/bin/env bash
#
# Fail when the plugin starts using a Psalm internal API (a `Psalm\Internal\*` class or a member tagged
# `@internal`) that bin/ci/psalm-internal-api-allowlist.txt does not list, or when a listed one is no
# longer used. Internal API breaks without notice in Psalm minors (`ClassLikeStorageProvider::addMore()`
# gained two required parameters in 7.22 and crashed every run of older plugin releases).
#
# Psalm itself never reports these for the plugin: a plain `@internal` is internal to its root namespace
# `Psalm`, and `Psalm\LaravelPlugin` is inside it. So this analyses a copy of src/ moved to another root
# namespace, where Psalm's InternalClass/InternalMethod/InternalProperty checks apply.
#
# Usage: bin/ci/check-psalm-internal-api.sh [--list]
#   --list  print every internal symbol in use with its use count, and exit 0

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ALLOWLIST="${ROOT}/bin/ci/psalm-internal-api-allowlist.txt"
WORK="${ROOT}/.cache/psalm-internal-api"
NAMESPACE='PsalmLaravelPluginInternalApiCheck'

rm -rf "${WORK}"
mkdir -p "${WORK}"
cp -R "${ROOT}/src" "${WORK}/src"
cp "${ROOT}/bin/psalm-laravel" "${WORK}/psalm-laravel.php"
find "${WORK}" -name '*.php' -print0 | xargs -0 perl -pi -e "s/Psalm(\\\\+)LaravelPlugin/${NAMESPACE}/g"

cat > "${WORK}/psalm.xml" <<'XML'
<?xml version="1.0"?>
<psalm xmlns="https://getpsalm.org/schema/config" errorLevel="1" findUnusedCode="false" loadLibraryPlugins="false">
    <projectFiles>
        <directory name="src" />
        <file name="psalm-laravel.php" />
    </projectFiles>
</psalm>
XML

# Psalm exits non-zero whenever it reports anything, and the copy reports plenty besides Internal*;
# a crash is caught below instead, by the output not being a JSON array.
"${ROOT}/vendor/bin/psalm" -c "${WORK}/psalm.xml" --no-progress --no-cache --show-info=true \
    --output-format=json > "${WORK}/issues.json" 2> "${WORK}/psalm.err" || true

if ! jq -e 'type == "array"' "${WORK}/issues.json" > /dev/null 2>&1; then
    echo "ERROR: Psalm did not produce a JSON report:" >&2
    cat "${WORK}/psalm.err" >&2
    exit 1
fi

# One "symbol<TAB>file:line" row per use. The symbol is the class (InternalClass) or `Class::member`;
# file names are relative to the copy's root, which mirrors the repository's.
jq -r '
    .[]
    | select(.type == "InternalClass" or .type == "InternalMethod" or .type == "InternalProperty")
    | . as $issue
    | ((.message | capture("^(The method |The property |Constructor )?(?<s>\\S+) is internal to ").s)
        // ("UNPARSED: " + $issue.message))
    + "\t" + (if $issue.file_name == "psalm-laravel.php" then "bin/psalm-laravel" else $issue.file_name end)
    + ":" + ($issue.line_from | tostring)
' "${WORK}/issues.json" | sort > "${WORK}/uses.tsv"

cut -f1 "${WORK}/uses.tsv" | sort -u > "${WORK}/used.txt"

if [[ "${1:-}" == '--list' ]]; then
    cut -f1 "${WORK}/uses.tsv" | sort | uniq -c | sort -rn
    exit 0
fi

grep -vE '^[[:space:]]*(#|$)' "${ALLOWLIST}" | sed 's/[[:space:]]*$//' | sort -u > "${WORK}/allowed.txt"

status=0

if new="$(comm -23 "${WORK}/used.txt" "${WORK}/allowed.txt")" && [[ -n "${new}" ]]; then
    echo "ERROR: new use of Psalm internal API. Use Psalm's public API (Psalm\\Codebase, Psalm\\StatementsSource, the plugin event objects, ...);"
    echo "if none exists, propose one upstream and add the symbol to bin/ci/psalm-internal-api-allowlist.txt under its proposal."
    while IFS= read -r symbol; do
        echo "  ${symbol}"
        awk -F'\t' -v s="${symbol}" '$1 == s { print "    " $2 }' "${WORK}/uses.tsv"
    done <<< "${new}"
    echo
    status=1
fi

if stale="$(comm -13 "${WORK}/used.txt" "${WORK}/allowed.txt")" && [[ -n "${stale}" ]]; then
    echo "ERROR: bin/ci/psalm-internal-api-allowlist.txt lists internal API the plugin no longer uses; delete these lines:"
    while IFS= read -r symbol; do
        echo "  ${symbol}"
    done <<< "${stale}"
    status=1
fi

if [[ "${status}" -eq 0 ]]; then
    echo "Psalm internal API: $(wc -l < "${WORK}/used.txt" | tr -d ' ') allowlisted symbols, $(wc -l < "${WORK}/uses.tsv" | tr -d ' ') uses."
fi

exit "${status}"
