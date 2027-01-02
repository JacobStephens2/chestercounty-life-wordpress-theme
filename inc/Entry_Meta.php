<?php
/**
 * Entry metadata for the current WordPress Loop item.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

/**
 * Renders the byline and attachment parent link in an Entry header.
 */
final class Entry_Meta {

	/**
	 * Renders metadata for the current Loop item, even when both links are absent.
	 */
	public static function render() {
		$post_type_obj = get_post_type_object( get_post_type() );
		$time_string   = self::get_time_string( $post_type_obj );
		$author_string = '';

		// Show author only if the post type supports it.
		if ( post_type_supports( $post_type_obj->name, 'author' ) ) {
			$author_string = sprintf(
				'<span class="author vcard"><a class="url fn n" href="%1$s">%2$s</a></span>',
				esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ),
				esc_html( get_the_author() )
			);
		}

		$parent_string = self::get_parent_link();
		?>
		<div class="entry-meta">
			<?php
			if ( ! empty( $author_string ) ) {
				?>
				<span class="posted-by">
					<?php
					/* translators: %s: post author */
					$author_byline = _x( '%s', 'post author', 'wp-rig' ); // phpcs:ignore WordPress.WP.I18n.NoEmptyStrings -- Preserve the theme's byline format.
					if ( ! empty( $time_string ) ) {
						/* translators: %s: post author */
						$author_byline = _x( '%s', 'post author', 'wp-rig' ); // phpcs:ignore WordPress.WP.I18n.NoEmptyStrings -- Preserve the second translation filter for dated posts.
					}
					printf(
						esc_html( $author_byline ),
						$author_string // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					);
					?>
				</span>
				<?php
			}

			if ( ! empty( $parent_string ) ) {
				?>
				<span class="posted-in">
					<?php
					/* translators: %s: post parent title */
					$parent_note = _x( 'In %s', 'post parent', 'wp-rig' );
					if ( ! empty( $author_string ) ) {
						/* translators: %s: post parent title */
						$parent_note = _x( 'in %s', 'post parent', 'wp-rig' );
					}
					printf(
						esc_html( $parent_note ),
						$parent_string // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					);
					?>
				</span>
				<?php
			}
			?>
		</div><!-- .entry-meta -->
		<?php
	}

	/**
	 * Preserve the date and permalink filters even though the date is hidden.
	 *
	 * @param object $post_type_obj Current post type.
	 * @return string Date bookmark for post types that use it.
	 */
	private static function get_time_string( $post_type_obj ) : string {
		$time_string = '';

		// Show date only when the post type is 'post' or has an archive.
		if ( 'post' === $post_type_obj->name || $post_type_obj->has_archive ) {
			$time_string = '<time class="entry-date published updated" datetime="%1$s">%2$s</time>';
			if ( get_the_time( 'U' ) !== get_the_modified_time( 'U' ) ) {
				$time_string = '<time class="entry-date published" datetime="%1$s">%2$s</time><time class="updated" datetime="%3$s">%4$s</time>';
			}

			$time_string = sprintf(
				$time_string,
				esc_attr( get_the_date( 'c' ) ),
				esc_html( get_the_date() ),
				esc_attr( get_the_modified_date( 'c' ) ),
				esc_html( get_the_modified_date() )
			);

			$time_string = '<a href="' . esc_url( get_permalink() ) . '" rel="bookmark">' . $time_string . '</a>';
		}

		return $time_string;
	}

	/**
	 * Gets the link to a published or readable attachment parent.
	 *
	 * @return string Escaped link, or an empty string when the note should be omitted.
	 */
	private static function get_parent_link() : string {
		global $post;

		if ( empty( $post->post_parent ) || 'attachment' !== get_post_type() ) {
			return '';
		}

		$parent = get_post( $post->post_parent );
		if ( ! $parent || ( 'publish' !== $parent->post_status && ! current_user_can( 'read_post', $parent->ID ) ) ) {
			return '';
		}

		return sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( get_permalink( $parent->ID ) ),
			esc_html( get_the_title( $parent->ID ) )
		);
	}
}
