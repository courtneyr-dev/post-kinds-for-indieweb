#!/usr/bin/env bash
#
# Tell whether this checkout has a different plugin version than another commit.
#
# Exits 0 when the version differs and 1 when it's the same. Stops with 2 when
# either version can't be read, so a missing commit never looks like "same".
#
# Usage: bin/version-changed.sh <commit>

set -euo pipefail

file=post-kinds-for-indieweb-in-block-themes.php
version() { sed -n 's/^ \* Version: *//p'; }

then=$(git show "$1:$file" | version) || exit 2
now=$(version < "$file")

if [ -z "$then" ] || [ -z "$now" ]; then
	echo "Can't read the plugin version." >&2
	exit 2
fi

echo "Plugin version: $then at $1, $now here."
[ "$then" != "$now" ]
