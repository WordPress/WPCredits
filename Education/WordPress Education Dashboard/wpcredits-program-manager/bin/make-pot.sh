#!/bin/sh
# Regenerate languages/wpcredits-program-manager.pot.
#
# WP-CLI's `wp i18n make-pot` is the canonical tool and is what to use if it is
# installed. This exists so the template can be rebuilt with nothing but GNU
# gettext, which is already on most machines - a translation template that can only
# be regenerated on one laptop stops being regenerated.
#
# Usage:  sh bin/make-pot.sh        (run from the plugin root)

set -e

SLUG="wpcredits-program-manager"
NAME="WPCredits Program Manager"
OUT="languages/$SLUG.pot"

if [ ! -f "$SLUG.php" ]; then
	echo "Run this from the plugin root." >&2
	exit 1
fi

# The folders no string is read from, one list for both paths below, so the two cannot drift
# apart: the ones the installable zip leaves out (.distignore), whose suites and stand-ins call the
# translation functions with the plugin's text domain; the hidden ones, where linked worktrees and
# session files hold copies of the plugin; floorplan, the map of the code the floorplan skill
# draws; and the template's own.
SKIP="bin docs languages node_modules .git .superpowers .worktrees .claude floorplan"

if command -v wp >/dev/null 2>&1; then
	echo "WP-CLI found - using it, which is the canonical path."
	# shellcheck disable=SC2086
	wp i18n make-pot . "$OUT" --slug="$SLUG" --domain="$SLUG" --exclude="$( echo $SKIP | tr ' ' ',' )"
	exit 0
fi

mkdir -p languages

# The lists and part templates go in a folder of this run's own, removed when the script ends, on an
# error as well: five fixed paths under /tmp were written and removed by every run at once, a run in
# another worktree among them (6 December 2026).
WORK="$(mktemp -d "${TMPDIR:-/tmp}/wpcpm-make-pot.XXXXXX")"
trap 'rm -rf "$WORK"' EXIT

# Every WordPress translation function, with the argument positions gettext needs:
# `:1,2c` marks argument 2 as the context, `:1,2` marks a singular/plural pair.
# Getting one of these wrong does not error - it silently mistranslates or drops a
# string - so they are listed in full rather than abbreviated.
KEYWORDS="
--keyword=__
--keyword=_e
--keyword=esc_attr__
--keyword=esc_attr_e
--keyword=esc_html__
--keyword=esc_html_e
--keyword=_x:1,2c
--keyword=_ex:1,2c
--keyword=esc_attr_x:1,2c
--keyword=esc_html_x:1,2c
--keyword=_n:1,2
--keyword=_nx:1,2,4c
--keyword=_n_noop:1,2
--keyword=_nx_noop:1,2,3c
"

# PHP and JS are extracted separately because xgettext takes one --language at a
# time, then merged. The block editor scripts hold real strings, so leaving the JS
# pass out would quietly ship a template missing everything a block author sees.
# The same list as the WP-CLI path skips. Globbing is off while the patterns are expanded, so each
# reaches find as written rather than as the files it would match. The JS pass reads the two
# folders that hold the plugin's scripts, both outside the list.
PRUNE=""
for dir in $SKIP; do
	PRUNE="$PRUNE -not -path ./$dir/*"
done
set -f
# shellcheck disable=SC2086
find . -name '*.php' $PRUNE | sort > "$WORK/php.list"
set +f
find ./blocks ./assets/js -name '*.js' 2>/dev/null | sort > "$WORK/js.list"

# shellcheck disable=SC2086
xgettext $KEYWORDS \
	--language=PHP \
	--from-code=UTF-8 \
	--add-comments=translators \
	--files-from="$WORK/php.list" \
	--output="$WORK/php.pot" \
	--package-name="$NAME" \
	--force-po

# shellcheck disable=SC2086
xgettext $KEYWORDS \
	--language=JavaScript \
	--from-code=UTF-8 \
	--add-comments=translators \
	--files-from="$WORK/js.list" \
	--output="$WORK/js.pot" \
	--package-name="$NAME" \
	--force-po

# Merged *without* `--use-first`, which is the obvious flag here and the wrong one: for a
# string that appears in both PHP and JS it keeps the PHP entry whole and throws the JS one
# away, references and all. The string is still translatable, but the template then tells a
# translator it only lives in PHP - so a string whose two uses need different wording reads
# as having one use. Plain msgcat combines the references instead.
#
# The tradeoff is conflict markers where two entries disagree. In a template every msgstr is
# empty, so the only disagreement is between the two generated headers - and the header is
# replaced wholesale below, which discards them.
msgcat "$WORK/php.pot" "$WORK/js.pot" --output-file="$WORK/merged.pot"

# gettext writes a generic header; WordPress tooling and translate.wordpress.org
# expect these specific fields, so the header is replaced wholesale.
YEAR=$(date +%Y)
cat > "$OUT" <<POTHEADER
# Copyright (C) $YEAR $NAME
# This file is distributed under the GPL-2.0-or-later license.
msgid ""
msgstr ""
"Project-Id-Version: $NAME\n"
"Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/$SLUG/\n"
"Last-Translator: FULL NAME <EMAIL@ADDRESS>\n"
"Language-Team: LANGUAGE <LL@li.org>\n"
"MIME-Version: 1.0\n"
"Content-Type: text/plain; charset=UTF-8\n"
"Content-Transfer-Encoding: 8bit\n"
"POT-Creation-Date: $(date -u +%Y-%m-%dT%H:%M:%S+00:00)\n"
"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\n"
"X-Generator: bin/make-pot.sh (GNU gettext)\n"
"X-Domain: $SLUG\n"
POTHEADER

# Everything after gettext's own header block.
awk 'f { print } /^$/ { f = 1 }' "$WORK/merged.pot" >> "$OUT"

echo "Wrote $OUT ($(grep -c '^msgid' "$OUT") entries including the header)."
