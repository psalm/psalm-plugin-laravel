#!/usr/bin/env bash
#
# Opens one issue per new laravel/framework release on a supported major, so stub maintenance
# starts from a concrete list of changed files instead of memory.
#
# Supported majors come from the laravel/framework constraint in composer.json (`^12.27 || ^13.20`
# means 12 and 13). Only stable `vX.Y.Z` releases published inside the lookback window are
# considered; an issue whose title already exists in any state (open, closed) is skipped, so
# re-runs and a manually closed issue never produce duplicates.
#
# Environment:
#   GH_TOKEN         token for the GitHub API (needs `issues: write` unless DRY_RUN=1)
#   DRY_RUN          non-empty: write the would-be issues to $GITHUB_STEP_SUMMARY (stdout when
#                    unset) and create nothing
#   LOOKBACK_DAYS    release age window in days (default 8)
#   MAX_ISSUES       cap per run; exceeding it fails the run before anything is created (default 5)
#   REPO             repository receiving issues (default $GITHUB_REPOSITORY)
#   UPSTREAM_REPO    repository releasing (default laravel/framework)
#
# Usage (read-only against the real API):
#   DRY_RUN=1 LOOKBACK_DAYS=30 bash bin/ci/laravel-release-issue.sh

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

REPO="${REPO:-${GITHUB_REPOSITORY:-psalm/psalm-plugin-laravel}}"
UPSTREAM_REPO="${UPSTREAM_REPO:-laravel/framework}"
LOOKBACK_DAYS="${LOOKBACK_DAYS:-8}"
MAX_ISSUES="${MAX_ISSUES:-5}"
DRY_RUN="${DRY_RUN:-}"
FILE_LIMIT=300 # the compare endpoint returns at most this many files
ROW_LIMIT=25   # component rows per issue

for tool in gh jq; do
    command -v "$tool" >/dev/null || { echo "::error::$tool is required" >&2; exit 2; }
done

