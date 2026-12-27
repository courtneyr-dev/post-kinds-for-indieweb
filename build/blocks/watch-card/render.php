<?php
/**
 * Watch Card Block - Server-side Render
 *
 * Renders the watch card in the two-layer pk-card system: plugin owns
 * structure (badge → label → title → sub → embed/media → meta), theme owns
 * paint via --pk-* custom properties. Appends a cached oEmbed player when the
 * watch URL matches a registered provider.
 *
 * @package PKIW
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content (empty for dynamic blocks).
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- render.php variables are scoped by WordPress block rendering.

use function PKIW\get_card_embed_html;
use function PKIW\get_kind_icon_svg;
use function PKIW\get_kind_label;

$pkiw_media_title    = $attributes['mediaTitle'] ?? '';
$pkiw_media_type     = $attributes['mediaType'] ?? 'movie';
$pkiw_show_title     = $attributes['showTitle'] ?? '';
$pkiw_season_number  = $attributes['seasonNumber'] ?? 0;
$pkiw_episode_number = $attributes['episodeNumber'] ?? 0;
$pkiw_episode_title  = $attributes['episodeTitle'] ?? '';
$pkiw_release_year   = $attributes['releaseYear'] ?? 0;
$pkiw_director       = $attributes['director'] ?? '';
$pkiw_poster_image   = $attributes['posterImage'] ?? '';
$pkiw_poster_alt     = $attributes['posterImageAlt'] ?? '';
$pkiw_watch_url      = $attributes['watchUrl'] ?? '';
$pkiw_captions_url   = $attributes['captionsUrl'] ?? '';
$pkiw_tmdb_id        = $attributes['tmdbId'] ?? '';
$pkiw_imdb_id        = $attributes['imdbId'] ?? '';
$pkiw_rating         = (float) ( $attributes['rating'] ?? 0 );
$pkiw_is_rewatch     = $attributes['isRewatch'] ?? false;
$pkiw_watched_at     = $attributes['watchedAt'] ?? '';
$pkiw_review         = $attributes['review'] ?? '';

$pkiw_episode_string = '';
if ( 'episode' === $pkiw_media_type ) {
	if ( $pkiw_season_number ) {
		$pkiw_episode_string .= 'S' . str_pad( $pkiw_season_number, 2, '0', STR_PAD_LEFT );
	}
	if ( $pkiw_episode_number ) {
		$pkiw_episode_string .= 'E' . str_pad( $pkiw_episode_number, 2, '0', STR_PAD_LEFT );
	}
	if ( $pkiw_episode_title ) {
		$pkiw_episode_string .= ' - ' . $pkiw_episode_title;
	}
}

$pkiw_tmdb_url = '';
if ( $pkiw_tmdb_id ) {
	$pkiw_tmdb_type = ( 'movie' === $pkiw_media_type ) ? 'movie' : 'tv';
	$pkiw_tmdb_url  = 'https://www.themoviedb.org/' . $pkiw_tmdb_type . '/' . $pkiw_tmdb_id;
}

$pkiw_imdb_url = '';
if ( $pkiw_imdb_id ) {
	$pkiw_imdb_url = 'https://www.imdb.com/title/' . $pkiw_imdb_id;
}

$pkiw_embed = $pkiw_watch_url ? get_card_embed_html( $pkiw_watch_url, 'watch', [ 'captions' => $pkiw_captions_url ] ) : false;

$pkiw_wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pk-card k-watch h-cite u-watch-of',
	]
);

[ $pkiw_watched_iso, $pkiw_watched_display ] = \PKIW\card_wall_clock( (string) $pkiw_watched_at );

// The post's title as a visitor reads it, on every screen (issue 434). The
// Stream's long-form watch branch passes it as mediaTitle. When it stands in
// for a hidden location title it is synthetic, so it gets no p-name, as on
// the generic Stream card (X8).
$pkiw_post        = get_post();
$pkiw_post_name   = $pkiw_post instanceof WP_Post ? \PKIW\visitor_post_title( $pkiw_post ) : '';
$pkiw_title_class = $pkiw_post instanceof WP_Post && \PKIW\post_title_is_hidden( $pkiw_post ) && $pkiw_media_title === $pkiw_post_name ? 'pk-title' : 'pk-title p-name';

// The poster prints as the media library copy when Featured_Artwork
// sideloaded this same URL for the post, so a visitor's browser never
// requests the remote host (issue 320). A URL with no local copy prints only
// under Hotlink. The lookup reads post meta; it never fetches.
$pkiw_poster_html = '';
if ( ! $pkiw_embed && $pkiw_poster_image ) {
	$pkiw_poster_alt_text = $pkiw_poster_alt ? $pkiw_poster_alt : sprintf( /* translators: %s: post, movie or show title */ __( 'Poster for %s', 'post-kinds-for-indieweb-in-block-themes' ), $pkiw_media_title ? $pkiw_media_title : $pkiw_post_name );
	$pkiw_poster_display  = \PKIW\watch_poster_display( (int) get_the_ID(), (string) $pkiw_poster_image );
	$pkiw_poster_id       = $pkiw_poster_display['attachment_id'];
	if ( $pkiw_poster_id > 0 ) {
		$pkiw_poster_html = wp_get_attachment_image(
			$pkiw_poster_id,
			'full',
			false,
			[
				'class'   => 'pk-thumb--poster u-photo',
				'alt'     => $pkiw_poster_alt_text,
				'loading' => 'lazy',
			]
		);
	}
	if ( '' === $pkiw_poster_html && '' !== $pkiw_poster_display['url'] ) {
		$pkiw_poster_html = '<img class="pk-thumb--poster u-photo" src="' . esc_url( $pkiw_poster_display['url'] ) . '" alt="' . esc_attr( $pkiw_poster_alt_text ) . '" loading="lazy" />';
	}
}

