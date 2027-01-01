<?php
/**
 * Reproducible fixtures for the benchmarks and for the golden master test.
 *
 * Everything is generated from a fixed seed with mt_rand(), so the same
 * parameters always produce the same pages and the same database rows.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

/**
 * Generates pages, database rows and plugin configurations.
 */
class Nunil_Bench_Fixtures {

	/**
	 * Seed of the pseudo random generator.
	 */
	const SEED = 20261211;

	/**
	 * Page sizes: number of style attributes, event handlers, inline scripts and external resources.
	 *
	 * @var array<string, array<string, int>>
	 */
	const PAGES = array(
		'small'  => array(
			'styles'    => 50,
			'events'    => 20,
			'inline'    => 10,
			'externals' => 20,
		),
		'medium' => array(
			'styles'    => 200,
			'events'    => 50,
			'inline'    => 30,
			'externals' => 50,
		),
		'large'  => array(
			'styles'    => 1000,
			'events'    => 100,
			'inline'    => 50,
			'externals' => 100,
		),
	);

	/**
	 * Options set explicitly in every configuration, so that the results do not depend on
	 * the default values of the plugin (they can change between versions).
	 *
	 * @var array<string, int|string>
	 */
	const BASE_OPTIONS = array(
		'inline_scripts_mode'     => 'nonce',
		'script-src_mode'         => 'nonce',
		'style-src_mode'          => 'nonce',
		'sri_script'              => 1,
		'sri_link'                => 1,
		'sri_sha256'              => 1,
		'sri_sha384'              => 0,
		'sri_sha512'              => 0,
		'use_unsafe-hashes'       => 0,
		'use_strict-dynamic'      => 0,
		'add_wl_by_cluster_to_db' => 1,
		'protect_admin'           => 1,
		'capture_admin'           => 1,
		'use_reports'             => 0,
		'log_level'               => 'error',
		// Fixed: the default on activation depends on the scheme of the home URL (since 1.4.0).
		'no-unsafe-inline_upgrade_insecure' => 1,
	);

	/**
	 * Plugin configurations: changes to BASE_OPTIONS and to the tools.
	 *
	 * @var array<string, array<string, array<string, int|string>>>
	 */
	const CONFIGS = array(
		'protect-nonce'   => array(
			'tools'   => array( 'enable_protection' => 1 ),
			'options' => array(),
		),
		'protect-sha256'  => array(
			'tools'   => array( 'enable_protection' => 1 ),
			'options' => array( 'inline_scripts_mode' => 'sha256' ),
		),
		'protect-capture' => array(
			'tools'   => array(
				'enable_protection' => 1,
				'capture_enabled'   => 1,
			),
			'options' => array(),
		),
		'test-policy'     => array(
			'tools'   => array( 'test_policy' => 1 ),
			'options' => array(),
		),
	);

