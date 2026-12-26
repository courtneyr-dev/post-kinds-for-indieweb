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
	private function tag_post( string $status, string $password = '' ): int {
		$id = self::factory()->post->create( [ 'post_status' => $status, 'post_name' => 'shared', 'post_title' => 'Shared', 'post_password' => $password ] );
		wp_set_object_terms( $id, 'tag', Taxonomy::TAXONOMY );
		return $id;
	}

	public function test_public_post_opens_when_a_hidden_draft_has_its_slug(): void {
		$public = self::factory()->post->create( [ 'post_name' => 'shared', 'post_title' => 'Shared' ] );
		$draft  = $this->tag_post( 'draft' );
		$this->assertSame( get_post( $public )->post_name, get_post( $draft )->post_name );

		$this->go_to( home_url( '/shared/' ) );
		Public_Eligibility::refuse_hidden_request();

		$this->assertFalse( is_404() );
		$this->assertSame( $public, get_queried_object_id() );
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
}
