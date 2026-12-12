<?php
/**
 * Tests for the recipe matrix model.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PKIW\Recipe_Matrix;

/**
 * A matrix requires a contiguous, explicit assignment of ingredients to steps.
 */
final class RecipeMatrixTest extends TestCase {
	private function group( string $name, array $uids ): array {
		return [
			'name'        => $name,
			'ingredients' => array_map(
				static fn( $uid ) => [
					'uid'       => $uid,
					'amount'    => '2',
					'unit'      => 'oz',
					'name'      => 'Ingredient ' . $uid,
					'notes'     => 'chopped',
					'converted' => [ [ 'amount' => '57', 'unit' => 'g' ] ],
				],
				$uids
			),
		];
	}

	private function step( string $name, array $uids = [], string $type = 'instruction' ): array {
		return [
			'name'        => $name,
			'text'        => $name . ' gently.',
			'type'        => $type,
			'ingredients' => $uids,
		];
	}

	private function build( array $groups, array $steps ): array {
		return Recipe_Matrix::build(
			[
				'id'           => 25,
				'name'         => 'Recipe',
				'ingredients'  => $groups,
				'instructions' => [ [ 'instructions' => $steps ] ],
			]
		);
	}

	private function spans( array $model ): array {
		return array_map(
			static fn( $column ) => array_map(
				static fn( $cell ) => [ $cell['row_start'], $cell['row_end'], $cell['row_span'] ],
				$column['cells']
			),
			$model['columns']
		);
	}

	public function test_brownies_have_setup_nested_stages_conversions_and_a_final_bake(): void {
		$model = $this->build(
			[ $this->group( '', range( 0, 8 ) ) ],
			[
				$this->step( 'Grease pan' ),
				$this->step( 'Preheat oven' ),
				$this->step( 'Melt', [ 0 ] ),
				$this->step( 'Mix', range( 0, 3 ) ),
				$this->step( 'Beat', range( 0, 4 ) ),
				$this->step( 'Fold in', range( 0, 8 ) ),
				$this->step( 'Bake' ),
				$this->step( 'Cool before slicing', [], 'tip' ),
			]
		);

		self::assertTrue( $model['can_render_matrix'] );
		self::assertSame( 'ok', $model['reason'] );
		self::assertSame( 'associated_ingredients', $model['mode'] );
		self::assertSame( 25, $model['recipe_id'] );
		self::assertSame( 'Recipe', $model['recipe_name'] );
		self::assertSame( [ 'Grease pan', 'Preheat oven' ], array_column( $model['prep_rows'], 'name' ) );
		self::assertSame( [ 'Cool before slicing' ], array_column( $model['finishing_notes'], 'name' ) );
		self::assertSame( 9, $model['row_count'] );
		self::assertSame( 5, $model['column_count'] );
		self::assertSame( [ [ [ 0, 0, 1 ] ], [ [ 0, 3, 4 ] ], [ [ 0, 4, 5 ] ], [ [ 0, 8, 9 ] ], [ [ 0, 8, 9 ] ] ], $this->spans( $model ) );
		self::assertSame( [ [ 'amount' => '57', 'unit' => 'g' ] ], $model['ingredient_rows'][0]['converted'] );
		self::assertSame( 'Bake', $model['columns'][4]['cells'][0]['verb'] );
		self::assertTrue( $model['columns'][4]['cells'][0]['is_final'] );
	}

	public function test_carrot_cake_matches_groups_by_trimmed_case_insensitive_name(): void {
		$model = Recipe_Matrix::build(
			[
				'ingredients'  => [ $this->group( 'Cake', [ null, null ] ), $this->group( 'Frosting', [ null ] ) ],
				'instructions' => [
					[ 'name' => '', 'instructions' => [ $this->step( 'Line the pan' ) ] ],
					[ 'name' => ' cake ', 'instructions' => [ $this->step( 'Mix' ), $this->step( 'Bake' ) ] ],
					[ 'name' => 'FROSTING', 'instructions' => [ $this->step( 'Whisk' ) ] ],
					[ 'name' => '', 'instructions' => [ $this->step( 'Ice the cake' ) ] ],
				],
			]
		);

		self::assertTrue( $model['can_render_matrix'] );
		self::assertSame( 'ok', $model['reason'] );
		self::assertSame( 'matched_groups', $model['mode'] );
		self::assertSame( [ 'Line the pan' ], array_column( $model['prep_rows'], 'name' ) );
		self::assertSame( [ 'Cake', 'Cake', 'Frosting' ], array_column( $model['ingredient_rows'], 'group_name' ) );
		self::assertSame( [ [ [ 0, 1, 2 ], [ 2, 2, 1 ] ], [ [ 0, 1, 2 ] ], [ [ 0, 2, 3 ] ] ], $this->spans( $model ) );
	}

