<?php
/**
 * Entry metadata for standard and category headers.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig\Tests\Integration;

use DOMDocument;
use DOMXPath;
use WP_Query;
use WP_Rig\WP_Rig\Tests\Framework\Integration_Test_Case;

/**
 * Byline and attachment parent links for the current Loop item.
 */
class Entry_Meta_Parent_Tests extends Integration_Test_Case {

	/**
	 * Parent title used as the independent expected anchor text.
	 *
	 * @var string
	 */
	const PARENT_TITLE = 'Sealed orchard notes';

	/**
	 * Loop globals changed by request navigation, the_post() and setup_postdata().
	 *
	 * @var string[]
	 */
	const LOOP_GLOBALS = array(
		'wp_query',
		'wp_the_query',
		'posts',
		'post',
		'id',
		'authordata',
		'currentday',
		'currentmonth',
		'page',
		'pages',
		'multipage',
		'more',
		'numpages',
		'single',
	);

	/**
	 * Loop state before each case, including any main query already in progress.
	 *
	 * @var array
	 */
	private $loop_state;

	/**
	 * Saves the Loop before selecting test fixtures.
	 */
	public function setUp() {
		parent::setUp();
		$this->loop_state = array_intersect_key( $GLOBALS, array_flip( self::LOOP_GLOBALS ) );
	}

	/**
	 * Restores post data even when there was no main post for wp_reset_postdata().
	 */
	public function tearDown() {
		parent::tearDown();
		foreach ( self::LOOP_GLOBALS as $key ) {
			unset( $GLOBALS[ $key ] );
			if ( array_key_exists( $key, $this->loop_state ) ) {
				$GLOBALS[ $key ] = $this->loop_state[ $key ];
			}
		}
	}

	/**
	 * Both independently replaceable metadata parts.
	 *
	 * @return array Template part slugs.
	 */
	public function metadata_parts() : array {
		return array( array( 'entry_meta' ), array( 'entry_meta_category' ) );
	}

