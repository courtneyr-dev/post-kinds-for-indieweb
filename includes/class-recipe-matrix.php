<?php
/**
 * Build a recipe matrix from normalized WP Recipe Maker data.
 *
 * @package PKIW
 */

declare(strict_types=1);

namespace PKIW;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Convert explicit recipe associations to contiguous table ranges.
 */
final class Recipe_Matrix {

	private const MAX_INGREDIENTS_PER_GROUP = 80;
	private const MAX_INGREDIENT_ROWS       = 240;
	private const MAX_STEPS                 = 120;
	private const MAX_TABLE_SLOTS           = 8000;
	private const ORDER_SEARCH_BUDGET       = 5000;

	/**
	 * Build a matrix without reading or writing WordPress state.
	 *
	 * @param array<string, mixed>|null $recipe Normalized recipe.
	 * @return array<string, mixed>
	 */
	public static function build( ?array $recipe ): array {
		$model = [
			'can_render_matrix' => false,
			'reason'            => 'missing_recipe',
			'mode'              => 'none',
			'recipe_id'         => (int) ( $recipe['id'] ?? 0 ),
			'recipe_name'       => (string) ( $recipe['name'] ?? '' ),
			'prep_rows'         => [],
			'ingredient_rows'   => [],
			'columns'           => [],
			'finishing_notes'   => [],
			'row_count'         => 0,
			'column_count'      => 0,
		];
		if ( null === $recipe ) {
			return $model;
		}

		$groups             = array_values( $recipe['ingredients'] ?? [] );
		$instruction_groups = array_values( $recipe['instructions'] ?? [] );
		if ( self::exceeds_size_limits( $groups, $instruction_groups ) ) {
			$model['reason'] = 'too_large';
			return $model;
		}

		$rows                     = self::ingredient_rows( $groups );
		$model['ingredient_rows'] = $rows;
		$model['row_count']       = count( $rows );
		if ( ! $rows ) {
			$model['reason'] = 'no_ingredients';
			return $model;
		}

		$steps  = [];
		$linked = [];
		foreach ( $instruction_groups as $group_index => $group ) {
			$step_number = 0;
			foreach ( $group['instructions'] ?? [] as $step ) {
				if ( 'tip' === ( $step['type'] ?? '' ) ) {
					$model['finishing_notes'][] = $step;
					continue;
				}
				if ( ! empty( $step['has_split_ingredients'] ) ) {
					$model['reason'] = 'split_ingredient';
					return $model;
				}
				if ( ! empty( $step['ingredients'] ) ) {
					$linked[ count( $steps ) ] = $step['ingredients'];
				}
				$step['group_index'] = $group_index;
				$step['number']      = ++$step_number;
				$steps[]             = $step;
			}
		}

		if ( ! $steps ) {
			$model['reason'] = 'no_instructions';
			return $model;
		}

		if ( $linked ) {
			$model['reason'] = self::associated_stages( $model, $groups, $steps, $linked );
			$mode            = 'associated_ingredients';
		} else {
			$model['reason'] = self::matched_stages( $model, $groups, $instruction_groups, $steps );
			$mode            = 'matched_groups';
		}

		if ( 'ok' !== $model['reason'] ) {
			$model['prep_rows'] = [];
			$model['columns']   = [];
			return $model;
		}
		if ( ! $model['columns'] ) {
			$model['reason'] = 'empty_stages';
			return $model;
		}

		// Count the header and prep rows, plus at most one header per nonempty ingredient group.
		$table_rows = 1 + $model['row_count'] + count( $model['prep_rows'] ) + min( count( $groups ), $model['row_count'] );
		if ( $table_rows * ( 1 + count( $model['columns'] ) ) > self::MAX_TABLE_SLOTS ) {
			$model['reason']    = 'too_large';
			$model['prep_rows'] = [];
			$model['columns']   = [];
			return $model;
		}

		$model['columns']           = self::finish_columns( $model['columns'], $model['row_count'] );
		$model['column_count']      = count( $model['columns'] );
		$model['mode']              = $mode;
		$model['can_render_matrix'] = true;
		return $model;
	}

