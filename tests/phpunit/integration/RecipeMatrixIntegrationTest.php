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

	private function recipe( bool $linked = true, bool $split = false ): int {
		$id = self::factory()->post->create( [ 'post_type' => 'wprm_recipe', 'post_title' => 'Brownies' ] );
		update_post_meta(
			$id,
			'wprm_ingredients',
			[
				[
					'uid'         => 8,
					'ingredients' => [
						[ 'uid' => '0', 'amount' => '<b>2</b>', 'unit' => '<i>oz</i>', 'name' => '<strong>Dark</strong> chocolate &amp; cocoa <img src=x onerror="example()">', 'converted' => [ [ 'amount' => 57, 'unit' => 'g' ], [ 'unit' => 'kg' ], [ 'amount' => 5 ], [ 'amount' => 0, 'unit' => 'g' ] ] ],
						[ 'uid' => 1, 'name' => 'Butter', 'notes' => '<em>softened</em> <a href="javascript:example()">note</a> <script>example()</script>' ],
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
						[ 'uid' => 11, 'name' => '<Melt>', 'text' => '<em>Gently</em><script>evil()</script><img src="x" onerror="evil()">', 'ingredients' => $linked ? [ 0, $split ? '0:2' : 0, -1, 'bogus' ] : [] ],
						[ 'uid' => 12, 'name' => 'Mix', 'text' => '<strong>Mix well.</strong>', 'ingredients' => $linked ? [ 0, $split ? '1:2' : '1', 2, 2 ] : [] ],
						[ 'uid' => 13, 'text' => 'Bake for 30 minutes.' ],
						[ 'uid' => 14, 'type' => 'tip', 'text' => 'Cool before slicing.' ],
					],
				],
			]
		);

		return $id;
	}

	public function test_reader_preserves_explicit_zero_split_associations_conversions_and_missing_uids(): void {
		$id     = $this->recipe( true, true );
		$recipe = WP_Recipe_Maker::get_wprm_recipe( $id );

		self::assertSame( $id, $recipe['id'] );
		self::assertSame( 8, $recipe['ingredients'][0]['uid'] );
		self::assertSame( [ 0, 1, 2 ], array_column( $recipe['ingredients'][0]['ingredients'], 'uid' ) );
		self::assertSame( [ 'amount' => '57', 'unit' => 'g' ], $recipe['ingredients'][0]['ingredients'][0]['converted'][0] );
		self::assertSame( [ 0 ], $recipe['instructions'][0]['instructions'][1]['ingredients'] );
		self::assertSame( [ 0, 1, 2 ], $recipe['instructions'][0]['instructions'][2]['ingredients'] );
		self::assertSame( 'instruction', $recipe['instructions'][0]['instructions'][0]['type'] );

		update_post_meta( $id, 'wprm_ingredients', [ [ 'ingredients' => [ [ 'name' => 'Salt' ], [ 'uid' => -1, 'name' => 'Pepper' ] ] ] ] );
		$recipe = WP_Recipe_Maker::get_wprm_recipe( $id );
		self::assertSame( [ null, null ], array_column( $recipe['ingredients'][0]['ingredients'], 'uid' ) );
	}

	public function test_render_keeps_safe_ingredient_and_instruction_markup(): void {
		$id   = $this->recipe();
		$html = do_shortcode( '[pkiw-recipe-matrix id="' . $id . '" heading_tag="h3"]<p>Classic</p>[/pkiw-recipe-matrix]' );

		self::assertStringContainsString( 'data-matrix-mode="associated_ingredients" data-active-view="matrix"', $html );
		self::assertStringContainsString( '<h3 id="pkiw-recipe-matrix-heading-' . $id . '"', $html );
		self::assertStringContainsString( '<strong>Dark</strong> chocolate &amp; cocoa', $html );
		self::assertStringContainsString( '<b>2</b> <i>oz</i>', $html );
		self::assertStringContainsString( '<em>softened</em>', $html );
		self::assertStringNotContainsString( 'onerror', $html );
		self::assertStringNotContainsString( 'javascript:', $html );
		self::assertStringContainsString( '&lt;Melt&gt;', $html );
		self::assertStringNotContainsString( '<script', $html );
		self::assertStringNotContainsString( '<img src="x" onerror', $html );
		self::assertStringContainsString( '<em>Gently</em>', $html );
		self::assertStringContainsString( '<strong>Mix well.</strong>', $html );
		self::assertStringContainsString( 'Cool before slicing.', $html );
		self::assertTrue( wp_style_is( 'pkiw-recipe-matrix', 'enqueued' ) );
		self::assertTrue( wp_script_is( 'pkiw-recipe-matrix', 'enqueued' ) );
		self::assertSame( 'defer', wp_scripts()->get_data( 'pkiw-recipe-matrix', 'strategy' ) );
	}

	public function test_group_matching_note_only_follows_a_name_matched_table(): void {
		$id   = $this->recipe();
		$note = 'Steps are matched to ingredients by group name.';

		self::assertStringNotContainsString( $note, PKIW\render_recipe_matrix( $id ) );

		$ingredients            = get_post_meta( $id, 'wprm_ingredients', true );
		$ingredients[0]['name'] = 'Batter';
		update_post_meta( $id, 'wprm_ingredients', $ingredients );
		update_post_meta( $id, 'wprm_instructions', [ [ 'name' => 'Batter', 'instructions' => [ [ 'text' => 'Stir.' ] ] ] ] );
		$html = PKIW\render_recipe_matrix( $id );

		self::assertStringContainsString( 'data-matrix-mode="matched_groups"', $html );
		self::assertMatchesRegularExpression( '~</table>\s*</div>\s*<p[^>]*>' . preg_quote( $note, '~' ) . '</p>~', $html );
		self::assertStringNotContainsString( $note, PKIW\render_recipe_matrix( $this->recipe( false ), [ 'classic_content' => '<p>Classic</p>' ] ) );
	}

	public function test_cell_markup_is_inline_and_balanced(): void {
		$id     = $this->recipe();
		$groups = get_post_meta( $id, 'wprm_ingredients', true );
		$groups[0]['name'] = '<abbr title="Dark chocolate">DC</abbr><div> group</div>';
		$groups[0]['ingredients'][1]['notes'] = '</th></tr></tbody></table><span class="note" style="position:fixed" onclick="example()">Note <code>this</code>';
		$groups[] = [ 'name' => 'Finish', 'ingredients' => [ [ 'uid' => 3, 'name' => 'Salt' ] ] ];
		update_post_meta( $id, 'wprm_ingredients', $groups );
		$instructions = get_post_meta( $id, 'wprm_instructions', true );
		$instructions[0]['instructions'][2]['ingredients'][] = 3;
		update_post_meta( $id, 'wprm_instructions', $instructions );
		$html = PKIW\render_recipe_matrix( $id );

		self::assertStringContainsString( '<abbr title="Dark chocolate">DC</abbr> group', $html );
		self::assertStringContainsString( '<span class="note">Note <code>this</code></span></span>', $html );
		self::assertStringNotContainsString( 'position:fixed', $html );
		self::assertStringNotContainsString( 'onclick=', $html );
		self::assertSame( 1, substr_count( $html, '</table>' ) );

		$dom = new DOMDocument();
		$dom->loadHTML( $html );
		$this->assert_table_grid( new DOMXPath( $dom ), 4 );
	}

	public function test_step_prep_and_finishing_text_cannot_close_the_table(): void {
		$id  = $this->recipe();
		$bad = 'Stir.</td></tr></tbody></table><p>outside</p>';
		update_post_meta(
			$id,
			'wprm_instructions',
			[
				[
					'instructions' => [
						[ 'text' => 'Prep. ' . $bad, 'ingredients' => [] ],
						[ 'text' => 'Mix. ' . $bad, 'ingredients' => [ 0, 1, 2 ] ],
						[ 'type' => 'tip', 'text' => 'Tip. ' . $bad ],
					],
				],
			]
		);

		$html = PKIW\render_recipe_matrix( $id );

		self::assertSame( 1, substr_count( $html, '<table' ) );
		self::assertSame( 1, substr_count( $html, '</table>' ) );
		self::assertSame( substr_count( $html, '<td' ), substr_count( $html, '</td>' ) );
		self::assertStringContainsString( 'Stir.', $html );
	}

	/**
	 * @dataProvider step_text_positions
	 */
	public function test_step_prep_and_finishing_text_cannot_add_table_structure_or_styles( int $position ): void {
		$id           = $this->recipe();
		$instructions = [
			[ 'text' => 'Prep.' ],
			[ 'text' => 'Mix.', 'ingredients' => [ 0, 1, 2 ] ],
			[ 'type' => 'tip', 'text' => 'Tip.' ],
		];
		update_post_meta( $id, 'wprm_instructions', [ [ 'instructions' => $instructions ] ] );
		$control = PKIW\render_recipe_matrix( $id );

		$instructions[ $position ]['text'] .= ' <table><tr><td>EVIL</td></tr><caption>Extra caption</caption></table><span class="example" style="position:fixed;z-index:9999">Keep this text.</span>';
		update_post_meta( $id, 'wprm_instructions', [ [ 'instructions' => $instructions ] ] );
		$html = PKIW\render_recipe_matrix( $id );

		self::assertSame(
			[ 1, substr_count( $control, '<tr' ), substr_count( $control, '<td' ), 1, 0 ],
			[ substr_count( $html, '<table' ), substr_count( $html, '<tr' ), substr_count( $html, '<td' ), substr_count( $html, '<caption' ), substr_count( $html, 'style=' ) ],
			'Instruction markup adds a table, row, cell, caption, or style attribute.'
		);
		self::assertStringContainsString( '<span class="example">Keep this text.</span>', $html );

		$dom = new DOMDocument();
		$dom->loadHTML( $html );
		$this->assert_table_grid( new DOMXPath( $dom ), 2 );
	}

	/**
	 * @dataProvider step_text_positions
	 */
	public function test_step_prep_and_finishing_text_cannot_add_ids_roles_or_landmarks( int $position ): void {
		$id           = $this->recipe();
		$instructions = [
			[ 'text' => 'Prep.' ],
			[ 'text' => 'Mix.', 'ingredients' => [ 0, 1, 2 ] ],
			[ 'type' => 'tip', 'text' => 'Tip.' ],
		];
		update_post_meta( $id, 'wprm_instructions', [ [ 'instructions' => $instructions ] ] );
		$control = PKIW\render_recipe_matrix( $id );

		$instructions[ $position ]['text'] .= ' <span id="evil-id" role="row" aria-labelledby="evil-id" aria-describedby="evil-id" aria-label="Kept label">Keep this text.</span><h2>Heading</h2><h3>Subheading</h3><nav>Nav</nav><section>Section</section><aside>Aside</aside><header>Head</header><footer>Foot</footer><article>Article</article>';
		update_post_meta( $id, 'wprm_instructions', [ [ 'instructions' => $instructions ] ] );
		$html = PKIW\render_recipe_matrix( $id );

		foreach ( [ 'id=', 'role=', 'aria-describedby=', '<h1', '<h2', '<h3', '<h4', '<h5', '<h6', '<nav', '<section', '<aside', '<header', '<footer', '<article', '<main' ] as $needle ) {
			self::assertSame(
				substr_count( $control, $needle ),
				substr_count( $html, $needle ),
				sprintf( 'Instruction markup changed the number of "%s" in the matrix.', $needle )
			);
		}
		self::assertStringContainsString( 'Keep this text.', $html );
		self::assertStringContainsString( 'aria-label="Kept label"', $html );
		self::assertStringNotContainsString( 'evil-id', $html );
		self::assertStringNotContainsString( 'aria-labelledby="evil', $html );
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function step_text_positions(): array {
		return [ 'prep' => [ 0 ], 'stage' => [ 1 ], 'finishing' => [ 2 ] ];
	}

	public function test_instruction_markup_has_no_empty_verb_and_keeps_the_full_text(): void {
		$id = $this->recipe();
		update_post_meta(
			$id,
			'wprm_instructions',
			[ [ 'instructions' => [ [ 'text' => '<em>Mix</em> the batter.', 'ingredients' => [ 0, 1, 2 ] ] ] ] ]
		);

		$html = PKIW\render_recipe_matrix( $id );

		self::assertStringContainsString( '<em>Mix</em> the batter.', $html );
		self::assertStringNotContainsString( 'class="pkiw-recipe-matrix__verb"></span>', $html );
	}

	public function test_only_registered_wprm_inline_shortcodes_run_in_recipe_text(): void {
		$id    = $this->recipe();
		$calls = 0;
		add_shortcode( 'timer', static fn( $atts, $content ) => '<span class="wprm-timer" data-seconds="' . esc_attr( (string) ( 60 * (int) $atts['minutes'] ) ) . '" onclick="example()">' . $content . '</span>' );
		add_shortcode( 'adjustable', static fn( $atts, $content ) => '<span class="wprm-dynamic-quantity">' . $content . '</span>' );
		add_shortcode( 'wprm-temperature', static fn() => '<span class="wprm-temperature-value">350 °F</span>' );
		add_shortcode( 'wprm-ingredient', static fn( $atts ) => '<span class="wprm-ingredient">' . esc_html( (string) ( $atts['id'] ?? 0 ) ) . ' ' . do_shortcode( '[pkiw_recipe_site_only]' ) . '</span>' );
		add_shortcode(
			'pkiw_recipe_site_only',
			static function () use ( &$calls ) {
				++$calls;
				return 'Site shortcode executed';
			}
		);
		update_post_meta(
			$id,
			'wprm_instructions',
			[
				[
					'instructions' => [
						[ 'text' => 'Preheat to [wprm-temperature value="350" unit="F"].' ],
						[ 'name' => 'Bake', 'text' => '<em>Bake</em> [wprm-ingredient uid="0"] for [timer minutes="5"]5 minutes[/timer].', 'ingredients' => [ 0, 1, 2 ] ],
						[ 'type' => 'tip', 'text' => 'Makes [adjustable]2[/adjustable] portions.' ],
					],
				],
			]
		);

		try {
			$html = PKIW\render_recipe_matrix( $id );

			self::assertSame( 0, $calls );
			self::assertStringContainsString( '<span class="wprm-timer" data-seconds="300">5 minutes</span>', $html );
			self::assertStringContainsString( '<span class="wprm-ingredient">' . $id . ' [pkiw_recipe_site_only]</span>', $html );
			self::assertTrue( shortcode_exists( 'pkiw_recipe_site_only' ) );
			self::assertStringContainsString( '<span class="wprm-temperature-value">350 °F</span>', $html );
			self::assertStringContainsString( '<span class="wprm-dynamic-quantity">2</span>', $html );
			self::assertStringNotContainsString( 'onclick=', $html );
		} finally {
			foreach ( [ 'timer', 'adjustable', 'wprm-temperature', 'wprm-ingredient', 'pkiw_recipe_site_only' ] as $tag ) {
				remove_shortcode( $tag );
			}
		}
	}

	public function test_unregistered_inline_shortcode_remains_literal(): void {
		$id = $this->recipe();
		update_post_meta(
			$id,
			'wprm_instructions',
			[ [ 'instructions' => [ [ 'name' => 'Bake', 'text' => 'Bake for [timer minutes="5"]5 minutes[/timer].', 'ingredients' => [ 0, 1, 2 ] ] ] ] ]
		);

		self::assertStringContainsString( '[timer minutes="5"]5 minutes[/timer]', PKIW\render_recipe_matrix( $id ) );
	}

	public function test_invalid_heading_tag_falls_back_to_h2(): void {
		$id = $this->recipe();

		$html = do_shortcode( '[pkiw-recipe-matrix id="' . $id . '" heading_tag="div"]' );

		self::assertStringContainsString( '<h2 id="pkiw-recipe-matrix-heading-' . $id . '"', $html );
	}

	public function test_classic_content_is_visible_before_javascript_and_controls_are_radios(): void {
		$id   = $this->recipe();
		$html = PKIW\render_recipe_matrix( $id, [ 'classic_content' => '<a href="/print">Print</a>' ] );
		$dom  = new DOMDocument();
		$dom->loadHTML( $html );
		$xpath = new DOMXPath( $dom );

		self::assertSame( 1, $xpath->query( '//div[@class="pkiw-recipe-matrix__classic" and not(@hidden)]/a' )->length );
		self::assertSame( 1, $xpath->query( '//div[@role="region" and @tabindex="0"]' )->length );
		self::assertSame( 1, $xpath->query( '//div[@role="radiogroup" and @hidden]/button[@role="radio" and @aria-checked="true" and @tabindex="0"]' )->length );
		self::assertSame( 1, $xpath->query( '//div[@role="radiogroup"]/button[@role="radio" and @aria-checked="false" and @tabindex="-1" and @aria-controls="pkiw-recipe-classic-panel-' . $id . '"]' )->length );
	}

	public function test_conversion_requires_both_amount_and_unit_and_keeps_zero(): void {
		$html = PKIW\render_recipe_matrix( $this->recipe() );

		self::assertStringContainsString( '(57 g)', $html );
		self::assertStringContainsString( '(0 g)', $html );
		self::assertStringNotContainsString( '(kg)', $html );
		self::assertStringNotContainsString( '(5)', $html );
	}

	public function test_split_ingredient_uses_the_classic_card(): void {
		$id = $this->recipe( true, true );
		self::assertSame( 'split_ingredient', PKIW\get_recipe_matrix( $id )['reason'] );
		self::assertSame( '<p>Classic</p>', PKIW\render_recipe_matrix( $id, [ 'classic_content' => '<p>Classic</p>' ] ) );
	}

	public function test_step_headers_include_the_actual_step_and_each_covered_ingredient(): void {
		$dom = new DOMDocument();
		$dom->loadHTML( PKIW\render_recipe_matrix( $this->recipe() ) );
		$xpath     = new DOMXPath( $dom );
		$rows      = iterator_to_array( $xpath->query( '//th[@scope="row"]' ) );
		$steps     = iterator_to_array( $xpath->query( '//td[@data-stage]' ) );
		$step_cols = iterator_to_array( $xpath->query( '//thead//th[position()>1]' ) );
		self::assertCount( 3, $steps );
		self::assertSame( [ 'Step 2', 'Step 3', 'Step 4' ], array_map( static fn( $node ) => trim( $node->textContent ), $step_cols ) );

		foreach ( $steps as $step ) {
			$col = $step_cols[ (int) $step->getAttribute( 'data-stage' ) - 1 ];
			$row = $xpath->query( '../th', $step )->item( 0 );
			$covered = array_slice( $rows, array_search( $row, $rows, true ), (int) $step->getAttribute( 'rowspan' ) );
			$ids = array_map( static fn( $node ) => $node->getAttribute( 'id' ), [ $col, ...$covered ] );
			self::assertNotContains( '', $ids );
			self::assertSame( implode( ' ', $ids ), $step->getAttribute( 'headers' ) );
		}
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
		self::assertSame( 2, $xpath->query( '//tr[th[@scope="row"]]/td[1][@data-ingredient-guide and not(@rowspan)]' )->length );
		self::assertSame( 0, $xpath->query( '//td[@aria-hidden]' )->length );

		$this->assert_table_grid( $xpath, 4 );
		self::assertFalse( wp_script_is( 'pkiw-recipe-matrix', 'enqueued' ) );
	}

	public function test_guides_stop_at_the_first_step_even_when_it_starts_on_an_earlier_row(): void {
		$id = $this->recipe();
		update_post_meta(
			$id,
			'wprm_instructions',
			[
				[
					'instructions' => [
						[ 'text' => 'Melt.', 'ingredients' => [ 0 ] ],
						[ 'text' => 'Stir.', 'ingredients' => [ 0, 1 ] ],
						[ 'text' => 'Fold.', 'ingredients' => [ 1, 2 ] ],
					],
				],
			]
		);
		$dom = new DOMDocument();
		$dom->loadHTML( PKIW\render_recipe_matrix( $id ) );
		$xpath  = new DOMXPath( $dom );
		$guides = $xpath->query( '//td[@data-ingredient-guide]' );
		self::assertSame( 2, $guides->length );
		self::assertSame( '1', $guides->item( 0 )->getAttribute( 'colspan' ) );
		self::assertSame( '2', $guides->item( 1 )->getAttribute( 'colspan' ) );
		$this->assert_table_grid( $xpath, 4 );
	}

	public function test_group_headers_split_spacers_and_stay_out_of_action_rowspans(): void {
		$id = $this->recipe();
		update_post_meta(
			$id,
			'wprm_ingredients',
			[
				[ 'name' => '<em>Cake</em>', 'ingredients' => [ [ 'uid' => 0, 'name' => 'Flour' ], [ 'uid' => 1, 'name' => 'Eggs' ] ] ],
				[ 'name' => 'Filling', 'ingredients' => [ [ 'uid' => 2, 'name' => 'Carrots' ] ] ],
				[ 'name' => 'Frosting', 'ingredients' => [ [ 'uid' => 3, 'name' => 'Butter' ] ] ],
			]
		);
		$groups = [
			[ 'name' => '<em>Cake</em>', 'instructions' => [ [ 'text' => 'Bake.' ] ] ],
			[ 'name' => 'Filling', 'instructions' => [ [ 'text' => 'Grate.' ] ] ],
			[ 'name' => 'Frosting', 'instructions' => [ [ 'text' => 'Whisk.' ], [ 'text' => 'Chill.' ] ] ],
		];
		update_post_meta( $id, 'wprm_instructions', $groups );
		$dom = new DOMDocument();
		$dom->loadHTML( PKIW\render_recipe_matrix( $id ) );
		$xpath = new DOMXPath( $dom );
		self::assertSame( 3, $xpath->query( '//th[@scope="colgroup"]' )->length );
		self::assertSame( 'Cake', $xpath->query( '//th[@scope="colgroup"]/em' )->item( 0 )?->textContent );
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
		self::assertSame( 2, $xpath->query( '//div[@class="pkiw-recipe-matrix__classic" and not(@hidden)]' )->length );
		$regions = $xpath->query( '//div[@role="region"]' );
		self::assertSame( 'pkiw-recipe-matrix-heading-' . $id, $regions->item( 0 )->getAttribute( 'aria-labelledby' ) );
		self::assertSame( 'Brownies matrix, instance 2', $regions->item( 1 )->getAttribute( 'aria-label' ) );
		$ids = [];
		foreach ( $xpath->query( '//*[@id]' ) as $node ) {
			$ids[] = $node->getAttribute( 'id' );
		}
		self::assertCount( count( $ids ), array_unique( $ids ) );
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

	/** @dataProvider recipe_statuses */
	public function test_matrix_checks_recipe_visibility_independently_of_wprm( string $status, bool $can_render ): void {
		$id     = $this->recipe();
		$parent = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		update_post_meta( $id, 'wprm_parent_post_id', $parent );
		wp_update_post(
			[
				'ID'            => $id,
				'post_status'   => $status,
				'post_date'     => 'publish' === $status ? '2020-01-01 00:00:00' : gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'post_date_gmt' => 'publish' === $status ? '2020-01-01 00:00:00' : gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			]
		);
		wp_set_current_user( 0 );
		self::assertSame( $status, get_post_status( $id ) );

		$model = PKIW\get_recipe_matrix( $id );
		$html  = PKIW\render_recipe_matrix( $id, [ 'classic_content' => '<p>Classic</p>' ] );
		self::assertSame( $can_render, $model['can_render_matrix'] );
		if ( $can_render ) {
			self::assertStringContainsString( 'Flour', $html );
		} else {
			self::assertSame( 'missing_recipe', $model['reason'] );
			self::assertSame( '<p>Classic</p>', $html );
			self::assertStringNotContainsString( 'Flour', $html );
		}
	}

	public static function recipe_statuses(): array {
		return [
			'draft'   => [ 'draft', false ],
			'pending' => [ 'pending', false ],
			'future'  => [ 'future', false ],
			'private' => [ 'private', false ],
			'publish' => [ 'publish', true ],
		];
	}

	public function test_administrator_can_render_a_draft_recipe(): void {
		$user = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user );
		$id = $this->recipe();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );

		self::assertTrue( PKIW\can_render_recipe_matrix( $id ) );
		self::assertStringContainsString( 'Flour', PKIW\render_recipe_matrix( $id ) );
	}

	public function test_password_protected_recipe_respects_the_password_gate(): void {
		$id = $this->recipe();
		wp_update_post( [ 'ID' => $id, 'post_password' => 'test-password' ] );
		wp_set_current_user( 0 );

		self::assertSame( 'missing_recipe', PKIW\get_recipe_matrix( $id )['reason'] );
		self::assertSame( '', PKIW\render_recipe_matrix( $id ) );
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
		foreach ( [ 'print', 'print-collection', 'pdf', 'amp', 'feed', 'archive', 'snippet', 'roundup', 'favorites-list', 'unknown' ] as $type ) {
			self::assertSame( $template, apply_filters( 'wprm_get_template', $template, $recipe, $type ), $type );
		}
	}
}
