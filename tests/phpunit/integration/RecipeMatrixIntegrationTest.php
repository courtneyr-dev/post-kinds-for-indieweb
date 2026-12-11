<?php
/**
 * Tests for reading and rendering WP Recipe Maker matrices.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Integrations\WP_Recipe_Maker;

require_once dirname( __DIR__ ) . '/fixtures/wprm-stand-in.php';

/**
 * Exercise the real WordPress shortcode, hooks, and asset queue.
 *
 * @group integration
 */
final class RecipeMatrixIntegrationTest extends WP_UnitTestCase {
	public function set_up(): void {
		parent::set_up();
		pkiw_register_wprm_stand_in_types();
		wp_dequeue_style( 'pkiw-recipe-matrix' );
		wp_dequeue_script( 'pkiw-recipe-matrix' );
	}

	public function tear_down(): void {
		if ( class_exists( 'WPRM_Template_Shortcodes' ) ) {
			WPRM_Template_Shortcodes::set_current_recipe_id( 0 );
		}
		wp_dequeue_style( 'pkiw-recipe-matrix' );
		wp_dequeue_script( 'pkiw-recipe-matrix' );
		parent::tear_down();
	}

	private function recipe( bool $linked = true ): int {
		$id = self::factory()->post->create( [ 'post_type' => 'wprm_recipe', 'post_title' => 'Brownies' ] );
		update_post_meta(
			$id,
			'wprm_ingredients',
			[
				[
					'uid'         => 8,
					'ingredients' => [
						[ 'uid' => '0', 'amount' => 2, 'unit' => 'oz', 'name' => 'Chocolate <img src=x onerror=evil()>', 'converted' => [ 2 => [ 'amount' => 57, 'unit' => 'g' ] ] ],
						[ 'uid' => 1, 'name' => 'Butter', 'notes' => 'softened' ],
						[ 'uid' => 2, 'name' => 'Flour' ],
					],
				],
			]
		);
		update_post_meta(
			$id,
			'wprm_instructions',
			[
				[
					'instructions' => [
						[ 'uid' => 10, 'text' => 'Line the pan.' ],
						[ 'uid' => 11, 'name' => '<Melt>', 'text' => '<em>Gently</em><script>evil()</script><img src="x" onerror="evil()">', 'ingredients' => $linked ? [ 0, '0:2', -1, 'bogus' ] : [] ],
						[ 'uid' => 12, 'name' => 'Mix', 'text' => '<strong>Mix well.</strong>', 'ingredients' => $linked ? [ 0, '1:2', 2, 2 ] : [] ],
						[ 'uid' => 13, 'text' => 'Bake for 30 minutes.' ],
						[ 'uid' => 14, 'type' => 'tip', 'text' => 'Cool before slicing.' ],
					],
				],
			]
		);

		return $id;
	}

	public function test_reader_preserves_explicit_zero_split_associations_conversions_and_missing_uids(): void {
		$id     = $this->recipe();
		$recipe = WP_Recipe_Maker::get_wprm_recipe( $id );

		self::assertSame( $id, $recipe['id'] );
		self::assertSame( 8, $recipe['ingredients'][0]['uid'] );
		self::assertSame( [ 0, 1, 2 ], array_column( $recipe['ingredients'][0]['ingredients'], 'uid' ) );
		self::assertSame( [ [ 'amount' => '57', 'unit' => 'g' ] ], $recipe['ingredients'][0]['ingredients'][0]['converted'] );
		self::assertSame( [ 0 ], $recipe['instructions'][0]['instructions'][1]['ingredients'] );
		self::assertSame( [ 0, 1, 2 ], $recipe['instructions'][0]['instructions'][2]['ingredients'] );
		self::assertSame( 'instruction', $recipe['instructions'][0]['instructions'][0]['type'] );

		update_post_meta( $id, 'wprm_ingredients', [ [ 'ingredients' => [ [ 'name' => 'Salt' ], [ 'uid' => -1, 'name' => 'Pepper' ] ] ] ] );
		$recipe = WP_Recipe_Maker::get_wprm_recipe( $id );
		self::assertSame( [ null, null ], array_column( $recipe['ingredients'][0]['ingredients'], 'uid' ) );
	}

