#!/usr/bin/env bash
# Decides whether this commit has to be released. Used by .github/workflows/release.yml.
#
# - A pushed tag vX.Y.Z is always released, when it matches the version in the code.
# - On main, a version without a tag is released, unless its CHANGELOG heading says "chờ phát hành" (on hold).
#
# Prints version=X.Y.Z and release=true|false (the format of $GITHUB_OUTPUT); explanations go to stderr.
set -euo pipefail

TAG="${1:-}"
MAIN=opalina-shopee-sync.php

HEADER=$(grep -m1 -E '^\s*\*\s*Version:' "$MAIN" | awk '{print $NF}')
# Match the define() line only; the file also has `if ( defined( 'OPL_SHOPEE_VERSION' ) )`.
CONST=$(grep -m1 -E "^\s*define\(\s*'OPL_SHOPEE_VERSION'" "$MAIN" | sed -E "s/.*'OPL_SHOPEE_VERSION',\s*'([^']+)'.*/\1/")
if [ -z "$HEADER" ] || [ "$HEADER" != "$CONST" ]; then
	echo "Version header ($HEADER) and OPL_SHOPEE_VERSION ($CONST) differ." >&2
	exit 1
fi
echo "version=$HEADER"

if [ -n "$TAG" ]; then
	if [ "${TAG#v}" != "$HEADER" ]; then
		echo "Tag $TAG does not match version $HEADER." >&2
		exit 1
	fi
	echo "release=true"
	exit 0
fi

if git rev-parse -q --verify "refs/tags/v$HEADER" >/dev/null; then
	echo "v$HEADER is already released." >&2
	echo "release=false"
	exit 0
fi
HEADING=$(grep -m1 -F "## [$HEADER]" CHANGELOG.md || true)
if [ -z "$HEADING" ]; then
	echo "CHANGELOG.md has no heading for $HEADER." >&2
	exit 1
fi
case "$HEADING" in
	*"chờ phát hành"*)
		echo "v$HEADER is on hold: $HEADING" >&2
		echo "release=false"
		;;
	*)
		echo "release=true"
		;;
esac
