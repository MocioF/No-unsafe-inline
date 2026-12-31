<?php
/**
 * Base src Rules
 *
 * Class used to create "base" rules for external scripts in db.
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use League\Uri\UriString;
use NUNIL\Nunil_Lib_Utils as Utils;

/**
 * Class with methods used to create base -src rules for external content
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Base_Src_Rules {

	/**
	 * The CPS -src directives.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var list<array<array-key, string>> An ARRAY_N of strings of managed CSP -src directives.
	 */
	private $directives;

	/**
	 * The class constructor.
	 *
	 * Set directives.
	 * Calls the WP-List child class to print the table.
	 *
	 * @since    1.0.0
	 * @throws \NUNIL\Nunil_Exception The directives var is not an array.
	 */
	public function __construct() {
		$cache_key   = 'external_scripts_directives';
		$cache_group = 'no-unsafe-inline';
		$expire_secs = 10;

		$directives = wp_cache_get( $cache_key, $cache_group );
		if ( false === $directives ) {
			$directives = Nunil_Lib_Db::get_directive_in_ext();

			wp_cache_set( $cache_key, $directives, $cache_group, $expire_secs );
		}
		if ( is_array( $directives ) && array_is_list( $directives ) ) {
			$this->directives = $directives;
		} else {
			$message = __( 'Error retriving base src rules: $directives should be an array', 'no-unsafe-inline' );
			throw new Nunil_Exception( esc_html( $message ), 3004, 3 );
		}
	}

	/**
	 * A source seen in public pages (pages of a suggestion)
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const PAGES_PUBLIC = 1;

	/**
	 * A source seen in admin pages (pages of a suggestion)
	 *
	 * Also the documents created by scripts (blob:), as the previews of the block editor:
	 * the browsers report them without the page that created them.
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const PAGES_ADMIN = 2;

	/**
	 * Returns an array of ARRAY_A with keys: [ID] [directive] [source] [pages]
	 *
	 * The key pages tells where the rows of the source were seen (column pages of the
	 * external resources): PAGES_PUBLIC, PAGES_ADMIN, both (bits), or 0 when not recorded.
	 *
	 * @since 1.0.0
	 * @since 1.4.0 Key pages.
	 * @access public
	 *
	 * @return array<array{ID: int, directive: string, source: string, pages: int}>
	 */
	public function get_db_entries() {
		$results = array();
		$id      = 1;
		foreach ( $this->directives as $directive ) {
			$ext_scripts = $this->get_db_entry( $directive[0] );
			$schemes     = array();
			$hosts       = array();
			foreach ( null === $ext_scripts ? array() : $ext_scripts as $script ) {
				$parsed = $this->parse_db_entry( array( $script ) );
				$pages  = intval( $script->pages ?? 0 );
				foreach ( $this->get_scheme_source( $parsed ) as $scheme ) {
					$schemes[ $scheme ] = ( $schemes[ $scheme ] ?? 0 ) | $pages;
				}
				foreach ( $this->get_host_source( $parsed ) as $host ) {
					$hosts[ $host ] = ( $hosts[ $host ] ?? 0 ) | $pages;
				}
			}
			ksort( $schemes, SORT_STRING );
			ksort( $hosts, SORT_STRING );

			foreach ( array( $schemes, $hosts ) as $sources ) {
				foreach ( $sources as $source => $pages ) {
					$results[] = array(
						'ID'        => $id,
						'directive' => strval( $directive[0] ),
						'source'    => strval( $source ),
						'pages'     => $pages,
					);
					++$id;
				}
			}
		}
		return $results;
	}


	/**
	 * Get all db's entries for a CSP -src directive for external content.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @param string $directive The CPS -src directive.
	 *
	 * @return array<\stdClass>|null Array of OBJECT returned by wpdb::get_results
	 */
	private function get_db_entry( $directive ) {
		$cache_key   = 'external_scripts_src-attr_' . $directive;
		$cache_group = 'no-unsafe-inline';
		$expire_secs = 10;

		$ext_scripts = wp_cache_get( $cache_key, $cache_group );
		if ( false === $ext_scripts ) {
			$ext_scripts = Nunil_Lib_Db::get_attrs_for_dir_in_ext( $directive );

			wp_cache_set( $cache_key, $ext_scripts, $cache_group, $expire_secs );
		}
		if ( is_array( $ext_scripts ) && Utils::is_list_of_std_class( $ext_scripts ) ) {
			// phpcs:ignore Generic.Commenting.DocComment.MissingShort
			/** @var list<\stdClass> $ext_scripts */
			return $ext_scripts;
		} else {
			return null;
		}
	}


	/**
	 * Return an array of parsed URI.
	 *
	 * @since    1.0.0
	 * @access   private
	 *
	 * @param array<\stdClass>|null $ext_scripts Array of OBJECT returned by wpdb::get_results .
	 * @return array<array{
	 *     scheme:?string,
	 *     user:?string,
	 *     pass:?string,
	 *     host:?string,
	 *     port:?int,
	 *     path:string,
	 *     query:?string,
	 *     fragment:?string
	 * }> Array of League\Uri\UriString::parse results.
	 */
	private function parse_db_entry( $ext_scripts ) {
		$parsed_urls = array();
		if ( ! is_null( $ext_scripts ) ) {
			foreach ( $ext_scripts as $script ) {
				$parsed_urls[] = UriString::parse( stripslashes( $script->src_attrib ) );
			}
		}
		return $parsed_urls;
	}

	/**
	 * Return an array of external host/domain in external table.
	 *
	 * @since    1.0.0
	 * @access   private
	 *
	 * @param array<array{ scheme:?string, user:?string, pass:?string, host:?string, port:?int, path:string, query:?string, fragment:?string }> $parsed_urls Array of League\Uri\UriString::parse results.
	 * @return array<string>
	 */
	private function get_host_source( $parsed_urls ) {
		$mode         = $this->get_nunil_external_host_mode_option();
		$host_sources = array();

		if ( true === is_multisite() ) {
			$local_home_url = get_bloginfo( 'url' );
		} else {
			$local_home_url = get_home_url();
		}
		$local_origin = self::origin( UriString::parse( $local_home_url ) );
		foreach ( $parsed_urls as $parsed_url ) {
			$port     = self::port_suffix( $parsed_url );
			$site_url = $parsed_url['scheme'] . '://' . $parsed_url['host'] . $port;
			$hosts    = array();

			if ( isset( $parsed_url['host'] ) && self::origin( $parsed_url ) === $local_origin ) {
				$hosts[] = '\'self\'';
			} elseif ( ! isset( $parsed_url['host'] ) ) {
				switch ( $parsed_url['path'] ) {
					case '\'unsafe-eval\'':
						$hosts[] = '\'unsafe-eval\'';
						break;
					case '\'strict-dynamic\'':
						$hosts[] = '\'strict-dynamic\'';
						break;
					case 'data':
						$hosts[] = 'data:';
						break;
					default:
						$hosts[] = '\'self\'';
				}
			} else {
				switch ( $mode ) {
					case 'host':
						$hosts[] = $parsed_url['host'] . $port;
						break;
					case 'domain':
						foreach ( $this->get_domain_sources( $parsed_url['host'] ) as $domain_source ) {
							$hosts[] = $domain_source . $port;
						}
						break;
					case 'sch-host':
						if ( isset( $parsed_url['scheme'] ) ) {
							$hosts[] = $site_url;
						} else {
							$hosts[] = $parsed_url['host'] . $port;
						}
						break;
					case 'resource':
						$hosts[] = $site_url . $parsed_url['path'];
						break;
				}
			}
			if ( empty( $hosts ) ) {
				$hosts[] = '\'self\'';
			}
			foreach ( $hosts as $host ) {
				if ( ! empty( $host ) && ! in_array( $host, $host_sources, true ) ) {
					array_push( $host_sources, $host );
				}
			}
		}
		return $host_sources;
	}


	/**
	 * Default ports of the schemes of the host sources
	 *
	 * @since 1.4.0
	 * @var array<string, int>
	 */
	const DEFAULT_PORTS = array(
		'http'  => 80,
		'https' => 443,
		'ws'    => 80,
		'wss'   => 443,
	);

	/**
	 * Returns the port of a parsed URL as it goes in a host source
	 *
	 * In CSP a host source without a port matches only the default port of the scheme:
	 * http://localhost does not allow http://localhost:8080. The port is returned with
	 * its colon when the URL has one that is not the default port of its scheme (any port,
	 * when the URL has no scheme), otherwise an empty string.
	 *
	 * @since 1.4.0
	 * @param array{ scheme:?string, user:?string, pass:?string, host:?string, port:?int, path:string, query:?string, fragment:?string } $parsed_url A League\Uri\UriString::parse result.
	 * @return string
	 */
	private static function port_suffix( $parsed_url ) {
		if ( ! isset( $parsed_url['port'] ) ) {
			return '';
		}
		$scheme = isset( $parsed_url['scheme'] ) ? strtolower( $parsed_url['scheme'] ) : '';
		if ( isset( self::DEFAULT_PORTS[ $scheme ] ) && self::DEFAULT_PORTS[ $scheme ] === $parsed_url['port'] ) {
			return '';
		}
		return ':' . $parsed_url['port'];
	}

	/**
	 * Returns the origin of a parsed URL (scheme, host and port that is not the default)
	 *
	 * Used to recognize the resources of the site ('self'): the home URL can have a path
	 * (WordPress in a subfolder) and a port.
	 *
	 * @since 1.4.0
	 * @param array{ scheme:?string, user:?string, pass:?string, host:?string, port:?int, path:string, query:?string, fragment:?string } $parsed_url A League\Uri\UriString::parse result.
	 * @return string
	 */
	private static function origin( $parsed_url ) {
		return strtolower( (string) $parsed_url['scheme'] . '://' . (string) $parsed_url['host'] ) . self::port_suffix( $parsed_url );
	}

	/**
	 * Return the host sources for the whole domain of a host
	 *
	 * The domain is the registrable domain of the host, found with the Public Suffix
	 * List: www.example.co.uk gives example.co.uk and *.example.co.uk (in CSP the
	 * wildcard does not match the domain itself). The host is returned unchanged when
	 * a domain cannot be found: IP addresses, names of one label (localhost) and hosts
	 * that are public suffixes themselves (a wildcard would allow the sites of others).
	 *
	 * @since    1.3.1
	 * @access   private
	 *
	 * @param string $host An hostname.
	 * @return array<string>
	 */
	private function get_domain_sources( $host ) {
		if ( Nunil_Public_Suffix::is_ip( $host ) ) {
			return array( $host );
		}
		$domain = Nunil_Public_Suffix::registrable_domain( $host );
		if ( null === $domain ) {
			return array( Nunil_Public_Suffix::normalize_host( $host ) );
		}
		return array( $domain, '*.' . $domain );
	}

	/**
	 * Return an array of sheme sources.
	 *
	 * @since    1.0.0
	 * @access   public
	 *
	 * @param array<array{ scheme:?string, user:?string, pass:?string, host:?string, port:?int, path:string, query:?string, fragment:?string }> $parsed_urls Array of League\Uri\UriString::parse results.
	 * @return array<string>
	 */
	public function get_scheme_source( $parsed_urls ) {
		$scheme_sources = array();
		foreach ( $parsed_urls as $parsed_url ) {
			if ( isset( $parsed_url['scheme'] ) ) {
				$scheme = $parsed_url['scheme'] . ':';
				if ( ! in_array( $scheme, $scheme_sources, true ) ) {
					array_push( $scheme_sources, $scheme );
				}
			}
		}
		return $scheme_sources;
	}

	/**
	 * Return the external_host_mode settings option.
	 *
	 * @since    1.0.0
	 * @access   private
	 *
	 * @return string
	 */
	private function get_nunil_external_host_mode_option() {
		$options = (array) get_option( 'no-unsafe-inline' );
		if ( isset( $options['external_host_mode'] ) ) {
			return Utils::safe_strval( $options['external_host_mode'] );
		} else {
			return 'sch-host';
		}
	}
}