	public function test_render_escapes_ingredient_labels_and_keeps_safe_instruction_markup(): void {
		$id   = $this->recipe();
		$html = do_shortcode( '[pkiw-recipe-matrix id="' . $id . '" heading_tag="h3"]<p>Classic</p>[/pkiw-recipe-matrix]' );

		self::assertStringContainsString( 'data-matrix-mode="associated_ingredients" data-active-view="matrix"', $html );
		self::assertStringContainsString( '<h3 id="pkiw-recipe-matrix-heading-' . $id . '"', $html );
		self::assertStringContainsString( 'Chocolate &lt;img', $html );
		self::assertStringContainsString( '&lt;Melt&gt;', $html );
		self::assertStringNotContainsString( '<script', $html );
		self::assertStringNotContainsString( '<img src="x" onerror', $html );
		self::assertStringContainsString( '<em>Gently</em>', $html );
		self::assertStringContainsString( '<strong>Mix well.</strong>', $html );
		self::assertStringContainsString( 'Cool before slicing.', $html );
		self::assertStringContainsString( 'role="group" aria-label="Recipe layout"', $html );
		self::assertStringContainsString( 'aria-controls="pkiw-recipe-classic-panel-' . $id . '"', $html );
		self::assertStringContainsString( 'class="pkiw-recipe-matrix__classic" hidden><p>Classic</p>', $html );
		self::assertTrue( wp_style_is( 'pkiw-recipe-matrix', 'enqueued' ) );
		self::assertTrue( wp_script_is( 'pkiw-recipe-matrix', 'enqueued' ) );
		self::assertSame( 'defer', wp_scripts()->get_data( 'pkiw-recipe-matrix', 'strategy' ) );
	}

	public function test_every_table_row_occupies_exactly_the_same_number_of_columns(): void {
		$id   = $this->recipe();
		$html = do_shortcode( '[pkiw-recipe-matrix id="' . $id . '" /]' );
		$dom  = new DOMDocument();
		self::assertNotSame( '', $html );
		$dom->loadHTML( $html );
		$xpath = new DOMXPath( $dom );

		self::assertSame( 1, $xpath->query( '//table/caption' )->length );
		self::assertSame( 4, $xpath->query( '//thead//th[@scope="col"]' )->length );
		self::assertSame( 3, $xpath->query( '//tbody//th[@scope="row"]' )->length );
		self::assertSame( 1, $xpath->query( '//td[@class="pkiw-recipe-matrix__spacer" and @rowspan="2"]' )->length );
		self::assertSame( 0, $xpath->query( '//td[@aria-hidden]' )->length );

		$this->assert_table_grid( $xpath, 4 );
		self::assertFalse( wp_script_is( 'pkiw-recipe-matrix', 'enqueued' ) );
	}

	public function test_group_headers_split_spacers_and_stay_out_of_action_rowspans(): void {
		$id = $this->recipe();
		update_post_meta(
			$id,
			'wprm_ingredients',
			[
				[ 'name' => 'Cake', 'ingredients' => [ [ 'uid' => 0, 'name' => 'Flour' ], [ 'uid' => 1, 'name' => 'Eggs' ] ] ],
				[ 'name' => 'Filling', 'ingredients' => [ [ 'uid' => 2, 'name' => 'Carrots' ] ] ],
				[ 'name' => 'Frosting', 'ingredients' => [ [ 'uid' => 3, 'name' => 'Butter' ] ] ],
			]
		);
		$groups = [
			[ 'name' => 'Cake', 'instructions' => [ [ 'text' => 'Bake.' ] ] ],
			[ 'name' => 'Filling', 'instructions' => [ [ 'text' => 'Grate.' ] ] ],
			[ 'name' => 'Frosting', 'instructions' => [ [ 'text' => 'Whisk.' ], [ 'text' => 'Chill.' ] ] ],
		];
		update_post_meta( $id, 'wprm_instructions', $groups );
		$dom = new DOMDocument();
		$dom->loadHTML( PKIW\render_recipe_matrix( $id ) );
		$xpath = new DOMXPath( $dom );
		self::assertSame( 3, $xpath->query( '//th[@scope="colgroup"]' )->length );
		self::assertSame( 1, $xpath->query( '//td[@class="pkiw-recipe-matrix__spacer" and @rowspan="2"]' )->length );
		self::assertSame( 1, $xpath->query( '//td[@class="pkiw-recipe-matrix__spacer" and @rowspan="1"]' )->length );
		$this->assert_table_grid( $xpath, 3 );

		$groups[] = [ 'instructions' => [ [ 'text' => 'Spread frosting over cake.' ] ] ];
		update_post_meta( $id, 'wprm_instructions', $groups );
		$dom->loadHTML( PKIW\render_recipe_matrix( $id ) );
		$xpath = new DOMXPath( $dom );
		self::assertSame( 1, $xpath->query( '//th[@scope="colgroup"]' )->length );
		$this->assert_table_grid( $xpath, 4 );
	}

