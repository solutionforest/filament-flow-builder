#!/usr/bin/env bash
# Builds site/guide.html from docs/guide.md (needs pandoc). Run from the repository root.
set -euo pipefail
repo=https://github.com/solutionforest/filament-flow-builder/blob/main
pandoc docs/guide.md --metadata pagetitle="User guide" -f gfm+gfm_auto_identifiers -t html5 --no-highlight \
  --template scripts/guide-template.html -o site/guide.html
sed -i \
  -e "s#href=\"\.\./#href=\"$repo/#g" \
  -e 's#src="images/#src="assets/#g' \
  site/guide.html