ob_start();
?>
<article <?php echo $pkiw_wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="pk-badge"><?php echo get_kind_icon_svg( 'watch' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<div class="pk-body">
		<span class="pk-kindlabel"><?php echo esc_html( get_kind_label( __( 'Watch', 'post-kinds-for-indieweb-in-block-themes' ), 'watch', 'watch-card' ) ); ?></span>

		<div class="pk-caption">
			<?php if ( $pkiw_media_title ) : ?>
				<h2 class="<?php echo esc_attr( $pkiw_title_class ); ?>">
					<?php if ( $pkiw_watch_url ) : ?>
						<a class="u-url" href="<?php echo esc_url( $pkiw_watch_url ); ?>" target="_blank" rel="noopener noreferrer"<?php echo \PKIW\pkiw_new_tab_label_attr( $pkiw_media_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $pkiw_media_title ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $pkiw_media_title ); ?>
					<?php endif; ?>
				</h2>
			<?php endif; ?>

			<?php if ( 'episode' === $pkiw_media_type && $pkiw_show_title ) : ?>
				<p class="pk-sub"><?php echo esc_html( $pkiw_show_title ); ?></p>
			<?php endif; ?>

			<?php if ( $pkiw_episode_string ) : ?>
				<p class="pk-sub"><?php echo esc_html( $pkiw_episode_string ); ?></p>
			<?php endif; ?>

			<?php if ( $pkiw_release_year || $pkiw_director || $pkiw_is_rewatch ) : ?>
				<p class="pk-sub">
					<?php if ( $pkiw_release_year ) : ?>
						<span>(<?php echo esc_html( $pkiw_release_year ); ?>)</span>
					<?php endif; ?>
					<?php
					if ( $pkiw_release_year && $pkiw_director ) :
						?>
						&bull; <?php endif; ?>
					<?php if ( $pkiw_director ) : ?>
						<span class="p-author h-card"><span class="p-name"><?php echo esc_html( $pkiw_director ); ?></span></span>
					<?php endif; ?>
					<?php if ( $pkiw_is_rewatch ) : ?>
						<span class="pk-rewatch"><?php esc_html_e( 'Rewatch', 'post-kinds-for-indieweb-in-block-themes' ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</div>

		<?php echo \PKIW\card_rating_html( $pkiw_rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<?php if ( $pkiw_embed ) : ?>
			<div class="pk-embed pk-embed--video"><?php echo $pkiw_embed; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php elseif ( '' !== $pkiw_poster_html ) : ?>
			<div class="pk-media">
				<?php echo $pkiw_poster_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		<?php endif; ?>

		<?php if ( $pkiw_review ) : ?>
			<div class="pk-note p-content"><?php echo wp_kses_post( $pkiw_review ); ?></div>
		<?php endif; ?>

		<div class="pk-meta">
			<?php if ( $pkiw_imdb_url ) : ?>
				<a class="pk-link" href="<?php echo esc_url( $pkiw_imdb_url ); ?>" target="_blank" rel="noopener noreferrer">IMDb<?php echo \PKIW\pkiw_new_tab_hint(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<?php endif; ?>
			<?php
			if ( $pkiw_imdb_url && $pkiw_tmdb_url ) :
				?>
				<span class="pk-dot"></span><?php endif; ?>
			<?php if ( $pkiw_tmdb_url ) : ?>
				<a class="pk-link" href="<?php echo esc_url( $pkiw_tmdb_url ); ?>" target="_blank" rel="noopener noreferrer">TMDB<?php echo \PKIW\pkiw_new_tab_hint(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<?php endif; ?>
			<?php
			if ( ( $pkiw_imdb_url || $pkiw_tmdb_url ) && $pkiw_watched_iso ) :
				?>
				<span class="pk-dot"></span><?php endif; ?>
			<?php if ( $pkiw_watched_iso ) : ?>
				<time class="dt-published" datetime="<?php echo esc_attr( $pkiw_watched_iso ); ?>"><?php echo esc_html( $pkiw_watched_display ); ?></time>
			<?php endif; ?>
		</div>
	</div>

	<data value="<?php echo esc_url( $pkiw_watch_url ); ?>" hidden></data>
	<?php if ( $pkiw_tmdb_url ) : ?>
		<data class="u-uid" value="<?php echo esc_url( $pkiw_tmdb_url ); ?>" hidden></data>
	<?php endif; ?>
</article>
<?php
echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
