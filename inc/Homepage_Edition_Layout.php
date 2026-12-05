<?php
/**
 * Renders the homepage edition layout during the selected front-page template.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

use WP_HTML_Tag_Processor;

/**
 * Owns the homepage edition layout and its template-scoped WordPress callbacks.
 */
final class Homepage_Edition_Layout {

	/**
	 * Runs the selected template with edition styling and Columns rendering on eligible requests.
	 *
	 * @param callable $render_template Renders the header, main content and footer.
	 */
	public static function render( callable $render_template ) {
		if ( ! is_page() || ! class_exists( WP_HTML_Tag_Processor::class ) ) {
			$render_template();
			return;
		}

		$body_class = static function ( $classes ) {
			$classes[] = 'ccl-home-layout';
			return $classes;
		};

		$enqueue_style = static function () {
			$asset = '/assets/css/homepage-layout.min.css';
			wp_enqueue_style(
				'wp-rig-homepage-layout',
				get_theme_file_uri( $asset ),
				array( 'wp-rig-global' ),
				wp_rig()->get_asset_version( get_theme_file_path( $asset ) )
			);
		};

		$render_columns = static function ( $html, $block ) {
			return self::render_columns( $html, $block );
		};

		add_filter( 'body_class', $body_class, 10 );
		add_action( 'wp_enqueue_scripts', $enqueue_style, 99 );
		add_filter( 'render_block_core/columns', $render_columns, 10, 2 );

		try {
			$render_template();
		} finally {
			remove_filter( 'body_class', $body_class, 10 );
			remove_action( 'wp_enqueue_scripts', $enqueue_style, 99 );
			remove_filter( 'render_block_core/columns', $render_columns, 10 );
		}
	}

	/**
	 * Render the approved layout using the editable cover and flipbook link.
	 *
	 * @param string $html Original columns block output.
	 * @param array  $block Parsed columns block.
	 * @return string Homepage layout or original block output.
	 */
	private static function render_columns( string $html, array $block ) : string {
		$classes = preg_split( '/[ \t\r\n\f]+/', $block['attrs']['className'] ?? '' );
		if ( get_the_ID() !== get_queried_object_id() || ! in_array( 'first_column', $classes, true ) ) {
			return $html;
		}

		$cover = Magazine_Cover::resolve_saved_cover( $block );
		if ( null === $cover ) {
			return $html;
		}

		$issue_url = $cover['url'];
		$slug      = $cover['slug'];
		$issue     = $slug ? get_page_by_path( $slug, OBJECT, 'dearpdf' ) : null;
		$title     = $issue && 'publish' === $issue->post_status ? get_the_title( $issue ) : '';

		if ( ! $title && preg_match( '/^([a-z]+)-([a-z]+)-(\d{4})$/', $slug, $date ) ) {
			$title = ucfirst( $date[1] ) . '/' . ucfirst( $date[2] ) . ' ' . $date[3];
		}

		// This number belongs to the approved issue. Later covers publish without it.
		$eyebrow = 'september-october-2026' === $slug ? __( 'Current edition · No. 125', 'wp-rig' ) : __( 'Current edition', 'wp-rig' );
		$alt     = $cover['alt'];
		if ( '' === $alt ) {
			/* translators: %s: issue title. */
			$alt = $title ? sprintf( __( 'Read the %s Chester County Life issue', 'wp-rig' ), $title ) : __( 'Read the current Chester County Life issue', 'wp-rig' );
		}
		$image = wp_get_attachment_image(
			$cover['attachment_id'],
			'large',
			false,
			array(
				'alt'      => $alt,
				'decoding' => 'async',
				'sizes'    => '(max-width: 40rem) calc(100vw - 2rem), (max-width: 49rem) 38rem, (max-width: 85rem) 49vw, 40rem',
			)
		);
		if ( ! $image ) {
			return $html;
		}

		ob_start();
		try {
			?>
			<div class="ccl-edition-layout">
				<section aria-labelledby="ccl-edition-title">
					<?php if ( $title ) : ?>
						<p class="ccl-home-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
					<?php endif; ?>
					<h1 id="ccl-edition-title"><?php echo wp_kses( str_replace( '/', '/<wbr>', esc_html( $title ? $title : __( 'Current edition', 'wp-rig' ) ) ), array( 'wbr' => array() ) ); ?></h1>
					<a class="ccl-read-button" href="<?php echo esc_url( $issue_url ); ?>"><?php esc_html_e( 'Read the issue', 'wp-rig' ); ?></a>
					<a class="ccl-edition-cover" href="<?php echo esc_url( $issue_url ); ?>"><?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress builds and escapes the attachment image. ?></a>
				</section>

				<div class="ccl-home-articles">
					<section aria-labelledby="ccl-current-title">
						<div class="ccl-home-section-heading">
							<h2 id="ccl-current-title"><?php esc_html_e( 'From the current edition', 'wp-rig' ); ?></h2>
						</div>
						<?php self::render_articles( 'current' ); ?>
					</section>

					<section class="ccl-recent-editions" aria-labelledby="ccl-recent-title">
						<div class="ccl-home-section-heading">
							<h2 id="ccl-recent-title"><?php esc_html_e( 'From recent editions', 'wp-rig' ); ?></h2>
							<a href="<?php echo esc_url( home_url( '/past-issues/' ) ); ?>"><?php esc_html_e( 'All editions', 'wp-rig' ); ?></a>
						</div>
						<?php self::render_articles( 'recent' ); ?>
					</section>
				</div>
			</div>
			<?php
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Render feature links in the same order as the edition's publishing tags.
	 *
	 * @param string $section Current or recent edition section.
	 */
	private static function render_articles( string $section ) {
		$current = 'current' === $section;
		$posts    = get_posts(
			array(
				'tag_id'           => $current ? 82 : 71,
				'posts_per_page'   => -1,
				'orderby'          => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'suppress_filters' => false,
			)
		);

		if ( ! $posts ) {
			return;
		}

		$sizes = $current
			? '(max-width: 24rem) calc(100vw - 2rem), (max-width: 40rem) calc((100vw - 2.9rem) / 2), (max-width: 49rem) 18.55rem, (max-width: 85rem) 22vw, 18rem'
			: '84px';
		?>
		<ul class="<?php echo $current ? 'ccl-current-grid' : 'ccl-recent-list'; ?>" role="list">
			<?php foreach ( $posts as $index => $article ) : ?>
				<?php $categories = get_the_category( $article->ID ); ?>
				<li class="ccl-home-article-<?php echo (int) $article->ID; ?>">
					<a href="<?php echo esc_url( get_permalink( $article ) ); ?>">
						<?php
						echo get_the_post_thumbnail(
							$article,
							$current ? 'medium_large' : 'medium',
							array(
								'alt'      => '',
								'decoding' => 'async',
								'loading'  => $current && $index < 2 ? 'eager' : 'lazy',
								'sizes'    => $sizes,
							)
						);
						?>
						<div class="ccl-home-card-copy">
							<?php if ( $categories ) : ?>
								<p class="ccl-home-eyebrow"><?php echo esc_html( $categories[0]->name ); ?></p>
							<?php endif; ?>
							<h3><?php echo esc_html( wp_specialchars_decode( get_the_title( $article ), ENT_QUOTES ) ); ?></h3>
						</div>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}
}
