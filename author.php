<?php
/**
 * The template for displaying author archives.
 *
 * When active, applies to all category archives.
 * To target a specific category, rename file to category-{slug/id}.php
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/#category
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

get_header();

wp_rig()->print_styles( 'wp-rig-content', 'wp-rig-category' );

?>
	<main id="primary" class="site-main">
		<style>
		header .post-thumbnail img {
    		max-height: 100% !important;
		}
		</style>
		<?php Main_Loop::render( 'template-parts/content/entry_category', true ); ?>
	</main><!-- #primary -->
<?php
get_sidebar();
get_footer();