	public function test_repeated_renders_have_unique_ids_and_toggle_can_be_disabled(): void {
		$id        = $this->recipe();
		$shortcode = '[pkiw-recipe-matrix id="' . $id . '" show_toggle="false"]<p>Classic</p>[/pkiw-recipe-matrix]';
		$html      = do_shortcode( $shortcode ) . do_shortcode( $shortcode );
		$dom       = new DOMDocument();
		$dom->loadHTML( $html );
		$xpath = new DOMXPath( $dom );

		self::assertSame( 0, $xpath->query( '//button' )->length );
		self::assertSame( 2, $xpath->query( '//div[@class="pkiw-recipe-matrix__classic" and @hidden]' )->length );
		$ids = [];
		foreach ( $xpath->query( '//*[@id]' ) as $node ) {
			$ids[] = $node->getAttribute( 'id' );
		}
		self::assertCount( 6, array_unique( $ids ) );
		self::assertFalse( wp_script_is( 'pkiw-recipe-matrix', 'enqueued' ) );
	}

	private function assert_table_grid( DOMXPath $xpath, int $width ): void {
		$carry = array_fill( 0, $width, 0 );
		foreach ( $xpath->query( '//table//tr' ) as $row ) {
			$column = 0;
			foreach ( $xpath->query( './th|./td', $row ) as $cell ) {
				while ( $column < $width && $carry[ $column ] > 0 ) {
					++$column;
				}
				$span = max( 1, (int) $cell->getAttribute( 'colspan' ) );
				for ( $offset = 0; $offset < $span; ++$offset ) {
					self::assertLessThan( $width, $column );
					self::assertSame( 0, $carry[ $column ], 'Cells overlap.' );
					$carry[ $column++ ] = max( 1, (int) $cell->getAttribute( 'rowspan' ) );
				}
			}
			self::assertNotContains( 0, $carry, 'The table row has an uncovered slot.' );
			$carry = array_map( static fn( $value ) => $value - 1, $carry );
		}
		self::assertSame( array_fill( 0, $width, 0 ), $carry, 'A rowspan extends past the table.' );
	}

	public function test_unlinked_recipe_returns_classic_content_and_queues_no_assets(): void {
		$id = $this->recipe( false );
		add_shortcode( 'pkiw_test_classic', static fn() => '<ol><li>Stir.</li></ol>' );

		try {
			self::assertSame( '<ol><li>Stir.</li></ol>', do_shortcode( '[pkiw-recipe-matrix id="' . $id . '"][pkiw_test_classic][/pkiw-recipe-matrix]' ) );
			self::assertSame( '', do_shortcode( '[pkiw-recipe-matrix id="' . $id . '" /]' ) );
			self::assertSame( ' ', do_shortcode( '[pkiw-recipe-matrix id="' . $id . '"] [/pkiw-recipe-matrix]' ) );
			self::assertFalse( wp_style_is( 'pkiw-recipe-matrix', 'enqueued' ) );
			self::assertFalse( wp_script_is( 'pkiw-recipe-matrix', 'enqueued' ) );
		} finally {
			remove_shortcode( 'pkiw_test_classic' );
		}
	}

