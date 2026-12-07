<?php
/**
 * Contract fixtures FX-A1, FX-A4, FX-A5, FX-A6 and FX-A7 for the federation tests.
 *
 * The file name has no Test.php suffix, so PHPUnit and bin/phpunit-shard.php
 * don't collect it; the test classes load it with require_once.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Game_Activity;
use PKIW\Game_Ref;
use PKIW\Taxonomy;

/**
 * Posts and values from the Games Collector contract (§9). Every ID is
 * synthetic, from 9000001, and nothing here sends a request.
 */
trait Game_Federation_Fixtures {

	/**
	 * FX-C1's post ID: the synthetic 9000101, or the ID of the public
	 * stand-in `gc_game` post register_catalog() creates.
	 */
	protected int $fx_c1 = 9000101;

	/**
	 * The private values: two player names, a score key and the storage
	 * keys that hold them. FX-A6's price is checked by pattern below.
	 *
	 * @return array<string, string> Needle => what it is.
	 */
	protected function private_values(): array {
		return [
			'Fixture Player A'          => 'a player name',
			'Fixture Player B'          => 'a player name',
			'"score"'                   => 'a score',
			'_pkiw_play_players'        => 'the players key',
			'_pkiw_acquisition_price'   => 'the price key',
			'_pkiw_game_ref'            => 'the game_ref key',
			'_pkiw_game_classification' => 'the classification row',
		];
	}

	/**
	 * Assert a payload carries no private value and no catalog link.
	 *
	 * @param string $payload Text, markup or JSON.
	 * @param string $surface What the payload is, for the message.
	 */
	protected function assert_no_private_values( string $payload, string $surface ): void {
		foreach ( $this->private_values() as $needle => $what ) {
			$this->assertStringNotContainsString( $needle, $payload, $surface . ' carries ' . $what . '.' );
		}
		// FX-A6's price as a number of its own: a time such as 03:08:30.000Z isn't one.
		$this->assertDoesNotMatchRegularExpression( '/(?<![\\d:.])30\\.00(?!\\d)/', $payload, $surface . ' carries the FX-A6 price.' );
		$this->assertStringNotContainsString( '9000101', $payload, $surface . ' carries the synthetic FX-C1 record ID.' );
		$this->assertStringNotContainsString( 'gc_game', $payload, $surface . ' names the catalog post type.' );
		$this->assertStringNotContainsString( '"catalog"', $payload, $surface . ' carries the game_ref catalog link.' );
		if ( post_type_exists( 'gc_game' ) && get_post( $this->fx_c1 ) instanceof WP_Post ) {
			$this->assertStringNotContainsString( (string) get_permalink( $this->fx_c1 ), $payload, $surface . ' links the catalog record.' );
			$this->assertStringNotContainsString( 'harbor-lights-catalog', $payload, $surface . ' names the catalog record.' );
		}
	}

	/**
	 * Register a public stand-in for the Games Collector post type and
	 * create FX-C1, so a leak of the catalog permalink has a real URL to
	 * show. FX-C1 takes the next auto-increment ID: forcing 9000101 would
	 * move MySQL's counter into the synthetic range for every later test.
	 * Call unregister_catalog() in tear_down.
	 */
	protected function register_catalog(): void {
		register_post_type(
			'gc_game',
			[
				'label'   => 'Games',
				'public'  => true,
				'rewrite' => [ 'slug' => 'game' ],
			]
		);
		$this->fx_c1 = self::factory()->post->create(
			[
				'post_type'   => 'gc_game',
				'post_status' => 'publish',
				'post_title'  => 'Harbor Lights',
				'post_name'   => 'harbor-lights-catalog',
			]
		);
		$this->assertSame( 'gc_game', get_post_type( $this->fx_c1 ), 'FX-C1 is a catalog record.' );
	}

	/**
	 * Remove the stand-in post type.
	 */
	protected function unregister_catalog(): void {
		if ( post_type_exists( 'gc_game' ) ) {
			unregister_post_type( 'gc_game' );
		}
	}

