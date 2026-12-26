<?php
/**
 * Entry layouts through WordPress template dispatch.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig\Tests\Integration;

use DOMDocument;
use DOMXPath;
use WP_Query;
use WP_Rig\WP_Rig\Tests\Framework\Integration_Test_Case;

/**
 * Checks the parts requested inside each article and the markup they produce.
 */
class Entry_Tests extends Integration_Test_Case {

	/**
	 * Entry slugs, ordered part requests and direct article children.
	 *
	 * @return array Ordinary and search layouts.
	 */
	public function entry_layouts() : array {
		$footer  = 'footer taxonomies actions';
		$front   = 'front_page_footer front_page_taxonomies actions';
		$layouts = array(
			'entry' => array(
				"header title meta thumbnail content $footer",
				"header title meta summary $footer",
				'header div footer',
			),
			'entry-attachment' => array(
				"header title meta thumbnail content $footer",
				"header title meta content $footer",
				'header div footer',
			),
			'entry_no_header' => array(
				"content $footer",
				"summary $footer",
				'div footer',
			),
			'entry_front_page' => array(
				"front_page_header $front title_no_page_header thumbnail content $front",
				"front_page_header $front title_no_page_header summary $front",
				'header div footer',
			),
			'entry_front_page_snippet' => array(
				"front_page_header $front title_no_page_header thumbnail",
				"front_page_header $front title_no_page_header",
				'header',
			),
			'entry_category' => array(
				'header_category title meta_category thumbnail',
				'header_category title meta_category summary',
				'header',
			),
			'entry_home' => array(
				"home_header thumbnail $front title_no_page_header home_content",
				"home_header $front title_no_page_header home_content summary",
				'header',
			),
			'entry_home_category' => array(
				'home_header_category thumbnail title_no_page_header home_content',
				'home_header_category title_no_page_header home_content summary',
				'header',
			),
		);
		$layouts['entry_home_the_query'] = $layouts['entry_home'];

		$cases = array();
		foreach ( $layouts as $slug => list( $ordinary, $search, $children ) ) {
			$cases[ $slug ]             = array( $slug, false, explode( ' ', $ordinary ), $children );
			$search_children            = 'header' === $children && false !== strpos( $search, 'summary' ) ? 'header div' : $children;
			$cases[ "$slug on search" ] = array( $slug, true, explode( ' ', $search ), $search_children );
		}
		return $cases;
	}

