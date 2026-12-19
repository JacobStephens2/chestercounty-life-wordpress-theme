<?php
/**
 * Main-query rendering through the templates WordPress selects.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig\Tests\Integration;

use DOMXPath;
use WP_Rig\WP_Rig\Tests\Framework\Integration_Test_Case;

/**
 * Exercises the WordPress main loop without requiring block support.
 */
class Main_Loop_Tests extends Integration_Test_Case {

	/**
	 * XPath for posts pagination within the main content.
	 *
	 * @var string
	 */
	const POSTS_PAGINATION = '//main[@id="primary"]/nav[contains(concat(" ", normalize-space(@class), " "), " pagination ")]';

	/**
	 * WordPress action fired when loading the posts pagination part.
	 *
	 * @var string
	 */
	const POSTS_PAGINATION_HOOK = 'get_template_part_template-parts/content/pagination';

	/**
	 * The latest-posts front page shows one set of links after the entries.
	 */
	public function test_latest_posts_front_page_paginates_once() {
		update_option( 'show_on_front', 'posts' );
		update_option( 'posts_per_page', 2 );
		list( $newest, $middle ) = $this->create_ordered_posts();
		$this->go_to( home_url( '/' ) );

		$template = get_front_page_template();
		$this->assertSame( TESTS_THEME_DIR . '/front-page.php', $template );
		$xpath = $this->render_template_with_entry_names( $template, 'template-parts/content/entry_front_page', array( 'post', 'post' ) );

		$this->assert_entry_order( $xpath, array( $newest, $middle ) );
		$this->assertSame( 'Newest fixture post', trim( $xpath->evaluate( 'string(//main/article[1]//h2)' ) ) );
		$this->assertSame( 'Fixture article content.', trim( $xpath->evaluate( 'string(//main/article[1]/div[@class="entry-content"])' ) ) );
		$this->assert_posts_pagination( $xpath, array( 'paged' => '2' ) );
	}

	/**
	 * A category heading leads the entries and their posts pagination.
	 */
	public function test_category_archive_keeps_its_heading_before_the_entries() {
		update_option( 'default_comment_status', 'open' );
		update_option( 'posts_per_page', 2 );
		$posts       = $this->create_ordered_posts();
		$category_id = self::factory()->category->create( array( 'name' => 'Local history' ) );
		foreach ( $posts as $post_id ) {
			wp_set_post_categories( $post_id, array( $category_id ) );
		}
		$this->go_to( get_category_link( $category_id ) );

		$template = get_category_template();
		$this->assertSame( TESTS_THEME_DIR . '/category.php', $template );
		$xpath = $this->render_template( $template );

		$this->assert_entry_order( $xpath, array_slice( $posts, 0, 2 ) );
		$this->assertSame( 'Local history', trim( $xpath->evaluate( 'string(//main/article[1]/preceding-sibling::*[1][self::h2[@class="title-line"]])' ) ) );
		$this->assertSame( 'Newest fixture post', trim( $xpath->evaluate( 'string(//main/article[1]/header/div[@class="ccl-content"]//h2)' ) ) );
		$this->assert_posts_pagination(
			$xpath,
			array(
				'paged' => '2',
				'cat'   => (string) $category_id,
			)
		);
		$this->assertSame( 0, $xpath->query( '//main/nav[contains(concat(" ", normalize-space(@class), " "), " post-navigation ")] | //main//*[@id="comments"]' )->length );
	}

	/**
	 * A tag archive uses the standard page header before its entries.
	 */
	public function test_tag_archive_keeps_the_standard_page_header() {
		update_option( 'posts_per_page', 2 );
		$posts  = $this->create_ordered_posts();
		$tag_id = self::factory()->tag->create( array( 'name' => 'Community events' ) );
		foreach ( $posts as $post_id ) {
			wp_set_post_tags( $post_id, array( $tag_id ) );
		}
		$this->go_to( get_tag_link( $tag_id ) );

		$template = get_tag_template();
		$this->assertSame( TESTS_THEME_DIR . '/tag.php', $template );
		$xpath = $this->render_template( $template );

		$this->assert_entry_order( $xpath, array_slice( $posts, 0, 2 ) );
		$this->assertSame( 'Tag: Community events', trim( $xpath->evaluate( 'string(//main/article[1]/preceding-sibling::*[1][self::header[@class="page-header"]]/h1)' ) ) );
		$this->assert_posts_pagination(
			$xpath,
			array(
				'paged' => '2',
				'tag'   => 'community-events',
			)
		);
	}