	/**
	 * Families of inline scripts. %s is replaced by a variable token.
	 * The first families are whitelisted (see WHITELISTED_FAMILIES).
	 *
	 * @var array<int, string>
	 */
	const SCRIPT_FAMILIES = array(
		'var wc_add_to_cart_params = {"ajax_url":"\/wp-admin\/admin-ajax.php","wc_ajax_url":"\/?wc-ajax=%%endpoint%%","i18n_view_cart":"View cart","cart_url":"http:\/\/example.org\/cart\/","is_cart":"","cart_redirect_after_add":"no","nonce":"%s"};',
		'window._wpemojiSettings = {"baseUrl":"https:\/\/s.w.org\/images\/core\/emoji\/16.0.1\/72x72\/","ext":".png","svgUrl":"https:\/\/s.w.org\/images\/core\/emoji\/16.0.1\/svg\/","svgExt":".svg","source":{"concatemoji":"http:\/\/example.org\/wp-includes\/js\/wp-emoji-release.min.js?ver=%s"}};',
		'window.dataLayer = window.dataLayer || [];function gtag(){dataLayer.push(arguments);}gtag("js", new Date());gtag("config", "G-%s", {"anonymize_ip": true});',
		'wp.i18n.setLocaleData( { "text direction\u0004ltr": [ "ltr" ] }, "%s" );',
		'var elementorFrontendConfig = {"environmentMode":{"edit":false,"wpPreview":false,"isScriptDebug":false},"i18n":{"shareOnFacebook":"Share on Facebook","shareOnTwitter":"Share on Twitter","pinIt":"Pin it","download":"Download"},"is_rtl":false,"breakpoints":{"xs":0,"sm":480,"md":768,"lg":1025},"version":"3.%s","urls":{"assets":"http:\/\/example.org\/wp-content\/plugins\/elementor\/assets\/"}};',
		'document.documentElement.className = document.documentElement.className.replace( "no-js", "js" ); var nunilBenchToken = "%s";',
		'var wpcf7 = {"api":{"root":"http:\/\/example.org\/wp-json\/","namespace":"contact-form-7\/v1"},"cached":"%s"};',
		'jQuery(function($){ $(".slider-%s").slick({dots:true,infinite:true,speed:300,slidesToShow:1,adaptiveHeight:true}); });',
		'(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer","GTM-%s");',
		'var astra = {"break_point":"921","isRtl":"","is_scroll_to_id":"","is_scroll_to_top":"","is_header_footer_builder_active":"1","responsive_cart_click":"flyout","revision":"%s"};',
	);

	/**
	 * Families of internal stylesheets (<style> elements).
	 *
	 * @var array<int, string>
	 */
	const STYLE_FAMILIES = array(
		':root{--wp--preset--color--black:#000000;--wp--preset--color--white:#ffffff;--wp--preset--font-size--small:13px;--wp--preset--font-size--medium:20px;--nunil-token:%s;}',
		'img.wp-smiley, img.emoji { display: inline !important; border: none !important; box-shadow: none !important; height: 1em !important; width: 1em !important; margin: 0 0.07em !important; vertical-align: -0.1em !important; background: none !important; padding: 0 !important; } /* %s */',
		'.elementor-kit-%s{--e-global-color-primary:#6EC1E4;--e-global-color-secondary:#54595F;--e-global-color-text:#7A7A7A;--e-global-color-accent:#61CE70;}',
		'body.custom-background { background-color: #%s; }',
		'.wp-container-core-group-is-layout-%s{flex-wrap:nowrap;justify-content:space-between;}',
	);

	/**
	 * Families of event handlers.
	 *
	 * @var array<int, string>
	 */
	const EVENT_FAMILIES = array(
		'return confirm("Do you really want to delete the item %s?");',
		'document.getElementById("panel-%s").classList.toggle("open");',
		'this.style.display="none"; window.nunilBench = "%s";',
		'ga("send", "event", "button", "click", "%s");',
	);

	/**
	 * Style attributes that appear many times in a page.
	 *
	 * @var array<int, string>
	 */
	const COMMON_STYLES = array(
		'display:none',
		'display: none;',
		'width:100%',
		'text-align:center',
		'clear:both',
		'margin-top:0',
	);

	/**
	 * Indexes of the whitelisted families (scripts, styles and events).
	 *
	 * @var array<int, int>
	 */
	const WHITELISTED_FAMILIES = array( 0, 1, 2, 3, 5, 6 );

	/**
	 * Elements used for style attributes.
	 *
	 * @var array<int, string>
	 */
	const STYLE_TAGS = array( 'div', 'span', 'p' );

	/**
	 * Returns a variable token.
	 *
	 * @return string
	 */
	private static function token() {
		return dechex( mt_rand( 0x100000, 0xffffff ) ) . dechex( mt_rand( 0x1000, 0xffff ) );
	}

	/**
	 * Returns a style attribute that is not common.
	 *
	 * @return string
	 */
	private static function random_style() {
		return 'width:' . mt_rand( 10, 900 ) . 'px;margin-left:' . mt_rand( 0, 40 ) . 'px';
	}

