<?php
/**
 * Sub Subresource Integrity class
 *
 * Class used to create integrity values for external scripts and styles.
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

use League\Uri\UriString;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Exception;
use NUNIL\Nunil_Lib_Utils as Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with methods used to create base -src rules for external content
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_SRI {

	/**
	 * Parses url in array
	 *
	 * Parese url using League\Uri\UriString
	 *
	 * @since 1.0.0
	 * @param string $url The URL to be parsed.
	 * @return array<string, int|string|null>
	 */
	public function parse_url( $url ) {
		return UriString::parse( $url );
	}

	/**
	 * Fetch resource
	 *
	 * Fetch a resource using wp_safe_remote_get
	 *
	 * @since 1.0.0
	 * @link https://plugins.trac.wordpress.org/browser/wp-sri/trunk/wp-sri.php#L138
	 * @param string $rsrc_url The resourse URL to fetch.
	 * @return array<mixed>|\WP_Error
	 */
	public function fetch_resource( $rsrc_url ) {
		$url      = ( 0 === strpos( $rsrc_url, '//' ) )
			? ( ( is_ssl() ) ? "https:$rsrc_url" : "http:$rsrc_url" )
			: $rsrc_url;
		$response = wp_safe_remote_get( $url );
		return $response;
	}

	/**
	 * A response with a status different from 200 as an error
	 *
	 * The body of an error page (404, 403, a login page) is not the file: its hash would
	 * be stored as the hash of the file, and the browser would block the file.
	 * The redirects are already followed by the request.
	 *
	 * @since 1.4.0
	 * @param array<mixed>|\WP_Error $response A response of fetch_resource().
	 * @return array<mixed>|\WP_Error
	 */
	public static function require_ok_status( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			return $response;
		}
		return new \WP_Error( 'nunil_http_status', trim( 'HTTP ' . Utils::safe_strval( $code ) . ' ' . wp_remote_retrieve_response_message( $response ) ) );
	}

	/**
	 * The message of a failed fetch, escaped
	 *
	 * Adds the error of the request and, when the certificate of the site is not trusted
	 * by the server (self-signed, or issued by a private authority), what to do: the
	 * plugin does not disable the verification of the certificate, also for the files of
	 * the site, because the hash of the fetched file is then trusted by the browser.
	 *
	 * @since 1.4.0
	 * @param string    $url   The URL of the resource.
	 * @param \WP_Error $error The error of the request.
	 * @return string
	 */
	public static function fetch_error_message( $url, $error ) {
		// translators: %s is the URL of the resource to fetch.
		$message = sprintf( esc_html__( 'Unable to fetch %s', 'no-unsafe-inline' ), esc_html( $url ) );
		$detail  = $error->get_error_message();
		if ( '' !== $detail ) {
			$message .= ': ' . esc_html( $detail );
		}
		if ( 1 === preg_match( '/cURL error (?:51|60)\b|SSL certificate problem/i', $detail ) ) {
			$message .= '. ' . esc_html__( 'The server does not trust the certificate of the site (self-signed, or issued by a private authority): install a certificate that the server trusts. For a local test site, see the help of the option "Use Subresource Integrity".', 'no-unsafe-inline' );
		}
		return $message;
	}

	/**
	 * Insert calculated hashes in database
	 *
	 * @since 1.0.0
	 * @param string|int|array<string|int> $id The id of the _external_script record.
	 * @param bool                         $overwrite True to overwrite existing hashes.
	 * @since 1.4.0 The rows whose hashes are not needed are skipped; the whitelist is inherited only from the same directive.
	 * @throws \NUNIL\Nunil_Exception           Unable to fetch asset, or Unable to get hashes.
	 * @return bool
	 */
	public function put_hashes_in_db( $id, $overwrite = false ): bool {
		if ( ! is_array( $id ) ) {
			$my_ids   = array();
			$my_ids[] = $id;
		} else {
			$my_ids = $id;
		}
		$returned = true;
		foreach ( $my_ids as $id ) {

			// $wpdb->get_var always return a string.
			$id = intval( $id );

			$data = DB::get_ext_hashes_from_id( $id );

			/*
			 * Only the resources whose hashes are used (scripts and stylesheets of the page, workers),
			 * as the single Hash/Rehash actions of the table: until 1.3.x the bulk actions hashed
			 * also the other rows (images, v-capt), and the table did not show those hashes.
			 */
			if ( ! is_null( $data ) && ! Utils::is_resource_hash_needed( Utils::safe_strval( $data->directive ), Utils::safe_strval( $data->tagname ) ) ) {
				continue;
			}
			if ( ! is_null( $data ) ) {
				$response = $this->fetch_resource( Utils::safe_strval( $data->src_attrib ) );
				$response = self::require_ok_status( $response );

				if ( ! is_wp_error( $response ) ) {
					$body = wp_remote_retrieve_body( $response );
					if ( true === $overwrite ) {
						$new_data = (object) array(
							'sha256' => strval( Nunil_Capture::calculate_hash( 'sha256', $body, false ) ),
							'sha384' => strval( Nunil_Capture::calculate_hash( 'sha384', $body, false ) ),
							'sha512' => strval( Nunil_Capture::calculate_hash( 'sha512', $body, false ) ),
						);
					} else {
						$new_data = (object) array(
							'sha256' => ( is_null( $data->sha256 ) ) ? strval( Nunil_Capture::calculate_hash( 'sha256', $body, false ) ) : $data->sha256,
							'sha384' => ( is_null( $data->sha384 ) ) ? strval( Nunil_Capture::calculate_hash( 'sha384', $body, false ) ) : $data->sha384,
							'sha512' => ( is_null( $data->sha512 ) ) ? strval( Nunil_Capture::calculate_hash( 'sha512', $body, false ) ) : $data->sha512,
						);
					}

					$whitelist = DB::get_ext_wl( $new_data, Utils::safe_strval( $data->directive ), $id );

					$format = array( '%s', '%s', '%s' );

					if ( 1 === $whitelist ) {
						$new_data->whitelist = $whitelist;
						array_push( $format, '%d' );
					}

					$new_data = (array) $new_data;
					// Ensure $data is an array with string keys and string or int values.
					foreach ( $new_data as $key => $value ) {
						if ( is_string( $key ) && ( is_string( $value ) || is_int( $value ) ) ) {
							$filtered_data[ $key ] = $value;
						} else {
							// translators: %d is the script ID in external table.
							throw new Nunil_Exception( sprintf( esc_html__( 'Wrong data retrieved for external script with ID: %d', 'no-unsafe-inline' ), esc_html( strval( $id ) ) ), 2005, 2 );
						}
					}
					if ( isset( $filtered_data ) ) {
						DB::update_ext_hashes( $filtered_data, $id, $format );
					} else {
						$returned = false;
					}
				} else {
					throw new Nunil_Exception( self::fetch_error_message( Utils::safe_strval( $data->src_attrib ), $response ), 2003, 2 );
				}
			} else {
				// translators: %s is the internal ID of the script.
				throw new Nunil_Exception( sprintf( esc_html__( 'Unable to get hashes of script with ID: %s', 'no-unsafe-inline' ), esc_html( strval( $id ) ) ), 2004, 2 );
			}
		}
		return $returned;
	}
}
