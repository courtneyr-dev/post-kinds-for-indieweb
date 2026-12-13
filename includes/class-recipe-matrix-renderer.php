<?php
/**
 * Accessible table and view switcher for a recipe matrix.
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
 * Render a matrix alongside WP Recipe Maker's existing recipe template.
 */
final class Recipe_Matrix_Renderer {

	/**
	 * Number of matrices already rendered for each recipe in this request.
	 *
	 * @var array<int, int>
	 */
	private static array $instances = [];

	private const INLINE_CELL_TAGS = [
		'a'      => [
			'href'   => true,
			'title'  => true,
			'rel'    => true,
			'target' => [ 'values' => [ '_blank', '_self' ] ],
		],
		'abbr'   => [ 'title' => true ],
		'b'      => [],
		'strong' => [],
		'i'      => [],
		'em'     => [],
		'br'     => [],
		'span'   => [ 'class' => true ],
		'sub'    => [],
		'sup'    => [],
		'small'  => [],
		'mark'   => [],
		'code'   => [],
	];

	private const WPRM_INLINE_SHORTCODES = [
		'adjustable'       => 'adjustable_shortcode',
		'timer'            => 'timer_shortcode',
		'wprm-glossary'    => 'glossary_shortcode',
		'wprm-ingredient'  => 'ingredient_shortcode',
		'wprm-pan-size'    => 'pan_size_shortcode',
		'wprm-temperature' => 'temperature_shortcode',
	];

	/**
	 * Register the shortcode and optional template integration.
	 */
	public function register(): void {
		add_shortcode( 'pkiw-recipe-matrix', [ $this, 'shortcode' ] );
		add_filter( 'wprm_get_template', [ $this, 'inject' ], 10, 3 );
	}

	/**
	 * Render either form of the shortcode.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes.
	 * @param string|null                 $content Enclosed classic template.
	 */
	public function shortcode( array|string $atts, ?string $content = null ): string {
		$args                    = shortcode_atts(
			[
				'id'          => 0,
				'heading_tag' => 'h2',
				'show_toggle' => true,
			],
			(array) $atts,
			'pkiw-recipe-matrix'
		);
		$args['classic_content'] = $content ?? '';
		return render_recipe_matrix( max( 0, (int) $args['id'] ), $args );
	}

	/**
	 * Append a matrix to a WPRM template when the site opts in to auto-injection.
	 *
	 * @param string     $html   Existing WPRM template output.
	 * @param object|int $recipe WPRM recipe or its ID.
	 * @param string     $type   WPRM template type.
	 */
	public function inject( string $html, object|int $recipe, string $type ): string {
		if ( 'single' !== $type || str_contains( $html, 'pkiw-recipe-matrix' ) ) {
			return $html;
		}
		$recipe_id = is_int( $recipe ) ? $recipe : ( method_exists( $recipe, 'id' ) ? (int) $recipe->id() : 0 );

		/**
		 * Opt in to appending the matrix to a WP Recipe Maker template.
		 *
		 * @param bool   $inject    Whether the matrix should be appended.
		 * @param int    $recipe_id WP Recipe Maker recipe ID.
		 * @param string $type      WP Recipe Maker template type.
		 */
		if ( $recipe_id <= 0 || ! apply_filters( 'pkiw_recipe_matrix_auto_inject', false, $recipe_id, $type ) ) {
			return $html;
		}

		return $html . render_recipe_matrix( $recipe_id );
	}

	/**
	 * Resolve a recipe from the explicit ID, WPRM template context or post.
	 *
	 * @param int $recipe_id Explicit recipe ID.
	 */
	private static function resolve_id( int $recipe_id ): int {
		if ( $recipe_id > 0 ) {
			return $recipe_id;
		}
		$template_recipe_id = [ '\WPRM_Template_Shortcodes', 'get_current_recipe_id' ];
		if ( is_callable( $template_recipe_id ) ) {
			$recipe_id = (int) $template_recipe_id();
			if ( $recipe_id > 0 ) {
				return $recipe_id;
			}
		}
		$post_id = (int) get_the_ID();
		$recipe  = $post_id ? WP_Recipe_Maker::get_post_recipe( $post_id ) : null;
		return (int) ( $recipe['id'] ?? 0 );
	}

