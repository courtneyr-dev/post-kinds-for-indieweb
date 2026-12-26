#!/usr/bin/env bash
# Upgrade a WordPress site from the previous release and check that every
# scheduled task is still queued and still has code to run it.
#
# Usage: bin/test-upgrade-tasks.sh <wordpress-dir> <previous.zip> <new.zip>
#
# The site must be installed, disposable, and have the plugin absent.
set -euo pipefail

if [ $# -ne 3 ]; then
	echo "usage: $0 <wordpress-dir> <previous.zip> <new.zip>"
	exit 2
fi

site=$1
previous=$2
new=$(cd "$(dirname "$3")" && pwd)/$(basename "$3")
tests=$(cd "$(dirname "$0")/../tests/upgrade" && pwd)
slug=post-kinds-for-indieweb-in-block-themes

wp --path="$site" plugin install "$previous" --activate
wp --path="$site" eval-file "$tests/queue-tasks.php"
wp --path="$site" eval-file "$tests/upgrade-plugin.php" "$slug/$slug.php" "$new"
wp --path="$site" --exec="define( 'DOING_CRON', true );" eval-file "$tests/check-tasks.php"
