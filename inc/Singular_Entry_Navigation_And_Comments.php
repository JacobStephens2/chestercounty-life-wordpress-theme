<?php
/**
 * Renders navigation and comments after singular entries.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig;

/**
 * Renders the area after an entry on a matching singular request.
 */
final class Singular_Entry_Navigation_And_Comments {

	/**
	 * Renders adjacent-post navigation and comments for the current entry.
	 */
	public static function render_standard() {
		self::render( false );
	}

	/**
	 * Renders sibling-image navigation and comments for the current attachment.
	 */
	public static function render_attachment() {
		self::render( true );
	}

	/**
	 * Renders navigation followed by eligible comments for the current entry.
	 *
	 * @param bool $use_image_navigation Whether the entry uses image navigation.
	 */
	private static function render( bool $use_image_navigation ) {
		$post_type = get_post_type();
		if ( ! $post_type || ! is_singular( $post_type ) ) {
			return;
		}

		if ( $use_image_navigation ) {
			self::render_image_navigation();
		} elseif ( 'post' === $post_type || get_post_type_object( $post_type )->has_archive ) {
			the_post_navigation(
				array(
					'prev_text' => '<div class="post-navigation-sub"><span>' . esc_html__( 'Previous:', 'wp-rig' ) . '</span></div>%title',
					'next_text' => '<div class="post-navigation-sub"><span>' . esc_html__( 'Next:', 'wp-rig' ) . '</span></div>%title',
				)
			);
		}

		if ( post_type_supports( $post_type, 'comments' ) && ( comments_open() || get_comments_number() ) ) {
			comments_template();
		}
	}

	/**
	 * Renders the available sibling image links when the attachment has a parent.
	 */
	private static function render_image_navigation() {
		$attachment = get_post();
		if ( empty( $attachment->post_parent ) ) {
			return;
		}

		$navigation = '';

		ob_start();
		previous_image_link( false );
		$previous_link = ob_get_clean();
		if ( ! empty( $previous_link ) ) {
			$navigation .= '<div class="nav-previous">';
			$navigation .= '<div class="post-navigation-sub"><span>' . esc_html__( 'Previous:', 'wp-rig' ) . '</span></div>';
			$navigation .= $previous_link . '</div>';
		}

		ob_start();
		next_image_link( false );
		$next_link = ob_get_clean();
		if ( ! empty( $next_link ) ) {
			$navigation .= '<div class="nav-next">';
			$navigation .= '<div class="post-navigation-sub"><span>' . esc_html__( 'Next:', 'wp-rig' ) . '</span></div>';
			$navigation .= $next_link . '</div>';
		}

		if ( ! empty( $navigation ) ) {
			echo _navigation_markup( $navigation, 'post-navigation', __( 'Post navigation', 'wp-rig' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
