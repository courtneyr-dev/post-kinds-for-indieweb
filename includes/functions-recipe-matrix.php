<?php
/**
 * Public recipe matrix helpers.
 *
 * @package PKIW
 */

declare(strict_types=1);

namespace PKIW;

use PKIW\Integrations\WP_Recipe_Maker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read and model the recipe at render time.
 *
 * @param int $recipe_id WP Recipe Maker recipe ID.
 * @return array<string, mixed>
 */
function get_recipe_matrix( int $recipe_id ): array {
	$recipe = WP_Recipe_Maker::is_supported_plugin_active() && WP_Recipe_Maker::can_read_recipe( $recipe_id )
		? WP_Recipe_Maker::get_wprm_recipe( $recipe_id )
		: null;
	$model  = Recipe_Matrix::build( $recipe );

	/**
	 * Filter the model before it is tested for eligibility or rendered.
	 *
	 * @param array<string, mixed> $model     Recipe matrix model.
	 * @param int                  $recipe_id WP Recipe Maker recipe ID.
	 */
	return apply_filters( 'pkiw_recipe_matrix_model', $model, $recipe_id );
}

/**
 * Determine whether a recipe can be shown as a matrix.
 *
 * @param int $recipe_id WP Recipe Maker recipe ID.
 */
function can_render_recipe_matrix( int $recipe_id ): bool {
	return (bool) get_recipe_matrix( $recipe_id )['can_render_matrix'];
}

/**
 * Render a recipe matrix, with an optional classic view.
 *
 * @param int                  $recipe_id WP Recipe Maker recipe ID, or zero to infer it.
 * @param array<string, mixed> $args      Heading tag, show_toggle, and classic_content.
 */
function render_recipe_matrix( int $recipe_id = 0, array $args = [] ): string {
	return Recipe_Matrix_Renderer::render( $recipe_id, $args );
}
