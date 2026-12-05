<?php
/**
 * Magazine cover rendering through the static front-page template.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig\Tests\Integration;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use WP_HTML_Tag_Processor;
use WP_Query;
use WP_Rig\WP_Rig\Tests\Framework\Integration_Test_Case;

/**
 * Exercises both homepage rendering paths with serialized blocks.
 */
class Front_Page_Magazine_Cover_Tests extends Integration_Test_Case {

	/**
	 * WordPress includes the header once, so check it before the remaining template loads.
	 */
	public function test_selected_front_page_template() {
		if ( ! function_exists( 'do_blocks' ) ) {
			$this->markTestSkipped( 'WordPress does not have a block renderer.' );
		}

		$this->assert_static_homepage_uses_the_primary_image_link();
		$this->assert_posts_index_homepage_keeps_the_original_columns();

		if ( class_exists( WP_HTML_Tag_Processor::class ) ) {
			$this->assert_layout_only_replaces_columns_for_the_queried_page();
			$this->assert_edition_sections_render_their_tagged_articles();
			$this->assert_exception_releases_only_the_layout_callbacks();
		}
	}

	/**
	 * The first marked Image supplies the edition only if its primary image has a usable link.
	 */
	private function assert_static_homepage_uses_the_primary_image_link() {
		register_post_type( 'dearpdf' );
		self::factory()->post->create(
			array(
				'post_type'   => 'dearpdf',
				'post_name'   => 'september-october-2026',
				'post_title'  => 'The Autumn Issue',
				'post_status' => 'publish',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'dearpdf',
				'post_name'   => 'may-june-2027',
				'post_title'  => 'Unpublished title',
				'post_status' => 'draft',
			)
		);

		$attachment_id  = $this->create_cover_attachment();
		$cover_url      = '/past-issues/#PDF-september-october-2026/1/';
		$date_url       = '/past-issues/#pdf-may-june-2027/1/';
		$caption_url    = '/past-issues/#pdf-july-august-2027/1/';
		$cover_image    = '<img src="/saved-cover.jpg" alt="Autumn &amp; winter &quot;cover&quot;" />';
		$linked         = $this->image_block( $attachment_id, '<a href="' . $cover_url . '">' . $cover_image . '</a>' );
		$caption_only   = $this->image_block( $attachment_id, $cover_image . '<figcaption><a href="' . $caption_url . '">Browse the issue</a></figcaption>' );
		$ambiguous      = $this->image_block( $attachment_id, '<a href="' . $date_url . '">' . $cover_image . '<img src="/other-cover.jpg" alt="Another cover" /></a>' );
		$empty_alt      = '<img src="/saved-cover.jpg" alt="" />';
		$date_cover     = $this->image_block( $attachment_id, '<a href="' . $date_url . '">' . $empty_alt . '</a>' );
		$untitled       = $this->image_block( $attachment_id, '<a href="/past-issues/">' . $empty_alt . '</a>' );
		$missing_image  = $this->image_block( PHP_INT_MAX, '<a href="' . $cover_url . '">' . $cover_image . '</a>' );
		$linked_columns = $this->columns_block( 'linked', $linked );

		$front_url = $this->visit_static_homepage(
			$linked_columns
			. $this->columns_block( 'caption-only', $caption_only )
			. $this->columns_block( 'ambiguous-first', $ambiguous . $linked )
			. $this->columns_block( 'date-cover', $date_cover )
			. $this->columns_block( 'untitled', $untitled )
			. $this->columns_block( 'missing-image', $missing_image )
			. $this->columns_block( 'similar-marker', $linked, 'first_column_extra' )
		);
		$template  = get_front_page_template();
		$this->assertSame( TESTS_THEME_DIR . '/front-page.php', $template );

		$xpath   = $this->render_template( $template );
		$layouts = $xpath->query( '//div[@class="ccl-edition-layout"]' );

		$this->assertSame( $caption_url, $xpath->evaluate( 'string(//div[@id="caption-only"]//figcaption/a/@href)' ) );
		$this->assertSame( 'Browse the issue', $xpath->evaluate( 'string(//div[@id="caption-only"]//figcaption/a)' ) );
		$this->assertSame( 0, $xpath->query( '//div[@id="caption-only"]//a[img]' )->length );
		$this->assertSame( 3, $xpath->query( '//div[@id="ambiguous-first"]//img' )->length );
		$this->assertSame( $cover_url, $xpath->evaluate( 'string(//div[@id="ambiguous-first"]//figure[2]/a/@href)' ) );
		$this->assertSame( $cover_url, $xpath->evaluate( 'string(//div[@id="missing-image"]//a[img]/@href)' ) );
		$this->assertSame( $cover_url, $xpath->evaluate( 'string(//div[@id="similar-marker"]//a[img]/@href)' ) );

		$body_classes = explode( ' ', $xpath->evaluate( 'string(//body/@class)' ) );
		$style_url    = $xpath->evaluate( 'string(//head/link[@id="wp-rig-homepage-layout-css"]/@href)' );
		if ( ! class_exists( WP_HTML_Tag_Processor::class ) ) {
			$this->assertNotContains( 'ccl-home-layout', $body_classes );
			$this->assertSame( '', $style_url );
			$this->assertSame( 0, $layouts->length );
			$this->assertSame( $cover_url, $xpath->evaluate( 'string(//div[@id="linked"]//a[img]/@href)' ) );
			return;
		}

		$this->assertContains( 'ccl-home-layout', $body_classes );
		$asset   = '/assets/css/homepage-layout.min.css';
		$version = WP_DEBUG ? (string) filemtime( TESTS_THEME_DIR . $asset ) : wp_get_theme()->get( 'Version' );
		$this->assertSame( wp_parse_url( get_theme_file_uri( $asset ), PHP_URL_PATH ), wp_parse_url( $style_url, PHP_URL_PATH ) );
		$this->assertSame( 'ver=' . $version, wp_parse_url( $style_url, PHP_URL_QUERY ) );
		$this->assertSame( 1, $xpath->query( '//head/link[@id="wp-rig-homepage-layout-css"]/preceding-sibling::link[@id="wp-rig-global-css"]' )->length );
		$this->assertTrue( wp_style_is( 'wp-rig-homepage-layout', 'done' ) );

		$this->assertSame( 3, $layouts->length );
		$edition = $layouts->item( 0 );
		$this->assertSame( 'The Autumn Issue', $xpath->evaluate( 'string(.//h1)', $edition ) );
		$this->assertContains( 'No. 125', $xpath->evaluate( 'string(.//p[@class="ccl-home-eyebrow"])', $edition ) );
		$this->assertSame( 'Read the issue', $xpath->evaluate( 'string(.//a[@class="ccl-read-button"])', $edition ) );
		$this->assertSame( $cover_url, $xpath->evaluate( 'string(.//a[@class="ccl-read-button"]/@href)', $edition ) );
		$this->assertSame( $cover_url, $xpath->evaluate( 'string(.//a[@class="ccl-edition-cover"]/@href)', $edition ) );
		$image = $xpath->query( './/a[@class="ccl-edition-cover"]/img', $edition )->item( 0 );
		$this->assertSame( 'Autumn & winter "cover"', $image->getAttribute( 'alt' ) );
		$this->assertContains( '/cover-fixture-large.jpg', $image->getAttribute( 'src' ) );
		$this->assertContains( 'cover-fixture.jpg 1200w', $image->getAttribute( 'srcset' ) );
		$this->assertSame( 'async', $image->getAttribute( 'decoding' ) );
		$this->assertSame(
			'(max-width: 40rem) calc(100vw - 2rem), (max-width: 49rem) 38rem, (max-width: 85rem) 49vw, 40rem',
			preg_replace( '/^auto, /', '', $image->getAttribute( 'sizes' ) )
		);
		$this->assertSame( 'May/June 2027', $xpath->evaluate( 'string(.//h1)', $layouts->item( 1 ) ) );
		$this->assertSame( 1, $xpath->query( './/h1/wbr', $layouts->item( 1 ) )->length );
		$this->assertSame( 'Current edition', $xpath->evaluate( 'string(.//p[@class="ccl-home-eyebrow"])', $layouts->item( 1 ) ) );
		$this->assertSame( 'Read the May/June 2027 Chester County Life issue', $xpath->evaluate( 'string(.//a[@class="ccl-edition-cover"]/img/@alt)', $layouts->item( 1 ) ) );
		$this->assertSame( 'Current edition', $xpath->evaluate( 'string(.//h1)', $layouts->item( 2 ) ) );
		$this->assertSame( '', $xpath->evaluate( 'string(.//section/p[@class="ccl-home-eyebrow"])', $layouts->item( 2 ) ) );
		$this->assertSame( 'Read the current Chester County Life issue', $xpath->evaluate( 'string(.//a[@class="ccl-edition-cover"]/img/@alt)', $layouts->item( 2 ) ) );
		$this->assertSame( 'From the current edition', $xpath->evaluate( 'string(.//h2[@id="ccl-current-title"])', $edition ) );
		$this->assertSame( 'From recent editions', $xpath->evaluate( 'string(.//h2[@id="ccl-recent-title"])', $edition ) );
		$this->assertSame( 'All editions', $xpath->evaluate( 'string(.//section[@class="ccl-recent-editions"]//a)', $edition ) );
		$this->assertSame( home_url( '/past-issues/' ), $xpath->evaluate( 'string(.//section[@class="ccl-recent-editions"]//a/@href)', $edition ) );
		$this->assertSame( 0, $xpath->query( './/ul', $edition )->length );

		$this->assert_layout_callbacks_removed( $linked_columns );
		$this->go_to( $front_url );
		$second = $this->render_template( $template );
		$this->assertSame( 3, $second->query( '//main//div[@class="ccl-edition-layout"]' )->length );
		$this->assertSame( $xpath->evaluate( 'string(//main)' ), $second->evaluate( 'string(//main)' ) );
		$this->assert_layout_callbacks_removed( $linked_columns );
		$this->assertTrue( wp_style_is( 'wp-rig-homepage-layout', 'done' ) );
	}

