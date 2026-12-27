<?php
/**
 * Comic Card Block - Server-side Render
 *
 * A comic someone read. Renders in the two-layer pk-card system: plugin owns
 * structure (badge → label → title → issue → creators → status → media →
 * note → meta), theme owns paint via --pk-* custom properties. The card is an
 * h-cite carrying u-read-of, so the post's h-entry gets read-of; a `comics`
 * post with no card (a strip its author drew) gets none.
 *
 * Only stored fields render. Dates are labelled by the stored status:
 * a comic still being read shows "Started" and never a completion date.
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

use function PKIW\card_calendar_date;
use function PKIW\get_kind_icon_svg;
use function PKIW\get_kind_label;

$pkiw_title       = $attributes['title'] ?? '';
$pkiw_creators    = $attributes['creators'] ?? '';
$pkiw_series      = $attributes['series'] ?? '';
$pkiw_volume      = $attributes['volume'] ?? '';
$pkiw_issue       = $attributes['issueNumber'] ?? '';
$pkiw_publisher   = $attributes['publisher'] ?? '';
$pkiw_cover_image = $attributes['coverImage'] ?? '';
$pkiw_cover_alt   = $attributes['coverImageAlt'] ?? '';
$pkiw_source_url  = is_string( $attributes['sourceUrl'] ?? null ) ? $attributes['sourceUrl'] : '';
$pkiw_read_status = $attributes['readStatus'] ?? 'reading';
$pkiw_rating      = (float) ( $attributes['rating'] ?? 0 );
$pkiw_review      = $attributes['review'] ?? '';
$pkiw_metron_id   = is_scalar( $attributes['metronId'] ?? null ) ? trim( (string) $attributes['metronId'] ) : '';
$pkiw_is_metron   = 1 === preg_match( '/^[0-9]+$/', $pkiw_metron_id );

$pkiw_facts_credit_html = '';
$pkiw_cover_credit_html = '';
if ( $pkiw_is_metron ) {
	$pkiw_source_scheme     = wp_parse_url( (string) $pkiw_source_url, PHP_URL_SCHEME );
	$pkiw_source_host       = strtolower( (string) wp_parse_url( (string) $pkiw_source_url, PHP_URL_HOST ) );
	$pkiw_metron_url        = 'https' === $pkiw_source_scheme && 'metron.cloud' === $pkiw_source_host
		? (string) $pkiw_source_url
		: 'https://metron.cloud/issue/' . absint( $pkiw_metron_id ) . '/';
	$pkiw_facts_credit_html = '<p class="pk-sub pk-credit pk-credit--facts">' . sprintf(
		/* translators: 1: link to the CC BY-SA 4.0 license, 2: link to the Metron issue page. */
		_x( '%1$s, %2$s', 'comic data credit', 'post-kinds-for-indieweb-in-block-themes' ),
		'<a href="' . esc_url( 'https://creativecommons.org/licenses/by-sa/4.0/' ) . '">' . esc_html__( 'CC BY-SA 4.0', 'post-kinds-for-indieweb-in-block-themes' ) . '</a>',
		'<a href="' . esc_url( $pkiw_metron_url ) . '">' . esc_html__( 'Metron', 'post-kinds-for-indieweb-in-block-themes' ) . '</a>'
	) . '</p>';
	$pkiw_cover_credit_html = '<p class="pk-credit pk-credit--cover">' . esc_html__( 'Cover via Metron', 'post-kinds-for-indieweb-in-block-themes' ) . '</p>';

	if ( $pkiw_cover_image ) {
		$pkiw_cover_display = \PKIW\watch_poster_display( (int) get_the_ID(), (string) $pkiw_cover_image );
		$pkiw_cover_image   = $pkiw_cover_display['url'];
	}
}

$pkiw_status_labels = [
	'to-read'   => __( 'To read', 'post-kinds-for-indieweb-in-block-themes' ),
	'reading'   => __( 'Currently reading', 'post-kinds-for-indieweb-in-block-themes' ),
	'finished'  => __( 'Finished', 'post-kinds-for-indieweb-in-block-themes' ),
	'abandoned' => __( 'Set aside', 'post-kinds-for-indieweb-in-block-themes' ),
];
$pkiw_status_label  = $pkiw_status_labels[ $pkiw_read_status ] ?? '';

// A comic not started has no dates; one still being read has no end date.
$pkiw_is_ended = in_array( $pkiw_read_status, [ 'finished', 'abandoned' ], true );

list( $pkiw_started_iso, $pkiw_started_display ) = 'to-read' === $pkiw_read_status
	? [ '', '' ]
	: card_calendar_date( (string) ( $attributes['startedAt'] ?? '' ) );

list( $pkiw_finished_iso, $pkiw_finished_display ) = $pkiw_is_ended
	? card_calendar_date( (string) ( $attributes['finishedAt'] ?? '' ) )
	: [ '', '' ];

$pkiw_wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pk-card k-comics h-cite u-read-of',
	]
);

