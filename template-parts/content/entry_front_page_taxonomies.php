<?php
/**
 * Template part for displaying a post's taxonomy terms
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

$taxonomies = wp_list_filter(
	get_object_taxonomies( $post, 'objects' ),
	array(
		'public' => true,
	)
);

?>
<div class="entry-taxonomies">
	<?php

	$class            = '';
	$list             = '';
	$placeholder_text = '';

	// Get only the categories.
	if ( isset( $taxonomies['category'] ) ) {
		$separator        = _x( ', ', 'list item separator', 'wp-rig' );
		$class            = 'category-links term-links';
		$list             = get_the_category_list( esc_html( $separator ), '', $post->ID );
		/* translators: %s: list of taxonomy terms. */
		$placeholder_text = __( '%s', 'wp-rig' ); // phpcs:ignore WordPress.WP.I18n.NoEmptyStrings -- Preserve the existing translatable category format.
	}

	?>
	<span class="<?php echo esc_attr( $class ); ?>">
		<?php
		printf(
			esc_html( $placeholder_text ),
			$list // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress builds and escapes the category list.
		);
		?>

	</span>

</div><!-- .entry-taxonomies -->
