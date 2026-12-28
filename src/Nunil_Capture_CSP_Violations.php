<?php
/**
 * Capturing csp violations
 *
 * Class used on capturing CSP violations.
 * Contains functions to populate the db tables.
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

use NUNIL\Nunil_Lib_Log as Log;
use NUNIL\Nunil_Lib_Utils as Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with methods used to capture CSP violations
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Capture_CSP_Violations extends Nunil_Capture {

	/**
	 * Maximum size of a request body, in bytes.
	 *
	 * @since 1.3.1
	 */
	const MAX_BODY_SIZE = 262144;

	/**
	 * Maximum number of reports processed from a single request.
	 *
	 * @since 1.3.1
	 */
	const MAX_REPORTS_PER_REQUEST = 100;

	/**
	 * Content types used by browsers to send CSP violation reports.
	 *
	 * @since 1.3.1
	 * @var array<string>
	 */
	private static $report_content_types = array(
		'application/csp-report',     // report-uri.
		'application/reports+json',   // report-to (Reporting API).
		'application/json',
	);

	/**
	 * Retunrs the CSP violation report in an array
	 *
	 * @since 1.2.3
	 * @access private
	 * @template T of array
	 * @param \WP_REST_Request<T> $request The rest api request.
	 * @throws Nunil_Exception If the response body is not a valid JSON Object.
	 * @return CSPReportUri|non-empty-list<CSPReportTo>
	 */
	private function get_response_body( $request ) {
		$body = $request->get_body();
		if ( null === $body || '' === $body ) {
			throw new Nunil_Exception( esc_html__( 'no json in REST response', 'no-unsafe-inline' ), 3006, 3 );
		}
		try {
			$raw_response = json_decode( $body, true, 512, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $e ) {
			throw new Nunil_Exception( esc_html__( 'json could not be decoded: ', 'no-unsafe-inline' ) . esc_html( $e->getMessage() ), 3005, 3 );
		}
		if ( ! is_array( $raw_response ) ) {
			throw new Nunil_Exception( esc_html__( 'no json in REST response', 'no-unsafe-inline' ), 3006, 3 );
		}
		/**
		 * A report sent with report-uri or a list of reports sent with report-to.
		 *
		 * @var CSPReportUri|non-empty-list<CSPReportTo> $raw_response
		 */
		return $raw_response;
	}

	/**
	 * Capture some csp violations from report-uri and records them in db
	 *
	 * @since 1.0.0
	 * @access public
	 * @template T of array
	 * @throws Nunil_Exception If $reports is not a valid JSON Object.
	 * @param \WP_REST_Request<T> $request The rest api request.
	 * @return \WP_REST_Response|void
	 */
	public function capture_violations( $request ) {
		/**
		 * The plugin options.
		 *
		 * @var array<string, int|string> $options
		 */
		$options = (array) get_option( 'no-unsafe-inline' );
		if ( empty( $options ) ) {
			$message = __( 'The option no-unsafe-inline has to be an array', 'no-unsafe-inline' );
			Log::error( $message );
			exit( esc_html( $message ) );
		}

		/*
		 * The endpoint is public, as browsers send the reports without
		 * authentication: accept only requests that look like reports and
		 * limit how many each client can send.
		 */
		$content_type = $request->get_content_type();
		if ( ! is_array( $content_type ) || ! in_array( strtolower( $content_type['value'] ), self::$report_content_types, true ) ) {
			return new \WP_REST_Response( null, 415 );
		}
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY_SIZE ) {
			return new \WP_REST_Response( null, 413 );
		}
		if ( $this->is_rate_limited( $options ) ) {
			return new \WP_REST_Response( null, 429 );
		}

		// Only continue if it's valid JSON that is not just `null`, `0`, `false` or an empty string, i.e. if it could be a CSP violation report.
		try {
			$reports = $this->get_response_body( $request );
			if ( array_is_list( $reports ) ) {
				foreach ( array_slice( $reports, 0, self::MAX_REPORTS_PER_REQUEST ) as $report ) {
					$this->capture_violation( $report, $options );
				}
			} else {
				$this->capture_violation( $reports, $options );
			}
		} catch ( Nunil_Exception $e ) {
			Log::info( $e->getMessage() );
			return;
		}
	}

	/**
	 * Capture a single csp violation from report-uri and records it in db
	 *
	 * @since 1.2.3
	 * @access private
	 * @param CSPReportUri|CSPReportTo  $report The report decoded.
	 * @param array<string, int|string> $options The options.
	 * @return \WP_REST_Response
	 */
	private function capture_violation( $report, $options ) {
		$enabled = false;
		foreach ( array_merge( self::RESOURCE_DIRECTIVES, array( 'script-src', 'style-src' ) ) as $directive ) {
			if ( isset( $options[ $directive . '_enabled' ] ) && 1 === $options[ $directive . '_enabled' ] ) {
				$enabled = true;
				break;
			}
		}
		if ( $enabled ) {
			$csp_violation = $this->get_csp_report_body( $report );

			if ( $csp_violation ) {
				$capture = new Nunil_Capture();

				// effective-directory has had a delaied (and inconsistent) implementation.
				// In CSP3 violated-directive = effective-directive and it is more does not contain violated policy rules.
				if ( array_key_exists( 'effective-directive', $csp_violation ) ) {
					$violated_directive = $csp_violation['effective-directive'];
				} elseif ( array_key_exists( 'effectiveDirective', $csp_violation ) ) {
					$violated_directive = $csp_violation['effectiveDirective'];
				} elseif ( array_key_exists( 'violated-directive', $csp_violation ) ) {
					$violated_directive = explode( ' ', Utils::safe_strval( $csp_violation['violated-directive'] ) )[0];
				} elseif ( array_key_exists( 'violatedDirective', $csp_violation ) ) {
					$violated_directive = explode( ' ', Utils::safe_strval( $csp_violation['violatedDirective'] ) )[0];
				} else {
					$violated_directive = '';
				}

				// Based on CSP2 this should be empty for inline but
				// read https://csplite.com/csp66/#blocked-uri for other values.
				$blocked_url = array_key_exists( 'blocked-uri', $csp_violation ) ? $csp_violation['blocked-uri'] : ( array_key_exists( 'blockedURL', $csp_violation ) ? $csp_violation['blockedURL'] : '' );

				$document_uri = array_key_exists( 'document-uri', $csp_violation ) ? $csp_violation['document-uri'] : ( array_key_exists( 'documentURL', $csp_violation ) ? $csp_violation['documentURL'] : '' );

				// Ignore reports that do not come from a page of this site.
				if ( ! $this->is_document_of_this_site( Utils::safe_strval( $document_uri ) ) ) {
					return new \WP_REST_Response( null, 204 );
				}
				// A blob: URL is a different page for each document: recorded as CSP3 browsers report it.
				if ( 0 === stripos( Utils::safe_strval( $document_uri ), 'blob:' ) ) {
					$document_uri = 'blob';
				}

				// to be checked if needed.
				// https://csplite.com/csp66/#sample-violation-report .
				$source_file = array_key_exists( 'source-file', $csp_violation ) ? $csp_violation['source-file'] : ( array_key_exists( 'sourceFile', $csp_violation ) ? $csp_violation['sourceFile'] : '' );

				$source = self::blocked_source( Utils::safe_strval( $blocked_url ) );

				if ( in_array( $violated_directive, self::RESOURCE_DIRECTIVES, true ) ) {
					if ( '' !== $source ) {
						$capture->insert_external_tag_in_db(
							$violated_directive,
							'v-capt', // tag.
							$source,
							strval( $document_uri )
						);
					}
				}

				if ( in_array(
					$violated_directive,
					array(
						'script-src',
						'style-src',
						'script-src-elem',
						'script-src-attr',
						'style-src-attr',
						'style-src-elem',
					),
					true
				) ) {
					// The plugin manages script-src and style-src: -elem and -attr are recorded there.
					$vdm = 0 === strpos( $violated_directive, 'script-src' ) ? 'script-src' : 'style-src';

					if ( 'inline' === $blocked_url && isset( $source_file ) && '' !== $source_file ) {
						if ( isset( $csp_violation['column-number'] ) ) {
							$column_number = $csp_violation['column-number'];
						} elseif ( isset( $csp_violation['columnNumber'] ) ) {
							$column_number = $csp_violation['columnNumber'];
						} else {
							$column_number = '';
						}

						if ( isset( $csp_violation['line-number'] ) ) {
							$line_number = $csp_violation['line-number'];
						} elseif ( isset( $csp_violation['lineNumber'] ) ) {
							$line_number = $csp_violation['lineNumber'];
						} else {
							$line_number = '';
						}

						// The values come from the report, that anyone can send: escaped, numbers only
						// as numbers (until 1.3.x written in the log as they were).
						$partial = 'document-uri: ' . esc_html( Utils::safe_strval( $document_uri ) );
						if ( is_numeric( $column_number ) ) {
							$partial .= ' column-number: ' . intval( $column_number ) . ' ';
						}
						if ( is_numeric( $line_number ) ) {
							$partial .= ' line-number: ' . intval( $line_number );
						}

						Log::warning(
							sprintf(
								// translators: %s is a string with document-uri, column-number and line number.
								esc_html__( 'CSP blocked inline script while capture is enabled: %s', 'no-unsafe-inline' ),
								$partial
							)
						);

						$sample = '';
						if ( isset( $csp_violation['sample'] ) ) {
							$sample = $csp_violation['sample'];
						}
						if ( isset( $csp_violation['script-sample'] ) ) {
							$sample = $csp_violation['script-sample'];
						}
						$sample_len = strlen( $sample );

						// Only complete samples: browsers send the first 40 characters.
						if ( $sample_len > 0 && $sample_len < 40 ) {
							if ( 'script-src-attr' !== $violated_directive ) {
								$capture->insert_inline_content_in_db(
									$vdm,
									'v-capt',
									$sample,
									false,
									strval( $document_uri )
								);
							} // else this is an event handler
						}
					}
					if ( 'eval' === $blocked_url || 'empty' === $blocked_url ) {
						$capture->insert_external_tag_in_db(
							$violated_directive,
							'v-capt', // tag.
							'\'unsafe-eval\'',
							strval( $document_uri )
						);
					}
					// External scripts and styles, and scheme sources, added by the scripts of the page.
					if ( '' !== $source ) {
						$capture->insert_external_tag_in_db(
							$vdm,
							'v-capt', // tag.
							$source,
							strval( $document_uri )
						);
					}
				}
			}
		}
		$data     = array( 'time' => time() );
		$response = new \WP_REST_Response( $data );
		$response->set_status( 204 ); // HTTP 204 No Content.
		return $response;
	}

	/**
	 * Directives whose blocked resources are recorded as external sources
	 *
	 * @since 1.4.0
	 * @var array<int, string>
	 */
	const RESOURCE_DIRECTIVES = array(
		'font-src',
		'child-src',
		'worker-src',
		'connect-src',
		'frame-src',
		'manifest-src',
		'form-action',
		'img-src',
		'media-src',
		'object-src',
		'base-uri',
	);

	/**
	 * Schemes that browsers report without the address of the resource
	 *
	 * @since 1.4.0
	 * @var array<int, string>
	 */
	const SCHEME_ONLY_BLOCKED = array( 'blob', 'data', 'filesystem', 'mediastream' );

	/**
	 * The source of the resource blocked in a report, as it is recorded
	 *
	 * CSP3 browsers report data:, blob: and similar resources with the scheme only
	 * ("data", "blob"), and older ones with the whole URL: both become the scheme source
	 * ("data:"). Network URLs (http, https, ws, wss) are kept. Any other value ("inline",
	 * "eval", "wasm-eval", "trusted-types-sink", an empty string) is not a resource.
	 *
	 * @since 1.4.0
	 * @param string $blocked The blocked-uri (or blockedURL) of the report.
	 * @return string The source, or an empty string.
	 */
	public static function blocked_source( $blocked ) {
		$blocked = trim( $blocked );
		if ( in_array( strtolower( $blocked ), self::SCHEME_ONLY_BLOCKED, true ) ) {
			return strtolower( $blocked ) . ':';
		}
		$scheme = wp_parse_url( $blocked, PHP_URL_SCHEME );
		if ( ! is_string( $scheme ) ) {
			return '';
		}
		$scheme = strtolower( $scheme );
		if ( in_array( $scheme, self::SCHEME_ONLY_BLOCKED, true ) ) {
			return $scheme . ':';
		}
		if ( in_array( $scheme, array( 'http', 'https', 'ws', 'wss' ), true ) ) {
			return $blocked;
		}
		return '';
	}

	/**
	 * Default of the option violation_reports_per_minute
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const DEFAULT_REPORTS_PER_MINUTE = 300;

	/**
	 * Highest value accepted for the option violation_reports_per_minute
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const MAX_REPORTS_PER_MINUTE = 100000;

	/**
	 * Checks and updates the number of reports sent by the client in the current minute
	 *
	 * The limit is the option violation_reports_per_minute (default 300, 0 disables it), per
	 * IP address (REMOTE_ADDR, or the address returned by the filter
	 * no_unsafe_inline_violation_report_client) and, for IPv6, per /64 network. Behind a
	 * reverse proxy all clients share the proxy address, and so the limit.
	 *
	 * @since 1.3.1
	 * @since 1.4.0 The limit is an option; IPv6 addresses are counted per /64 network;
	 *              filter no_unsafe_inline_violation_report_client.
	 * @access private
	 * @param array<mixed> $options The plugin options.
	 * @return bool True if the client has exceeded the limit.
	 */
	private function is_rate_limited( $options ): bool {
		$option = isset( $options['violation_reports_per_minute'] ) ? Utils::safe_intval( $options['violation_reports_per_minute'] ) : self::DEFAULT_REPORTS_PER_MINUTE;
		/**
		 * Filters the number of CSP violation report requests accepted from an IP address in a minute.
		 *
		 * @since 1.3.1
		 * @since 1.4.0 The value passed is the option violation_reports_per_minute.
		 * @param int $limit Requests per minute. Default: the option violation_reports_per_minute (300).
		 */
		$limit = Utils::safe_intval( apply_filters( 'no_unsafe_inline_violation_reports_per_minute', $option ) );
		if ( $limit <= 0 ) {
			return false;
		}

		// REMOTE_ADDR is set by the web server: forwarded headers are not used, as clients can forge them.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false; // phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated as an IP address.
		$ip = is_string( $ip ) ? $ip : '';

		/**
		 * Filters the IP address of the client whose CSP violation reports are counted.
		 *
		 * Behind a reverse proxy or a CDN, REMOTE_ADDR is the address of the proxy and all
		 * clients share its limit. Prefer configuring the web server so that REMOTE_ADDR is
		 * the address of the visitor (mod_remoteip, real_ip). Read a forwarded header only
		 * when the request comes from your proxy: clients can forge these headers.
		 * A value that is not a valid IP address is ignored. IPv6 addresses are then
		 * counted per /64 network. To count them per a wider network (a /56 or /48 that a
		 * provider assigns to each customer), return the address of that network: the first
		 * bits of the address and the others set to zero. A network narrower than /64 cannot
		 * be counted: a host usually has a whole /64 and can use a different address for
		 * every request.
		 *
		 * @since 1.4.0
		 * @param string $ip REMOTE_ADDR, validated as an IP address, or an empty string.
		 */
		$client = filter_var( Utils::safe_strval( apply_filters( 'no_unsafe_inline_violation_report_client', $ip ) ), FILTER_VALIDATE_IP );
		if ( is_string( $client ) ) {
			$ip = $client;
		}
		$key = 'nunil_violation_reports_' . md5( self::rate_limit_client( $ip ) );
		$now = time();

		$window = get_transient( $key );
		if ( ! is_array( $window ) || ! isset( $window['start'], $window['count'] ) || $now - Utils::safe_intval( $window['start'] ) >= MINUTE_IN_SECONDS ) {
			$window = array(
				'start' => $now,
				'count' => 0,
			);
		}
		$window['count'] = Utils::safe_intval( $window['count'] ) + 1;
		set_transient( $key, $window, MINUTE_IN_SECONDS );

		return $window['count'] > $limit;
	}

	/**
	 * The client counted by the limit of the reports
	 *
	 * An IPv4 address is counted as it is. An IPv6 address is counted by its /64 network: a
	 * host usually receives a whole /64 and can send each request from a different address
	 * of it. An IPv4 address mapped in IPv6 (::ffff:192.0.2.1) is counted as IPv4.
	 *
	 * @since 1.4.0
	 * @param string $ip A valid IP address, or an empty string.
	 * @return string
	 */
	public static function rate_limit_client( $ip ) {
		if ( false === strpos( $ip, ':' ) ) {
			return $ip;
		}
		$packed = inet_pton( $ip );
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return $ip;
		}
		if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			return (string) inet_ntop( substr( $packed, 12 ) );
		}
		return (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}

	/**
	 * Checks if a report has been sent from a page of this site
	 *
	 * @since 1.3.1
	 * @access private
	 * @param string $document_uri The document-uri (or documentURL) of the report.
	 * @return bool
	 */
	private function is_document_of_this_site( $document_uri ): bool {
		// Documents created by scripts as blob: URLs: CSP3 browsers report the scheme only;
		// with the whole URL the origin of the page that created it follows "blob:".
		if ( 'blob' === $document_uri ) {
			return true;
		}
		if ( 0 === stripos( $document_uri, 'blob:' ) ) {
			$document_uri = substr( $document_uri, 5 );
		}
		$host = wp_parse_url( $document_uri, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		$site_hosts = array(
			wp_parse_url( home_url(), PHP_URL_HOST ),
			wp_parse_url( site_url(), PHP_URL_HOST ),
		);
		return in_array( strtolower( $host ), array_map( 'strtolower', array_filter( $site_hosts, 'is_string' ) ), true );
	}

	/**
	 * Get CSP violation body
	 *
	 * We set both report-to and report-uri for browser compatibility.
	 * Here we detect the type of report and return report body if it is
	 * a real csp violation report.
	 *
	 * @since 1.0.0
	 * @param CSPReportUri|CSPReportTo $report The report decoded.
	 * @return array<mixed>|false
	 */
	private function get_csp_report_body( $report ) {
		if ( isset( $report['csp-report'] ) ) {
			return $report['csp-report'];
		} elseif ( isset( $report['type'] ) && isset( $report['body'] ) && 'csp-violation' === $report['type'] ) {
			return $report['body'];
		} else {
			return false;
		}
	}
}