ob_start();
?>
<article <?php echo $pkiw_wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="pk-badge"><?php echo get_kind_icon_svg( 'comics' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<div class="pk-body">
		<span class="pk-kindlabel"><?php echo esc_html( get_kind_label( __( 'Comic', 'post-kinds-for-indieweb-in-block-themes' ), 'comics', 'comic-card' ) ); ?></span>

		<div class="pk-caption">
			<?php if ( $pkiw_title ) : ?>
				<h2 class="pk-title p-name">
					<?php if ( $pkiw_source_url ) : ?>
						<a class="u-url" href="<?php echo esc_url( $pkiw_source_url ); ?>" target="_blank" rel="noopener noreferrer"<?php echo \PKIW\pkiw_new_tab_label_attr( $pkiw_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $pkiw_title ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $pkiw_title ); ?>
					<?php endif; ?>
				</h2>
			<?php endif; ?>

			<?php if ( $pkiw_series || $pkiw_volume || $pkiw_issue ) : ?>
				<p class="pk-sub pk-comic-issue">
					<?php if ( $pkiw_series ) : ?>
						<span class="pk-comic-series"><?php echo esc_html( $pkiw_series ); ?></span>
					<?php endif; ?>
					<?php if ( $pkiw_volume ) : ?>
						<span class="pk-comic-volume"><?php echo esc_html( sprintf( /* translators: %s: volume number */ __( 'Vol. %s', 'post-kinds-for-indieweb-in-block-themes' ), $pkiw_volume ) ); ?></span>
					<?php endif; ?>
					<?php if ( $pkiw_issue ) : ?>
						<span class="pk-comic-number"><?php echo esc_html( sprintf( /* translators: %s: issue number */ __( '#%s', 'post-kinds-for-indieweb-in-block-themes' ), $pkiw_issue ) ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php if ( $pkiw_creators ) : ?>
				<p class="pk-sub">
					<span class="p-author h-card"><span class="p-name"><?php echo esc_html( $pkiw_creators ); ?></span></span>
				</p>
			<?php endif; ?>

			<?php if ( $pkiw_status_label || $pkiw_publisher ) : ?>
				<p class="pk-sub">
					<?php if ( $pkiw_status_label ) : ?>
						<span class="pk-comic-status"><?php echo esc_html( $pkiw_status_label ); ?></span>
					<?php endif; ?>
					<?php if ( $pkiw_publisher ) : ?>
						<span class="pk-comic-publisher"><?php echo esc_html( $pkiw_publisher ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?><?php echo $pkiw_facts_credit_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from fixed translated text and escaped URLs. ?>
		</div>

		<?php echo \PKIW\card_rating_html( $pkiw_rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<?php if ( $pkiw_cover_image ) : ?>
			<div class="pk-media">
				<img class="pk-thumb--poster u-photo" src="<?php echo esc_url( $pkiw_cover_image ); ?>" alt="<?php echo esc_attr( $pkiw_cover_alt ? $pkiw_cover_alt : sprintf( /* translators: %s: book or comic title */ __( 'Cover of %s', 'post-kinds-for-indieweb-in-block-themes' ), $pkiw_title ? $pkiw_title : ( get_post() instanceof WP_Post ? \PKIW\visitor_post_title( get_post() ) : '' ) ) ); ?>" loading="lazy" />
			<?php echo $pkiw_cover_credit_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed translated text with no dynamic markup. ?></div>
		<?php endif; ?>

		<?php if ( $pkiw_review ) : ?>
			<div class="pk-note p-content"><?php echo wp_kses_post( $pkiw_review ); ?></div>
		<?php endif; ?>

		<div class="pk-meta">
			<?php if ( $pkiw_started_iso ) : ?>
				<time class="pk-comic-started" datetime="<?php echo esc_attr( $pkiw_started_iso ); ?>">
					<?php
					printf(
						/* translators: %s: date */
						esc_html__( 'Started: %s', 'post-kinds-for-indieweb-in-block-themes' ),
						esc_html( $pkiw_started_display )
					);
					?>
				</time>
			<?php endif; ?>
			<?php if ( $pkiw_started_iso && $pkiw_finished_iso ) : ?>
				<span class="pk-dot"></span>
			<?php endif; ?>
			<?php if ( $pkiw_finished_iso && 'finished' === $pkiw_read_status ) : ?>
				<time class="pk-comic-finished dt-published" datetime="<?php echo esc_attr( $pkiw_finished_iso ); ?>">
					<?php
					printf(
						/* translators: %s: date */
						esc_html__( 'Finished: %s', 'post-kinds-for-indieweb-in-block-themes' ),
						esc_html( $pkiw_finished_display )
					);
					?>
				</time>
			<?php elseif ( $pkiw_finished_iso ) : ?>
				<time class="pk-comic-finished" datetime="<?php echo esc_attr( $pkiw_finished_iso ); ?>">
					<?php
					printf(
						/* translators: %s: date */
						esc_html__( 'Set aside: %s', 'post-kinds-for-indieweb-in-block-themes' ),
						esc_html( $pkiw_finished_display )
					);
					?>
				</time>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $pkiw_source_url ) : ?>
		<data value="<?php echo esc_attr( $pkiw_source_url ); ?>" hidden></data>
	<?php endif; ?>
</article>
<?php
echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