	public function test_add_only_associations_fall_back_without_guessing_how_mixes_connect(): void {
		$model = $this->build(
			[ $this->group( '', [ 0, 1, 2, 3 ] ) ],
			[ $this->step( 'Cream', [ 0, 1 ] ), $this->step( 'Beat', [ 2 ] ), $this->step( 'Fold', [ 3 ] ), $this->step( 'Bake' ) ]
		);

		self::assertSame( 'disjoint_sequence', $model['reason'] );
		self::assertFalse( $model['can_render_matrix'] );
	}

	public function test_within_group_reordering_keeps_all_ranges_contiguous(): void {
		$model = $this->build(
			[ $this->group( 'One', [ 0, 1, 2 ] ), $this->group( 'Two', [ 3, 4 ] ) ],
			[ $this->step( 'Mix', [ 0, 2 ] ), $this->step( 'Combine', [ 0, 2, 3 ] ), $this->step( 'Fold', [ 0, 1, 2, 3, 4 ] ) ]
		);

		self::assertTrue( $model['can_render_matrix'] );
		self::assertSame( [ 1, 0, 2, 3, 4 ], array_column( $model['ingredient_rows'], 'uid' ) );
		self::assertSame( [ 0, 1, 2, 3, 4 ], array_column( $model['ingredient_rows'], 'row_index' ) );
		self::assertSame( [ [ [ 1, 2, 2 ] ], [ [ 1, 3, 3 ] ], [ [ 0, 4, 5 ] ] ], $this->spans( $model ) );
	}

	public function test_cross_cutting_through_an_unreferenced_middle_group_falls_back(): void {
		$model = $this->build(
			[ $this->group( 'One', [ 0 ] ), $this->group( 'Two', [ 1 ] ), $this->group( 'Three', [ 2 ] ) ],
			[ $this->step( 'Mix', [ 0, 2 ] ), $this->step( 'Add', [ 0, 1, 2 ] ) ]
		);

		self::assertFalse( $model['can_render_matrix'] );
		self::assertSame( 'non_contiguous', $model['reason'] );
	}

	public function test_incompatible_ranges_within_one_group_fall_back(): void {
		$model = $this->build(
			[ $this->group( '', [ 0, 1, 2 ] ) ],
			[ $this->step( 'Mix', [ 0, 1 ] ), $this->step( 'Add', [ 1, 2 ] ), $this->step( 'Fold', [ 0, 2 ] ) ]
		);

		self::assertSame( 'non_contiguous', $model['reason'] );
	}

	public function test_any_unlinked_ingredient_prevents_the_matrix(): void {
		$model = $this->build( [ $this->group( '', [ 0, 1 ] ) ], [ $this->step( 'Mix', [ 0 ] ) ] );

		self::assertFalse( $model['can_render_matrix'] );
		self::assertSame( 'unlinked_ingredients', $model['reason'] );
	}

	public function test_unlinked_step_between_linked_steps_falls_back(): void {
		$groups = [ $this->group( '', [ 0, 1, 2 ] ) ];
		$finish = $this->step( 'Combine', [ 0, 1, 2 ] );
		$pause  = $this->step( 'Rest' );
		$mix    = $this->step( 'Mix', [ 0 ] );
		$model  = $this->build( $groups, [ $mix, $pause, $finish ] );

		self::assertSame( 'ambiguous_unlinked_step', $model['reason'] );
		self::assertFalse( $model['can_render_matrix'] );
	}

	public function test_ingredient_groups_are_capped_at_eighty_ingredients(): void {
		$steps = [ $this->step( 'Mix', range( 0, 79 ) ) ];
		self::assertTrue( $this->build( [ $this->group( '', range( 0, 79 ) ) ], $steps )['can_render_matrix'] );

		$model = $this->build( [ $this->group( '', range( 0, 80 ) ) ], [ $this->step( 'Mix', range( 0, 80 ) ) ] );
		self::assertSame( 'too_large', $model['reason'] );
		self::assertFalse( $model['can_render_matrix'] );
	}