	/**
	 * The separate posts index renders its Featured Articles and entry layout.
	 */
	public function test_separate_posts_index_keeps_its_featured_layout() {
		update_option( 'posts_per_page', 2 );
		list( $newest, $middle ) = $this->create_ordered_posts();
		$urls = $this->set_up_static_homepage();
		$this->go_to( $urls['posts'] );

		$template = get_home_template();
		$this->assertSame( TESTS_THEME_DIR . '/home.php', $template );
		$xpath = $this->render_template( $template );

		$this->assert_entry_order( $xpath, array( $newest, $middle ) );
		$this->assertSame( 'FEATURED ARTICLES', trim( $xpath->evaluate( 'string(//main/article[1]/preceding-sibling::*[1][self::h2[@class="title-line"]])' ) ) );
		$this->assertSame( 'Newest fixture post', trim( $xpath->evaluate( 'string(//main/article[1]/header/div[@class="ccl-content"]//h2)' ) ) );
		$this->assertSame( 1, $xpath->query( '//main/article[1]/header/div[@class="ccl-content"]/footer/following-sibling::h2' )->length );
		$this->assert_posts_pagination(
			$xpath,
			array(
				'paged'   => '2',
				'page_id' => (string) get_option( 'page_for_posts' ),
			)
		);
	}

	/**
	 * The Featured Articles heading stays above the error on an empty posts index.
	 */
	public function test_empty_posts_index_keeps_its_featured_heading() {
		$urls = $this->set_up_static_homepage();
		$this->go_to( $urls['posts'] );

		$template = get_home_template();
		$this->assertSame( TESTS_THEME_DIR . '/home.php', $template );
		$pagination_calls = did_action( self::POSTS_PAGINATION_HOOK );
		$xpath            = $this->render_template( $template );

		$this->assert_empty_query( $xpath, 'Nothing Found' );
		$this->assertSame( 'FEATURED ARTICLES', trim( $xpath->evaluate( 'string(//main/section[@class="error"]/preceding-sibling::*[1][self::h2[@class="title-line"]])' ) ) );
		$this->assert_no_posts_pagination( $xpath, $pagination_calls );
	}

	/**
	 * The category title stays above the error, which owns its own heading.
	 */
	public function test_empty_category_keeps_its_heading_above_the_error() {
		$category_id = self::factory()->category->create( array( 'name' => 'Quiet places' ) );
		$this->go_to( get_category_link( $category_id ) );

		$template = get_category_template();
		$this->assertSame( TESTS_THEME_DIR . '/category.php', $template );
		$pagination_calls = did_action( self::POSTS_PAGINATION_HOOK );
		$xpath            = $this->render_template( $template );

		$this->assert_empty_query( $xpath, 'Quiet places' );
		$this->assertSame( 'Quiet places', trim( $xpath->evaluate( 'string(//main/section[@class="error"]/preceding-sibling::*[1][self::h2[@class="title-line"]])' ) ) );
		$this->assert_no_posts_pagination( $xpath, $pagination_calls );
	}