# Majors in `^12.27 || ^13.20` -> [12,13].
majors=$(jq -c '
    (.["require-dev"]["laravel/framework"] // .require["laravel/framework"] // .require["illuminate/support"] // "")
    | [scan("[\\^~]([0-9]+)") | .[0] | tonumber] | unique' composer.json)
if [[ "$majors" == '[]' ]]; then
    echo "::error::No supported Laravel major found in composer.json" >&2
    exit 1
fi
echo "Supported Laravel majors: $majors; lookback ${LOOKBACK_DAYS} days; dry run: ${DRY_RUN:-no}" >&2

# Stable releases of the supported majors inside the window, oldest first, each with the previous
# release of the same major (null for the first release of a major).
candidates=$(gh api --paginate "repos/${UPSTREAM_REPO}/releases?per_page=100" \
    --jq '.[] | select(.draft | not) | select(.prerelease | not) | {tag: .tag_name, url: .html_url, published: .published_at}' \
    | jq -sc --argjson majors "$majors" --argjson days "$LOOKBACK_DAYS" '
        def ver: ltrimstr("v") | split(".") | map(tonumber);
        (now - $days * 86400) as $cutoff
        | [.[] | select(.tag | test("^v[0-9]+\\.[0-9]+\\.[0-9]+$")) | . + {v: (.tag | ver)}
            | select(.v[0] as $m | $majors | index($m))] as $all
        | [$all[] | select((.published | fromdateiso8601) >= $cutoff) | . as $r
            | . + {prev: ([$all[] | select(.v[0] == $r.v[0] and .v < $r.v)] | sort_by(.v) | last | .tag)}]
        | sort_by(.v) | .[]')

new_titles=()
new_bodies=()

while IFS= read -r release; do
    [[ -n "$release" ]] || continue
    tag=$(jq -r .tag <<<"$release")
    url=$(jq -r .url <<<"$release")
    published=$(jq -r '.published[:10]' <<<"$release")
    prev=$(jq -r '.prev // empty' <<<"$release")
    title="Laravel ${tag} released: review stubs"

    # Search is fuzzy: it narrows the candidates, the exact title decides.
    if gh issue list --repo "$REPO" --state all --search "in:title \"${title}\"" --json title --limit 100 \
        | jq -e --arg t "$title" 'any(.[]; .title == $t)' >/dev/null; then
        echo "Skip ${tag}: issue already exists" >&2
        continue
    fi

    body="laravel/framework [${tag}](${url}) was published on ${published}."$'\n\n'
    if [[ -n "$prev" ]]; then
        compare=$(gh api "repos/${UPSTREAM_REPO}/compare/${prev}...${tag}?per_page=1")
        body+="Compare: [${prev}...${tag}](https://github.com/${UPSTREAM_REPO}/compare/${prev}...${tag}), $(jq -r '.total_commits' <<<"$compare") commits."$'\n\n'
        # One row per component directory (two levels deep), biggest first.
        groups=$(jq -c '
            [.files[].filename | select(startswith("src/Illuminate/")) | ltrimstr("src/Illuminate/")
                | split("/") | .[:-1] | .[:2] | join("/")]
            | {total: length, groups: (group_by(.) | map({c: .[0], n: length}) | sort_by(-.n, .c))}' <<<"$compare")
        total=$(jq -r .total <<<"$groups")
        components=$(jq -r '.groups | length' <<<"$groups")
        table=$(jq -r --argjson max "$ROW_LIMIT" '.groups[:$max][] | "| `\(.c)` | \(.n) |"' <<<"$groups")
        if [[ -n "$table" ]]; then
            body+="Changed files under \`src/Illuminate/\`: ${total}."$'\n\n'"| Component | Files |"$'\n'"|---|---|"$'\n'"${table}"$'\n\n'
            if ((components > ROW_LIMIT)); then
                body+="…and $((components - ROW_LIMIT)) more components."$'\n\n'
            fi
        else
            body+="No files changed under \`src/Illuminate/\`."$'\n\n'
        fi
        if (($(jq '.files | length' <<<"$compare") >= FILE_LIMIT)); then
            body+="GitHub's compare API returns at most ${FILE_LIMIT} files, so the counts above are partial; see the compare link for the full diff."$'\n\n'
        fi
    else
        body+="First release of its major, so there is no previous tag to compare."$'\n\n'
    fi
    body+="Stub ground truth is \`vendor/laravel/framework\`; the stub layout is described in [docs/contributing/README.md](https://github.com/${REPO}/blob/4.x/docs/contributing/README.md)."

    new_titles+=("$title")
    new_bodies+=("$body")
done <<<"$candidates"

count=${#new_titles[@]}
echo "${count} new release(s) without an issue" >&2

if ((count > MAX_ISSUES)); then
    if [[ -n "$DRY_RUN" ]]; then
        echo "::warning::${count} issues would be opened, more than the cap of ${MAX_ISSUES}; a real run would fail" >&2
    else
        echo "::error::${count} issues would be opened, more than the cap of ${MAX_ISSUES}. Nothing was created; open the missing ones by hand or raise MAX_ISSUES" >&2
        printf '  %s\n' "${new_titles[@]}" >&2
        exit 1
    fi
fi

if [[ -n "$DRY_RUN" ]]; then
    {
        echo "## Dry run: ${count} issue(s) would be opened in \`${REPO}\`"
        echo
        for i in "${!new_titles[@]}"; do
            echo "### ${new_titles[$i]}"
            echo
            echo "${new_bodies[$i]}"
            echo
        done
    } >>"${GITHUB_STEP_SUMMARY:-/dev/stdout}"
    exit 0
fi

# No label: none of the repository's existing labels fits a release-review issue.
for i in "${!new_titles[@]}"; do
    gh issue create --repo "$REPO" --title "${new_titles[$i]}" --body "${new_bodies[$i]}"
done
