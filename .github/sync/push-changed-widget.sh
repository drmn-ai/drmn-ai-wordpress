#!/usr/bin/env bash
# push-changed-widget.sh <repo> <before-sha> <after-sha>
#
# Prints true when a push from <before-sha> to <after-sha> changed widget.js or mic-worklet.js, and
# false when it didn't. The list comes from GitHub's compare of the two commits, read a page at a time,
# because the push event's own file lists can come back empty. A push with no commit before it (a new
# branch) is read from its last commit alone. Exits non-zero when GitHub can't be read.
set -euo pipefail
repo=$1 before=$2 after=$3
widget_files='["assets/widget.js", "assets/mic-worklet.js"]'

if [[ -z "$before" || "$before" =~ ^0+$ ]]; then
	files="$(gh api "repos/$repo/commits/$after" --jq '[.files[]?.filename]')"
else
	files='[]' page=1
	while :; do
		chunk="$(gh api "repos/$repo/compare/$before...$after?per_page=100&page=$page" --jq '[.files[]?.filename]')"
		files="$(jq -c --argjson more "$chunk" '. + $more' <<<"$files")"
		# GitHub lists at most 300 files for a compare; a short page is the last one.
		[[ "$(jq length <<<"$chunk")" -lt 100 || "$page" -ge 3 ]] && break
		page=$((page + 1))
	done
fi
jq -r --argjson w "$widget_files" 'any(.[]; . as $f | $w | index($f) != null)' <<<"$files"
