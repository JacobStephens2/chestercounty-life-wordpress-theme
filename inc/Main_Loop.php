<?php
/**
 * Renders the WordPress main query.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

/**
 * Renders entries, the empty state, and posts pagination for the main query.
 */
final class Main_Loop {

	/**
	 * Renders the main query with the entry part selected by the template.
	 *
	 * @param string $entry_part       Template-part slug for an entry.
	 * @param bool   $show_page_header Whether to render the standard page header before entries.
	 */
	public static function render( string $entry_part, bool $show_page_header = false ) {
		if ( ! have_posts() ) {
			get_template_part( 'template-parts/content/error' );
			return;
		}

		if ( $show_page_header ) {
			get_template_part( 'template-parts/content/page_header' );
		}

		while ( have_posts() ) {
			the_post();
			get_template_part( $entry_part, get_post_type() );
		}

		if ( ! is_singular() ) {
			get_template_part( 'template-parts/content/pagination' );
		}
	}
}
