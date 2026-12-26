<?php
/**
 * Renders an article for the current WordPress Loop item.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

/**
 * Entry layouts selected by the theme's template parts.
 */
final class Entry {

	/**
	 * Renders the standard entry.
	 */
	public static function render_standard() {
		self::render( 'entry_header', 'content', 'entry_footer' );
	}

	/**
	 * Renders the attachment with full content and image navigation.
	 */
	public static function render_attachment() {
		self::render( 'entry_header', 'content', 'entry_footer', true );
	}

	/**
	 * Renders the entry without a header.
	 */
	public static function render_without_header() {
		self::render( '', 'content', 'entry_footer' );
	}

	/**
	 * Renders the full front-page entry.
	 */
	public static function render_front_page() {
		self::render( 'entry_front_page_header', 'content', 'entry_front_page_footer' );
	}

	/**
	 * Renders only the front-page header inside the article.
	 */
	public static function render_front_page_snippet() {
		self::render( 'entry_front_page_header', '', '' );
	}

	/**
	 * Renders a category entry.
	 */
	public static function render_category() {
		self::render( 'entry_header_category', 'search_only', '' );
	}

	/**
	 * Renders the layout shared by both home entry parts.
	 */
	public static function render_home() {
		self::render( 'entry_home_header', 'search_only', '' );
	}

	/**
	 * Renders a home category entry.
	 */
	public static function render_home_category() {
		self::render( 'entry_home_header_category', 'search_only', '' );
	}

	/**
	 * Renders an article and its trailing navigation and comments.
	 *
	 * @param string $header     Header part, or an empty string to omit it.
	 * @param string $body       'content', 'search_only' for just a search summary, or empty to omit both.
	 * @param string $footer     Footer part, or an empty string to omit it.
	 * @param bool   $attachment Whether to keep full content and use image navigation.
	 */
	private static function render( string $header, string $body, string $footer, bool $attachment = false ) {
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'entry' ); ?>>
			<?php
			if ( $header ) {
				get_template_part( 'template-parts/content/' . $header, get_post_type() );
			}

			if ( $body && ! $attachment && is_search() ) {
				get_template_part( 'template-parts/content/entry_summary', get_post_type() );
			} elseif ( 'content' === $body ) {
				get_template_part( 'template-parts/content/entry_content', get_post_type() );
			}

			if ( $footer ) {
				get_template_part( 'template-parts/content/' . $footer, get_post_type() );
			}
			?>
		</article><!-- #post-<?php the_ID(); ?> -->
		<?php
		if ( $attachment ) {
			Singular_Entry_Navigation_And_Comments::render_attachment();
		} else {
			Singular_Entry_Navigation_And_Comments::render_standard();
		}
	}
}
