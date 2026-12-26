<?php
/**
 * Detection of page caches
 *
 * A page cache serves the same HTML to many requests. With nonces, the HTML keeps the
 * nonces of the request that created it: they no longer match the policy header sent
 * with a new response, or, if the header is cached too, every visitor receives the same
 * nonce, which can then be known in advance. Hashes do not depend on the request.
 *
 * Many page caches keep only the HTML: the cached page is served without the headers
 * sent by WordPress, so without the policy header. With hashes, the policy is also put
 * in the page with <meta http-equiv>, so that it is cached with the page.
 *
 * @package No_Unsafe_Inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.4.0
 */

namespace NUNIL;

use NUNIL\Nunil_Lib_Utils as Utils;

/**
 * Detection of page caches
 *
 * @package No_Unsafe_Inline
 * @since   1.4.0
 */
class Nunil_Page_Cache {

	/**
	 * Directories of plugins that make (or can make) a page cache, with their names
	 *
	 * Some of them have page cache as an option, which cannot be checked from here.
	 *
	 * @var array<string, string>
	 */
	const PLUGINS = array(
		'breeze'                   => 'Breeze',
		'cache-enabler'            => 'Cache Enabler',
		'comet-cache'              => 'Comet Cache',
		'flying-press'             => 'FlyingPress',
		'hummingbird-performance'  => 'Hummingbird',
		'litespeed-cache'          => 'LiteSpeed Cache',
		'nitropack'                => 'NitroPack',
		'powered-cache'            => 'Powered Cache',
		'sg-cachepress'            => 'SiteGround Speed Optimizer',
		'swift-performance-lite'   => 'Swift Performance',
		'w3-total-cache'           => 'W3 Total Cache',
		'wp-cloudflare-page-cache' => 'Super Page Cache',
		'wp-fastest-cache'         => 'WP Fastest Cache',
		'wp-optimize'              => 'WP-Optimize',
		'wp-rocket'                => 'WP Rocket',
		'wp-super-cache'           => 'WP Super Cache',
	);

	/**
	 * The page caches found
	 *
	 * Active plugins of the list (also network active), the advanced-cache.php drop-in
	 * with WP_CACHE, and the hosts with their own page cache (WP Engine, Kinsta, Pantheon).
	 *
	 * @return array<int, string> Names of the caches found.
	 */
	public static function detect() {
		$found = array();

		foreach ( self::active_plugin_dirs() as $dir ) {
			if ( isset( self::PLUGINS[ $dir ] ) ) {
				$found[] = self::PLUGINS[ $dir ];
			}
		}

		if ( defined( 'WP_CACHE' ) && WP_CACHE && file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ) {
			$found[] = 'advanced-cache.php';
		}

		if ( class_exists( 'WpeCommon' ) ) {
			$found[] = 'WP Engine';
		}
		if ( defined( 'KINSTAMU_VERSION' ) ) {
			$found[] = 'Kinsta';
		}
		if ( isset( $_ENV['PANTHEON_ENVIRONMENT'] ) || false !== getenv( 'PANTHEON_ENVIRONMENT' ) ) {
			$found[] = 'Pantheon';
		}

		/**
		 * Filters the page caches found.
		 *
		 * Add a cache that is not detected (for example of the server or of a CDN), or
		 * remove one that does not cache the pages protected by the plugin.
		 *
		 * @since 1.4.0
		 * @param array<int, string> $found Names of the caches found.
		 */
		$filtered = apply_filters( 'no_unsafe_inline_page_caches', array_values( array_unique( $found ) ) );
		// A callback may return something else than an array of strings.
		$filtered = (array) $filtered;
		return array_values( array_map( array( Nunil_Lib_Utils::class, 'safe_strval' ), $filtered ) );
	}

	/**
	 * The directories of the active plugins, also network active
	 *
	 * @return array<int, string>
	 */
	private static function active_plugin_dirs() {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$dirs = array();
		foreach ( $plugins as $plugin ) {
			$dirs[] = dirname( Nunil_Lib_Utils::safe_strval( $plugin ) );
		}
		return $dirs;
	}