	/**
	 * A work's game_ref.
	 *
	 * @param string $work FX-W1, FX-W3 or FX-W7.
	 * @return array<string, mixed>
	 */
	protected function work_ref( string $work ): array {
		$refs = [
			'FX-W1' => [
				'ids'      => [
					[
						'provider' => 'bgg',
						'type'     => 'boardgame',
						'id'       => '9000001',
					],
				],
				'catalog'  => [
					'plugin'  => 'games-collector',
					'post_id' => $this->fx_c1,
				],
				'snapshot' => [
					'title' => 'Harbor Lights',
					'year'  => '1998',
				],
				'match'    => 'selected',
			],
			'FX-W3' => [
				'ids'      => [
					[
						'provider' => 'bgg',
						'type'     => 'boardgameexpansion',
						'id'       => '9000003',
					],
				],
				'catalog'  => null,
				'snapshot' => [
					'title' => 'Harbor Lights: Storm Season',
					'year'  => '2000',
				],
				'match'    => 'selected',
				'expands'  => [
					'provider' => 'bgg',
					'type'     => 'boardgame',
					'id'       => '9000001',
				],
			],
			'FX-W7' => [
				'ids'            => [],
				'classification' => 'journaling-rpg',
				'snapshot'       => [ 'title' => 'Salt and Ink' ],
				'match'          => 'selected',
			],
		];

		return $refs[ $work ];
	}

	/**
	 * A published post of one kind with a game_ref and meta.
	 *
	 * @param string               $kind    Kind slug.
	 * @param string               $title   Post title.
	 * @param string               $content Post content.
	 * @param array<string, mixed> $ref     game_ref.
	 * @param array<string, mixed> $meta    Meta key => value.
	 */
	protected function game_post( string $kind, string $title, string $content, array $ref, array $meta = [] ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_excerpt' => '',
				'post_content' => $content,
			]
		);
		wp_set_object_terms( $id, $kind, Taxonomy::TAXONOMY );
		update_post_meta( $id, Game_Ref::META_KEY, $ref );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * A play card block comment.
	 *
	 * @param array<string, string> $attrs Card attributes.
	 */
	protected function play_card( array $attrs ): string {
		return '<!-- wp:post-kinds-indieweb/play-card ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES ) . ' /-->';
	}

	/**
	 * FX-A1: a play of FX-W1 linked to FX-C1, its card naming the BGG ID.
	 */
	protected function fx_a1(): int {
		return $this->game_post(
			'play',
			'Played Harbor Lights',
			$this->play_card(
				[
					'title'   => 'Harbor Lights',
					'gameUrl' => 'https://boardgamegeek.com/boardgame/9000001',
					'bggId'   => '9000001',
				]
			),
			$this->work_ref( 'FX-W1' )
		);
	}

	/**
	 * FX-A4: a play of FX-W7 with session fields and two private players.
	 */
	protected function fx_a4(): int {
		return $this->game_post(
			'play',
			'Played Salt and Ink',
			$this->play_card( [ 'title' => 'Salt and Ink' ] ),
			$this->work_ref( 'FX-W7' ),
			[
				'_pkiw_play_date'    => '2026-12-04',
				'_pkiw_play_minutes' => 75,
				'_pkiw_play_session' => 'Session 3',
				'_pkiw_play_players' => [
					[
						'name'  => 'Fixture Player A',
						'score' => '12',
					],
					[
						'name'  => 'Fixture Player B',
						'score' => '9',
					],
				],
			]
		);
	}

	/**
	 * FX-A5: a wish for FX-W3 with no catalog record.
	 */
	protected function fx_a5(): int {
		return $this->game_post(
			'wish',
			'Wish: Storm Season',
			'<!-- wp:post-kinds-indieweb/wish-card {"title":"Harbor Lights: Storm Season","wishType":"item"} /-->',
			$this->work_ref( 'FX-W3' )
		);
	}

	/**
	 * FX-A6: FX-A5 converted through Game_Activity::convert_wish() with a
	 * price of 30.00, then published.
	 *
	 * @param int $wish_id FX-A5, or 0 to create it.
	 */
	protected function fx_a6( int $wish_id = 0 ): int {
		$user = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$result = Game_Activity::convert_wish( $wish_id > 0 ? $wish_id : $this->fx_a5(), [ 'cost' => '30.00' ] );
		wp_set_current_user( $user );

		$this->assertIsArray( $result, 'The wish converted.' );
		$this->assertSame( 'created', $result['status'] );
		$id = (int) $result['post_id'];
		wp_publish_post( $id );
		$this->assertSame( '30.00', get_post_meta( $id, '_pkiw_acquisition_price', true ), 'FX-A6 stores its price.' );
		$this->assertStringContainsString( '30.00', (string) get_post_field( 'post_content', $id ), 'FX-A6 keeps the price on its card.' );
		wp_update_post(
			[
				'ID'           => $id,
				'post_excerpt' => '',
			]
		);

		return $id;
	}

	/**
	 * FX-A7: a review of FX-W1 linked to FX-C1.
	 */
	protected function fx_a7(): int {
		return $this->game_post(
			'review',
			'Harbor Lights, reviewed',
			'<!-- wp:paragraph --><p>A tight trading game.</p><!-- /wp:paragraph -->',
			$this->work_ref( 'FX-W1' )
		);
	}
}