	/**
	 * Check input size before flattening the ingredient and instruction groups.
	 *
	 * @param array<int, array<string, mixed>> $groups             Ingredient groups.
	 * @param array<int, array<string, mixed>> $instruction_groups Instruction groups.
	 */
	private static function exceeds_size_limits( array $groups, array $instruction_groups ): bool {
		$ingredient_count = 0;
		foreach ( $groups as $group ) {
			$group_count       = count( $group['ingredients'] ?? [] );
			$ingredient_count += $group_count;
			if ( $group_count > self::MAX_INGREDIENTS_PER_GROUP || $ingredient_count > self::MAX_INGREDIENT_ROWS ) {
				return true;
			}
		}

		$instruction_count = 0;
		foreach ( $instruction_groups as $group ) {
			$instruction_count += count( $group['instructions'] ?? [] );
			if ( $instruction_count > self::MAX_STEPS ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sort each column and record the empty runs between its action cells.
	 *
	 * @param array<int, array<string, mixed>> $columns   Action columns.
	 * @param int                              $row_count Table body height.
	 * @return array<int, array<string, mixed>>
	 */
	private static function finish_columns( array $columns, int $row_count ): array {
		foreach ( $columns as &$column ) {
			usort( $column['cells'], static fn( array $a, array $b ): int => $a['row_start'] <=> $b['row_start'] );
			$next_row = 0;
			foreach ( $column['cells'] as $cell ) {
				if ( $next_row < $cell['row_start'] ) {
					$column['spacers'][ $next_row ] = $cell['row_start'] - $next_row;
				}
				$next_row = $cell['row_end'] + 1;
			}
			if ( $next_row < $row_count ) {
				$column['spacers'][ $next_row ] = $row_count - $next_row;
			}
		}
		unset( $column );
		return $columns;
	}

	/**
	 * Flatten ingredient groups in their display order.
	 *
	 * @param array<int, array<string, mixed>> $groups Ingredient groups.
	 * @return array<int, array<string, mixed>>
	 */
	private static function ingredient_rows( array $groups ): array {
		$rows = [];
		foreach ( $groups as $group_index => $group ) {
			foreach ( $group['ingredients'] ?? [] as $ingredient ) {
				$rows[] = [
					'row_index'   => count( $rows ),
					'uid'         => $ingredient['uid'] ?? null,
					'group_index' => $group_index,
					'group_name'  => trim( $group['name'] ?? '' ),
					'amount'      => $ingredient['amount'] ?? '',
					'unit'        => $ingredient['unit'] ?? '',
					'name'        => $ingredient['name'] ?? '',
					'notes'       => $ingredient['notes'] ?? '',
					'converted'   => $ingredient['converted'] ?? [],
				];
			}
		}
		return $rows;
	}

	/**
	 * Place steps with native ingredient associations.
	 *
	 * @param array<string, mixed>             $model  In-progress matrix.
	 * @param array<int, array<string, mixed>> $groups Ingredient groups.
	 * @param array<int, array<string, mixed>> $steps  Non-tip instructions.
	 * @param array<int, int[]>                $linked Associated UIDs keyed by step.
	 * @return string Result reason.
	 */
	private static function associated_stages( array &$model, array $groups, array $steps, array $linked ): string {
		$uid_groups = [];
		foreach ( $model['ingredient_rows'] as $row ) {
			if ( null === $row['uid'] || isset( $uid_groups[ $row['uid'] ] ) ) {
				return 'unlinked_ingredients';
			}
			$uid_groups[ $row['uid'] ] = $row['group_index'];
		}
		$used = array_fill_keys( array_merge( ...array_values( $linked ) ), true );
		if ( ! array_intersect_key( $uid_groups, $used ) ) {
			return 'no_explicit_links';
		}
		if ( array_diff_key( $used, $uid_groups ) || array_diff_key( $uid_groups, $used ) ) {
			return 'unlinked_ingredients';
		}

		$ordered_groups = self::order_groups( $groups, $uid_groups, $linked );
		if ( null === $ordered_groups ) {
			return 'non_contiguous';
		}

		$model['ingredient_rows'] = self::ingredient_rows( $ordered_groups );
		$row_by_uid               = array_column( $model['ingredient_rows'], 'row_index', 'uid' );
		$first                    = array_key_first( $linked );
		$last                     = array_key_last( $linked );
		$active_start             = null;
		$active_end               = null;
		foreach ( $steps as $step_index => $step ) {
			$is_final = $step_index > $last;
			if ( isset( $linked[ $step_index ] ) ) {
				$positions = array_map( static fn( int $uid ): int => $row_by_uid[ $uid ], $linked[ $step_index ] );
				$start     = min( $positions );
				$end       = max( $positions );

				if ( null !== $active_start && ( $end < $active_start || $start > $active_end ) ) {
					return 'disjoint_sequence';
				}
				$active_start = min( $start, $active_start ?? $start );
				$active_end   = max( $end, $active_end ?? $end );
			} elseif ( $step_index < $first ) {
				$model['prep_rows'][] = $step;
				continue;
			} elseif ( $is_final ) {
				$start = 0;
				$end   = $model['row_count'] - 1;
			} else {
				return 'ambiguous_unlinked_step';
			}
			self::place_stage( $model, $step, $start, $end, $is_final );
		}

		return 'ok';
	}

	/**
	 * Reduce each linked interval to a constraint inside each ingredient group.
	 * An interval crossing groups must include every row of the middle groups,
	 * a suffix of the first group, and a prefix of the last group.
	 *
	 * @param array<int, array<string, mixed>> $groups     Ingredient groups.
	 * @param array<int, int>                  $uid_groups Group index by UID.
	 * @param array<int, int[]>                $linked     Step associations.
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function order_groups( array $groups, array $uid_groups, array $linked ): ?array {
		$constraints = [];
		foreach ( $linked as $uids ) {
			$by_group = [];
			foreach ( $uids as $uid ) {
				$by_group[ $uid_groups[ $uid ] ][ $uid ] = true;
			}
			$first = min( array_keys( $by_group ) );
			$last  = max( array_keys( $by_group ) );
			for ( $index = $first; $index <= $last; ++$index ) {
				$members = $by_group[ $index ] ?? [];
				if ( count( $members ) === count( $groups[ $index ]['ingredients'] ?? [] ) ) {
					continue;
				}
				if ( $index > $first && $index < $last ) {
					return null;
				}
				if ( $first !== $last ) {
					// Fixed sentinels make a prefix or suffix an ordinary interval.
					$members[ $index === $last ? -1 : -2 ] = true;
				}
				if ( count( $members ) > 1 ) {
					$constraints[ $index ][] = $members;
				}
			}
		}

		$budget = self::ORDER_SEARCH_BUDGET;
		foreach ( $constraints as $index => $intervals ) {
			$items = array_column( $groups[ $index ]['ingredients'], null, 'uid' );
			// The leading sentinel is already placed. The trailing one goes last.
			$remaining     = array_fill_keys( array_keys( $items ), true );
			$remaining[-2] = true;
			$failed        = [];
			$membership    = [];
			foreach ( $intervals as $interval_index => $interval ) {
				foreach ( $interval as $uid => $unused ) {
					$membership[ $uid ][] = $interval_index;
				}
			}
			$order = self::consecutive_order( $remaining, $intervals, $membership, $failed, $budget );
			if ( null === $order ) {
				return null;
			}
			array_pop( $order ); // Trailing sentinel.
			$groups[ $index ]['ingredients'] = array_map( static fn( int $uid ): array => $items[ $uid ], $order );
		}
		return $groups;
	}

	/**
	 * Try ingredients in original order, continuing every open interval before
	 * leaving it. Memoize failed prefixes and skip equivalent candidates.
	 *
	 * @param array<int, true>    $remaining  UIDs still to place.
	 * @param array<int, array>   $intervals  Required consecutive sets.
	 * @param array<int, int[]>   $membership Interval indexes by UID.
	 * @param array<string, true> $failed     Previously failed remaining sets.
	 * @param int                 $budget     Remaining search calls for this build.
	 * @return int[]|null
	 */
	private static function consecutive_order( array $remaining, array $intervals, array $membership, array &$failed, int &$budget ): ?array {
		if ( 0 === $budget ) {
			return null;
		}
		--$budget;
		if ( ! $remaining ) {
			return [];
		}

		$key = implode( ',', array_keys( $remaining ) );
		if ( isset( $failed[ $key ] ) ) {
			return null;
		}
		$candidates = $remaining;
		if ( count( $remaining ) > 1 ) {
			unset( $candidates[-2] );
		}

		foreach ( $intervals as $interval ) {
			$left = array_intersect_key( $remaining, $interval );
			if ( $left && count( $left ) < count( $interval ) ) {
				$candidates = array_intersect_key( $candidates, $left );
			}
		}

		$tried = [];
		foreach ( $candidates as $uid => $unused ) {
			$signature = implode( ',', $membership[ $uid ] ?? [] );
			if ( isset( $tried[ $signature ] ) ) {
				continue;
			}
			$tried[ $signature ] = true;
			$rest                = self::consecutive_order( array_diff_key( $remaining, [ $uid => true ] ), $intervals, $membership, $failed, $budget );
			if ( null !== $rest ) {
				array_unshift( $rest, $uid );
				return $rest;
			}
			if ( 0 === $budget ) {
				return null;
			}
		}

		$failed[ $key ] = true;
		return null;
	}

	/**
	 * Match unique, named ingredient groups to instruction groups.
	 *
	 * @param array<string, mixed>             $model              In-progress matrix.
	 * @param array<int, array<string, mixed>> $groups             Ingredient groups.
	 * @param array<int, array<string, mixed>> $instruction_groups Instruction groups.
	 * @param array<int, array<string, mixed>> $steps              Non-tip instructions.
	 * @return string Result reason.
	 */
	private static function matched_stages( array &$model, array $groups, array $instruction_groups, array $steps ): string {
		$ingredient_names = self::group_names( $groups );
		$names            = self::group_names( $instruction_groups );
		if ( count( $groups ) !== count( $ingredient_names ) || ! $names || array_diff_key( $names, $ingredient_names ) || array_diff_key( $ingredient_names, $names ) ) {
			return 'no_explicit_links';
		}

		$group_by_instruction = [];
		foreach ( $names as $name => $index ) {
			$group_by_instruction[ $index ] = $ingredient_names[ $name ];
		}
		$first = min( $names );
		$last  = max( $names );

		$ranges = [];
		foreach ( $model['ingredient_rows'] as $row ) {
			$index            = $row['group_index'];
			$ranges[ $index ] = [ $ranges[ $index ][0] ?? $row['row_index'], $row['row_index'] ];
		}
		$staged = [];
		foreach ( $steps as $step ) {
			$index = $step['group_index'];
			if ( $index < $first ) {
				$model['prep_rows'][] = $step;
			} elseif ( $index > $last ) {
				self::place_stage( $model, $step, 0, $model['row_count'] - 1, true );
			} else {
				if ( ! isset( $group_by_instruction[ $index ] ) ) {
					return 'no_explicit_links';
				}
				$ingredient_group = $group_by_instruction[ $index ];
				if ( ! isset( $ranges[ $ingredient_group ] ) ) {
					return 'empty_stages';
				}
				$staged[ $ingredient_group ] = true;
				[ $start, $end ]             = $ranges[ $ingredient_group ];
				self::place_stage( $model, $step, $start, $end, false );
			}
		}

		return count( $groups ) === count( $staged ) ? 'ok' : 'empty_stages';
	}

	/**
	 * Index distinct, non-empty names for exact case-insensitive matching.
	 *
	 * @param array<int, array<string, mixed>> $groups WPRM groups.
	 * @return array<string, int>
	 */
	private static function group_names( array $groups ): array {
		$names = [];
		foreach ( $groups as $index => $group ) {
			$name = trim( $group['name'] ?? '' );
			$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
			if ( '' === $name ) {
				continue;
			}
			if ( isset( $names[ $name ] ) ) {
				return [];
			}
			$names[ $name ] = $index;
		}
		return $names;
	}

	/**
	 * Place a stage to the right of all earlier overlapping stages.
	 *
	 * @param array<string, mixed> $model    In-progress matrix.
	 * @param array<string, mixed> $step     WPRM instruction.
	 * @param int                  $start    First ingredient row.
	 * @param int                  $end      Last ingredient row.
	 * @param bool                 $is_final Whether this step finishes the whole recipe.
	 */
	private static function place_stage( array &$model, array $step, int $start, int $end, bool $is_final ): void {
		$col_index = 0;
		foreach ( array_reverse( $model['columns'] ) as $column ) {
			foreach ( $column['cells'] as $cell ) {
				if ( $cell['row_start'] <= $end && $cell['row_end'] >= $start ) {
					$col_index = $column['col_index'] + 1;
					break 2;
				}
			}
		}

		$label   = trim( $step['name'] ?? '' );
		$summary = trim( $step['summary'] ?? '' );
		$text    = trim( $step['text'] ?? '' );
		$detail  = implode( "\n", array_unique( array_diff( [ $summary, $text ], [ '', $label ] ) ) );
		$rows    = $model['ingredient_rows'];

		$model['columns'][ $col_index ]          ??= [
			'col_index' => $col_index,
			'cells'     => [],
			'spacers'   => [],
		];
		$model['columns'][ $col_index ]['cells'][] = [
			'row_start'  => $start,
			'row_end'    => $end,
			'row_span'   => $end - $start + 1,
			'uid'        => $step['uid'] ?? null,
			'number'     => $step['number'],
			'verb'       => $label,
			'detail'     => $detail,
			'full_text'  => $step['text'] ?? '',
			'is_final'   => $is_final,
			'group_name' => $rows[ $start ]['group_index'] === $rows[ $end ]['group_index'] ? $rows[ $start ]['group_name'] : '',
		];
	}
}