	/**
	 * Optimization plugins that delay the scripts in a way that the policy blocks
	 *
	 * LiteSpeed Cache with "Load JS Deferred" set to "Delayed" (option optm-js_defer = 2)
	 * changes the type of the scripts to litespeed/javascript and, at the first
	 * interaction of the visitor, its inline loader creates them again: the inline
	 * scripts as blob: URLs, which no hash or nonce allows. The plugin sees the delayed
	 * scripts as data blocks: no hash, no integrity attribute. Allowing blob: or
	 * 'strict-dynamic' is not a solution: the loader runs any script of that type found
	 * in the page, also an injected one.
	 *
	 * @return array<int, string> Names of the plugins found.
	 */
	public static function script_delayers() {
		$found = array();
		if ( in_array( 'litespeed-cache', self::active_plugin_dirs(), true ) ) {
			$defer = get_option( 'litespeed.conf.optm-js_defer', false );
			if ( false === $defer && is_multisite() ) {
				$defer = get_site_option( 'litespeed.conf.optm-js_defer', false );
			}
			if ( 2 === Nunil_Lib_Utils::safe_intval( $defer ) ) {
				$found[] = 'LiteSpeed Cache';
			}
		}

		/**
		 * Filters the optimization plugins found that delay the scripts in a way that the policy blocks.
		 *
		 * @since 1.4.0
		 * @param array<int, string> $found Names of the plugins found.
		 */
		$filtered = (array) apply_filters( 'no_unsafe_inline_script_delayers', $found );
		return array_values( array_map( array( Nunil_Lib_Utils::class, 'safe_strval' ), $filtered ) );
	}

