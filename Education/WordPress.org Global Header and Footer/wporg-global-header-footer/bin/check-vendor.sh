#!/usr/bin/env bash
#
# Is the vendored header and footer still what WordPress.org runs?
#
# Reads only. Compares the block's folder on WordPress/wporg-mu-plugins at the commit in vendor/UPSTREAM_SHA with the
# same folder today, and the published stylesheet, scripts and arrows' font with the copies here. Ends with 0 when
# nothing changed, 1 when something differs (bin/update-vendor.sh takes it over), and 2 when it could not find out.
#
# Usage:  bin/check-vendor.sh
set -uo pipefail

root="$( cd "$( dirname "${BASH_SOURCE[0]}" )/.." && pwd )"
repo="repos/WordPress/wporg-mu-plugins"
path="mu-plugins/blocks/global-header-footer"
pub="https://s.w.org/wp-content/mu-plugins/pub-sync"
differs=0

unknown() { echo "Could not find out: $1"; exit 2; }
hash_of() { shasum | cut -d' ' -f1; }

here="$( cat "$root/vendor/UPSTREAM_SHA" 2>/dev/null )" && [ -n "$here" ] || unknown "vendor/UPSTREAM_SHA is missing."
ours="$( gh api "$repo/git/trees/$here:$path" --jq '.sha' 2>/dev/null )" && [ -n "$ours" ] || unknown "GitHub did not give the folder at $here."
theirs="$( gh api "$repo/git/trees/trunk:$path" --jq '.sha' 2>/dev/null )" && [ -n "$theirs" ] || unknown "GitHub did not give the folder on trunk."

if [ "$ours" != "$theirs" ]; then
	differs=1
	since="$( gh api "$repo/commits/$here" --jq '.commit.committer.date' 2>/dev/null )" && [ -n "$since" ] || unknown "GitHub did not give the date of $here."
	changes="$( gh api --paginate "$repo/commits?path=$path&since=$since&per_page=100" --jq ".[] | select(.sha != \"$here\") | \"  \" + .commit.committer.date[0:10] + \"  \" + (.commit.message | split(\"\n\")[0])" 2>/dev/null )" || unknown "GitHub did not give the list of changes."
	echo "WordPress.org changed its header or footer since our copy:"
	echo "$changes"
fi

compare() {
	[ -s "$root/vendor/$2" ] || unknown "vendor/$2 is missing here."
	new="$( curl -fsS "$pub/$1" 2>/dev/null | hash_of )" || unknown "s.w.org did not give $1."
	[ "$new" = "$( hash_of < "$root/vendor/$2" )" ] || { differs=1; echo "The published $1 differs from ours."; }
}

for f in style.css style-rtl.css header/block.json header/index.js footer/block.json footer/index.js; do
	compare "blocks/global-header-footer/build/$f" "global-header-footer/build/$f"
done
compare "global-fonts/Inter/Inter-arrows.woff2" "global-fonts/Inter/Inter-arrows.woff2"

[ "$differs" -eq 0 ] && echo "In step with WordPress.org."
exit "$differs"