	/**
	 * Exceptions leave unrelated callbacks and enqueued styles in WordPress.
	 */
	private function assert_exception_releases_only_the_layout_callbacks() {
		$columns = $this->linked_cover_columns();
		$this->visit_static_homepage( $columns );
		$other_body = static function ( $classes ) {
			$classes[] = 'fixture-body';
			return $classes;
		};
		$other_columns = static function ( $html ) {
			return $html . '<span>Fixture Columns</span>';
		};
		$enqueue_count = 0;
		$other_enqueue = static function () use ( &$enqueue_count ) {
			++$enqueue_count;
		};
		$exception = new RuntimeException( 'Fixture footer exception' );
		$fail      = function () use ( $exception ) {
			$this->assertContains( 'ccl-home-layout', get_body_class() );
			do_action( 'wp_enqueue_scripts' );
			$this->assertTrue( wp_style_is( 'wp-rig-homepage-layout' ) || wp_style_is( 'wp-rig-homepage-layout', 'done' ) );
			throw $exception;
		};
		add_filter( 'body_class', $other_body, 10 );
		add_filter( 'render_block_core/columns', $other_columns, 10 );
		add_action( 'wp_enqueue_scripts', $other_enqueue, 99 );
		add_action( 'get_footer', $fail );
		try {
			try {
				$this->render_template( get_front_page_template() );
				$this->fail( 'The footer exception should leave the template.' );
			} catch ( RuntimeException $caught ) {
				$this->assertSame( $exception, $caught );
			}

			$enqueues_before_check = $enqueue_count;
			$this->assert_layout_callbacks_removed( $columns );
			$this->assertSame( $enqueues_before_check + 1, $enqueue_count );
			$this->assertContains( 'fixture-body', get_body_class() );
			$this->assertContains( '<span>Fixture Columns</span>', do_blocks( $columns ) );
			$this->assertTrue( wp_style_is( 'wp-rig-homepage-layout' ) || wp_style_is( 'wp-rig-homepage-layout', 'done' ) );
		} finally {
			remove_filter( 'body_class', $other_body, 10 );
			remove_filter( 'render_block_core/columns', $other_columns, 10 );
			remove_action( 'wp_enqueue_scripts', $other_enqueue, 99 );
			remove_action( 'get_footer', $fail );
		}
	}

