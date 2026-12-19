<?php
/**
 * Singular entry navigation and comments through WordPress template dispatch.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig\Tests\Integration;

use DOMXPath;
use WP_Query;
use WP_Rig\WP_Rig\Tests\Framework\Integration_Test_Case;

/**
 * Exercises the area after an entry without requiring block support.
 */
class Singular_Entry_Navigation_Tests extends Integration_Test_Case {

	/**
	 * XPath for the theme's entry navigation.
	 *
	 * @var string
	 */
	const NAVIGATION = '//nav[contains(concat(" ", normalize-space(@class), " "), " post-navigation ")]';

	/**
	 * XPath for the theme's comments area.
	 *
	 * @var string
	 */
	const COMMENTS = '//*[@id="comments"]';

	/**
	 * A single post shows both adjacent posts before the comments area.
	 */
	public function test_single_post_shows_adjacent_posts_before_comments() {
		$previous = $this->create_dated_post( 1 );
		$current  = $this->create_dated_post( 2, array( 'comment_status' => 'open' ) );
		$next     = $this->create_dated_post( 3 );

		$xpath = $this->render_single( get_permalink( $current ) );

		$this->assert_navigation(
			$xpath,
			$current,
			array(
				'previous' => get_permalink( $previous ),
				'next'     => get_permalink( $next ),
			)
		);
		$this->assert_comments_after( $xpath, self::NAVIGATION );
		$this->assertSame( 1, $xpath->query( self::COMMENTS . '//form[@id="commentform"]' )->length );
	}

