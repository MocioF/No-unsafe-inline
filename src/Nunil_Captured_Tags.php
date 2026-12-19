<?php
/**
 * HTML Tags
 *
 * Class used to return an array of NUNIL\Nunil_HTML_tag object to be captured
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with method used to return the array of captured tags object
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Captured_Tags {

	/**
	 * Static method used in class-no-unsafe-public.php
	 *
	 * @since 1.0.0
	 * @access public
	 * @return array<\NUNIL\Nunil_HTML_Tag>
	 */
	public static function get_captured_tags() {
		$options = (array) get_option( 'no-unsafe-inline' );

		$tags = array();

		if ( 1 === $options['script-src_enabled'] ) {
			$directive = 'script-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'script',
				'src',
				null, // Data blocks (e.g. type="application/ld+json") are left out by Nunil_Capture::is_script_run().
				null,
				true
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'script' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'script' ),
				),
				null,
				false
			);

			// Script modules (WordPress 6.5+ preloads their dependencies).
			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'modulepreload' ),
				),
				null,
				false
			);
		}

		if ( 1 === $options['style-src_enabled'] ) {
			$directive = 'style-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'stylesheet' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'style' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'style' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'style',
				null,
				null,
				null,
				true
			);
		}


		if ( 1 === $options['img-src_enabled'] ) {
			$directive = 'img-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'img',
				array( 'src', 'srcset' ),
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'icon' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'apple-touch-icon' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'image' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'image' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'picture',
				array( 'src', 'srcset' ),
				null,
				array( 'source', 'img' ),
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'input',
				'src',
				array(
					array( 'type' => 'image' ),
				),
				null,
				false
			);

			// The image shown until the video is played.
			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'video',
				'poster',
				null,
				null,
				false
			);
		}

		if ( 1 === $options['frame-src_enabled'] ) {
			$directive = 'frame-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'frame',
				'src',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'iframe',
				'src',
				null,
				null,
				false
			);
		}

		if ( 1 === $options['child-src_enabled'] ) {
			$directive = 'child-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'frame',
				'src',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'iframe',
				'src',
				null,
				null,
				false
			);
		}

		if ( 1 === $options['media-src_enabled'] ) {
			$directive = 'media-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'video' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'video' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'audio' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'audio' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'track' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'track' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'audio',
				'src',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'audio',
				'src',
				null,
				'source, track',
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'video',
				'src',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'video',
				'src',
				null,
				'source, track',
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'track',
				'src',
				null,
				null,
				false
			);
		}

		if ( 1 === $options['object-src_enabled'] ) {
			$directive = 'object-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'object',
				'data',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'embed',
				'src',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'applet',
				'archive',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'applet',
				'code',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'applet',
				'codebase',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'applet',
				'src',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'embed' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'embed' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'object' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'object' ),
				),
				null,
				false
			);
		}

		if ( 1 === $options['connect-src_enabled'] ) {
			$directive = 'connect-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'a',
				'ping',
				array(
					array( 'ping' => '*' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'area',
				'ping',
				array(
					array( 'ping' => '*' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'fetch' ),
				),
				null,
				false
			);

			// Prefetch and prerender without a type (captured under prefetch-src until 1.3.x).
			// CSP3 checks them against all the fetch directives: their destination is empty,
			// as for connect-src; with "as" they are captured under the directive of their type.
			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => '!*' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prerender' ),
				),
				null,
				false
			);
		}

		if ( 1 === $options['font-src_enabled'] ) {
			$directive = 'font-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'preload' ),
					array( 'as' => 'font' ),
				),
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'prefetch' ),
					array( 'as' => 'font' ),
				),
				null,
				false
			);
		}

		if ( 1 === $options['manifest-src_enabled'] ) {
			$directive = 'manifest-src';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'link',
				'href',
				array(
					array( 'rel' => 'manifest' ),
				),
				null,
				false
			);
		}

		if ( 1 === $options['form-action_enabled'] ) {
			$directive = 'form-action';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'form',
				'action',
				null,
				null,
				false
			);

			// The formaction attribute of a submit button overrides the action of its form.
			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'button',
				'formaction',
				null,
				null,
				false
			);

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'input',
				'formaction',
				null,
				null,
				false
			);
		}

		if ( 1 === $options['base-uri_enabled'] ) {
			$directive = 'base-uri';

			$tags[] = new Nunil_HTML_Tag(
				$directive,
				'base',
				'href',
				null,
				null,
				false
			);
		}

		return $tags;
	}
}
