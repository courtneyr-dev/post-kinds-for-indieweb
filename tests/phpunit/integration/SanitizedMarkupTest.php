<?php
/**
 * Links and formatting survive wp_kses() with either of core's parsers.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Admin\Admin;
use PKIW\Answer_Classifier;
use PKIW\Import_Manager;
use PKIW\Plugin;
use PKIW\Question_Answers;
use PKIW\Question_Archive;
use PKIW\Taxonomy;

/**
 * WordPress 7.2 moved wp_kses() to the HTML API and left a filter to go back.
 * These surfaces have no other test. Captions, zines and recipe cells do, in
 * StreamCardCaptionTest, ZinePrintViewTest and RecipeMatrixTest. Before 7.2
 * the filter does nothing and both cases run the old parser.
 *
 * @group integration
 */
final class SanitizedMarkupTest extends WP_UnitTestCase {

	public function tear_down(): void {
		Answer_Classifier::reset();
		parent::tear_down();
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public static function parsers(): array {
		return [
			'HTML API parser' => [ false ],
			'legacy parser'   => [ true ],
		];
	}

	/**
	 * The notice sanitizes its text before printf() fills in the link, so the
	 * placeholder in the href has to come through unchanged.
	 *
	 * @dataProvider parsers
	 */
	public function test_running_import_notice_links_to_the_import_page( bool $legacy ): void {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false', 99 );
		update_option( 'pkiw_api_credentials', [ 'lastfm' => [ 'api_key' => 'test-key' ] ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		foreach ( [ 'first-listener', 'second-listener' ] as $username ) {
			$started = ( new Import_Manager() )->start_import( 'lastfm', [ 'username' => $username ] );
			$this->assertTrue( $started['success'], $started['error'] ?? '' );
		}
		set_current_screen( 'dashboard' );

		$html = get_echo( [ new Admin( Plugin::get_instance() ), 'admin_notices' ] );

		$this->assertStringContainsString( '2 imports are currently running.', $html );
		$link = $this->first( $html, 'A' );
		$this->assertSame( admin_url( 'admin.php?page=post-kinds-indieweb-import' ), $link->get_attribute( 'href' ) );
	}

	/**
	 * @dataProvider parsers
	 */
	public function test_reader_answer_keeps_links_and_drops_scripts( bool $legacy ): void {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false', 99 );
		( new Taxonomy() )->create_default_terms();
		( new Question_Archive() )->register();
		( new Question_Answers() )->register();
		Answer_Classifier::reset();
		$post_id = self::factory()->post->create( [ 'post_content' => '<!-- wp:post-kinds-indieweb/answers /-->' ] );
		wp_set_object_terms( $post_id, 'question', Taxonomy::TAXONOMY );
		self::factory()->comment->create(
			[
				'comment_post_ID'  => $post_id,
				'comment_approved' => '1',
				'comment_content'  => 'Try <a href="https://example.test/?a=1&b=2" onclick="steal()">this</a> <em>first</em>.<img src="x" onerror="steal()">',
			]
		);
		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Renders as the singular template does.
		setup_postdata( $GLOBALS['post'] );

		$html = apply_filters( 'the_content', (string) get_post_field( 'post_content', $post_id ) );

		$answer = (string) strstr( $html, 'pkiw-answer ' );
		$this->assertStringContainsString( '<em>first</em>', $answer );
		$this->assertStringNotContainsString( 'steal()', $answer );
		$tags = new WP_HTML_Tag_Processor( $answer );
		$urls = [];
		while ( $tags->next_tag( 'A' ) ) {
			$urls[] = $tags->get_attribute( 'href' );
		}
		$this->assertContains( 'https://example.test/?a=1&b=2', $urls );
	}

	/**
	 * Imported highlights sit in a core Details block. Core 7.2 gave that block
	 * background, shadow and width settings; the import sets none of them.
	 */
	public function test_imported_highlights_render_in_a_details_block(): void {
		$build                = new ReflectionMethod( Import_Manager::class, 'build_read_payload' );
		[ $post, $meta ] = $build->invoke(
			new Import_Manager(),
			[
				'title'      => 'A Book',
				'author'     => 'An Author',
				'highlights' => [
					[ 'text' => 'First & best', 'note' => 'My note' ],
					[ 'text' => 'Second' ],
				],
			]
		);

		$html = do_blocks( $post['post_content'] );
		$tags = $this->first( $html, 'DETAILS' );

		$this->assertSame( 'A Book', $meta['_pkiw_cite_name'] );
		$this->assertTrue( $tags->has_class( 'wp-block-details' ) );
		$this->assertNull( $tags->get_attribute( 'style' ) );
		$this->assertStringContainsString( '<summary>Highlights (2)</summary>', $html );
		$this->assertStringContainsString( 'First &amp; best', $html );
		$this->assertStringContainsString( 'My note', $html );
	}

	/** Move to the first tag of a name, or fail. */
	private function first( string $html, string $tag ): WP_HTML_Tag_Processor {
		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( $tag ), "No {$tag} in: {$html}" );
		return $tags;
	}
}