	/**
	 * Closed comments render only if an existing comment needs to be shown.
	 */
	public function test_closed_comments_require_an_existing_comment() {
		$post = $this->create_dated_post( 1, array( 'comment_status' => 'closed' ) );
		$url  = get_permalink( $post );

		$xpath = $this->render_single( $url );
		$this->assertSame( 0, $xpath->query( self::COMMENTS )->length );

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post,
				'comment_content'  => 'An existing fixture comment.',
				'comment_approved' => 1,
			)
		);

		$xpath = $this->render_single( $url );
		$this->assert_comments_after( $xpath, "//article[@id='post-$post']" );
		$this->assertSame( 'An existing fixture comment.', trim( $xpath->evaluate( 'string(' . self::COMMENTS . '//div[@class="comment-content"])' ) ) );
		$this->assertSame( 0, $xpath->query( self::COMMENTS . '//form[@id="commentform"]' )->length );
	}

	/**
	 * The comments template still hides comments on a protected post.
	 */
	public function test_password_protected_post_hides_comments() {
		$post = $this->create_dated_post(
			1,
			array(
				'comment_status' => 'open',
				'post_password'  => 'fixture-password',
			)
		);

		$xpath = $this->render_single( get_permalink( $post ) );

		$this->assertSame( 1, $xpath->query( '//main/article//form[@class="post-password-form"]' )->length );
		$this->assertSame( 0, $xpath->query( self::COMMENTS )->length );
	}

	/**
	 * The named About page has comments even though pages lack adjacent-post navigation.
	 */
	public function test_about_page_shows_comments_without_navigation() {
		$page = self::factory()->post->create(
			array(
				'post_type'      => 'page',
				'post_name'      => 'about',
				'comment_status' => 'open',
			)
		);
		$this->go_to( get_permalink( $page ) );

		$template = get_page_template();
		$this->assertSame( TESTS_THEME_DIR . '/page-about.php', $template );
		$xpath = $this->render_template( $template );

		$this->assertSame( 0, $xpath->query( self::NAVIGATION )->length );
		$this->assert_comments_after( $xpath, "//article[@id='post-$page']" );
		$this->assertSame( 1, $xpath->query( self::COMMENTS . '//form[@id="commentform"]' )->length );
	}

	/**
	 * A populated archive keeps posts pagination and skips the singular area.
	 */
	public function test_category_archive_only_shows_posts_pagination() {
		update_option( 'posts_per_page', 1 );
		$category = self::factory()->category->create();
		$args     = array(
			'post_category'  => array( $category ),
			'comment_status' => 'open',
		);
		$this->create_dated_post( 1, $args );
		$newest = $this->create_dated_post( 2, $args );
		$url    = get_category_link( $category );
		$this->go_to( $url );

		$template = get_category_template();
		$this->assertSame( TESTS_THEME_DIR . '/category.php', $template );
		$xpath = $this->render_template( $template );

		$pagination = '//main/nav[contains(concat(" ", normalize-space(@class), " "), " pagination ")]';
		$this->assertSame( 1, $xpath->query( $pagination )->length );
		$this->assertSame( 1, $xpath->query( $pagination . "[preceding-sibling::article[@id='post-$newest']]" )->length );
		$link = $xpath->evaluate( 'string(' . $pagination . '//a[normalize-space(.)="2"]/@href)' );
		list( $base_url, $query ) = array_pad( explode( '?', $link, 2 ), 2, '' );
		parse_str( $query, $terms );
		$this->assertSame( home_url( '/' ), $base_url );
		$this->assertEquals(
			array(
				'cat'   => (string) $category,
				'paged' => '2',
			),
			$terms
		);
		$this->assertSame( 0, $xpath->query( self::NAVIGATION . ' | ' . self::COMMENTS )->length );
	}

	/**
	 * An archived post type can show navigation without supporting comments.
	 */
	public function test_custom_post_type_with_archive_and_without_comment_support() {
		$post_type = 'fixture_article';
		register_post_type(
			$post_type,
			array(
				'public'      => true,
				'has_archive' => true,
				'supports'    => array( 'title', 'editor' ),
			)
		);
		try {
			$previous = $this->create_dated_post( 1, array( 'post_type' => $post_type ) );
			$current  = $this->create_dated_post(
				2,
				array(
					'post_type'      => $post_type,
					'comment_status' => 'open',
				)
			);
			self::factory()->comment->create( array( 'comment_post_ID' => $current ) );

			$xpath = $this->render_single( get_permalink( $current ) );

			$this->assert_navigation( $xpath, $current, array( 'previous' => get_permalink( $previous ) ) );
			$this->assertSame( 0, $xpath->query( self::COMMENTS )->length );
		} finally {
			unregister_post_type( $post_type );
		}
	}

	/**
	 * A secondary post on a singular page does not inherit the page's singular area.
	 */
	public function test_secondary_entry_of_a_different_type_skips_the_singular_area() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->create_dated_post( 1 );
		$post = $this->create_dated_post( 2, array( 'comment_status' => 'open' ) );
		$this->go_to( get_permalink( $page ) );

		$secondary = new WP_Query( array( 'p' => $post ) );
		$secondary->the_post();
		try {
			$xpath = $this->render_template( TESTS_THEME_DIR . '/template-parts/content/entry.php' );
		} finally {
			wp_reset_postdata();
		}

		$this->assertSame( 1, $xpath->query( "//article[@id='post-$post']" )->length );
		$this->assertSame( 0, $xpath->query( self::NAVIGATION . ' | ' . self::COMMENTS )->length );
	}

	/**
	 * Sibling image links use attachment pages and omit empty sides.
	 */
	public function test_attachment_shows_links_to_neighboring_images() {
		$parent   = $this->create_dated_post( 1 );
		$previous = $this->create_attachment( $parent );
		$current  = $this->create_attachment( $parent );
		$next     = $this->create_attachment( $parent );

		$translate_label = static function ( $translation, $text, $domain ) {
			return 'wp-rig' === $domain && 'Post navigation' === $text ? 'Image navigation fixture' : $translation;
		};
		add_filter( 'gettext', $translate_label, 10, 3 );
		try {
			$xpath = $this->render_single( get_attachment_link( $current ) );
		} finally {
			remove_filter( 'gettext', $translate_label, 10 );
		}

		$this->assert_navigation(
			$xpath,
			$current,
			array(
				'previous' => get_attachment_link( $previous ),
				'next'     => get_attachment_link( $next ),
			)
		);
		$this->assertSame( 'Image navigation fixture', $xpath->evaluate( 'string(' . self::NAVIGATION . '/h2)' ) );
		$this->assert_comments_after( $xpath, self::NAVIGATION );

		$xpath = $this->render_single( get_attachment_link( $previous ) );
		$this->assert_navigation( $xpath, $previous, array( 'next' => get_attachment_link( $current ) ) );

		$xpath = $this->render_single( get_attachment_link( $next ) );
		$this->assert_navigation( $xpath, $next, array( 'previous' => get_attachment_link( $current ) ) );
	}

	/**
	 * An attachment with no parent still shows its eligible comments.
	 */
	public function test_parentless_attachment_shows_comments_without_navigation() {
		$attachment = $this->create_attachment( 0 );
		$this->create_attachment( 0 );

		$xpath = $this->render_single( get_attachment_link( $attachment ) );

		$this->assertSame( 0, $xpath->query( self::NAVIGATION )->length );
		$this->assert_comments_after( $xpath, "//article[@id='post-$attachment']" );
		$this->assertSame( 1, $xpath->query( self::COMMENTS . '//form[@id="commentform"]' )->length );
	}

	/**
	 * Loads the single-post template for a new request.
	 *
	 * @param string $url Entry URL.
	 * @return DOMXPath Rendered document.
	 */
	private function render_single( string $url ) : DOMXPath {
		$this->go_to( $url );
		$template = get_single_template();
		$this->assertSame( TESTS_THEME_DIR . '/single.php', $template );
		return $this->render_template( $template );
	}

	/**
	 * Creates a published entry at a known date for navigation or pagination.
	 *
	 * @param int   $day  Day of the fixture month.
	 * @param array $args Additional post fields.
	 * @return int Post ID.
	 */
	private function create_dated_post( int $day, array $args = array() ) : int {
		$date = sprintf( '2020-01-%02d 12:00:00', $day );
		return self::factory()->post->create(
			array_merge(
				array(
					'post_title'    => "Fixture post $day",
					'post_content'  => 'Fixture article content.',
					'post_date'     => $date,
					'post_date_gmt' => $date,
				),
				$args
			)
		);
	}

	/**
	 * Creates an image attachment with open comments.
	 *
	 * @param int $parent_id Parent post ID, or zero for an unattached image.
	 * @return int Attachment ID.
	 */
	private function create_attachment( int $parent_id ) : int {
		$attachment = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/a2-small.jpg', $parent_id );
		wp_update_post(
			array(
				'ID'             => $attachment,
				'comment_status' => 'open',
			)
		);
		return $attachment;
	}

	/**
	 * Checks for one navigation area after the entry with just the expected links.
	 *
	 * @param DOMXPath $xpath   Rendered document.
	 * @param int      $post_id Current entry ID.
	 * @param array    $links   Expected URLs keyed by direction.
	 */
	private function assert_navigation( DOMXPath $xpath, int $post_id, array $links ) {
		$nav = self::NAVIGATION;
		$this->assertSame( 1, $xpath->query( $nav )->length );
		$this->assertSame( 1, $xpath->query( $nav . "[preceding-sibling::article[@id='post-$post_id']]" )->length );
		$this->assertSame( count( $links ), $xpath->query( $nav . '//a' )->length );

		foreach ( array( 'previous', 'next' ) as $direction ) {
			$side = $nav . "//div[@class='nav-$direction']";
			if ( ! isset( $links[ $direction ] ) ) {
				$this->assertSame( 0, $xpath->query( $side )->length );
				continue;
			}
			$this->assertSame( 1, $xpath->query( $side )->length );
			$this->assertSame( $links[ $direction ], $xpath->evaluate( "string($side//a/@href)" ) );
			$this->assertSame( ucfirst( $direction ) . ':', $xpath->evaluate( "string($side//div[@class='post-navigation-sub']/span)" ) );
		}
	}

	/**
	 * Checks that a single comments area follows a sibling element.
	 *
	 * @param DOMXPath $xpath   Rendered document.
	 * @param string   $sibling XPath of the preceding element.
	 */
	private function assert_comments_after( DOMXPath $xpath, string $sibling ) {
		$this->assertSame( 1, $xpath->query( self::COMMENTS )->length );
		$this->assertSame( 1, $xpath->query( $sibling . '/following-sibling::*[@id="comments"]' )->length );
	}
}