	/**
	 * Returns a script that does not belong to any family.
	 *
	 * @return string
	 */
	private static function unknown_script() {
		return 'var nunil_unknown_' . self::token() . ' = ' . mt_rand( 1, 99999 ) . '; console.log(nunil_unknown_' . self::token() . ');';
	}

	/**
	 * Format of the rows cached on disk: 2 since normalized_sha256 (DB version 1.2).
	 *
	 * @var int
	 */
	const ROWS_FORMAT = 2;

	/**
	 * Builds the rows of the database.
	 *
	 * Rows are cached on disk (tests/benchmark/cache, ignored by git), because Nilsimsa digests are slow to compute.
	 * The name of the file has ROWS_FORMAT: a cache written before a change of the columns is not read.
	 *
	 * @param int $size Number of rows of the inline_scripts table; event_handlers gets half of them.
	 * @return array{inline: array<int, array<string, mixed>>, events: array<int, array<string, mixed>>, externals: array<int, array<string, mixed>>}
	 */
	public static function db_rows( $size ) {
		$cache_file = __DIR__ . '/cache/db-rows-' . intval( $size ) . '-v' . self::ROWS_FORMAT . '.json';
		if ( is_readable( $cache_file ) ) {
			$rows = json_decode( (string) file_get_contents( $cache_file ), true );
			if ( is_array( $rows ) ) {
				return $rows;
			}
		}

		mt_srand( self::SEED + $size );
		$rows = array(
			'inline'    => array(),
			'events'    => array(),
			'externals' => array(),
		);

		// Style attributes: the common ones are whitelisted.
		foreach ( self::COMMON_STYLES as $style ) {
			foreach ( self::STYLE_TAGS as $tag ) {
				$rows['inline'][] = self::inline_row( 'style-src', $tag, $style, 'Cl_attr_common', 1 );
			}
		}

		$n_inline = $size - count( $rows['inline'] );
		for ( $i = 0; $i < $n_inline; $i++ ) {
			$kind = $i % 10;
			if ( 9 === $kind ) {
				// 10%: noise.
				$rows['inline'][] = self::inline_row( 'script-src', 'script', self::unknown_script(), 'Unclustered', 0 );
			} elseif ( $kind < 6 ) {
				$family           = mt_rand( 0, count( self::SCRIPT_FAMILIES ) - 1 );
				$rows['inline'][] = self::inline_row(
					'script-src',
					'script',
					sprintf( self::SCRIPT_FAMILIES[ $family ], self::token() ),
					'Cl_script_' . $family,
					in_array( $family, self::WHITELISTED_FAMILIES, true ) ? 1 : 0
				);
			} elseif ( $kind < 8 ) {
				$family           = mt_rand( 0, count( self::STYLE_FAMILIES ) - 1 );
				$rows['inline'][] = self::inline_row(
					'style-src',
					'style',
					sprintf( self::STYLE_FAMILIES[ $family ], self::token() ),
					'Cl_style_' . $family,
					in_array( $family, self::WHITELISTED_FAMILIES, true ) ? 1 : 0
				);
			} else {
				$tag              = self::STYLE_TAGS[ mt_rand( 0, count( self::STYLE_TAGS ) - 1 ) ];
				$rows['inline'][] = self::inline_row( 'style-src', $tag, self::random_style(), 'Unclustered', 0 );
			}
		}

		$n_events = intdiv( $size, 2 );
		for ( $i = 0; $i < $n_events; $i++ ) {
			$family           = mt_rand( 0, count( self::EVENT_FAMILIES ) - 1 );
			$script           = sprintf( self::EVENT_FAMILIES[ $family ], self::token() );
			$rows['events'][] = array(
				'tagname'         => 'button',
				'tagid'           => 'btn-' . $i,
				'event_attribute' => 'onclick',
				'script'          => $script,
				'sha256'          => \NUNIL\Nunil_Capture::calculate_hash( 'sha256', $script, true ),
				'sha384'          => \NUNIL\Nunil_Capture::calculate_hash( 'sha384', $script, true ),
				'sha512'          => \NUNIL\Nunil_Capture::calculate_hash( 'sha512', $script, true ),
				'nilsimsa'        => ( new \Beager\Nilsimsa( $script ) )->hexDigest(),
				'normalized_sha256' => \NUNIL\Nunil_Lib_Db::normalized_hash( $script, true ),
				'clustername'     => 'Cl_event_' . $family,
				'whitelist'       => in_array( $family, self::WHITELISTED_FAMILIES, true ) ? 1 : 0,
			);
		}

		// External resources: the first 70% of each page are whitelisted.
		$n_ext = self::PAGES['large']['externals'];
		for ( $i = 0; $i < $n_ext; $i++ ) {
			list( $directive, $tagname, $url ) = self::external( $i );
			$rows['externals'][]                = array(
				'directive'  => $directive,
				'tagname'    => $tagname,
				'src_attrib' => $url,
				'sha256'     => base64_encode( hash( 'sha256', $url, true ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'sha384'     => base64_encode( hash( 'sha384', $url, true ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'sha512'     => base64_encode( hash( 'sha512', $url, true ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'whitelist'  => ( $i % 10 ) < 7 ? 1 : 0,
			);
		}

		if ( ! is_dir( dirname( $cache_file ) ) ) {
			mkdir( dirname( $cache_file ), 0777, true );
		}
		file_put_contents( $cache_file, (string) wp_json_encode( $rows ) );
		return $rows;
	}

	/**
	 * Builds a row of the inline_scripts table.
	 *
	 * @param string $directive   The directive.
	 * @param string $tagname     The tag name.
	 * @param string $content     The content.
	 * @param string $clustername The cluster.
	 * @param int    $whitelist   1 if whitelisted.
	 * @return array<string, mixed>
	 */
	private static function inline_row( $directive, $tagname, $content, $clustername, $whitelist ) {
		$utf8 = ( 'script' === $tagname || 'style' === $tagname );
		return array(
			'directive'   => $directive,
			'tagname'     => $tagname,
			'script'      => $content,
			'sha256'      => \NUNIL\Nunil_Capture::calculate_hash( 'sha256', $content, $utf8 ),
			'sha384'      => \NUNIL\Nunil_Capture::calculate_hash( 'sha384', $content, $utf8 ),
			'sha512'      => \NUNIL\Nunil_Capture::calculate_hash( 'sha512', $content, $utf8 ),
			'nilsimsa'    => ( new \Beager\Nilsimsa( $content ) )->hexDigest(),
			'normalized_sha256' => \NUNIL\Nunil_Lib_Db::normalized_hash( $content, $utf8 ),
			'clustername' => $clustername,
			'whitelist'   => $whitelist,
			'sticky'      => 0,
		);
	}

	/**
	 * Returns the i-th external resource.
	 *
	 * @param int $i Index.
	 * @return array{0: string, 1: string, 2: string} Directive, tag name and absolute URL.
	 */
	private static function external( $i ) {
		switch ( $i % 3 ) {
			case 0:
				return array( 'script-src', 'script', 'http://example.org/wp-content/plugins/bench/js/script-' . $i . '.js?ver=1.0' );
			case 1:
				return array( 'style-src', 'link', 'http://example.org/wp-content/plugins/bench/css/style-' . $i . '.css?ver=1.0' );
			default:
				return array( 'img-src', 'img', 'http://example.org/wp-content/uploads/2026/12/image-' . $i . '.jpg' );
		}
	}

	/**
	 * Empties the plugin tables and inserts the rows of the fixture.
	 *
	 * @param int $size Number of rows of the inline_scripts table.
	 * @return void
	 */
	public static function seed_db( $size ) {
		global $wpdb;
		$rows = self::db_rows( $size );
		/*
		 * DELETE, not TRUNCATE: TRUNCATE causes an implicit commit (also on temporary tables),
		 * that would make permanent the changes made by a test before this point, such as the
		 * options set by configure(), and they would be seen by the tests that follow.
		 */
		foreach ( array( 'inline_scripts', 'event_handlers', 'external_scripts', 'occurences', 'logs' ) as $table ) {
			$wpdb->query( 'DELETE FROM `' . esc_sql( $wpdb->prefix . 'nunil_' . $table ) . '`' ); // phpcs:ignore WordPress.DB
		}
		self::bulk_insert( $wpdb->prefix . 'nunil_inline_scripts', $rows['inline'] );
		self::bulk_insert( $wpdb->prefix . 'nunil_event_handlers', $rows['events'] );
		self::bulk_insert( $wpdb->prefix . 'nunil_external_scripts', $rows['externals'] );
		wp_cache_flush();
		\NUNIL\Nunil_Lib_Utils::set_last_modified( 'inline_scripts' );
		\NUNIL\Nunil_Lib_Utils::set_last_modified( 'event_handlers' );
		\NUNIL\Nunil_Lib_Utils::set_last_modified( 'external_scripts' );
	}

	/**
	 * Inserts rows with multi-row INSERT statements.
	 *
	 * @param string                           $table Table name, with prefix.
	 * @param array<int, array<string, mixed>> $rows  Rows; all rows have the same keys.
	 * @return void
	 */
	private static function bulk_insert( $table, $rows ) {
		global $wpdb;
		if ( empty( $rows ) ) {
			return;
		}
		$columns = array_keys( $rows[0] );
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $row ) {
				$escaped = array();
				foreach ( $columns as $column ) {
					if ( null === $row[ $column ] ) {
						$escaped[] = 'NULL';
					} else {
						$escaped[] = is_int( $row[ $column ] ) ? (string) $row[ $column ] : "'" . esc_sql( (string) $row[ $column ] ) . "'";
					}
				}
				$values[] = '(' . implode( ',', $escaped ) . ')';
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( "INSERT INTO `$table` (`" . implode( '`,`', $columns ) . '`) VALUES ' . implode( ',', $values ) );
		}
	}

	/**
	 * Builds a page.
	 *
	 * The contents are taken from the database rows of the same size, so that the page has:
	 * - contents equal to rows in the database (exact match by hash);
	 * - new variants of the families (match by cluster, if the family is whitelisted);
	 * - contents that are not in the database.
	 *
	 * @param string $name    One of the keys of PAGES.
	 * @param int    $db_size Size of the database the page is built for.
	 * @return string
	 */
	public static function page( $name, $db_size ) {
		$p    = self::PAGES[ $name ];
		$rows = self::db_rows( $db_size );
		mt_srand( self::SEED + crc32( $name ) + $db_size );

		$scripts = array_values(
			array_filter(
				$rows['inline'],
				function ( $r ) {
					return 'script' === $r['tagname'];
				}
			)
		);
		$styles  = array_values(
			array_filter(
				$rows['inline'],
				function ( $r ) {
					return 'style' === $r['tagname'];
				}
			)
		);

		$head = '';
		$body = '';

		// External resources.
		for ( $i = 0; $i < $p['externals']; $i++ ) {
			list( $directive, $tagname, $url ) = self::external( $i );
			switch ( $tagname ) {
				case 'script':
					$head .= '<script src="' . esc_url( $url ) . '" id="bench-js-' . $i . '"></script>' . "\n";
					break;
				case 'link':
					$head .= '<link rel="stylesheet" href="' . esc_url( $url ) . '" id="bench-css-' . $i . '" media="all">' . "\n";
					break;
				default:
					$body .= '<img src="' . esc_url( $url ) . '" alt="" width="10" height="10">' . "\n";
			}
		}

		// Inline scripts and internal stylesheets.
		for ( $i = 0; $i < $p['inline']; $i++ ) {
			$kind = $i % 10;
			if ( $kind < 4 ) {
				$content = $scripts[ mt_rand( 0, count( $scripts ) - 1 ) ]['script'];
			} elseif ( $kind < 7 ) {
				$family  = self::WHITELISTED_FAMILIES[ mt_rand( 0, count( self::WHITELISTED_FAMILIES ) - 1 ) ];
				$content = sprintf( self::SCRIPT_FAMILIES[ $family ], self::token() );
			} elseif ( $kind < 9 ) {
				$content = sprintf( self::SCRIPT_FAMILIES[ mt_rand( 0, count( self::SCRIPT_FAMILIES ) - 1 ) ], self::token() );
			} else {
				$content = self::unknown_script();
			}
			$body .= '<script>' . $content . '</script>' . "\n";

			if ( 0 === $i % 2 ) {
				if ( $kind < 5 && count( $styles ) > 0 ) {
					$css = $styles[ mt_rand( 0, count( $styles ) - 1 ) ]['script'];
				} else {
					$css = sprintf( self::STYLE_FAMILIES[ mt_rand( 0, count( self::STYLE_FAMILIES ) - 1 ) ], self::token() );
				}
				$head .= '<style>' . $css . '</style>' . "\n";
			}
		}

		// Event handlers.
		$events = $rows['events'];
		for ( $i = 0; $i < $p['events']; $i++ ) {
			if ( $i % 2 === 0 && count( $events ) > 0 ) {
				$row = $events[ mt_rand( 0, count( $events ) - 1 ) ];
				$id  = $row['tagid'];
				$js  = $row['script'];
			} else {
				$id = 'btn-new-' . $i;
				$js = sprintf( self::EVENT_FAMILIES[ mt_rand( 0, count( self::EVENT_FAMILIES ) - 1 ) ], self::token() );
			}
			$body .= '<button type="button" id="' . esc_attr( $id ) . '" onclick="' . esc_attr( $js ) . '">Button ' . $i . '</button>' . "\n";
		}

		// Style attributes: 60% common (and repeated), 40% unique.
		for ( $i = 0; $i < $p['styles']; $i++ ) {
			$tag   = self::STYLE_TAGS[ $i % count( self::STYLE_TAGS ) ];
			$style = ( $i % 10 ) < 6 ? self::COMMON_STYLES[ mt_rand( 0, count( self::COMMON_STYLES ) - 1 ) ] : self::random_style();
			$body .= '<' . $tag . ' style="' . esc_attr( $style ) . '">Item ' . $i . '</' . $tag . '>' . "\n";
		}

		return "<!DOCTYPE html>\n<html lang=\"en-US\">\n<head>\n<meta charset=\"UTF-8\">\n<title>Benchmark " . $name . "</title>\n"
			. $head . "</head>\n<body class=\"home\">\n" . $body . "</body>\n</html>\n";
	}

	/**
	 * Returns the HTML of a named fixture: a generated page or a file in tests/test-Nunil_Capture.
	 *
	 * @param string $name    'index_1' or one of the keys of PAGES.
	 * @param int    $db_size Size of the database.
	 * @return string
	 */
	public static function html( $name, $db_size ) {
		if ( 'index_1' === $name ) {
			return (string) file_get_contents( dirname( __DIR__ ) . '/test-Nunil_Capture/index_1.html' );
		}
		return self::page( $name, $db_size );
	}

	/**
	 * Applies a configuration: current options, BASE_OPTIONS and the changes of the configuration.
	 *
	 * @param string $config One of the keys of CONFIGS.
	 * @return void
	 */
	public static function configure( $config ) {
		$tools = array(
			'capture_enabled'   => 0,
			'test_policy'       => 0,
			'enable_protection' => 0,
		);
		update_option( 'no-unsafe-inline-tools', array_merge( $tools, self::CONFIGS[ $config ]['tools'] ) );

		$options = array_merge( (array) get_option( 'no-unsafe-inline' ), self::BASE_OPTIONS );
		update_option( 'no-unsafe-inline', array_merge( $options, self::CONFIGS[ $config ]['options'] ) );
	}
}
