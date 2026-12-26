<?php
/**
 * Compare the committed POT file with a freshly generated one.
 *
 * Only strings, contexts, plurals and the text domain count. Line references and dates move
 * with every edit, and WP-CLI 2.12 and 3.0 place some comments and format
 * flags differently.
 *
 * Usage: php bin/check-pot.php <committed.pot> <fresh.pot>
 *
 * @package PKIW
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- Command-line script, no WordPress loaded.

if ( 3 !== $argc || ! is_readable( $argv[1] ) || ! is_readable( $argv[2] ) ) {
	fwrite( STDERR, "Usage: php bin/check-pot.php <committed.pot> <fresh.pot>\n" );
	exit( 2 );
}

/**
 * Read a POT file's entries, without comments or the header.
 *
 * @param string $file POT file.
 * @return array<int, string> Entries.
 */
function pkiw_pot_entries( string $file ): array {
	$entries = [];

	foreach ( preg_split( '/\n{2,}/', trim( (string) file_get_contents( $file ) ) ) as $block ) {
		$lines = array_filter( explode( "\n", $block ), static fn( string $line ): bool => ! str_starts_with( $line, '#' ) );
		$entry = implode( "\n", $lines );

		if ( ! str_contains( $entry, '"X-Domain: ' ) ) {
			$entries[] = $entry;
		}
	}

	return $entries;
}

/**
 * Read a POT file's text domain.
 *
 * @param string $file POT file.
 * @return string Text domain, or an empty string.
 */
function pkiw_pot_domain( string $file ): string {
	preg_match( '/^"X-Domain: (.*)\\\\n"$/m', (string) file_get_contents( $file ), $matches );

	return $matches[1] ?? '';
}

if ( pkiw_pot_domain( $argv[1] ) !== pkiw_pot_domain( $argv[2] ) ) {
	printf( "The POT file's X-Domain is \"%s\", not \"%s\".\n", pkiw_pot_domain( $argv[1] ), pkiw_pot_domain( $argv[2] ) );
	exit( 1 );
}

$pkiw_committed = pkiw_pot_entries( $argv[1] );
$pkiw_fresh     = pkiw_pot_entries( $argv[2] );
$pkiw_missing   = array_diff( $pkiw_fresh, $pkiw_committed );
$pkiw_stale     = array_diff( $pkiw_committed, $pkiw_fresh );

if ( [] === $pkiw_fresh ) {
	echo "The fresh POT file has no strings.\n";
	exit( 1 );
}

if ( [] === $pkiw_missing && [] === $pkiw_stale ) {
	printf( "The POT file is current: %d strings.\n", count( $pkiw_fresh ) );
	exit( 0 );
}

foreach ( [
	'In the code, missing from the POT file' => $pkiw_missing,
	'In the POT file, gone from the code'    => $pkiw_stale,
] as $pkiw_heading => $pkiw_entries ) {
	if ( [] !== $pkiw_entries ) {
		printf( "%s (%d):\n\n%s\n\n", $pkiw_heading, count( $pkiw_entries ), implode( "\n\n", $pkiw_entries ) );
	}
}

echo "Run `composer run-script i18n:make-pot` and commit the result.\n";
exit( 1 );
