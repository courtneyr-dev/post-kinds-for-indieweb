<?php
/**
 * Group by a key computed from which meta a post has.
 *
 * @package PKIW
 * @since 1.9.0
 */

declare(strict_types=1);

namespace PKIW\Grouping;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Files each post under the first case whose meta keys it has a non-blank
 * value for, in the order the cases are given, so an earlier case wins: a play
 * with a RAWG or Steam id is a video game even when it also has a BGG id. The
 * SQL is a CASE over EXISTS subqueries the plugin writes; no SQL comes from
 * outside code.
 *
 * An optional override key names a case outright and outranks every case:
 * a post with an override row whose value is listed for a case files there,
 * whatever case keys it has. The override compares bytes, in PHP and in SQL,
 * so a value that differs only in case or trailing spaces doesn't match
 * under MySQL's case- and pad-insensitive collations either.
 */
final class Cases_Source implements Group_Source {

	use Source_Basics;

	/**
	 * Case id => meta keys, in precedence order.
	 *
	 * @var array<string, string[]>
	 */
	private array $cases = [];

	/**
	 * Explicit section order of case ids.
	 *
	 * @var string[]
	 */
	private array $order;

	/**
	 * Label mode.
	 *
	 * @var Label_Mode
	 */
	private Label_Mode $label;

	/**
	 * Meta key whose value names a case outright, or '' for none.
	 *
	 * @var string
	 */
	private string $override_key = '';

	/**
	 * Case id => override values that file a post there, in precedence order.
	 *
	 * @var array<string, string[]>
	 */
	private array $override = [];

	/**
	 * Constructor.
	 *
	 * @param string                  $id          Source id.
	 * @param array<string, string[]> $cases       Case id (/^[a-z0-9_\-]{1,32}$/) => meta keys, in precedence order.
	 * @param string[]                $order       Section order of case ids; unlisted cases follow, A to Z.
	 * @param Label_Mode|null         $label       Label mode for case ids. Default verbatim.
	 * @param string|\Closure         $empty_label Label for posts in no case; '' uses the engine's.
	 * @param bool                    $protected_in_empty Whether protected posts file into the empty group.
	 * @param string                  $override_key Meta key whose value names a case outright; '' for none. Since 1.11.0.
	 * @param array<string, string[]> $override     Case id => exact override values, in precedence order. Each id must be a case. Since 1.11.0.
	 * @throws \InvalidArgumentException On a malformed id or case id, an empty case map or key list, or an override for an unknown case.
	 */
	public function __construct( string $id, array $cases, array $order = [], ?Label_Mode $label = null, $empty_label = '', bool $protected_in_empty = false, string $override_key = '', array $override = [] ) {
		$this->init_basics( $id, $empty_label, $protected_in_empty );
		if ( [] === $cases ) {
			throw new \InvalidArgumentException( 'A cases group source needs at least one case.' );
		}
		foreach ( $cases as $case => $keys ) {
			$case = (string) $case;
			if ( 1 !== preg_match( '/^[a-z0-9_\-]{1,32}$/', $case ) ) {
				throw new \InvalidArgumentException( sprintf( 'Case id "%s" must match [a-z0-9_-], 1 to 32 characters.', esc_html( $case ) ) );
			}
			$keys = array_values( array_filter( array_map( 'strval', (array) $keys ), static fn( string $key ): bool => '' !== $key ) );
			if ( [] === $keys ) {
				throw new \InvalidArgumentException( sprintf( 'Case "%s" needs at least one meta key.', esc_html( $case ) ) );
			}
			$this->cases[ $case ] = $keys;
		}
		$this->order = array_values( array_intersect( array_map( 'strval', $order ), array_keys( $this->cases ) ) );
		$this->label = $label ?? Label_Mode::verbatim();

		if ( '' === $override_key ) {
			return;
		}
		foreach ( $override as $case => $values ) {
			$case = (string) $case;
			if ( ! isset( $this->cases[ $case ] ) ) {
				throw new \InvalidArgumentException( sprintf( 'Override case "%s" is not a case.', esc_html( $case ) ) );
			}
			$values = array_values( array_filter( array_map( 'strval', (array) $values ), static fn( string $value ): bool => '' !== $value ) );
			if ( [] !== $values ) {
				$this->override[ $case ] = $values;
			}
		}
		if ( [] !== $this->override ) {
			$this->override_key = $override_key;
		}
	}