	/**
	 * Render the matrix or return the enclosing classic template unchanged.
	 *
	 * @param int                  $recipe_id WP Recipe Maker recipe ID.
	 * @param array<string, mixed> $args      Heading tag, show_toggle, and classic_content.
	 */
	public static function render( int $recipe_id, array $args ): string {
		$recipe_id = self::resolve_id( $recipe_id );
		$model     = get_recipe_matrix( $recipe_id );
		$content   = (string) ( $args['classic_content'] ?? '' );
		$classic   = do_shortcode( $content );

		if ( ! $model['can_render_matrix'] ) {
			return $classic;
		}

		$has_classic = '' !== $content;
		$show_toggle = $has_classic && wp_validate_boolean( $args['show_toggle'] ?? true );
		wp_enqueue_style( 'pkiw-recipe-matrix', PKIW_URL . 'styles/recipe-matrix.css', [ 'pkiw-kind-tokens' ], PKIW_VERSION );
		if ( $show_toggle ) {
			wp_enqueue_script(
				'pkiw-recipe-matrix',
				PKIW_URL . 'assets/js/recipe-matrix.js',
				[],
				PKIW_VERSION,
				[
					'in_footer' => true,
					'strategy'  => 'defer',
				]
			);
		}

		$heading                       = '' !== $model['recipe_name'] ? $model['recipe_name'] : __( 'Recipe matrix', 'post-kinds-for-indieweb-in-block-themes' );
		$tag                           = $args['heading_tag'] ?? 'h2';
		$tag                           = in_array( $tag, [ 'h2', 'h3', 'h4' ], true ) ? $tag : 'h2';
		$instance                      = ( self::$instances[ $recipe_id ] ?? 0 ) + 1;
		self::$instances[ $recipe_id ] = $instance;
		$suffix                        = (string) $recipe_id . ( $instance > 1 ? '-' . $instance : '' );
		$heading_id                    = 'pkiw-recipe-matrix-heading-' . $suffix;
		$matrix_id                     = 'pkiw-recipe-matrix-panel-' . $suffix;
		$classic_id                    = 'pkiw-recipe-classic-panel-' . $suffix;

		ob_start();
		?>
		<div class="pkiw-recipe-matrix" data-recipe-id="<?php echo esc_attr( (string) $recipe_id ); ?>" data-matrix-mode="<?php echo esc_attr( $model['mode'] ); ?>" data-active-view="matrix">
			<div class="pkiw-recipe-matrix__header">
				<<?php echo esc_html( $tag ); ?> id="<?php echo esc_attr( $heading_id ); ?>" class="pkiw-recipe-matrix__heading"><?php echo esc_html( $heading ); ?></<?php echo esc_html( $tag ); ?>>
				<?php if ( $show_toggle ) : ?>
					<div class="pkiw-recipe-matrix__toolbar" role="radiogroup" aria-label="<?php esc_attr_e( 'Recipe layout', 'post-kinds-for-indieweb-in-block-themes' ); ?>" hidden>
						<button type="button" class="pkiw-recipe-matrix__toggle" data-view="matrix" role="radio" aria-checked="true" tabindex="0" aria-controls="<?php echo esc_attr( $matrix_id ); ?>" data-status="<?php esc_attr_e( 'Matrix view shown.', 'post-kinds-for-indieweb-in-block-themes' ); ?>"><?php esc_html_e( 'Matrix', 'post-kinds-for-indieweb-in-block-themes' ); ?></button>
						<button type="button" class="pkiw-recipe-matrix__toggle" data-view="classic" role="radio" aria-checked="false" tabindex="-1" aria-controls="<?php echo esc_attr( $classic_id ); ?>" data-status="<?php esc_attr_e( 'Classic list shown.', 'post-kinds-for-indieweb-in-block-themes' ); ?>"><?php esc_html_e( 'Classic list', 'post-kinds-for-indieweb-in-block-themes' ); ?></button>
						<span class="pkiw-sr-only" aria-live="polite" data-pkiw-matrix-status></span>
					</div>
				<?php endif; ?>
			</div>
			<div id="<?php echo esc_attr( $matrix_id ); ?>" class="pkiw-recipe-matrix__panel">
				<div class="pkiw-recipe-matrix__scroll" tabindex="0" role="region"
					<?php if ( $instance > 1 ) : ?>
						<?php /* translators: 1: recipe name, 2: instance number on the page. */ ?>
						aria-label="<?php echo esc_attr( sprintf( __( '%1$s matrix, instance %2$d', 'post-kinds-for-indieweb-in-block-themes' ), $heading, $instance ) ); ?>"
					<?php else : ?>
						aria-labelledby="<?php echo esc_attr( $heading_id ); ?>"
					<?php endif; ?>
				>
					<?php self::table( $model, $recipe_id, $suffix ); ?>
				</div>
				<?php if ( 'matched_groups' === $model['mode'] ) : ?>
					<p class="pkiw-recipe-matrix__matching-note"><?php echo esc_html__( 'Steps are matched to ingredients by group name.', 'post-kinds-for-indieweb-in-block-themes' ); ?></p>
				<?php endif; ?>
				<?php if ( $model['finishing_notes'] ) : ?>
					<ul class="pkiw-recipe-matrix__finishing-notes">
						<?php foreach ( $model['finishing_notes'] as $note ) : ?>
							<li><?php self::instruction( $note, $recipe_id ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<?php if ( $has_classic ) : ?>
				<div id="<?php echo esc_attr( $classic_id ); ?>" class="pkiw-recipe-matrix__classic"><?php echo $classic; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Preserve trusted enclosing template and shortcode output. ?></div>
			<?php endif; ?>
		</div>
		<?php

		/**
		 * Filter the rendered matrix.
		 *
		 * @param string               $html      Matrix HTML.
		 * @param int                  $recipe_id WP Recipe Maker recipe ID.
		 * @param array<string, mixed> $model     Rendered matrix model.
		 * @param array<string, mixed> $args      Render options.
		 */
		return apply_filters( 'pkiw_recipe_matrix_html', (string) ob_get_clean(), $recipe_id, $model, $args );
	}

	/**
	 * Render table slots, omitting cells already covered by rowspans.
	 *
	 * @param array<string, mixed> $model     Matrix model.
	 * @param int                  $recipe_id WP Recipe Maker recipe ID.
	 * @param string               $suffix    Instance suffix for header IDs.
	 */
	private static function table( array $model, int $recipe_id, string $suffix ): void {
		$width          = 1 + $model['column_count'];
		$headers        = self::group_headers( $model );
		$columns        = [];
		$ingredient_ids = [];
		foreach ( array_keys( $model['ingredient_rows'] ) as $index ) {
			$ingredient_ids[ $index ] = 'pkiw-recipe-matrix-ingredient-' . $suffix . '-' . $index;
		}
		// A row needs one continuous guide up to its first instruction, even across multiple stages.
		$first_stage = [];
		foreach ( $model['columns'] as $index => $column ) {
			foreach ( $column['cells'] as $cell ) {
				for ( $row = $cell['row_start']; $row <= $cell['row_end']; ++$row ) {
					$first_stage[ $row ] ??= $index;
				}
			}
		}
		foreach ( $model['columns'] as $index => $column ) {
			$spacers = [];
			foreach ( $column['spacers'] as $start => $span ) {
				// Keep blank runs after instructions merged, without crossing a group heading.
				$run = null;
				for ( $row = $start; $row < $start + $span; ++$row ) {
					if ( ( $first_stage[ $row ] ?? 0 ) > $index ) {
						$run = null;
						continue;
					}
					if ( null === $run || isset( $headers[ $row ] ) ) {
						$run             = $row;
						$spacers[ $run ] = 0;
					}
					++$spacers[ $run ];
				}
			}
			$columns[] = [
				'cells'   => array_column( $column['cells'], null, 'row_start' ),
				'spacers' => $spacers,
				'id'      => 'pkiw-recipe-matrix-step-' . $suffix . '-' . $index,
				'numbers' => array_column( $column['cells'], 'number' ),
			];
		}
		?>
		<table class="pkiw-recipe-matrix__table">
			<caption class="pkiw-sr-only"><?php esc_html_e( 'Ingredients and recipe stages', 'post-kinds-for-indieweb-in-block-themes' ); ?></caption>
			<colgroup span="<?php echo esc_attr( (string) $width ); ?>"></colgroup>
			<thead class="pkiw-sr-only">
				<tr>
					<th scope="col"><?php esc_html_e( 'Ingredients', 'post-kinds-for-indieweb-in-block-themes' ); ?></th>
					<?php foreach ( $columns as $column ) : ?>
						<th scope="col" id="<?php echo esc_attr( $column['id'] ); ?>">
							<?php
							$numbers = array_unique( $column['numbers'] );
							sort( $numbers, SORT_NUMERIC );
							/* translators: %s: recipe step numbers in this column. */
							$format = _n( 'Step %s', 'Steps %s', count( $numbers ), 'post-kinds-for-indieweb-in-block-themes' );
							echo esc_html( sprintf( $format, implode( ', ', $numbers ) ) );
							?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $model['prep_rows'] as $prep ) : ?>
					<tr class="pkiw-recipe-matrix__prep-row">
						<td colspan="<?php echo esc_attr( (string) $width ); ?>" class="pkiw-recipe-matrix__prep-cell"><?php self::instruction( $prep, $recipe_id ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $model['ingredient_rows'] as $index => $row ) : ?>
					<?php if ( isset( $headers[ $index ] ) ) : ?>
						<tr class="pkiw-recipe-matrix__group-row">
							<th scope="colgroup" colspan="<?php echo esc_attr( (string) $width ); ?>" class="pkiw-recipe-matrix__group-cell"><?php echo self::inline_cell_markup( $headers[ $index ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized and balanced by inline_cell_markup(). ?></th>
						</tr>
					<?php endif; ?>
					<tr>
						<?php self::ingredient( $row, $ingredient_ids[ $index ] ); ?>
						<?php if ( ! empty( $first_stage[ $index ] ) ) : ?>
							<td colspan="<?php echo esc_attr( (string) $first_stage[ $index ] ); ?>" class="pkiw-recipe-matrix__spacer" data-ingredient-guide=""></td>
						<?php endif; ?>
						<?php foreach ( $columns as $column_index => $column ) : ?>
							<?php if ( isset( $column['cells'][ $index ] ) ) : ?>
								<?php
								$cell    = $column['cells'][ $index ];
								$covered = array_slice( $ingredient_ids, $index, $cell['row_span'] );
								self::step( $cell, $column_index + 1, implode( ' ', [ $column['id'], ...$covered ] ), $recipe_id );
								?>
							<?php elseif ( isset( $column['spacers'][ $index ] ) ) : ?>
								<td rowspan="<?php echo esc_attr( (string) $column['spacers'][ $index ] ); ?>" class="pkiw-recipe-matrix__spacer"></td>
							<?php endif; ?>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Find named group boundaries that no action cell crosses.
	 *
	 * @param array<string, mixed> $model Matrix model.
	 * @return array<int, string>
	 */
	private static function group_headers( array $model ): array {
		$starts = [];
		foreach ( $model['ingredient_rows'] as $index => $row ) {
			if ( '' !== $row['group_name'] && ! isset( $starts[ $row['group_index'] ] ) ) {
				$starts[ $row['group_index'] ] = $index;
			}
		}
		if ( count( $starts ) < 2 ) {
			return [];
		}

		$headers = [];
		foreach ( $starts as $index ) {
			foreach ( $model['columns'] as $column ) {
				foreach ( $column['cells'] as $cell ) {
					if ( $cell['row_start'] < $index && $cell['row_end'] >= $index ) {
						continue 3;
					}
				}
			}
			$headers[ $index ] = $model['ingredient_rows'][ $index ]['group_name'];
		}
		return $headers;
	}

	/**
	 * Render the ingredient row header.
	 *
	 * @param array<string, mixed> $row Ingredient row.
	 * @param string               $id  Ingredient header ID.
	 */
	private static function ingredient( array $row, string $id ): void {
		$amount = trim( $row['amount'] . ' ' . $row['unit'] );
		?>
		<th scope="row" id="<?php echo esc_attr( $id ); ?>" class="pkiw-recipe-matrix__ingredient">
			<?php if ( '' !== $amount ) : ?>
				<span class="pkiw-recipe-matrix__amount"><?php echo self::inline_cell_markup( $amount ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized and balanced by inline_cell_markup(). ?></span>
			<?php endif; ?>
			<span class="pkiw-recipe-matrix__name"><?php echo self::inline_cell_markup( $row['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized and balanced by inline_cell_markup(). ?></span>
			<?php foreach ( $row['converted'] as $entry ) : ?>
				<?php
				$converted_amount = trim( $entry['amount'] ?? '' );
				$converted_unit   = trim( $entry['unit'] ?? '' );
				?>
				<?php if ( '' !== $converted_amount && '' !== $converted_unit ) : ?>
					<span class="pkiw-recipe-matrix__converted"><?php echo esc_html( '(' . $converted_amount . ' ' . $converted_unit . ')' ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( '' !== $row['notes'] ) : ?>
				<span class="pkiw-recipe-matrix__notes"><?php echo self::inline_cell_markup( $row['notes'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized and balanced by inline_cell_markup(). ?></span>
			<?php endif; ?>
		</th>
		<?php
	}

	/**
	 * Sanitize and balance an inline fragment before placing it in a table cell.
	 *
	 * @param string $markup Recipe text.
	 */
	private static function inline_cell_markup( string $markup ): string {
		return force_balance_tags( wp_kses( $markup, self::INLINE_CELL_TAGS ) );
	}

	/**
	 * Keep post formatting except inline styles, table structure, headings, landmarks and
	 * ID-based attributes, then balance the fragment.
	 *
	 * @param string $markup Recipe instruction text.
	 */
	private static function step_text_markup( string $markup ): string {
		$allowed = array_diff_key(
			wp_kses_allowed_html( 'post' ),
			array_fill_keys(
				[ 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption', 'colgroup', 'col', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'footer', 'nav', 'main', 'aside', 'article', 'section' ],
				true
			)
		);
		foreach ( array_keys( $allowed ) as $tag ) {
			foreach ( [ 'style', 'id', 'role', 'aria-describedby', 'aria-details', 'aria-labelledby' ] as $attribute ) {
				unset( $allowed[ $tag ][ $attribute ] );
			}
		}

		return force_balance_tags( wp_kses( $markup, $allowed ) );
	}

	/**
	 * Expand WPRM's inline tags with a scoped shortcode registry.
	 *
	 * @param string $text      Recipe instruction text.
	 * @param int    $recipe_id WP Recipe Maker recipe ID.
	 */
	private static function expand_inline_shortcodes( string $text, int $recipe_id ): string {
		global $shortcode_tags;

		if ( ! str_contains( $text, '[' ) || ! class_exists( '\WPRM_Recipe_Manager' ) ) {
			return $text;
		}

		$registered        = $shortcode_tags;
		$allowed           = [];
		$has_wprm_handlers = class_exists( '\WPRM_Shortcode_Other' );
		foreach ( self::WPRM_INLINE_SHORTCODES as $tag => $method ) {
			$callback = $registered[ $tag ] ?? null;
			if ( ! is_callable( $callback ) || ( $has_wprm_handlers && [ 'WPRM_Shortcode_Other', $method ] !== $callback ) ) {
				continue;
			}

			if ( in_array( $tag, [ 'wprm-ingredient', 'wprm-pan-size' ], true ) ) {
				$allowed[ $tag ] = static function ( array|string $atts, ?string $content, string $tag ) use ( $callback, $recipe_id ): string {
					$atts       = (array) $atts;
					$atts['id'] = $recipe_id;
					return $callback( $atts, $content, $tag );
				};
			} else {
				$allowed[ $tag ] = $callback;
			}
		}

		// WPRM's ingredient handler can call do_shortcode() again on ingredient text.
		$shortcode_tags = $allowed; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Scope nested calls to WPRM tags.
		try {
			return do_shortcode( $text, true );
		} finally {
			$shortcode_tags = $registered; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original registry.
		}
	}

	/**
	 * Render a recipe stage at the start of its span.
	 *
	 * @param array<string, mixed> $cell      Stage cell.
	 * @param int                  $stage     One-based stage column.
	 * @param string               $headers   IDs of the column and covered ingredients.
	 * @param int                  $recipe_id WP Recipe Maker recipe ID.
	 */
	private static function step( array $cell, int $stage, string $headers, int $recipe_id ): void {
		?>
		<td rowspan="<?php echo esc_attr( (string) $cell['row_span'] ); ?>" headers="<?php echo esc_attr( $headers ); ?>" class="pkiw-recipe-matrix__step pkiw-recipe-matrix__step--col-<?php echo esc_attr( (string) $stage ); ?>" data-stage="<?php echo esc_attr( (string) $stage ); ?>">
			<?php if ( '' !== $cell['verb'] ) : ?>
				<span class="pkiw-recipe-matrix__verb"><?php echo esc_html( $cell['verb'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $cell['detail'] ) : ?>
				<div class="pkiw-recipe-matrix__detail"><?php echo self::step_text_markup( self::expand_inline_shortcodes( $cell['detail'], $recipe_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized and balanced by step_text_markup(). ?></div>
			<?php endif; ?>
		</td>
		<?php
	}

	/**
	 * Render a full-width prep instruction or tip.
	 *
	 * @param array<string, mixed> $instruction WPRM instruction.
	 * @param int                  $recipe_id   WP Recipe Maker recipe ID.
	 */
	private static function instruction( array $instruction, int $recipe_id ): void {
		$name = trim( $instruction['name'] ?? '' );
		if ( '' !== $name ) {
			echo '<strong>' . esc_html( $name ) . '</strong> ';
		}

		$parts  = [ trim( $instruction['summary'] ?? '' ), trim( $instruction['text'] ?? '' ) ];
		$detail = implode( "\n", array_unique( array_diff( $parts, [ '', $name ] ) ) );
		echo self::step_text_markup( self::expand_inline_shortcodes( $detail, $recipe_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized and balanced by step_text_markup().
	}
}
