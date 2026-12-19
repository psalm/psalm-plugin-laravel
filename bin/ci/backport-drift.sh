#!/usr/bin/env bash
# Keeps one rolling issue titled "3.x is behind 4.x" in sync with how far the newest 4.x release
# tag is from being merged into 3.x (backports are whole-tag merges, see .github/workflows/backport-drift.yml).
#
# Needs a full clone (all branches and tags) and GH_TOKEN. DRY_RUN=1 reads issues but writes nothing:
# the intended writes go to $GITHUB_STEP_SUMMARY (stdout when unset).
set -euo pipefail

REPO="${GITHUB_REPOSITORY:-psalm/psalm-plugin-laravel}"
TITLE='3.x is behind 4.x'
TARGET_BRANCH='origin/3.x'
DRY_RUN="${DRY_RUN:-0}"
OUT="${GITHUB_STEP_SUMMARY:-/dev/stdout}"

say() { printf '%s\n' "$*" >>"$OUT"; }

# Newest first. Stable releases only: a pre-release tag is not something 3.x must follow.
tags=()
while IFS= read -r tag; do
  tags+=("$tag")
done < <(git tag --list 'v4.*' --sort=-v:refname | grep -E '^v4\.[0-9]+\.[0-9]+$' || true)
if ((${#tags[@]} == 0)); then
  echo 'No v4.* release tags found: is the clone missing tags?' >&2
  exit 1
fi
latest="${tags[0]}"

# Tags newer than the newest one already merged into 3.x.
pending=()
for tag in "${tags[@]}"; do
  if git merge-base --is-ancestor "$tag" "$TARGET_BRANCH"; then
    break
  fi
  pending+=("$tag")
done

# The search is fuzzy; the exact-title filter picks the rolling issue (empty when none is open).
existing="$(gh issue list --repo "$REPO" --state open --search "in:title \"$TITLE\"" \
  --json number,title,body --limit 100 \
  | jq -c --arg t "$TITLE" 'map(select(.title == $t)) | first // empty')"
number="$(jq -r '.number // empty' <<<"${existing:-null}")"
old_body="$(jq -r '.body // empty' <<<"${existing:-null}")"

run() {
  # Executes a write, or only reports it in a dry run.
  if [[ "$DRY_RUN" == 1 ]]; then
    say "- dry run, skipped: \`$*\`"
  else
    "$@"
  fi
}

say "## Backport drift (\`$TARGET_BRANCH\` vs \`$latest\`)"
say ''

if ((${#pending[@]} == 0)); then
  say "\`$latest\` is merged into \`$TARGET_BRANCH\`: nothing to backport."
  if [[ -n "$number" ]]; then
    say "Open issue #$number would be closed."
    run gh issue comment "$number" --repo "$REPO" --body "\`$latest\` is now merged into \`3.x\`, closing."
    run gh issue close "$number" --repo "$REPO" --reason completed
  else
    say 'No open drift issue.'
  fi
  exit 0
fi

commits="$(git rev-list --no-merges --count "$TARGET_BRANCH..$latest")"
compare="https://github.com/$REPO/compare/3.x...$latest"

body_file="$(mktemp)"
trap 'rm -f "$body_file"' EXIT
{
  echo "<!-- backport-drift: latest=$latest -->"
  echo "\`3.x\` has not merged these 4.x releases yet (newest first):"
  echo
  for tag in "${pending[@]}"; do
    echo "- [$tag](https://github.com/$REPO/releases/tag/$tag)"
  done
  echo
  echo "$commits non-merge commits are in \`$latest\` but not in \`3.x\`: [compare 3.x...$latest]($compare)."
  echo
  echo "Backport by merging the newest tag into \`3.x\` (\`Merge 4.x ($latest) into 3.x\`), then fixing the Psalm 6/7 API differences."
  echo "This issue updates itself and closes once \`$latest\` is an ancestor of \`3.x\`."
} >"$body_file"

say "Not in \`3.x\`: ${pending[*]} ($commits non-merge commits to \`$latest\`)."
say ''
say '<details><summary>Issue body</summary>'
say ''
say '````markdown'
cat "$body_file" >>"$OUT"
say '````'
say '</details>'
say ''

if [[ -z "$number" ]]; then
  say "No open drift issue: one would be created."
  run gh issue create --repo "$REPO" --title "$TITLE" --body-file "$body_file"
  exit 0
fi

say "Open issue #$number would be updated."
old_latest="$(sed -n 's/^<!-- backport-drift: latest=\(v[0-9.]*\) -->$/\1/p' <<<"$old_body" | head -n 1)"
if [[ "$old_body" != "$(cat "$body_file")" ]]; then
  run gh issue edit "$number" --repo "$REPO" --body-file "$body_file"
fi
# A comment only for a new release, so the weekly run stays quiet.
if [[ "$old_latest" != "$latest" ]]; then
  run gh issue comment "$number" --repo "$REPO" --body "New 4.x release not yet in \`3.x\`: \`$latest\` ([compare]($compare))."
fi