	/**
	 * ORDER BY parts.
	 *
	 * @param \WP_Query $query Query.
	 * @return array{value:string, rank?:string}
	 */
	public function sql( \WP_Query $query ): array {
		global $wpdb;

		$when = '';
		foreach ( $this->override as $case => $values ) {
			$when .= $wpdb->prepare(
				" WHEN EXISTS (SELECT 1 FROM {$wpdb->postmeta} pkiw_o WHERE pkiw_o.post_id = {$wpdb->posts}.ID AND pkiw_o.meta_key = %s AND CAST(pkiw_o.meta_value AS BINARY) IN (" . implode( ', ', array_fill( 0, count( $values ), '%s' ) ) . ')) THEN %s',
				...array_merge( [ $this->override_key ], $values, [ (string) $case ] )
			);
		}
		foreach ( $this->cases as $case => $keys ) {
			$when .= $wpdb->prepare(
				" WHEN EXISTS (SELECT 1 FROM {$wpdb->postmeta} pkiw_m WHERE pkiw_m.post_id = {$wpdb->posts}.ID AND pkiw_m.meta_key IN (" . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ") AND TRIM(pkiw_m.meta_value) <> '') THEN %s",
				...array_merge( $keys, [ (string) $case ] )
			);
		}
		$parts = [ 'value' => $this->guard_protected_sql( "(CASE{$when} ELSE '' END)", "''" ) ];

		if ( [] !== $this->order ) {
			$cases = '';
			foreach ( $this->order as $at => $listed ) {
				$cases .= $wpdb->prepare( ' WHEN %s THEN %d', $listed, $at );
			}
			$parts['rank'] = "CASE {$parts['value']}{$cases} ELSE " . count( $this->order ) . ' END';
		}

		return $parts;
	}

	/**
	 * A post's group: the case its override row names, else the first case
	 * it has a non-blank value for.
	 *
	 * @param \WP_Post       $post  Post.
	 * @param \WP_Query|null $query Unused.
	 * @return Archive_Group
	 */
	public function group_of( \WP_Post $post, ?\WP_Query $query = null ): Archive_Group { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $this->is_protected( $post ) ) {
			return new Archive_Group( '', '', '' );
		}
		if ( [] !== $this->override ) {
			$rows = array_map( [ self::class, 'stored' ], (array) get_metadata_raw( 'post', (int) $post->ID, $this->override_key, false ) );
			foreach ( $this->override as $case => $values ) {
				if ( [] !== array_intersect( $rows, $values ) ) {
					return new Archive_Group( (string) $case, (string) $case, (string) $case );
				}
			}
		}
		foreach ( $this->cases as $case => $keys ) {
			foreach ( $keys as $key ) {
				foreach ( (array) get_metadata_raw( 'post', (int) $post->ID, $key, false ) as $value ) {
					if ( '' !== trim( self::stored( $value ), ' ' ) ) {
						return new Archive_Group( (string) $case, (string) $case, (string) $case );
					}
				}
			}
		}

		return new Archive_Group( '', '', '' );
	}

	/**
	 * Heading text for a case.
	 *
	 * @param Archive_Group        $group    Group.
	 * @param array<string, mixed> $settings Unused.
	 * @return string
	 */
	public function label( Archive_Group $group, array $settings ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		return $this->label->format( $group->raw() );
	}

	/**
	 * Heading text for posts in no case.
	 *
	 * @return string
	 */
	public function empty_label(): string {
		return $this->resolve_empty_label();
	}
}
