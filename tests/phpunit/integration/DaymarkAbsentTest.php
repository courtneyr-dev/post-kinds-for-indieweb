<?php
/**
 * Without Daymark, the Mark controls leave output as it was before them.
 *
 * Covers a site that never installed Daymark and one that deactivated it
 * and still holds a Mark's meta.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Taxonomy;

/**
 * Daymark absent.
 *
 * @group integration
 * @group daymark
 */
final class DaymarkAbsentTest extends WP_UnitTestCase {

	private const INTEGRATION = 'PKIW\\Integrations\\Daymark_Marks';
	private const OPTION      = 'pkiw_daymark_marks';
	private const POST_META   = '_pkiw_mark_archives';

	public function set_up(): void {
		parent::set_up();

		$this->assertFalse( defined( 'DAYMARK_VERSION' ), 'This suite runs without Daymark' );
		delete_option( self::OPTION );
		foreach ( [ 'note', 'reply' ] as $slug ) {
			if ( ! term_exists( $slug, Taxonomy::TAXONOMY ) ) {
				wp_insert_term( ucfirst( $slug ), Taxonomy::TAXONOMY, [ 'slug' => $slug ] );
			}
		}
	}

	public function tear_down(): void {
		delete_option( self::OPTION );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * A post still carrying the meta Daymark 0.23.0 left on a reply Mark.
	 */
	private function leftover_mark(): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Synthetic Mark</p><!-- /wp:paragraph -->',
			]
		);
		update_post_meta( $id, '_daymark_is_mark', '1' );
		update_post_meta( $id, '_daymark_primary_type', 'note' );
		update_post_meta( $id, '_daymark_in_reply_to', 'https://example.org/reply-target' );
		wp_set_object_terms( $id, [ 'reply' ], Taxonomy::TAXONOMY );

		return $id;
	}

	public function test_nothing_registers(): void {
		$this->assertArrayNotHasKey( self::OPTION, get_registered_settings(), 'No Mark setting' );
		$this->assertFalse( registered_meta_key_exists( 'post', self::POST_META, 'post' ), 'No per-post Mark meta' );
		$this->assertFalse( has_filter( 'posts_where', [ self::INTEGRATION, 'filter_kind_archive_where' ] ), 'No archive filter' );
		$this->assertFalse( has_filter( 'the_content', [ self::INTEGRATION, 'add_target_markup' ] ), 'No content filter' );
		$this->assertFalse( has_action( 'wp_after_insert_post', [ self::INTEGRATION, 'clear_mark_kind_on_save' ] ), 'No save hook' );

		$id   = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$meta = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id ) )->get_data()['meta'] ?? [];
		$this->assertArrayNotHasKey( self::POST_META, (array) $meta, 'REST post responses carry no Mark meta' );
	}

	public function test_leftover_mark_meta_and_choices_change_nothing(): void {
		update_option(
			self::OPTION,
			[
				'classification' => 'none',
				'archives'       => 'exclude',
				'semantics'      => 'daymark',
			]
		);
		$mark = $this->leftover_mark();

		$lookups = 0;
		$count   = static function ( $sql ) use ( &$lookups ) {
			if ( str_contains( (string) $sql, self::POST_META ) ) {
				++$lookups;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		$this->go_to( get_term_link( 'reply', Taxonomy::TAXONOMY ) );
		remove_filter( 'query', $count );
		$this->assertSame( [ $mark ], array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ), 'The kind archive lists the post' );
		$this->assertSame( 0, $lookups, 'The kind archive runs no Mark lookup' );

		wp_update_post(
			[
				'ID'         => $mark,
				'post_title' => 'Edited',
			]
		);
		$this->assertSame( [ 'reply' ], wp_get_object_terms( $mark, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] ), 'A save keeps the kind' );

		$this->go_to( get_permalink( $mark ) );
		the_post();
		$html = apply_filters( 'the_content', 'BODY' );
		$this->assertStringNotContainsString( 'u-in-reply-to', $html, 'No target markup from leftover meta' );
		$this->assertContains( 'h-entry', get_post_class( '', $mark ), 'This plugin keeps its h-entry root' );
		wp_reset_postdata();
	}
}
