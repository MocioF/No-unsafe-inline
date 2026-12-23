<?php declare(strict_types=1);
/**
 * The message of a file that cannot be fetched to compute its hashes.
 */
final class Nunil_SRI_Fetch_ErrorTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	public function test_an_untrusted_certificate_explains_what_to_do(): void {
		$error   = new \WP_Error( 'http_request_failed', "cURL error 60: SSL: certificate subject name 'buildkitsandbox' does not match target hostname 'localhost'" );
		$message = \NUNIL\Nunil_SRI::fetch_error_message( 'https://localhost/wp-includes/css/dashicons.min.css', $error );
		$this->assertStringContainsString( 'Unable to fetch https://localhost/wp-includes/css/dashicons.min.css', $message );
		$this->assertStringContainsString( 'cURL error 60', $message );
		$this->assertStringContainsString( 'Use Subresource Integrity', $message );
	}

	public function test_other_errors_only_show_the_error(): void {
		$message = \NUNIL\Nunil_SRI::fetch_error_message( 'https://example.org/a.js', new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) );
		$this->assertStringContainsString( 'cURL error 28', $message );
		$this->assertStringNotContainsString( 'Use Subresource Integrity', $message );
	}

	public function test_the_exception_of_put_hashes_in_db(): void {
		$id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', 'https://localhost/test-fetch-error.js' );
		add_filter(
			'pre_http_request',
			function () {
				return new \WP_Error( 'http_request_failed', 'cURL error 60: SSL certificate problem: self-signed certificate' );
			}
		);
		try {
			( new \NUNIL\Nunil_SRI() )->put_hashes_in_db( $id, true );
			$this->fail( 'No exception' );
		} catch ( \NUNIL\Nunil_Exception $ex ) {
			$this->assertStringContainsString( 'self-signed certificate', $ex->getMessage() );
			$this->assertStringContainsString( 'Use Subresource Integrity', $ex->getMessage() );
		}
	}

	public function test_an_error_page_is_not_hashed(): void {
		$id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', 'https://localhost/test-not-found.js' );
		add_filter(
			'pre_http_request',
			function () {
				return array(
					'headers'  => array(),
					'body'     => '<html>Not found</html>',
					'response' => array(
						'code'    => 404,
						'message' => 'Not Found',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);
		try {
			( new \NUNIL\Nunil_SRI() )->put_hashes_in_db( $id, true );
			$this->fail( 'No exception' );
		} catch ( \NUNIL\Nunil_Exception $ex ) {
			$this->assertSame( 2003, $ex->getCode() );
			$this->assertStringContainsString( 'HTTP 404 Not Found', $ex->getMessage() );
		}
		$row = \NUNIL\Nunil_Lib_Db::get_ext_hashes_from_id( $id );
		$this->assertNotNull( $row );
		$this->assertNull( $row->sha256, 'No hash of the error page' );
	}

	public function test_a_file_is_hashed(): void {
		$id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', 'https://localhost/test-ok.js' );
		add_filter(
			'pre_http_request',
			function () {
				return array(
					'headers'  => array(),
					'body'     => 'var a = 1;',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);
		( new \NUNIL\Nunil_SRI() )->put_hashes_in_db( $id, true );
		$row = \NUNIL\Nunil_Lib_Db::get_ext_hashes_from_id( $id );
		$this->assertNotNull( $row );
		$this->assertSame( base64_encode( hash( 'sha256', 'var a = 1;', true ) ), $row->sha256 );
	}
}