	public function test_whole_recipe_ingredient_cap_rejects_many_groups_before_building_rows(): void {
		$groups = [];
		foreach ( range( 0, 199 ) as $index ) {
			$first    = $index * 80;
			$groups[] = $this->group( '', range( $first, $first + 79 ) );
		}

		$model = $this->build( $groups, array_fill( 0, 120, $this->step( 'Mix', range( 0, 15999 ) ) ) );

		self::assertSame( 'too_large', $model['reason'] );
		self::assertFalse( $model['can_render_matrix'] );
		self::assertSame( [], $model['ingredient_rows'] );
	}

	public function test_large_table_falls_back_even_when_each_dimension_fits(): void {
		$uids  = range( 0, 79 );
		$model = $this->build( [ $this->group( '', $uids ) ], array_fill( 0, 120, $this->step( 'Mix', $uids ) ) );

		self::assertSame( 'too_large', $model['reason'] );
		self::assertFalse( $model['can_render_matrix'] );
	}

	public function test_unnamed_step_keeps_its_full_instruction_in_detail(): void {
		$model = $this->build(
			[ $this->group( '', [ 0 ] ) ],
			[ [ 'text' => 'Mix the batter and fold in the carrots.', 'ingredients' => [ 0 ] ] ]
		);
		$stage = $model['columns'][0]['cells'][0];

		self::assertSame( 'Mix the batter and fold in the carrots.', $stage['detail'] );
		self::assertSame( '', $stage['verb'] );
	}

	public function test_all_matrix_cells_set_token_colors(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 3 ) . '/styles/recipe-matrix.css' );

		self::assertMatchesRegularExpression( '/\.pkiw-recipe-matrix\s+\.pkiw-recipe-matrix__table[^{}]*:is\(th, td\)\s*\{[^}]*background:\s*(?:transparent|var\(--pkiw-recipe-matrix-surface\))[^}]*color:\s*var\(--pkiw-recipe-matrix-ink\)/s', $css );
		self::assertMatchesRegularExpression( '/\.pkiw-recipe-matrix\s+\.pkiw-recipe-matrix__table[^{}]*> tr\s*\{[^}]*background:\s*transparent/s', $css );
	}

	public function test_os_dark_matrix_tokens_match_system_but_respect_explicit_light(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 3 ) . '/styles/kind-tokens.css' );

		self::assertMatchesRegularExpression( '/@media \(prefers-color-scheme: dark\)\s*\{\s*:root:where\(:not\(\[data-theme="light"\]\)\)\s*\{[^}]*--pkiw-recipe-matrix-surface:/s', $css );
		self::assertMatchesRegularExpression( '/:root:where\(\[data-theme="dark"\]\)\s*\{[^}]*--pkiw-recipe-matrix-surface:/s', $css );
	}

	public function test_recipes_are_capped_at_one_hundred_twenty_steps(): void {
		$groups = [ $this->group( '', [ 0 ] ) ];
		$steps  = array_fill( 0, 120, $this->step( 'Mix', [ 0 ] ) );
		self::assertTrue( $this->build( $groups, $steps )['can_render_matrix'] );

		$steps[] = $this->step( 'Serve' );
		$model   = $this->build( $groups, $steps );
		self::assertSame( 'too_large', $model['reason'] );
		self::assertFalse( $model['can_render_matrix'] );
	}

	public function test_consecutive_order_stops_when_its_shared_budget_is_spent(): void {
		$search = new ReflectionMethod( Recipe_Matrix::class, 'consecutive_order' );
		$failed = [];
		$budget = 1;

		// Two recursive calls are needed even to place one item and reach the base case.
		self::assertNull( $search->invokeArgs( null, [ [ 0 => true ], [], [], &$failed, &$budget ] ) );
		self::assertSame( 0, $budget );
		self::assertTrue(
			$this->build(
				[ $this->group( '', [ 0, 1, 2 ] ) ],
				[ $this->step( 'Mix', [ 0, 2 ] ), $this->step( 'Finish', [ 0, 1, 2 ] ) ]
			)['can_render_matrix']
		);
	}

	public function test_empty_missing_and_unnamed_recipes_have_explicit_fallback_reasons(): void {
		self::assertSame( 'missing_recipe', Recipe_Matrix::build( null )['reason'] );
		self::assertSame( 'no_ingredients', $this->build( [], [] )['reason'] );
		self::assertSame( 'no_instructions', $this->build( [ $this->group( '', [ 0 ] ) ], [] )['reason'] );

		$model = $this->build( [ $this->group( '', [ 0 ] ) ], [ $this->step( 'Stir Ingredient 0' ) ] );
		self::assertFalse( $model['can_render_matrix'] );
		self::assertSame( 'no_explicit_links', $model['reason'] );
		self::assertSame( 'none', $model['mode'] );
	}
}
