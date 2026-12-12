<?php
/**
 * Shims for recent WordPress functions
 *
 * @package wp_rig
 */

/**
 * Adds backwards compatibility for wp_body_open() introduced with WordPress 5.2
 */
if ( ! function_exists( 'wp_body_open' ) ) {
	/**
	 * Run the wp_body_open action.
	 *
	 * @return void
	 */
	function wp_body_open() {
		do_action( 'wp_body_open' );
	}
}

if ( ! function_exists( 'get_theme_file_uri' ) ) {
	/**
	 * Resolves a theme asset URL on WordPress versions before 4.7.
	 *
	 * @param string $file Path relative to the theme directory.
	 * @return string Theme asset URL.
	 */
	function get_theme_file_uri( $file = '' ) {
		$file           = ltrim( $file, '/' );
		$stylesheet_dir = get_stylesheet_directory();

		if ( empty( $file ) ) {
			$url = get_stylesheet_directory_uri();
		} elseif ( get_template_directory() !== $stylesheet_dir && file_exists( $stylesheet_dir . '/' . $file ) ) {
			$url = get_stylesheet_directory_uri() . '/' . $file;
		} else {
			$url = get_template_directory_uri() . '/' . $file;
		}

		return apply_filters( 'theme_file_uri', $url, $file );
	}
}

if ( ! function_exists( 'get_theme_file_path' ) ) {
	/**
	 * Resolves a theme asset path on WordPress versions before 4.7.
	 *
	 * @param string $file Path relative to the theme directory.
	 * @return string Filesystem path to the theme asset.
	 */
	function get_theme_file_path( $file = '' ) {
		$file         = ltrim( $file, '/' );
		$path         = get_stylesheet_directory();
		$template_dir = get_template_directory();

		if ( ! empty( $file ) ) {
			if ( $template_dir === $path || ! file_exists( $path . '/' . $file ) ) {
				$path = $template_dir;
			}
			$path .= '/' . $file;
		}

		return apply_filters( 'theme_file_path', $path, $file );
	}
}