	/**
	 * A singular page renders its own content pagination and skips posts pagination.
	 */
	public function test_about_page_keeps_its_in_content_pagination() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'about',
				'post_content' => 'First part of the About page.<!--nextpage-->Second part of the About page.',
			)
		);
		$this->go_to( get_permalink( $page_id ) );

		$template = get_page_template();
		$this->assertSame( TESTS_THEME_DIR . '/page-about.php', $template );
		$pagination_calls = did_action( self::POSTS_PAGINATION_HOOK );
		$xpath            = $this->render_template_with_entry_names( $template, 'template-parts/content/entry_no_header', array( 'page' ) );

		$this->assert_entry_order( $xpath, array( $page_id ) );
		$this->assertSame( 'First part of the About page.', trim( $xpath->evaluate( 'string(//main/article/div[@class="entry-content"]/p)' ) ) );
		$this->assertSame( add_query_arg( 'page', 2, get_permalink( $page_id ) ), $xpath->evaluate( 'string(//main/article/div[@class="entry-content"]/div[@class="page-links"]/a/@href)' ) );
		$this->assert_no_posts_pagination( $xpath, $pagination_calls );
	}

	/**
	 * Renders a template and checks the names WordPress receives for its entry part.
	 *
	 * @param string   $template       Template path.
	 * @param string   $entry_part     Template-part slug for entries.
	 * @param string[] $expected_names Post type names in render order.
	 * @return DOMXPath Rendered document.
	 */
	private function render_template_with_entry_names( string $template, string $entry_part, array $expected_names ) : DOMXPath {
		$names   = array();
		$hook    = 'get_template_part_' . $entry_part;
		$observe = static function ( $slug, $name ) use ( &$names ) {
			$names[] = $name;
		};

		add_action( $hook, $observe, 10, 2 );
		try {
			$xpath = $this->render_template( $template );
		} finally {
			remove_action( $hook, $observe, 10 );
		}

		$this->assertSame( $expected_names, $names );
		return $xpath;
	}

	/**
	 * Creates posts oldest first so the query's date ordering is observable.
	 *
	 * @return int[] Post IDs in expected result order.
	 */
	private function create_ordered_posts() : array {
		$posts  = array();
		$titles = array( 'Oldest fixture post', 'Middle fixture post', 'Newest fixture post' );
		foreach ( $titles as $index => $title ) {
			$date    = sprintf( '2020-01-%02d 12:00:00', $index + 1 );
			$posts[] = self::factory()->post->create(
				array(
					'post_title'    => $title,
					'post_content'  => 'Fixture article content.',
					'post_date'     => $date,
					'post_date_gmt' => $date,
				)
			);
		}
		return array_reverse( $posts );
	}

	/**
	 * Checks that the entries appear exactly once and in main-query order.
	 *
	 * @param DOMXPath $xpath Rendered document.
	 * @param int[]    $post_ids Expected post IDs.
	 */
	private function assert_entry_order( DOMXPath $xpath, array $post_ids ) {
		$ids = array();
		foreach ( $xpath->query( '//main[@id="primary"]/article/@id' ) as $id ) {
			$ids[] = $id->value;
		}
		$this->assertSame( preg_filter( '/^/', 'post-', $post_ids ), $ids );
	}

	/**
	 * Checks that the only posts navigation follows the entries and links to page two.
	 *
	 * @param DOMXPath $xpath      Rendered document.
	 * @param array    $page_query Expected query parameters in the page-two URL.
	 */
	private function assert_posts_pagination( DOMXPath $xpath, array $page_query ) {
		$nav = self::POSTS_PAGINATION;
		$this->assertSame( 1, $xpath->query( $nav )->length, 'Expected exactly one posts pagination control.' );
		$this->assertSame( 1, $xpath->query( $nav . '[preceding-sibling::*[1][self::article]]' )->length );
		$link = $xpath->evaluate( 'string(' . $nav . '//a[normalize-space(.) = "2"]/@href)' );
		$this->assertSame( $link, $xpath->evaluate( 'string(' . $nav . '//a[normalize-space(.) = "Next"]/@href)' ) );
		list( $base_url, $query ) = array_pad( explode( '?', $link, 2 ), 2, '' );
		parse_str( $query, $actual_query );
		$this->assertSame( home_url( '/' ), $base_url );
		$this->assertEquals( $page_query, $actual_query );
	}

	/**
	 * Checks that an empty query renders exactly one error with its own heading.
	 *
	 * @param DOMXPath $xpath   Rendered document.
	 * @param string   $heading Expected error heading.
	 */
	private function assert_empty_query( DOMXPath $xpath, string $heading ) {
		$error = '//main/section[@class="error"]';
		$this->assertSame( 0, $xpath->query( '//main/article | //main/header[@class="page-header"]' )->length );
		$this->assertSame( 1, $xpath->query( $error )->length );
		$this->assertSame( $heading, trim( $xpath->evaluate( 'string(' . $error . '/header/h1)' ) ) );
		$this->assertContains( 'Perhaps searching can help.', $xpath->evaluate( 'string(' . $error . '/div/p)' ) );
	}

	/**
	 * Checks that the render skipped the posts pagination part.
	 *
	 * @param DOMXPath $xpath            Rendered document.
	 * @param int      $pagination_calls Number of calls recorded before rendering.
	 */
	private function assert_no_posts_pagination( DOMXPath $xpath, int $pagination_calls ) {
		$this->assertSame( 0, $xpath->query( self::POSTS_PAGINATION )->length );
		$this->assertSame( $pagination_calls, did_action( self::POSTS_PAGINATION_HOOK ) );
	}
}
