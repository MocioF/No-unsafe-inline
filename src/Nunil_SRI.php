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
	 * The outcome of the last call of put_hashes_in_db()
	 *
	 * @since 1.4.0
	 * @var array{done: int, skipped: int, failed: array<int, string>}
	 */
	private $last_result = array(
		'done'    => 0,
		'skipped' => 0,
		'failed'  => array(),
	);

	/**
	 * The outcome of the last call of put_hashes_in_db()
	 *
	 * @since 1.4.0
	 * @return array{done: int, skipped: int, failed: array<int, string>} Rows hashed, rows skipped (hashes not used), rows not hashed with the reason, by ID.
	 */
	public function last_result(): array {
		return $this->last_result;
	}

	/**
	 * Insert calculated hashes in database
	 *
	 * Until 1.4.0 the first row that could not be fetched stopped the others (the bulk actions
	 * Hash and Rehash seemed to work only on some rows), and the whitelist inherited by a row
	 * was written also on the next rows of the same call. Now every row is processed on its
	 * own; at the end an exception reports the rows not hashed (the original one, if only one).
	 *
	 * @since 1.0.0
	 * @param string|int|array<string|int> $id The id of the _external_script record.
	 * @param bool                         $overwrite True to overwrite existing hashes.
	 * @since 1.4.0 The rows whose hashes are not needed are skipped; the whitelist is inherited only from the same directive.
	 * @throws \NUNIL\Nunil_Exception           Unable to fetch asset, or Unable to get hashes.
	 * @return bool
	 */
	public function put_hashes_in_db( $id, $overwrite = false ): bool {
		$my_ids            = is_array( $id ) ? $id : array( $id );
		$returned          = true;
		$this->last_result = array(
			'done'    => 0,
			'skipped' => 0,
			'failed'  => array(),
		);
		$exceptions        = array();
		foreach ( $my_ids as $one_id ) {
			// $wpdb->get_var always return a string.
			$one_id = intval( $one_id );
			try {
				$outcome = $this->hash_row( $one_id, $overwrite );
			} catch ( Nunil_Exception $ex ) {
				$exceptions[]                           = $ex;
				$this->last_result['failed'][ $one_id ] = $ex->getMessage();
				continue;
			}
			if ( null === $outcome ) {
				++$this->last_result['skipped'];
			} elseif ( true === $outcome ) {
				++$this->last_result['done'];
			} else {
				$returned = false;
			}
		}
		if ( 1 === count( $exceptions ) ) {
			throw $exceptions[0];
		}
		if ( count( $exceptions ) > 1 ) {
			throw new Nunil_Exception(
				sprintf(
					// translators: %1$d is a number of resources, %2$s their errors.
					esc_html__( 'Unable to hash %1$d resources: %2$s', 'no-unsafe-inline' ),
					count( $exceptions ),
					implode(
						'; ',
						array_map(
							function ( $ex ) {
								return $ex->getMessage();
							},
							$exceptions
						)
					)
				),
				2003,
				2
			);
		}
		return $returned;
	}

	/**
	 * Computes and stores the hashes of one row
	 *
	 * @since 1.4.0
	 * @param int  $id        The ID of the row.
	 * @param bool $overwrite True to overwrite existing hashes.
	 * @throws \NUNIL\Nunil_Exception Unable to fetch asset, or Unable to get hashes.
	 * @return bool|null True if stored, false if not, null if the hashes of the row are not used.
	 */
	private function hash_row( int $id, bool $overwrite ): ?bool {
		$data = DB::get_ext_hashes_from_id( $id );
		if ( is_null( $data ) ) {
			// translators: %s is the internal ID of the script.
			throw new Nunil_Exception( sprintf( esc_html__( 'Unable to get hashes of script with ID: %s', 'no-unsafe-inline' ), esc_html( strval( $id ) ) ), 2004, 2 );
		}

		/*
		 * Only the resources whose hashes are used (scripts and stylesheets of the page, workers,
		 * scripts added by scripts), as the single Hash/Rehash actions of the table: until 1.3.x
		 * the bulk actions hashed also the other rows (images), and the table did not show those
		 * hashes.
		 */
		if ( ! Utils::is_resource_hash_needed( Utils::safe_strval( $data->directive ), Utils::safe_strval( $data->tagname ) ) ) {
			return null;
		}

		$response = self::require_ok_status( $this->fetch_resource( Utils::safe_strval( $data->src_attrib ) ) );
		if ( is_wp_error( $response ) ) {
			throw new Nunil_Exception( self::fetch_error_message( Utils::safe_strval( $data->src_attrib ), $response ), 2003, 2 );
		}

		$body     = wp_remote_retrieve_body( $response );
		$new_data = array();
		foreach ( array( 'sha256', 'sha384', 'sha512' ) as $algo ) {
			$new_data[ $algo ] = ( true === $overwrite || is_null( $data->$algo ) ) ? strval( Nunil_Capture::calculate_hash( $algo, $body, false ) ) : Utils::safe_strval( $data->$algo );
		}
		$format = array( '%s', '%s', '%s' );

		// The data and the formats of this row only: until 1.4.0 the inherited whitelist stayed for the next rows.
		if ( 1 === DB::get_ext_wl( (object) $new_data, Utils::safe_strval( $data->directive ), $id ) ) {
			$new_data['whitelist'] = 1;
			$format[]              = '%d';
		}

		return false !== DB::update_ext_hashes( $new_data, $id, $format );
	}
}