	/**
	 * Filters of page caches that pass the final HTML just before storing it
	 *
	 * The plugin processes the page on these filters, while the mu-plugin flushes
	 * the output buffers on shutdown: a cache that stores the page in the callback
	 * of its own output buffer (opened after the one of the mu-plugin) would store
	 * it before the plugin has processed it. Each filter has to receive and return
	 * the HTML of the page, after all the changes of the cache (minification,
	 * lazy loading, CDN) and before storing it.
	 *
	 * Caches that open their output buffer in advanced-cache.php (Breeze, Cache
	 * Enabler, Comet Cache, Powered Cache, Super Page Cache) open it before the
	 * mu-plugin, and caches of the web server (LiteSpeed Cache) store the response
	 * after it: they receive the page already processed and need no filter. WP Super
	 * Cache opens it later, in wp_cache_postload(), which WordPress calls after loading
	 * the plugins. A cache that serves its copies from PHP while the plugins are loaded
	 * (WP Fastest Cache without its rewrite rules) stops before plugins_loaded, when the
	 * mu-plugin has not yet hooked on shutdown: the copy is sent as it was stored.
	 *
	 * SiteGround Speed Optimizer (File-Based Caching) stores the page in the callback
	 * of its buffer, closed on shutdown before the mu-plugin, without a filter on the
	 * HTML: its copies have no policy.
	 *
	 * A cache can apply the same filter also elsewhere: then the plugin processes
	 * the page only when the second argument is the one of processing_context().
	 *
	 * @return array<string, string> Name of the filter => name of the cache.
	 */
	public static function processing_hooks() {
		$hooks = array(
			// Generic_Plugin::ob_callback(), applied just before the page cache.
			'w3tc_processed_content'      => 'W3 Total Cache',
			// Page_Cache::cache_request(), applied to the page with the comments of Hummingbird, just before storing it.
			'wphb_cache_content'          => 'Hummingbird',
			// WpFastestCacheCreateCache::callback(), applied with 'cache' just before storing the page.
			'wpfc_buffer_callback_filter' => 'WP Fastest Cache',
			// wpo_cache(), applied just before storing the page, after the optimizations of WPO_Page_Optimizer::optimize().
			'wpo_pre_cache_buffer'        => 'WP-Optimize',
			// wp_cache_get_ob(), applied just before writing the page to the cache files.
			'wpsupercache_buffer'         => 'WP Super Cache',
		);
		/**
		 * Filters the filters of page caches on which the plugin processes the page.
		 *
		 * Add the filter of a page cache that passes the final HTML of the page
		 * just before storing it, after all its other changes. Add it before the
		 * init action (for example in a mu-plugin).
		 *
		 * @since 1.4.0
		 * @param mixed $hooks Name of the filter => name of the cache (array<string, string>).
		 */
		$filtered = apply_filters( 'no_unsafe_inline_processing_hooks', $hooks );
		$result   = array();
		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $hook => $cache ) {
				if ( is_string( $hook ) && '' !== $hook ) {
					$result[ $hook ] = Utils::safe_strval( $cache );
				}
			}
		}
		return $result;
	}

	/**
	 * Second argument of a filter of processing_hooks() when the page has to be processed
	 *
	 * WP Fastest Cache applies wpfc_buffer_callback_filter to the page before its
	 * optimizations ('html'), just before storing it ('cache') and to the minified
	 * files ('css', 'js'): the page is processed only on the second call.
	 *
	 * @param string $hook Name of the filter.
	 * @return string|null The value of the second argument, null if the filter has none.
	 */
	public static function processing_context( $hook ) {
		$contexts = array(
			'wpfc_buffer_callback_filter' => 'cache',
		);
		return isset( $contexts[ $hook ] ) ? $contexts[ $hook ] : null;
	}

	/**
	 * True if the policy has to be put also in the page, with <meta http-equiv>
	 *
	 * When a page cache is found and nonces are not used: a nonce in a cached page would be
	 * the same for every visitor. The <meta> does not support report-uri, report-to,
	 * frame-ancestors and sandbox, and cannot deliver a report-only policy: the pages
	 * served by the cache without the header have a policy without them.
	 *
	 * @param array<mixed> $options The options of the plugin.
	 * @return bool
	 */
	public static function needs_meta( $options ) {
		$needed = ! self::uses_nonces( $options ) && array() !== self::detect();
		/**
		 * Filters whether the policy is also put in the page with <meta http-equiv>.
		 *
		 * Return false if the page cache keeps the headers of the page, true to put the
		 * policy in the page also when no page cache is detected. With nonces the <meta>
		 * is not added anyway.
		 *
		 * @since 1.4.0
		 * @param bool         $needed  True with a page cache and without nonces.
		 * @param array<mixed> $options The options of the plugin.
		 */
		return ! self::uses_nonces( $options ) && true === apply_filters( 'no_unsafe_inline_csp_meta_for_page_cache', $needed, $options );
	}

	/**
	 * The options with hashes instead of nonces
	 *
	 * Inline scripts and styles: sha256 (an inline mode with hashes is kept); external
	 * scripts: hash (sanitize_options() enables Subresource Integrity); external styles:
	 * none, allowed by their host (CSP3 has no hashes for external stylesheets). Since 1.4.0
	 * only for the public pages: the admin area keeps nonces (option admin_nonces).
	 *
	 * @param array<mixed> $options The options of the plugin.
	 * @return array<mixed>
	 */
	public static function hash_mode_options( $options ) {
		if ( ! isset( $options['inline_scripts_mode'] ) || ! in_array( $options['inline_scripts_mode'], array( 'sha256', 'sha384', 'sha512' ), true ) ) {
			$options['inline_scripts_mode'] = 'sha256';
		}
		$options['script-src_mode'] = 'hash';
		$options['style-src_mode']  = 'none';
		$options['admin_nonces']    = 1;
		return $options;
	}

	/**
	 * The algorithms of the integrity attribute with script-src_mode = hash
	 *
	 * The ones chosen in the options, sha256 if none (as sanitize_options() does).
	 *
	 * @param array<mixed> $options The options of the plugin.
	 * @return array<string>
	 */
	public static function sri_algorithms( $options ) {
		$algos = array();
		foreach ( array( 'sha256', 'sha384', 'sha512' ) as $algo ) {
			if ( isset( $options[ 'sri_' . $algo ] ) && 1 === Utils::safe_intval( $options[ 'sri_' . $algo ] ) ) {
				$algos[] = $algo;
			}
		}
		return array() === $algos ? array( 'sha256' ) : $algos;
	}

	/**
	 * Whitelisted external scripts that hashes would block, because they have no hash
	 *
	 * @param array<mixed> $options The options of the plugin.
	 * @return array<array{ID: int, src_attrib: string}>
	 */
	public static function scripts_without_hash( $options ) {
		return Nunil_Lib_Db::get_whitelisted_scripts_without_hash( self::sri_algorithms( $options ) );
	}

	/**
	 * True if the options use nonces
	 *
	 * Nonces are used for inline scripts and styles (inline_scripts_mode) and for external
	 * scripts and styles (script-src_mode, style-src_mode).
	 *
	 * @param array<mixed> $options The options of the plugin.
	 * @return bool
	 */
	public static function uses_nonces( $options ) {
		foreach ( array( 'inline_scripts_mode', 'script-src_mode', 'style-src_mode' ) as $key ) {
			if ( isset( $options[ $key ] ) && 'nonce' === $options[ $key ] ) {
				return true;
			}
		}
		return false;
	}
}