	/**
	 * The layout ignores marked Columns rendered for a post outside the main query.
	 */
	private function assert_layout_only_replaces_columns_for_the_queried_page() {
		$columns = $this->linked_cover_columns();
		$post_id = self::factory()->post->create();
		$this->visit_static_homepage( $columns );
		$render_secondary = static function () use ( $columns, $post_id ) {
			$query = new WP_Query( array( 'p' => $post_id ) );
			$query->the_post();
			try {
				echo '<div id="secondary-cover-fixture">' . do_blocks( $columns ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renders saved fixture blocks.
			} finally {
				wp_reset_postdata();
			}
		};
		add_action( 'get_footer', $render_secondary );
		try {
			$xpath = $this->render_template( get_front_page_template() );
		} finally {
			remove_action( 'get_footer', $render_secondary );
		}
		$this->assertSame( 1, $xpath->query( '//main//div[@class="ccl-edition-layout"]' )->length );
		$this->assertSame( 1, $xpath->query( '//div[@id="secondary-cover-fixture"]//div[@id="fixture-cover"]//a[img]' )->length );
	}

	/**
	 * The same selected template preserves the loop and Columns on a posts-index homepage.
	 */
	private function assert_posts_index_homepage_keeps_the_original_columns() {
		$columns  = $this->linked_cover_columns();
		$category = self::factory()->category->create( array( 'name' => 'Local Food' ) );
		$post_id  = self::factory()->post->create(
			array(
				'post_title'     => 'Posts index fixture',
				'post_content'   => $columns,
				'post_category'  => array( $category ),
				'comment_status' => 'closed',
			)
		);
		update_option( 'show_on_front', 'posts' );
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( is_front_page() && is_home() );
		$template = get_front_page_template();
		$this->assertSame( TESTS_THEME_DIR . '/front-page.php', $template );

		$inspect_header = function () {
			$this->assertNotContains( 'ccl-home-layout', get_body_class() );
			$this->assert_no_layout_asset_lookup();
		};
		$format_categories = static function ( $translation, $text, $domain ) {
			return '%s' === $text && 'wp-rig' === $domain ? 'Filed under %s' : $translation;
		};
		add_action( 'get_header', $inspect_header );
		add_filter( 'gettext', $format_categories, 10, 3 );
		try {
			$xpath = $this->render_template( $template );
		} finally {
			remove_action( 'get_header', $inspect_header );
			remove_filter( 'gettext', $format_categories, 10 );
		}
		$this->assertSame( 1, $xpath->query( '//main//div[@id="fixture-cover"]//a[img]' )->length );
		$this->assertSame( 0, $xpath->query( '//main//div[@class="ccl-edition-layout"]' )->length );
		$category_label = $xpath->evaluate( 'string(//article[@id="post-' . $post_id . '"]//span[@class="category-links term-links"])' );
		$this->assertSame( 'Filed under Local Food', trim( $category_label ) );
	}

	/**
	 * Each edition section selects, orders and renders its own published articles.
	 */
	private function assert_edition_sections_render_their_tagged_articles() {
		$tags = array(
			82 => self::factory()->tag->create( array( 'name' => 'Current fixture edition' ) ),
			71 => self::factory()->tag->create( array( 'name' => 'Recent fixture editions' ) ),
		);
		$map_tags = static function ( $query ) use ( $tags ) {
			$tag_id = $query->get( 'tag_id' );
			if ( isset( $tags[ $tag_id ] ) ) {
				$query->set( 'tag_id', $tags[ $tag_id ] );
			}
		};

		$category = self::factory()->category->create( array( 'name' => 'Food & Drink' ) );
		$image_id = $this->create_cover_attachment();
		$fixtures = array(
			array( 'A Kitchen & Garden', '2025-05-20 12:00:00', $tags[82] ),
			array( 'An Evening in Town', '2025-05-20 12:00:00', $tags[82] ),
			array( 'At the Farmers Market', '2025-05-19 12:00:00', $tags[82] ),
			array( 'Gathering with Friends', '2025-04-20 12:00:00', $tags[71] ),
			array( 'A Walk through the Village', '2025-04-20 12:00:00', $tags[71] ),
			array( 'Baking for the Holidays', '2025-04-19 12:00:00', $tags[71] ),
			array( 'Outside the Edition', '2025-05-21 12:00:00', 0 ),
		);
		$posts    = array();
		foreach ( $fixtures as list( $title, $date, $tag ) ) {
			$post_id = self::factory()->post->create(
				array(
					'post_title'    => $title,
					'post_date'     => $date,
					'post_category' => array( $category ),
				)
			);
			if ( $tag ) {
				wp_set_post_tags( $post_id, array( $tag ) );
			}
			set_post_thumbnail( $post_id, $image_id );
			$posts[ $title ] = $post_id;
		}

		$this->visit_static_homepage( $this->linked_cover_columns() );
		add_action( 'pre_get_posts', $map_tags );
		try {
			$xpath = $this->render_template( get_front_page_template() );
		} finally {
			remove_action( 'pre_get_posts', $map_tags );
		}

		$sections = array(
			'ccl-current-grid' => array(
				'titles'  => array( 'An Evening in Town', 'A Kitchen & Garden', 'At the Farmers Market' ),
				'file'    => '/cover-fixture-medium-large.jpg',
				'sizes'   => '(max-width: 24rem) calc(100vw - 2rem), (max-width: 40rem) calc((100vw - 2.9rem) / 2), (max-width: 49rem) 18.55rem, (max-width: 85rem) 22vw, 18rem',
				'loading' => array( 'eager', 'eager', 'lazy' ),
			),
			'ccl-recent-list'  => array(
				'titles'  => array( 'A Walk through the Village', 'Gathering with Friends', 'Baking for the Holidays' ),
				'file'    => '/cover-fixture-medium.jpg',
				'sizes'   => '84px',
				'loading' => array( 'lazy', 'lazy', 'lazy' ),
			),
		);
		foreach ( $sections as $class => $section ) {
			$items = $xpath->query( '//main//ul[@class="' . $class . '" and @role="list"]/li' );
			$this->assertSame( count( $section['titles'] ), $items->length );
			foreach ( $section['titles'] as $index => $title ) {
				$item = $items->item( $index );
				$this->assertSame( 'ccl-home-article-' . $posts[ $title ], $item->getAttribute( 'class' ) );
				$this->assertSame( $title, $xpath->evaluate( 'string(./a//h3)', $item ) );
				$this->assertSame( 'Food & Drink', $xpath->evaluate( 'string(./a//p[@class="ccl-home-eyebrow"])', $item ) );
				$this->assertSame( get_permalink( $posts[ $title ] ), $xpath->evaluate( 'string(./a/@href)', $item ) );
				$image = $xpath->query( './a/img', $item )->item( 0 );
				$this->assertNotNull( $image );
				$this->assertContains( $section['file'], $image->getAttribute( 'src' ) );
				$this->assertTrue( $image->hasAttribute( 'alt' ) );
				$this->assertSame( '', $image->getAttribute( 'alt' ) );
				$this->assertSame( 'async', $image->getAttribute( 'decoding' ) );
				$this->assertSame( $section['loading'][ $index ], $image->getAttribute( 'loading' ) );
				$this->assertSame( $section['sizes'], preg_replace( '/^auto, /', '', $image->getAttribute( 'sizes' ) ) );
			}
		}
	}

	/**
	 * Checks WordPress body-class, block and enqueue behavior outside the template render.
	 *
	 * @param string $columns Valid serialized Columns for the queried page.
	 */
	private function assert_layout_callbacks_removed( string $columns ) {
		$this->assertSame( get_queried_object_id(), get_the_ID() );
		$this->assertNotContains( 'ccl-home-layout', get_body_class() );
		$rendered = do_blocks( $columns );
		$this->assertContains( 'wp-block-columns first_column', $rendered );
		$this->assertNotContains( 'ccl-edition-layout', $rendered );
		$this->assert_no_layout_asset_lookup();
	}

	/**
	 * Running the normal enqueue action must not look up the layout stylesheet.
	 */
	private function assert_no_layout_asset_lookup() {
		$asset_looked_up = false;
		$observe_asset   = static function ( $uri, $file ) use ( &$asset_looked_up ) {
			if ( 'assets/css/homepage-layout.min.css' === $file ) {
				$asset_looked_up = true;
			}
			return $uri;
		};
		add_filter( 'theme_file_uri', $observe_asset, 10, 2 );
		try {
			do_action( 'wp_enqueue_scripts' );
			$this->assertFalse( $asset_looked_up );
		} finally {
			remove_filter( 'theme_file_uri', $observe_asset, 10 );
		}
	}

	/**
	 * Serializes an eligible Columns fixture with a linked cover.
	 *
	 * @return string Saved Columns block.
	 */
	private function linked_cover_columns() : string {
		return $this->columns_block(
			'fixture-cover',
			$this->image_block( $this->create_cover_attachment(), '<a href="/past-issues/#pdf-may-june-2027/1/"><img src="/saved-cover.jpg" alt="" /></a>' )
		);
	}

	/**
	 * Visits a static homepage with the supplied saved block content.
	 *
	 * @param string $content Saved homepage content.
	 * @return string The front page URL for a fresh query.
	 */
	private function visit_static_homepage( string $content ) : string {
		$urls = $this->set_up_static_homepage();
		wp_update_post(
			array(
				'ID'             => get_option( 'page_on_front' ),
				'post_content'   => $content,
				'comment_status' => 'closed',
			)
		);
		$this->go_to( $urls['front'] );
		$this->assertTrue( is_front_page() && is_page() );
		return $urls['front'];
	}

	/**
	 * Loads the selected WordPress template, allowing repeat renders in one process.
	 *
	 * @param string $template Template path.
	 * @return DOMXPath Rendered document.
	 */
	private function render_template( string $template ) : DOMXPath {
		ob_start();
		try {
			load_template( $template, false );
			$markup = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$document = new DOMDocument();
		// Repeat renders omit the header's charset, so tell the HTML parser the encoding.
		$document->loadHTML( '<?xml encoding="UTF-8"?>' . $markup, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $document );
	}

	/**
	 * Creates an attachment with deterministic cover and article image sizes.
	 *
	 * @return int Attachment ID.
	 */
	private function create_cover_attachment() : int {
		$attachment_id = self::factory()->attachment->create_object( 'cover-fixture.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'  => 1200,
				'height' => 1500,
				'file'   => 'cover-fixture.jpg',
				'sizes'  => array(
					'large'        => array(
						'file'      => 'cover-fixture-large.jpg',
						'width'     => 819,
						'height'    => 1024,
						'mime-type' => 'image/jpeg',
					),
					'medium_large' => array(
						'file'      => 'cover-fixture-medium-large.jpg',
						'width'     => 768,
						'height'    => 960,
						'mime-type' => 'image/jpeg',
					),
					'medium'       => array(
						'file'      => 'cover-fixture-medium.jpg',
						'width'     => 240,
						'height'    => 300,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);
		return $attachment_id;
	}

	/**
	 * Serializes an Image whose cover marker is in its saved block attributes.
	 *
	 * @param int    $attachment_id Cover attachment ID.
	 * @param string $markup        Contents of the Image figure.
	 * @return string Serialized Image block.
	 */
	private function image_block( int $attachment_id, string $markup ) : string {
		return '<!-- wp:image {"id":' . $attachment_id . ',"className":"front_cover"} -->'
			. '<figure class="wp-block-image">' . $markup . '</figure><!-- /wp:image -->';
	}

	/**
	 * Places the images in a Group nested inside a marked Columns block.
	 *
	 * @param string $anchor Saved Columns anchor.
	 * @param string $images Serialized Image blocks in authored order.
	 * @param string $class  Saved Columns class.
	 * @return string Serialized Columns block.
	 */
	private function columns_block( string $anchor, string $images, string $class = 'first_column' ) : string {
		return '<!-- wp:columns {"className":"' . $class . '","anchor":"' . $anchor . '"} -->'
			. '<div id="' . $anchor . '" class="wp-block-columns ' . $class . '"><!-- wp:column --><div class="wp-block-column">'
			. '<!-- wp:group --><div class="wp-block-group">' . $images . '</div><!-- /wp:group -->'
			. '</div><!-- /wp:column --></div><!-- /wp:columns -->';
	}
}
