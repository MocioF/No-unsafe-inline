<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/public
 */

namespace NUNIL\publc; /** PHP7.4 https://www.php.net/manual/en/reserved.keywords.php */

use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Lib_Utils as Utils;


/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/public
 * @author     Giuseppe Foti <foti.giuseppe@gmail.com>
 */
class No_Unsafe_Inline_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Array of [src-directive] [hash or nonce] for whitelisted inline scripts
	 *
	 * @since 1.0.0
	 * @access private
	 * @var array<array{directive: string, source: string}> $csp_local_whitelist returned by get method.
	 */
	private $csp_local_whitelist;

	/**
	 * Capture instance used when capture is enabled
	 *
	 * @since 1.2.2
	 * @access private
	 * @var \NUNIL\Nunil_Capture The Nunil_Capture instance used.
	 */
	private $capture;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $plugin_name       The name of the plugin.
	 * @param      string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		$this->get_capture();
	}

	/**
	 * Initialize the capture instance if capture is enabled
	 *
	 * @since 1.2.2
	 * @return void
	 */
	private function get_capture() {
		$tools = (array) get_option( 'no-unsafe-inline-tools' );
		if ( array_key_exists( 'capture_enabled', $tools ) && 1 === $tools['capture_enabled'] ) {
			$this->capture = new \NUNIL\Nunil_Capture();
		}
	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 * @return void
	 */
	public function enqueue_styles(): void {
	}

	/**
	 * Returns the ID of the plugin
	 *
	 * @since 1.3.1
	 * @return string
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * Returns the version of the plugin
	 *
	 * @since 1.3.1
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Register the JavaScript for the public-facing side of the site
	 *
	 * @since    1.0.0
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$plugin->enqueue_common_scripts();
	}

	/**
	 * Check if string is json
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $mystring The string to check.
	 * @return bool
	 */
	private function is_json( $mystring ) {
		json_decode( $mystring );
		return json_last_error() === JSON_ERROR_NONE;
	}

	/**
	 * Check if string is XML
	 *
	 * @since 1.2.1
	 * @access private
	 * @param string $mystring The string to check.
	 * @return bool
	 */
	private function is_xml( $mystring ) {
		return ( 0 === strpos( $mystring, '<?xml' ) );
	}

	/**
	 * Check if string is HTML
	 *
	 * A string that is not JSON nor XML is HTML if it contains a tag.
	 *
	 * Until 1.3.x this compared wp_strip_all_tags( $mystring ) with trim( $mystring ), which
	 * strips the whole page twice for every request. The result is the same as looking for
	 * the first '<' that strip_tags() would treat as the start of a tag (a '<' not followed by
	 * whitespace) or for a NUL byte inside the trimmed string (strip_tags() removes NUL bytes):
	 * for an HTML page the search stops at the first characters.
	 *
	 * @since 1.0.2
	 * @since 1.4.0 Looks for the first tag instead of stripping all the tags.
	 * @access private
	 * @param string $mystring The string to check.
	 * @return bool
	 */
	private function is_html( $mystring ) {
		if ( $this->is_json( $mystring ) ) {
			return false;
		}
		if ( $this->is_xml( $mystring ) ) {
			return false;
		}
		return 1 === preg_match( '/<(?!\s)/', $mystring ) || false !== strpos( trim( $mystring ), "\0" );
	}

	/**
	 * Filter the final output.
	 *
	 * This is the callback of the mu-plugin filter.
	 * If enabled, captures records in database.
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $htmlsource The page generated at the end of the wp process.
	 * @return string The manipulated output if protection or test protection is enabled
	 *                the input htmlsource if it is not enabled or it is a json answer.
	 */
	public function filter_final_output( $htmlsource ) {
		if ( false === $this->is_html( $htmlsource ) ) {
			return $htmlsource;
		}
		$options = (array) get_option( 'no-unsafe-inline' );
		$tools   = (array) get_option( 'no-unsafe-inline-tools' );

		if ( 1 === $tools['capture_enabled'] &&
		( false === is_admin() || ( 1 === $options['capture_admin'] ) ) ) {
			$this->capture->load_html( $htmlsource );

			if ( class_exists( 'Fiber' ) ) {
				global $nunil_fibers;
				$capture        = $this->capture;
				$nunil_fibers[] = new \Fiber(
					function () use ( $capture, $options ) {
						$capture_tags = new \NUNIL\Nunil_Captured_Tags();
						$tags         = $capture_tags->get_captured_tags();

						$capture->capture_tags( $tags );

						if ( 0 === $options['use_unsafe-hashes'] ) {
								$capture->capture_handlers();
								$capture->capture_inline_style();
						}
					}
				);
			} else {
				$capture_tags = new \NUNIL\Nunil_Captured_Tags();
				$tags         = $capture_tags->get_captured_tags();

				$this->capture->capture_tags( $tags );

				if ( 0 === $options['use_unsafe-hashes'] ) {
					$this->capture->capture_handlers();
					$this->capture->capture_inline_style();
				}
			}
		}

		if ( 1 === $tools['test_policy'] || 1 === $tools['enable_protection'] ) {
			if ( false === is_admin() || ( 1 === $options['protect_admin'] ) ) {
				$manipulated = new \NUNIL\Nunil_Manipulate_DOM();
				$manipulated->load_html( $htmlsource );
				$this->csp_local_whitelist = $manipulated->get_local_csp();
				$html_manipulated_source   = $manipulated->get_manipulated();
				if ( false !== $html_manipulated_source ) {
					$htmlsource = $manipulated->debug_preamble . $html_manipulated_source;
				}
			}
		}
		return $htmlsource;
	}

	/**
	 * Output the CSP header
	 *
	 * The CSP header is built from base rule options, the content of
	 * csp_local_whitelist property and some settings in no-unsafe-inline
	 * option.
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $htmlsource The page generated at the end of the wp process.
	 * @return void
	 */
	public function output_csp_headers( $htmlsource ) {
		/**
		 * Policy has to be delivered only for documents (html or xml) and Workers.
		 * https://www.w3.org/TR/CSP2/#which-policy-applies
		 * https://www.w3.org/TR/CSP3/#goals
		 */
		if ( false === $this->is_html( $htmlsource ) ) {
			return;
		}
		$options = (array) get_option( 'no-unsafe-inline' );
		$tools   = (array) get_option( 'no-unsafe-inline-tools' );

		$deploy_policy = ( 1 === $tools['test_policy'] || 1 === $tools['enable_protection'] ) && ( false === is_admin() || 1 === $options['protect_admin'] );
		$do_capture    = ( 1 === $tools['capture_enabled'] && ( false === is_admin() || 1 === $options['capture_admin'] ) );

		$internal_reporting_endpoint_url  = site_url( '/wp-json/no-unsafe-inline/v1/capture-by-violation' );
		$internal_reporting_endpoint_name = 'nunil-internal-reporting-endpoint';

		global $nunil_csp_meta;

		if ( 1 === $options['use_reports']
			&& isset( $options['endpoints'] )
			&& is_array( $options['endpoints'] )
			&& ! empty( $options['endpoints'] ) ) {
				$endpoints_in_use = true;
		} else {
			$endpoints_in_use = false;
		}

		if ( $deploy_policy ) {
			$report_only = ( 1 === $tools['test_policy'] || 1 !== $tools['enable_protection'] );
			if ( $report_only ) {
				$header_csp = 'Content-Security-Policy-Report-Only: ';
			} else {
				$header_csp = 'Content-Security-Policy: ';
			}

			// The Content Security Policy directive 'upgrade-insecure-requests' is ignored when delivered in a report-only policy.
			if ( 1 === $options['no-unsafe-inline_upgrade_insecure'] && 1 !== $tools['test_policy'] ) {
				$header_csp = $header_csp . 'upgrade-insecure-requests; ';
			}
			$base_src = (array) get_option( 'no-unsafe-inline-base-rule' );

			foreach ( $base_src as $directive => $base_sources ) {
				$dir = str_replace( '_base_rule', '', $directive );
				// Directives removed from CSP3 (prefetch-src) are not emitted, whatever the options saved.
				if ( in_array( $dir, \NUNIL\includes\No_Unsafe_Inline::REMOVED_DIRECTIVES, true ) ) {
					continue;
				}
				$csp     = trim( Utils::safe_strval( $base_sources ) );
				$enabled = $dir . '_enabled';
				if ( ( 'script-src' === $dir || 'default-src' === $dir ) && 1 === $options['use_strict-dynamic'] ) {
					$csp = $csp . ' \'strict-dynamic\'';
				}
				// If in base rules is set 'none' for a directive, don't add anything to that.
				if ( '\'none\'' !== $csp ) {
					foreach ( $this->csp_local_whitelist as $local ) {
						if ( $dir === $local['directive'] ) {
							$csp = $csp . ' \'' . $local['source'] . '\'';
						}
					}
					if ( ( 1 === $tools['capture_enabled'] || true === $endpoints_in_use ) &&
					( 'script-src' === $dir || 'style-src' === $dir ) ) {
						$csp = $csp . ' \'report-sample\'';
					}
				}
				if ( 1 === $options[ $enabled ] ) { // add only rule for enabled directives.
					$header_csp = trim( $header_csp ) . ' ' . $dir . ' ' . trim( $csp ) . '; ';
				}
			}

			// trusted-types API.
			if ( 1 === $options['use_require-trusted-types-for'] ) {
				$header_csp = $header_csp . 'require-trusted-types-for \'script\'; ';
			}
			if ( 1 === $options['use_trusted-types'] ) {
				$header_csp = $header_csp . 'trusted-types ' . trim( Utils::safe_strval( $options['trusted-types'] ) ) . '; ';
			}

			// Qui creo i valori nel caso in cui devo catturare le violazioni tramite i report.
			// In questa configurazione, l'operazione avviene anche se è impostata la protezione CSP e non solo se è impostata la test policy.
			if ( $do_capture ) {

				// prepending to report-uri the internal reporting endpoint.
				$report_uri = $internal_reporting_endpoint_url;

				// adding the internal reporting endpoint to report-to.
				$report_to = $internal_reporting_endpoint_name;

				// adding the internal reporting endpoint to Reporting-Endpoints.
				$header_reporting_endpoints = $internal_reporting_endpoint_name . '="' . $internal_reporting_endpoint_url . '"';

				// adding the internal reporting endpoint to Report-To.
				$max_age                = '' !== $options['max_age'] ? $options['max_age'] : 10886400; // 3 months in seconds
				$header_report_to_array = array(
					'group'     => $internal_reporting_endpoint_name,
					'max_age'   => $max_age,
					'endpoints' => array(
						array(
							'url' => $internal_reporting_endpoint_url,
						),
					),
				);
				$header_report_to       = wp_json_encode( $header_report_to_array );
				if ( false === $header_report_to ) {
					$header_report_to = '';
					Log::warning( esc_html__( 'Report-To header could not be encoded in JSON', 'no-unsafe-inline' ) );
				}
			} else { // non è abilitata la cattura delle violazioni tramite report.
				// inizializzo le variabili per i reporting endpoints.
				$report_uri                 = '';
				$header_report_to           = '';
				$report_to                  = '';
				$header_reporting_endpoints = '';

				// Se sto utilizzando i reporting endpoints, ma non è abilitata la cattura delle violazioni tramite report.
				if ( $endpoints_in_use ) {
					if ( 1 === $options['use_report-uri'] ) {
						foreach ( $options['endpoints'] as $endpoint ) {
							if ( is_array( $endpoint ) && array_key_exists( 'url', $endpoint ) ) {
								$report_uri = $report_uri . Utils::safe_strval( $endpoint['url'] ) . ' ';
							}
						}
					}

					$group_name = Utils::safe_strval( $options['group_name'] );
					if ( '' === $group_name ) {
						$group_name = 'csp-endpoint';
					}

					if ( 1 === $options['use_report-to'] ) {
						$report_to = $group_name;
					}

					if ( 1 === $options['add_Report-To'] ) {
						$max_age                = '' !== $options['max_age'] ? $options['max_age'] : 10886400; // 3 months in seconds.
						$header_report_to_array = array(
							'group'     => $group_name,
							'max_age'   => $max_age,
							'endpoints' => array(),
						);
						foreach ( $options['endpoints'] as $endpoint ) {
							if ( is_array( $endpoint ) && array_key_exists( 'url', $endpoint ) ) {
								$header_report_to_array['endpoints'][] = array(
									'url' => Utils::safe_strval( $endpoint['url'] ),
								);
							}
						}
						$header_report_to = wp_json_encode( $header_report_to_array );
						if ( false === $header_report_to ) {
							$header_report_to = '';
							Log::warning( esc_html__( 'Report-To header could not be encoded in JSON', 'no-unsafe-inline' ) );
						}
					}

					if ( 1 === $options['add_Reporting-Endpoints'] ) {
						foreach ( $options['endpoints'] as $endpoint ) {
							if ( is_array( $endpoint ) && array_key_exists( 'url', $endpoint ) && array_key_exists( 'name', $endpoint ) ) {
								$header_reporting_endpoints = $header_reporting_endpoints . ' ' .
								Utils::safe_strval( $endpoint['name'] ) . '="' . Utils::safe_strval( $endpoint['url'] ) . '", ';
							}
						}
						// rimuovo ultimi due caratteri ', '.
						$header_reporting_endpoints = substr( $header_reporting_endpoints, 0, strlen( $header_reporting_endpoints ) - 2 );
					}
				} // se sto utilizzando i reporting endpoints, ma non è abilitata la cattura delle violazioni tramite report.
			} // non è abilitata la cattura delle violazioni tramite report.

			if ( 0 < strlen( $report_uri ) ) {
				$header_csp = $header_csp . ' report-uri ' . $report_uri . ';';
			}
			if ( 0 < strlen( $report_to ) ) {
				$header_csp = $header_csp . ' report-to ' . $report_to . ';';
			}

			if ( 0 < strlen( $header_report_to ) ) {
				if ( ! headers_sent( $filename, $linenum ) ) {
					header( 'Report-To: ' . $header_report_to );
				} else {
					Log::warning(
						sprintf(
							// translators: %1$s is the filename of the file that sent headers, %2$d is the line in filename where headers where sent.
							esc_html__( 'CSP headers not sent because headers were sent by %1$s at line %2$d', 'no-unsafe-inline' ),
							$filename,
							$linenum
						)
					);
				}
			}

			$header_csp = apply_filters( 'nunil_output_csp_headers_header_csp', $header_csp );

			if ( 0 < strlen( $header_reporting_endpoints ) ) {
				if ( ! headers_sent( $filename, $linenum ) ) {
					header( 'Reporting-Endpoints: ' . $header_reporting_endpoints );
				} else {
					Log::warning(
						sprintf(
							// translators: %1$s is the filename of the file that sent headers, %2$d is the line in filename where headers where sent.
							esc_html__( 'CSP headers not sent because headers were sent by %1$s at line %2$d', 'no-unsafe-inline' ),
							$filename,
							$linenum
						)
					);
				}
			}

			if ( ! headers_sent( $filename, $linenum ) ) {

				// Web servers limit the size of the headers: see fit_csp_in_size().
				$max_http_header_size = Utils::safe_intval( $options['max_response_header_size'] );
				if ( 0 >= $max_http_header_size ) {
					$max_http_header_size = 8192;
				}
				$res_current_response_header_size = self::response_headers_size();

				// Keep a 100 byte as a security buffer.
				$max_csp_allowed_size = $max_http_header_size - $res_current_response_header_size - 100;

				$fitted         = self::fit_csp_in_size(
					$header_csp,
					$max_csp_allowed_size,
					$report_only,
					Utils::safe_strval( $options['inline_scripts_mode'] )
				);
				$nunil_csp_meta = $fitted['meta'];
				if ( null !== $fitted['header'] ) {
					header( $fitted['header'] );
					$header_csp = $fitted['header'];
				}
			} else {
				\NUNIL\Nunil_Lib_Log::warning(
					sprintf(
						// translators: %1$s is the filename of the file that sent headers, %2$d is the line in filename where headers where sent.
						esc_html__( 'CSP headers not sent because headers were sent by %1$s at line %2$d', 'no-unsafe-inline' ),
						$filename,
						$linenum
					)
				);
			}

			/*
			 * A page cache can serve the page without the header: the policy is also put in
			 * the page, so that it is cached with it. Not if the policy is already in a <meta>
			 * (header too long) or if it is report-only (not supported in <meta>).
			 */
			if ( empty( $nunil_csp_meta ) && ! $report_only && \NUNIL\Nunil_Page_Cache::needs_meta( $options ) ) {
				$nunil_csp_meta = self::csp_meta_from_header( $header_csp );
			}
		} // End of "if( $deploy_policy ) {"
	}

	/**
	 * Register capture route
	 *
	 * We use this route to capture some fetch sources by violation.
	 * This route is created only when capture is enabled, and is used
	 * only if while capturing, is enabled test_policy or protection.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return void
	 */
	public function register_capture_routes(): void {
		$tools = (array) get_option( 'no-unsafe-inline-tools' );
		if ( isset( $tools['capture_enabled'] ) && 1 === $tools['capture_enabled'] ) {
			$capture_1 = new \NUNIL\Nunil_Capture_CSP_Violations();
			register_rest_route(
				'no-unsafe-inline/v1',
				'/capture-by-violation',
				array(
					// Browsers send the reports with POST.
					'methods'             => 'POST',
					'callback'            => array( $capture_1, 'capture_violations' ),
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * If meta http-equiv has been stored in variable.
	 * filters output adding the <meta> in header with CSP.
	 *
	 * @since 1.0.1
	 * @access public
	 * @param string $htmlsource The page generated at the end of the wp process, pre filtered.
	 * @return string The manipulated output with meta injected, if setted.
	 */
	public function filter_manipulated( $htmlsource ) {
		global $nunil_csp_meta;
		if ( '' === $nunil_csp_meta || $this->is_json( $htmlsource ) ) {
			return $htmlsource;
		}
		return self::inject_csp_meta( $htmlsource, $nunil_csp_meta );
	}

	/**
	 * Inserts the <meta> with the CSP at the beginning of <head>
	 *
	 * A policy delivered with <meta> applies only to the content that follows it, so the
	 * <meta> is inserted right after the opening tag of <head>, or right after the
	 * <meta charset> if it is the first element of <head> (the charset declaration has to
	 * be in the first 1024 bytes of the document). Only the first <head> is changed.
	 *
	 * @since 1.3.1
	 * @access public
	 * @param string $htmlsource The page.
	 * @param string $meta       The <meta> element.
	 * @return string The page with the <meta>, or the page unchanged if it has no <head>.
	 */
	public static function inject_csp_meta( $htmlsource, $meta ) {
		if ( 1 !== preg_match( '/<head(?:\s[^>]*)?>/i', $htmlsource, $head, PREG_OFFSET_CAPTURE ) ) {
			// translators: %s is &lt;meta http-equiv&gt;.
			Log::warning( sprintf( esc_html__( 'CSP could not be deployed via %s: the page has no <head>', 'no-unsafe-inline' ), '&lt;meta http-equiv&gt;' ) );
			return $htmlsource;
		}
		$position = $head[0][1] + strlen( $head[0][0] );

		// Keep a <meta charset> (or http-equiv="Content-Type") that opens <head> before the CSP.
		$after_head = substr( $htmlsource, $position );
		if ( 1 === preg_match( '/^\s*<meta\s[^>]*(?:charset\s*=|http-equiv\s*=\s*["\']?content-type)[^>]*>/i', $after_head, $charset ) ) {
			$position += strlen( $charset[0] );
		}

		return substr( $htmlsource, 0, $position ) . $meta . substr( $htmlsource, $position );
	}

	/**
	 * Fits the CSP in the maximum size allowed for the header
	 *
	 * Web servers limit the size of the response headers (Apache: 8190 bytes by default).
	 * When the CSP is too long, in order:
	 * 1. optional ASCII white spaces are removed;
	 * 2. img-src is reduced to * (every image allowed);
	 * 3. a simplified policy is deployed via <meta http-equiv>, without the directives
	 *    that are not supported there (report-uri, report-to, frame-ancestors, sandbox).
	 * A report-only policy cannot be deployed via <meta>: if it is still too long after
	 * step 2, it is not deployed at all.
	 *
	 * @since 1.3.1
	 * @access public
	 * @param string $header_csp          The header, with its name (Content-Security-Policy: ...).
	 * @param int    $max_size            The maximum size allowed for the header.
	 * @param bool   $report_only         True if the policy is report-only.
	 * @param string $inline_scripts_mode The value of the option inline_scripts_mode.
	 * @return array{header: string|null, meta: string} The header to send (null: none) and the <meta> to inject ('': none).
	 */
	public static function fit_csp_in_size( $header_csp, $max_size, $report_only, $inline_scripts_mode ) {
		if ( strlen( $header_csp ) <= $max_size ) {
			return array(
				'header' => $header_csp,
				'meta'   => '',
			);
		}

		if ( 'nonce' !== $inline_scripts_mode ) {
			Log::warning( esc_html__( 'CSP header is too long: please try to use \'nonce\' for inline_scripts_mode', 'no-unsafe-inline' ) );
		}

		// 1. We remove optional-ascii-whitespace.
		$header_csp = str_replace( '  ', ' ', $header_csp );
		$header_csp = str_replace( ' ;', ';', $header_csp );
		$header_csp = str_replace( '; ', ';', $header_csp );
		Log::warning( esc_html__( 'CSP header is too long: removed optional-ascii-whitespace', 'no-unsafe-inline' ) );
		if ( strlen( $header_csp ) <= $max_size ) {
			return array(
				'header' => $header_csp,
				'meta'   => '',
			);
		}

		// 2. We reduce img-src to *.
		$reduced = preg_replace( '/img-src(.*?);/m', 'img-src *;', $header_csp );
		if ( is_string( $reduced ) ) {
			$header_csp = $reduced;
		}
		Log::warning( esc_html__( 'CSP header is too long: img-src was reduced to * (every image allowed)', 'no-unsafe-inline' ) );
		if ( strlen( $header_csp ) <= $max_size ) {
			return array(
				'header' => $header_csp,
				'meta'   => '',
			);
		}

		// 3. Moving policy to meta, if it is not report-only.
		if ( $report_only ) {
			// translators: %s is &lt;meta http-equiv&gt;.
			Log::warning( sprintf( esc_html__( 'CSP header is too long: a report-only policy cannot be deployed via %s, so the policy was not sent', 'no-unsafe-inline' ), '&lt;meta http-equiv&gt;' ) );
			return array(
				'header' => null,
				'meta'   => '',
			);
		}
		// translators: %s is &lt;meta http-equiv&gt;.
		Log::warning( sprintf( esc_html__( 'CSP header is too long: reduced CSP was deployed via %s', 'no-unsafe-inline' ), '&lt;meta http-equiv&gt;' ) );
		return array(
			'header' => null,
			'meta'   => self::csp_meta_from_header( $header_csp ),
		);
	}

	/**
	 * Hooks the processing of the page on the filters of the page caches
	 *
	 * Only with a mu-plugin that can process the page once
	 * (no_unsafe_inline_process_page()): with an older mu-plugin the page
	 * would be processed twice.
	 *
	 * @since 1.4.0
	 * @access public
	 * @return void
	 */
	public function add_cache_processing_hooks(): void {
		if ( ! function_exists( 'no_unsafe_inline_process_page' ) ) {
			return;
		}
		foreach ( array_keys( \NUNIL\Nunil_Page_Cache::processing_hooks() ) as $hook ) {
			// Late: after the other callbacks of the cache on the same filter.
			if ( null === \NUNIL\Nunil_Page_Cache::processing_context( $hook ) ) {
				add_filter( $hook, array( $this, 'process_in_cache_hook' ), PHP_INT_MAX - 100, 1 );
			} else {
				add_filter( $hook, array( $this, 'process_in_cache_hook_in_context' ), PHP_INT_MAX - 100, 2 );
			}
		}
	}

	/**
	 * Processes the page on a filter that a cache applies also elsewhere
	 *
	 * Only when the second argument of the filter is the one of
	 * Nunil_Page_Cache::processing_context(): for WP Fastest Cache, just before
	 * storing the page, after its optimizations, and not on the minified files.
	 *
	 * @since 1.4.0
	 * @access public
	 * @param mixed $buffer  The page, as passed by the cache.
	 * @param mixed $context The second argument of the filter.
	 * @return mixed
	 */
	public function process_in_cache_hook_in_context( $buffer, $context = null ) {
		$hook = current_filter();
		if ( ! is_string( $hook ) ) {
			return $buffer;
		}
		$expected = \NUNIL\Nunil_Page_Cache::processing_context( $hook );
		if ( null === $expected || $expected !== $context ) {
			return $buffer;
		}
		return $this->process_in_cache_hook( $buffer );
	}

	/**
	 * Processes the page on a filter of a page cache, before the cache stores it
	 *
	 * Only while the mu-plugin flushes the output buffers on shutdown: the page is
	 * then complete. The mu-plugin does not process it again.
	 *
	 * @since 1.4.0
	 * @access public
	 * @param mixed $buffer The page, as passed by the cache.
	 * @return mixed
	 */
	public function process_in_cache_hook( $buffer ) {
		global $nunil_flushing_inner_levels;
		if ( true !== $nunil_flushing_inner_levels || ! is_string( $buffer ) || ! function_exists( 'no_unsafe_inline_process_page' ) ) {
			return $buffer;
		}

		/*
		 * The filter runs inside the output handler of the cache: an error displayed now
		 * (for example a deprecation of a library) is output of that handler. PHP discards
		 * it and, from 8.5, reports it with a deprecation printed in the page, before the
		 * processed one. The errors are not displayed while processing; they are still
		 * logged as configured.
		 */
		$display_errors = ini_get( 'display_errors' );
		if ( false !== $display_errors ) {
			ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- restored below.
		}
		try {
			return no_unsafe_inline_process_page( $buffer );
		} finally {
			if ( false !== $display_errors ) {
				ini_set( 'display_errors', $display_errors ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- the value before the processing.
			}
		}
	}

	/**
	 * The <meta http-equiv> with the policy of a Content-Security-Policy header
	 *
	 * The directives that are not supported in <meta> (report-uri, report-to,
	 * frame-ancestors, sandbox) are removed.
	 *
	 * @since 1.4.0
	 * @access public
	 * @param string $header_csp The header, with its name (Content-Security-Policy: ...).
	 * @return string The <meta> element.
	 */
	public static function csp_meta_from_header( $header_csp ) {
		$policy = preg_replace(
			array(
				'/report-uri(.*?);/m',
				'/report-to(.*?);/m',
				'/frame-ancestors(.*?);/m',
				'/sandbox(.*?);/m',
				'/Content-Security-Policy: /',
			),
			array( '', '', '', '', '' ),
			$header_csp
		);
		return '<meta http-equiv="Content-Security-Policy" content="' . esc_attr( trim( Utils::safe_strval( $policy ) ) ) . '">';
	}

	/**
	 * Returns the number of bytes of HTTP headers
	 *
	 * @since 1.0.1
	 * @access private
	 * @return int
	 */
	private static function response_headers_size() {
		if ( ! function_exists( 'apache_response_headers' ) ) {
			$arh     = array();
			$headers = headers_list();
			foreach ( $headers as $header ) {
				$header                        = explode( ':', $header );
				$arh[ array_shift( $header ) ] = trim( implode( ':', $header ) );
			}
			$size = mb_strlen( serialize( $arh ), '8bit' );
		} else {
			$size = mb_strlen( serialize( (array) apache_response_headers() ), '8bit' );
		}
		return $size;
	}

	/**
	 * Upgrades external_scripts entries after upgrade
	 *
	 * This function is hooked on upgrader_process_complete.
	 *
	 * @since 1.1.5
	 * @access public
	 * @param \WP_Upgrader|\Theme_Upgrader|\Plugin_Upgrader                                                              $upgrader_object WP_Upgrader instance.
	 * @param array{'action': string, 'type': string, 'bulk': bool, 'plugins'?: array<string>, 'themes'?: array<string>} $options Array of bulk item update data.
	 * @return void
	 */
	public function update_external_script_entries( $upgrader_object, $options ): void {
		\NUNIL\Nunil_Script_Upgrader::update_external_script_entries( $upgrader_object, $options );
	}

	/**
	 * Sets/Updates a transient with data of the upgraded plugin/theme
	 *
	 * This function is hooked on upgrader_pre_install hook.
	 *
	 * @since 1.1.5
	 * @access public
	 * @param  bool|\WP_Error                                                                                                 $response Installation response.
	 * @param array{'plugin'?: string, 'theme'?: string, 'temp_backup': array{'slug': string, 'src': string, 'dir': string}} $hook_extra Array of bulk item update data.
	 * @return void
	 */
	public function set_info_from_upgrader_pre_install( $response, $hook_extra ): void {
		\NUNIL\Nunil_Script_Upgrader::set_info_from_upgrader_pre_install( $response, $hook_extra );
	}

	/**
	 * Sets/Updates a transient with data on core upgrade
	 *
	 * This function is hooked on update_feedback hook.
	 *
	 * @since 1.1.5
	 * @access public
	 * @return void
	 */
	public function set_info_from_core_upgrader(): void {
		\NUNIL\Nunil_Script_Upgrader::set_info_from_core_upgrader();
	}
}