	/**
	 * A modified post credits its author without a date or bookmark.
	 *
	 * @dataProvider metadata_parts
	 *
	 * @param string $part Entry metadata template part.
	 */
	public function test_modified_post_shows_only_the_escaped_byline( string $part ) {
		$author = self::factory()->user->create( array( 'display_name' => 'Rowan & Finch' ) );
		$id     = self::factory()->post->create(
			array(
				'post_date'   => '2020-01-01 12:00:00',
				'post_author' => $author,
			)
		);
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Updated orchard notes',
			)
		);
		$this->go_to( get_permalink( $id ) );
		the_post();
		$this->assertNotSame( get_the_time( 'U' ), get_the_modified_time( 'U' ) );

		$filters = array( 'get_the_time', 'get_the_modified_time', 'get_the_date', 'get_the_modified_date', 'post_link', 'author_link' );
		$calls   = array();
		$observe = static function ( $value ) use ( &$calls ) {
			$calls[] = current_filter();
			return $value;
		};
		foreach ( $filters as $filter ) {
			add_filter( $filter, $observe );
		}
		$credit = static function ( $name ) {
			return $name . ' <em>Editor</em>';
		};
		add_filter( 'the_author', $credit );
		try {
			$xpath = $this->xpath( $this->render_meta( $part ) );
		} finally {
			remove_filter( 'the_author', $credit );
			foreach ( $filters as $filter ) {
				remove_filter( $filter, $observe );
			}
		}

		// Extensions still see the date and permalink filters before the byline.
		$this->assertSame(
			array( 'get_the_time', 'get_the_modified_time', 'get_the_date', 'get_the_date', 'get_the_modified_date', 'get_the_modified_date', 'post_link', 'author_link' ),
			$calls
		);
		$meta = '//div[@class="entry-meta"]';
		$link = $meta . '/span[@class="posted-by"]/span[@class="author vcard"]/a[@class="url fn n"]';
		$this->assertSame( 1, $xpath->query( $meta )->length );
		$this->assertSame( 1, $xpath->query( '//a' )->length );
		$this->assertSame( get_author_posts_url( $author ), $xpath->evaluate( "string($link/@href)" ) );
		$this->assertSame( 'Rowan & Finch <em>Editor</em>', $xpath->evaluate( "normalize-space($link)" ) );
		$this->assertSame( 'Rowan & Finch <em>Editor</em>', $xpath->evaluate( "normalize-space($meta)" ) );
		$this->assertSame( 0, $xpath->query( '//time | //a[@rel="bookmark"] | //a/*' )->length );
	}

	/**
	 * A page can have a parent without being an attachment.
	 *
	 * @dataProvider metadata_parts
	 *
	 * @param string $part Entry metadata template part.
	 */
	public function test_parented_page_has_no_parent_note( string $part ) {
		$parent = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $parent,
			)
		);
		$this->go_to( get_permalink( $page ) );
		the_post();
		$this->assertSame( $page, get_the_ID() );
		$xpath = $this->xpath( $this->render_meta( $part ) );
		$this->assertSame( 1, $xpath->query( '//div[@class="entry-meta"]/span[@class="posted-by"]//a' )->length );
		$this->assertSame( 0, $xpath->query( '//*[@class="posted-in"]' )->length );
	}

	/**
	 * With neither link available the header still has one empty container.
	 *
	 * @dataProvider metadata_parts
	 *
	 * @param string $part Entry metadata template part.
	 */
	public function test_attachments_without_an_existing_parent_or_author_support_have_empty_metadata( string $part ) {
		$missing = self::factory()->post->create();
		wp_delete_post( $missing, true );
		foreach ( array( 0, $missing ) as $parent ) {
			$id = self::factory()->attachment->create_object( 'orchard.jpg', $parent );
			// WordPress 4.5's main query assumes the inherited parent still exists.
			$GLOBALS['post'] = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set the Loop item for setup_postdata().
			setup_postdata( $GLOBALS['post'] );
			$this->assertSame( $parent, wp_get_post_parent_id( $id ) );
			$byline = $this->xpath( $this->render_meta( $part ) );
			$this->assertSame( 1, $byline->query( '//*[@class="posted-by"]' )->length );
			$this->assertSame( 0, $byline->query( '//*[@class="posted-in"]' )->length );

			$xpath = $this->render_without_author_support( $part );
			$this->assertSame( 1, $xpath->query( '//div[@class="entry-meta"]' )->length );
			$this->assertSame( 0, $xpath->query( '//div[@class="entry-meta"]/*' )->length );
			$this->assertSame( '', $xpath->evaluate( 'normalize-space(//div[@class="entry-meta"])' ) );
		}
	}

	/**
	 * Parent formats are translated and escaped independently of the filtered link.
	 *
	 * @dataProvider metadata_parts
	 *
	 * @param string $part Entry metadata template part.
	 */
	public function test_translated_parent_note_with_and_without_a_byline( string $part ) {
		$parent = self::factory()->post->create( array( 'post_title' => 'Orchard' ) );
		$id     = self::factory()->attachment->create_object( 'orchard.jpg', $parent );
		$this->go_to( get_attachment_link( $id ) );
		the_post();
		$this->assertSame( $id, get_the_ID() );

		$translate = static function ( $translation, $text, $context, $domain ) {
			if ( 'post parent' === $context && 'wp-rig' === $domain ) {
				return $text . ' <b>Photo</b>';
			}
			return $translation;
		};
		$title = static function ( $text ) {
			return $text . ' & <em>Field</em>';
		};
		$url = static function () {
			return 'https://example.org/notes?a=1&b=2"';
		};
		add_filter( 'gettext_with_context', $translate, 10, 4 );
		add_filter( 'the_title', $title );
		add_filter( 'post_link', $url );
		try {
			$both = $this->xpath( $this->render_meta( $part ) );
			$alone = $this->render_without_author_support( $part );
		} finally {
			remove_filter( 'post_link', $url );
			remove_filter( 'the_title', $title );
			remove_filter( 'gettext_with_context', $translate );
		}

		$note = '//div[@class="entry-meta"]/span[@class="posted-in"]';
		$this->assertSame( 1, $both->query( $note . '/preceding-sibling::span[@class="posted-by"]' )->length );
		$this->assertSame( 'in Orchard & <em>Field</em> <b>Photo</b>', $both->evaluate( "normalize-space($note)" ) );
		$this->assertSame( 'In Orchard & <em>Field</em> <b>Photo</b>', $alone->evaluate( 'normalize-space(//div[@class="entry-meta"])' ) );
		$this->assertSame( 0, $alone->query( '//*[@class="posted-by"]' )->length );
		foreach ( array( $both, $alone ) as $xpath ) {
			$this->assertSame( 1, $xpath->query( $note )->length );
			$this->assertSame( 'https://example.org/notes?a=1&b=2', $xpath->evaluate( "string($note/a/@href)" ) );
			$this->assertSame( 'Orchard & <em>Field</em>', $xpath->evaluate( "string($note/a)" ) );
		}
	}

	/**
	 * Both links follow the current item as the Loop advances.
	 *
	 * @dataProvider metadata_parts
	 *
	 * @param string $part Entry metadata template part.
	 */
	public function test_consecutive_attachments_use_their_own_authors_and_parents( string $part ) {
		$attachments = array();
		$expected    = array();
		$items = array(
			'Lane'  => 'Garden',
			'River' => 'Orchard',
		);
		foreach ( $items as $name => $title ) {
			$author        = self::factory()->user->create( array( 'display_name' => $name ) );
			$parent        = self::factory()->post->create( array( 'post_title' => $title ) );
			$attachments[] = self::factory()->attachment->create_object( 'trees.jpg', $parent, array( 'post_author' => $author ) );
			$expected[]    = array( get_author_posts_url( $author ), get_permalink( $parent ), "$name in $title" );
		}
		$query = new WP_Query(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post__in'    => $attachments,
				'orderby'     => 'post__in',
			)
		);
		foreach ( $expected as list( $author_url, $parent_url, $text ) ) {
			$this->assertTrue( $query->have_posts() );
			$query->the_post();
			$xpath = $this->xpath( $this->render_meta( $part ) );
			$this->assertSame( 1, $xpath->query( '//div[@class="entry-meta"]' )->length );
			$this->assertSame( 2, $xpath->query( '//a' )->length );
			$this->assertSame( $author_url, $xpath->evaluate( 'string((//a)[1]/@href)' ) );
			$this->assertSame( $parent_url, $xpath->evaluate( 'string((//a)[2]/@href)' ) );
			$this->assertSame( $text, $xpath->evaluate( 'normalize-space(//div[@class="entry-meta"])' ) );
		}
	}

	/**
	 * Published parents, readable drafts, and a password-protected published parent.
	 *
	 * @return array Template part, parent status, parent password, viewer, and whether the anchor is expected.
	 */
	public function parent_visibility() : array {
		$cases = array();

		foreach ( $this->metadata_parts() as list( $part ) ) {
			$cases[ "$part links a published parent for a logged-out visitor" ]     = array( $part, 'publish', '', 'visitor', true );
			$cases[ "$part omits a draft parent from a logged-out visitor" ]        = array( $part, 'draft', '', 'visitor', false );
			$cases[ "$part omits a draft parent from the attachment's uploader" ]   = array( $part, 'draft', '', 'uploader', false );
			$cases[ "$part links a draft parent for its author" ]                   = array( $part, 'draft', '', 'author', true );
			$cases[ "$part links a password-protected published parent" ]           = array( $part, 'publish', 'orchard-gate', 'visitor', true );
		}

		return $cases;
	}

	/**
	 * An attachment entry links its parent only when that parent is published or the viewer can read it.
	 *
	 * A published attachment stays on its public page when the parent is a draft, which is the request that would otherwise disclose the parent.
	 *
	 * @dataProvider parent_visibility
	 *
	 * @param string $part     Entry meta template part.
	 * @param string $status   Parent post status.
	 * @param string $password Parent password, or empty when the parent is not protected.
	 * @param string $viewer   'author', 'uploader', or 'visitor'.
	 * @param bool   $linked   Whether the parent anchor is expected.
	 */
	public function test_attachment_meta_links_a_parent_only_when_published_or_readable( string $part, string $status, string $password, string $viewer, bool $linked ) {
		$author   = self::factory()->user->create( array( 'role' => 'author' ) );
		$uploader = self::factory()->user->create( array( 'role' => 'author' ) );
		$parent   = self::factory()->post->create(
			array(
				'post_title'    => self::PARENT_TITLE,
				'post_status'   => $status,
				'post_password' => $password,
				'post_author'   => $author,
			)
		);
		$attachment = self::factory()->attachment->create_object(
			'orchard.jpg',
			$parent,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Orchard photograph',
				'post_author'    => $uploader,
			)
		);

		if ( 'author' === $viewer ) {
			wp_set_current_user( $author );
		} elseif ( 'uploader' === $viewer ) {
			wp_set_current_user( $uploader );
		} else {
			wp_set_current_user( 0 );
		}

		$this->go_to( get_attachment_link( $attachment ) );
		if ( have_posts() ) {
			the_post();
		} else {
			// The main query drops an attachment whose inherited status is not public.
			// The template can still render for that attachment, and it must not disclose the parent.
			$GLOBALS['post'] = get_post( $attachment ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set the loop post for setup_postdata().
			setup_postdata( $GLOBALS['post'] );
		}
		$this->assertSame( $attachment, get_the_ID() );

		$html = $this->render_meta( $part );
		$this->assertContains( 'class="entry-meta"', $html );
		$this->assertContains( 'class="posted-by"', $html );

		$xpath = $this->xpath( $html );
		$href  = $xpath->evaluate( 'string(//span[contains(concat(" ", normalize-space(@class), " "), " posted-in ")]//a/@href)' );
		$text  = $xpath->evaluate( 'string(//span[contains(concat(" ", normalize-space(@class), " "), " posted-in ")]//a)' );

		if ( $linked ) {
			$expected_text = '' === $password ? self::PARENT_TITLE : 'Protected: ' . self::PARENT_TITLE;
			$this->assertSame( get_permalink( $parent ), $href );
			$this->assertSame( $expected_text, $text );
		} else {
			$this->assertSame( 0, $xpath->query( '//*[@class="posted-in"]' )->length );
			$this->assertSame( '', $href );
			$this->assertSame( '', $text );
			$this->assertNotContains( self::PARENT_TITLE, $html );
			$this->assertNotContains( get_permalink( $parent ), $html );
		}
	}

	/**
	 * Renders attachment metadata with author support temporarily disabled.
	 *
	 * @param string $part Entry metadata template part.
	 * @return DOMXPath Parsed metadata.
	 */
	private function render_without_author_support( string $part ) : DOMXPath {
		$this->assertTrue( post_type_supports( 'attachment', 'author' ) );
		remove_post_type_support( 'attachment', 'author' );
		try {
			return $this->xpath( $this->render_meta( $part ) );
		} finally {
			add_post_type_support( 'attachment', 'author' );
		}
	}

	/**
	 * Renders one entry meta template for the current Loop item.
	 *
	 * @param string $part Template part slug under template-parts/content.
	 * @return string Rendered markup.
	 */
	private function render_meta( string $part ) : string {
		ob_start();
		try {
			get_template_part( 'template-parts/content/' . $part, get_post_type() );
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Parses an HTML fragment.
	 *
	 * @param string $html Fragment markup.
	 * @return DOMXPath Parsed document.
	 */
	private function xpath( string $html ) : DOMXPath {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $document );
	}
}