	/**
	 * Each layout requests its parts for the current Loop item.
	 *
	 * @dataProvider entry_layouts
	 *
	 * @param string $slug     Entry part.
	 * @param bool   $search   Whether to render a search request.
	 * @param array  $expected Ordered parts, including nested header requests.
	 * @param string $children Direct child elements.
	 */
	public function test_entry_layout( string $slug, bool $search, array $expected, string $children ) {
		// Give each standard layout a previous post to link to on singular requests.
		self::factory()->post->create( array( 'post_date' => '2019-12-01 12:00:00' ) );
		$post = self::factory()->post->create(
			array(
				'post_date'      => '2020-01-01 12:00:00',
				'post_title'     => 'Arboretum',
				'post_content'   => 'Full story',
				'post_excerpt'   => 'Short excerpt',
				'comment_status' => 'open',
			)
		);
		$this->go_to( $search ? '/?s=Arboretum' : get_permalink( $post ) );
		$this->assertTrue( have_posts() );
		the_post();

		$id   = $post;
		$type = 'post';
		if ( 'entry-attachment' === $slug ) {
			// Select an attachment in a secondary Loop, even on a search request.
			$id    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/a2-small.jpg', $post );
			$type  = 'attachment';
			$query = new WP_Query( array( 'attachment_id' => $id ) );
			$this->assertTrue( $query->have_posts() );
			$query->the_post();
			$slug = 'entry';
		}
		$names = array();
		foreach ( $expected as $part ) {
			$names[] = "entry_$part-$type";
		}
		try {
			$html = $this->render_entry( $slug, $names );
		} finally {
			wp_reset_postdata();
		}
		$this->assertContains( "</article><!-- #post-$id -->", $html );

		$document = new DOMDocument();
		$document->loadHTML( '<main>' . $html . '</main>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new DOMXPath( $document );
		$this->assertSame( 1, $xpath->query( '//article' )->length );
		$this->assertSame( "post-$id", $xpath->evaluate( 'string(//main/article/@id)' ) );
		$classes = explode( ' ', $xpath->evaluate( 'string(//article/@class)' ) );
		$this->assertContains( 'entry', $classes );
		$this->assertContains( "post-$id", $classes );
		$tags = array();
		foreach ( $xpath->query( '//article/*' ) as $child ) {
			$tags[] = $child->nodeName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMNode property.
		}
		$this->assertSame( $children, implode( ' ', $tags ) );
		if ( 'post' === $type ) {
			$content = trim( $xpath->evaluate( 'string(//article/div[@class="entry-content"])' ) );
			$summary = trim( $xpath->evaluate( 'string(//article/div[@class="entry-summary"])' ) );
			$excerpt = trim( $xpath->evaluate( 'string(//article/header//div[@class="entry-content"])' ) );
			$this->assertSame( in_array( 'content', $expected, true ) ? 'Full story' : '', $content );
			$this->assertSame( in_array( 'summary', $expected, true ) ? 'Short excerpt' : '', $summary );
			$this->assertSame( in_array( 'home_content', $expected, true ) ? 'Short excerpt' : '', $excerpt );
		}
		if ( $search || 'attachment' === $type ) {
			$this->assertSame( 0, $xpath->query( '//article/following-sibling::*' )->length );
		} else {
			$this->assertSame( 1, $xpath->query( '//nav' )->length );
			$this->assertSame( 1, $xpath->query( '//*[@id="comments"]' )->length );
			$this->assertSame( 1, $xpath->query( '//article/following-sibling::nav/following-sibling::*[@id="comments"]' )->length );
		}
	}

	/**
	 * A header hook can change both the search context and the current Loop item.
	 */
	public function test_body_and_footer_use_the_loop_after_the_header() {
		$post = self::factory()->post->create();
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Greenhouse',
				'post_excerpt' => 'Page excerpt',
			)
		);
		$this->go_to( get_permalink( $post ) );
		the_post();

		$hook   = 'get_template_part_template-parts/content/entry_header';
		$switch = function () {
			$this->go_to( '/?s=Greenhouse&post_type=page' );
			the_post();
		};
		add_action( $hook, $switch );
		try {
			$html = $this->render_entry(
				'entry',
				array(
					'entry_header-post',
					'entry_title-page',
					'entry_meta-page',
					'entry_summary-page',
					'entry_footer-page',
					'entry_taxonomies-page',
					'entry_actions-page',
				)
			);
		} finally {
			remove_action( $hook, $switch );
		}
		$this->assertContains( 'Page excerpt', $html );
	}

	/**
	 * Observes the names and order seen by WordPress and child themes.
	 *
	 * @param string $slug     Entry part.
	 * @param array  $expected Ordered parts with post-type names.
	 * @return string Rendered entry.
	 */
	private function render_entry( string $slug, array $expected ) : string {
		$requests = array();
		$observe  = static function ( $part, $name ) use ( &$requests ) {
			$requests[] = basename( $part ) . '-' . $name;
		};
		$parts    = array(
			'header',
			'title',
			'meta',
			'thumbnail',
			'summary',
			'content',
			'footer',
			'actions',
			'taxonomies',
			'front_page_header',
			'front_page_footer',
			'front_page_taxonomies',
			'title_no_page_header',
			'header_category',
			'meta_category',
			'home_header',
			'home_header_category',
			'home_content',
		);
		foreach ( $parts as $part ) {
			add_action( 'get_template_part_template-parts/content/entry_' . $part, $observe, 10, 2 );
		}
		ob_start();
		try {
			get_template_part( 'template-parts/content/' . $slug, get_post_type() );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
			foreach ( $parts as $part ) {
				remove_action( 'get_template_part_template-parts/content/entry_' . $part, $observe );
			}
		}

		$this->assertSame( $expected, $requests );
		return $html;
	}
}
