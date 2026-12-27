<?php
/**
 * Attachment parent links in entry meta.
 *
 * @package wp_rig
 */

namespace WP_Rig\WP_Rig\Tests\Integration;

use DOMDocument;
use DOMXPath;
use WP_Rig\WP_Rig\Tests\Framework\Integration_Test_Case;

/**
 * The parent anchor is present only when that parent is published or readable.
 */
class Entry_Meta_Parent_Tests extends Integration_Test_Case {

	/**
	 * Parent title used as the independent expected anchor text.
	 *
	 * @var string
	 */
	const PARENT_TITLE = 'Sealed orchard notes';

	/**
	 * Published parents, readable drafts, and a password-protected published parent.
	 *
	 * @return array Template part, parent status, parent password, viewer, and whether the anchor is expected.
	 */
	public function parent_visibility() : array {
		$parts = array( 'entry_meta', 'entry_meta_category' );
		$cases = array();

		foreach ( $parts as $part ) {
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
			$this->assertSame( '', $href );
			$this->assertSame( '', $text );
			$this->assertNotContains( self::PARENT_TITLE, $html );
			$this->assertNotContains( get_permalink( $parent ), $html );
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