	public function test_shortcode_id_priority_and_helpers_when_wprm_is_inactive(): void {
		$post_recipe     = $this->recipe();
		$template_recipe = $this->recipe();
		$explicit_recipe = $this->recipe();
		$post_id         = self::factory()->post->create( [ 'post_content' => '[wprm-recipe id="' . $post_recipe . '"]' ] );
		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['wp_query']->the_post();

		self::assertStringContainsString( 'data-recipe-id="' . $post_recipe . '"', do_shortcode( '[pkiw-recipe-matrix]' ) );
		WPRM_Template_Shortcodes::set_current_recipe_id( $template_recipe );
		self::assertStringContainsString( 'data-recipe-id="' . $template_recipe . '"', do_shortcode( '[pkiw-recipe-matrix]' ) );
		self::assertStringContainsString( 'data-recipe-id="' . $explicit_recipe . '"', do_shortcode( '[pkiw-recipe-matrix id="' . $explicit_recipe . '"]' ) );
		self::assertSame( 'missing_recipe', PKIW\get_recipe_matrix( PHP_INT_MAX )['reason'] );

		add_filter( 'pkiw_recipe_plugin_active', '__return_false' );
		self::assertFalse( PKIW\can_render_recipe_matrix( $explicit_recipe ) );
		self::assertSame( '', PKIW\render_recipe_matrix( $explicit_recipe ) );
	}

	public function test_matrix_respects_wprm_denial_of_private_recipe_reads(): void {
		$id = $this->recipe();
		wp_set_current_user( 0 );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'private' ] );

		self::assertFalse( WPRM_Recipe_Manager::get_recipe( $id ) );
		self::assertSame( 'missing_recipe', PKIW\get_recipe_matrix( $id )['reason'] );
		self::assertSame( '', do_shortcode( '[pkiw-recipe-matrix id="' . $id . '"]' ) );
		self::assertFalse( wp_style_is( 'pkiw-recipe-matrix', 'enqueued' ) );
	}

	public function test_matrix_keeps_one_h_recipe_and_leaves_all_meta_untouched(): void {
		$id      = $this->recipe();
		$post_id = self::factory()->post->create(
			[
				'post_title'   => 'My brownies',
				'post_status'  => 'publish',
				'post_content' => '[pkiw-recipe-matrix id="' . $id . '"]<p>Classic method.</p>[/pkiw-recipe-matrix]',
			]
		);
		wp_set_object_terms( $post_id, 'recipe', 'kind' );
		$this->go_to( get_permalink( $post_id ) );
		$before = [ get_post_meta( $id ), get_post_meta( $post_id ) ];

		$html  = apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
		$items = \Mf2\parse( $html, get_permalink( $post_id ) )['items'];
		self::assertStringContainsString( 'class="pkiw-recipe-matrix__table"', $html );
		self::assertCount( 1, $items );
		self::assertSame( [ 'h-recipe' ], $items[0]['type'] );
		self::assertSame( [ 'My brownies' ], $items[0]['properties']['name'] );
		self::assertSame( $before, [ get_post_meta( $id ), get_post_meta( $post_id ) ] );
	}

	public function test_template_injection_is_opt_in_and_preserves_existing_html(): void {
		$id       = $this->recipe();
		$recipe   = WPRM_Recipe_Manager::get_recipe( $id );
		$template = '<div class="wprm-recipe"><a href="/wprm_print/brownies">Print</a><span class="wprm-recipe-adjustable-servings">4</span></div>';
		$schema   = '<script type="application/ld+json">{"@type":"Recipe","name":"Brownies"}</script>';

		self::assertSame( $template . $schema, apply_filters( 'wprm_get_template', $template . $schema, $recipe, 'single' ) );
		add_filter( 'pkiw_recipe_matrix_auto_inject', '__return_true' );
		$html = apply_filters( 'wprm_get_template', $template . $schema, $recipe, 'single' );
		self::assertStringContainsString( 'class="pkiw-recipe-matrix__table"', $html );
		self::assertStringContainsString( $template . $schema, $html );
		self::assertSame( $html, apply_filters( 'wprm_get_template', $html, $recipe, 'single' ) );
		self::assertSame( $template, apply_filters( 'wprm_get_template', $template, $recipe, 'print' ) );
		self::assertSame( $template, apply_filters( 'wprm_get_template', $template, $recipe, 'print-collection' ) );
	}
}
