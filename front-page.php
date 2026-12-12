<?php
/**
 * Render your site front page, whether the front page displays the blog posts index or a static page.
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/#front-page-display
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

Homepage_Edition_Layout::render(
	static function () {
		get_header();

		wp_rig()->print_styles( 'wp-rig-content', 'wp-rig-front-page' );

		?>
			<main id="primary" class="site-main">

				<?php Main_Loop::render( 'template-parts/content/entry_front_page' ); ?>

			</main><!-- #primary -->
		<?php
		get_footer();
	}
);

