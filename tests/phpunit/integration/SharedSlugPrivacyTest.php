<?php
/**
 * A draft that shares a published post's slug doesn't change who sees what.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Public_Eligibility;
use PKIW\Taxonomy;

/**
 * Core lets a draft keep a slug a published post already has, and WordPress
 * 7.2 changed which of the two get_page_by_path() returns.
 *
 * @group integration
 */
final class SharedSlugPrivacyTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		( new Taxonomy() )->create_default_terms();
	}

	/** A tag post, which stays hidden until it's published with no password. */
	private function tag_post( string $status, string $password = '', string $date = '' ): int {
		$id = self::factory()->post->create( [ 'post_status' => $status, 'post_name' => 'shared', 'post_title' => 'Shared', 'post_password' => $password, 'post_date' => $date ] );
		wp_set_object_terms( $id, 'tag', Taxonomy::TAXONOMY );
		return $id;
	}

	/**
	 * WordPress looks up a slug by date, newest first, drafts included. A newer
	 * draft makes the public post a 404 before this plugin does anything, and
	 * the plugin doesn't change either result.
	 *
	 * The dates are fixed because two posts made in a row usually share a
	 * second, but not always.
	 *
	 * @dataProvider draft_date_provider
	 *
	 * @param string $draft_date   Date of the hidden draft.
	 * @param bool   $public_opens Whether WordPress opens the public post.
	 */
	public function test_hidden_draft_does_not_change_which_post_opens( string $draft_date, bool $public_opens ): void {
		$public = self::factory()->post->create( [ 'post_name' => 'shared', 'post_title' => 'Shared', 'post_date' => '2026-01-02 12:00:00' ] );
		$draft  = $this->tag_post( 'draft', '', $draft_date );
		$this->assertSame( get_post( $public )->post_name, get_post( $draft )->post_name );

		$this->go_to( home_url( '/shared/' ) );
		$this->assertSame( ! $public_opens, is_404() );

		Public_Eligibility::refuse_hidden_request();

		$this->assertSame( ! $public_opens, is_404() );
		$this->assertSame( $public_opens ? $public : 0, get_queried_object_id() );
	}

	/** @return array<string, array{0: string, 1: bool}> */
	public function draft_date_provider(): array {
		return [
			'older draft' => [ '2026-01-02 11:59:59', true ],
			'newer draft' => [ '2026-01-02 12:00:01', false ],
		];
	}

	public function test_hidden_post_stays_refused_when_a_draft_has_its_slug(): void {
		$hidden = $this->tag_post( 'publish', 'secret' );
		$draft  = self::factory()->post->create( [ 'post_status' => 'draft', 'post_name' => 'shared', 'post_title' => 'Shared' ] );
		$this->assertSame( get_post( $hidden )->post_name, get_post( $draft )->post_name );
		$this->assertTrue( Public_Eligibility::hides( $hidden ) );

		$this->go_to( home_url( '/shared/' ) );
		Public_Eligibility::refuse_hidden_request();

		$this->assertTrue( is_404() );
		$this->assertFalse( Public_Eligibility::filter_redirect_canonical( get_permalink( $hidden ), home_url( '/shared/' ) ) );
	}

	/**
	 * A request can carry a slug and no queried post, and then only
	 * get_page_by_path() finds the hidden post. The redirect goes elsewhere, so
	 * nothing about its target can refuse it.
	 *
	 * @dataProvider draft_age_provider
	 *
	 * @param bool $draft_is_older Whether the draft has the lower ID.
	 */
	public function test_hidden_post_is_found_by_slug_alone( bool $draft_is_older ): void {
		if ( $draft_is_older && version_compare( get_bloginfo( 'version' ), '7.2-beta1', '<' ) ) {
			$this->markTestSkipped( 'Before WordPress 7.2, get_page_by_path() returns the older post, published or not.' );
		}
		$draft  = $draft_is_older ? self::factory()->post->create( [ 'post_status' => 'draft', 'post_title' => 'Older' ] ) : 0;
		$hidden = $this->tag_post( 'publish', 'secret' );
		$draft  = $draft ? $draft : self::factory()->post->create( [ 'post_status' => 'draft', 'post_title' => 'Newer' ] );
		wp_update_post( [ 'ID' => $draft, 'post_name' => 'shared' ] );
		$this->assertSame( get_post( $hidden )->post_name, get_post( $draft )->post_name );

		$GLOBALS['wp_query'] = new WP_Query();
		set_query_var( 'name', 'shared' );
		$this->assertNull( get_queried_object() );

		$this->assertFalse( Public_Eligibility::filter_redirect_canonical( home_url( '/elsewhere/' ), home_url( '/shared/' ) ) );
	}

	/** @return array<string, array{0: bool}> */
	public function draft_age_provider(): array {
		return [
			'newer draft' => [ false ],
			'older draft' => [ true ],
		];
	}
}
