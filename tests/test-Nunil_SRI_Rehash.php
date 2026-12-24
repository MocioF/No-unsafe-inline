<?php declare(strict_types=1);
/**
 * Hash / Rehash of the external resources (Nunil_SRI::put_hashes_in_db()): rows skipped and
 * whitelist inherited from a whitelisted row of the same directive with the same content.
 */
final class Nunil_SRI_RehashTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Every URL answers with the same file.
	 *
	 * @param false|array<mixed>|\WP_Error $response The response.
	 * @param array<mixed>                 $args     The arguments.
	 * @param string                       $url      The URL.
	 * @return array<mixed>
	 */
	public function answer( $response, $args, $url ) {
		if ( false !== strpos( $url, 'missing' ) ) {
			return array(
				'headers'  => array(),
				'body'     => 'Not Found',
				'response' => array(
					'code'    => 404,
					'message' => 'Not Found',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		return array(
			'headers'  => array(),
			'body'     => false !== strpos( $url, 'other' ) ? 'window.nunilOther = 1;' : 'window.nunilSchedule = 1;',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Adds an external row.
	 *
	 * @param string $directive The directive.
	 * @param string $tagname   The tag name.
	 * @param string $url       The URL.
	 * @param int    $whitelist 1 if whitelisted.
	 * @return int
	 */
	private static function external( string $directive, string $tagname, string $url, int $whitelist = 0 ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'nunil_external_scripts',
			array(
				'directive'  => $directive,
				'tagname'    => $tagname,
				'src_attrib' => $url,
				'whitelist'  => $whitelist,
			)
		);
		return intval( $wpdb->insert_id );
	}

	/**
	 * A row.
	 *
	 * @param int $id The ID.
	 * @return array<string, mixed>
	 */
	private static function row( int $id ): array {
		global $wpdb;
		return (array) $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'nunil_external_scripts WHERE ID = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public function test_rows_whose_hashes_are_not_used_are_skipped(): void {
		$v_capt_img = self::external( 'img-src', 'v-capt', 'https://example.org/b.png' );
		$image      = self::external( 'img-src', 'img', 'https://example.org/a.png' );
		$script     = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=1' );

		( new \NUNIL\Nunil_SRI() )->put_hashes_in_db( array( $v_capt_img, $image, $script ), true );

		$this->assertNull( self::row( $v_capt_img )['sha256'], 'As the single action, which the table does not offer' );
		$this->assertNull( self::row( $image )['sha256'] );
		$this->assertNotNull( self::row( $script )['sha256'] );
	}

	public function test_the_scripts_from_the_reports_are_hashed(): void {
		// Since 1.4.0 their integrity is set by no-unsafe-inline-fix-style.js in hash mode.
		$v_capt = self::external( 'script-src', 'v-capt', 'https://example.org/schedule.js?ver=1' );

		( new \NUNIL\Nunil_SRI() )->put_hashes_in_db( $v_capt, true );

		$this->assertNotNull( self::row( $v_capt )['sha256'] );
	}

	public function test_a_new_url_of_a_whitelisted_file_inherits_the_whitelist(): void {
		$sri = new \NUNIL\Nunil_SRI();
		$old = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=1', 1 );
		$sri->put_hashes_in_db( $old, true );
		$new = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=2' );

		$sri->put_hashes_in_db( $new, true );

		$this->assertSame( '1', strval( self::row( $new )['whitelist'] ) );
	}

	public function test_the_whitelist_is_not_inherited_from_another_directive(): void {
		$sri   = new \NUNIL\Nunil_SRI();
		$style = self::external( 'style-src', 'link', 'https://example.org/same.css', 1 );
		$sri->put_hashes_in_db( $style, true );
		$script = self::external( 'script-src', 'script', 'https://example.org/same.js' );

		$sri->put_hashes_in_db( $script, true );

		$this->assertSame( '0', strval( self::row( $script )['whitelist'] ), 'Until 1.3.x any directive' );
	}

	public function test_the_whitelist_is_inherited_only_from_whitelisted_rows(): void {
		$sri   = new \NUNIL\Nunil_SRI();
		$first = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=1' );
		$sri->put_hashes_in_db( $first, true );
		$wl = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=2', 1 );
		$sri->put_hashes_in_db( $wl, true );
		$third = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=3' );

		$sri->put_hashes_in_db( $third, true );
		$sri->put_hashes_in_db( $first, true );

		$this->assertSame( '1', strval( self::row( $third )['whitelist'] ), 'Until 1.3.x the first row with the hashes, not whitelisted' );
		$this->assertSame( '1', strval( self::row( $first )['whitelist'] ), 'Until 1.3.x the row itself could be found' );
	}

	public function test_a_row_that_cannot_be_fetched_does_not_stop_the_others(): void {
		$first   = self::external( 'script-src', 'script', 'https://example.org/missing-1.js' );
		$script  = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=1' );
		$second  = self::external( 'script-src', 'script', 'https://example.org/missing-2.js' );
		$image   = self::external( 'img-src', 'img', 'https://example.org/a.png' );
		$sri     = new \NUNIL\Nunil_SRI();
		$message = '';
		try {
			$sri->put_hashes_in_db( array( $first, $script, $second, $image ), true );
		} catch ( \NUNIL\Nunil_Exception $e ) {
			$message = $e->getMessage();
		}
		$this->assertNotNull( self::row( $script )['sha256'], 'Until 1.4.0 the first error stopped the next rows' );
		$this->assertStringContainsString( 'Unable to hash 2 resources', $message );
		$this->assertStringContainsString( 'missing-1.js', $message );
		$this->assertStringContainsString( 'missing-2.js', $message );
		$result = $sri->last_result();
		$this->assertSame( 1, $result['done'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertSame( array( $first, $second ), array_keys( $result['failed'] ) );
	}

	public function test_one_row_that_cannot_be_fetched_gives_its_exception(): void {
		$missing = self::external( 'script-src', 'script', 'https://example.org/missing.js' );
		$this->expectException( \NUNIL\Nunil_Exception::class );
		$this->expectExceptionCode( 2003 );
		$this->expectExceptionMessage( 'HTTP 404' );
		( new \NUNIL\Nunil_SRI() )->put_hashes_in_db( $missing, true );
	}

	public function test_the_inherited_whitelist_is_not_given_to_the_next_rows(): void {
		$sri = new \NUNIL\Nunil_SRI();
		$old = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=1', 1 );
		$sri->put_hashes_in_db( $old, true );
		$new   = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=2' );
		$other = self::external( 'script-src', 'script', 'https://example.org/other.js' );

		$sri->put_hashes_in_db( array( $new, $other ), true );

		$this->assertSame( '1', strval( self::row( $new )['whitelist'] ) );
		$this->assertSame( '0', strval( self::row( $other )['whitelist'] ), 'Until 1.4.0 it got the whitelist of the previous row' );
	}

	public function test_the_table_shows_the_outcome(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['hook_suffix'] = isset( $GLOBALS['hook_suffix'] ) ? $GLOBALS['hook_suffix'] : ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin screen in a test.
		$ok       = self::external( 'script-src', 'script', 'https://example.org/schedule.js?ver=1' );
		$missing  = self::external( 'script-src', 'script', 'https://example.org/missing.js' );
		$_POST    = array(
			'_wpnonce'   => wp_create_nonce( 'bulk-nunil-ext-scripts' ),
			'action'     => 'rehash-bulk',
			'ext-select' => array( strval( $missing ), strval( $ok ) ),
		);
		$_REQUEST = $_POST;
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-external-list.php';
		$list = new \NUNIL\admin\partials\No_Unsafe_Inline_External_List();
		$list->process_bulk_action();
		ob_start();
		$list->print_notices();
		$html     = (string) ob_get_clean();
		$_POST    = array();
		$_REQUEST = array();

		$this->assertNotNull( self::row( $ok )['sha256'] );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'Hashes computed for 1 resource.', $html );
		$this->assertStringContainsString( 'Not computed for 1 resource:', $html );
		$this->assertStringContainsString( 'ID ' . $missing . ': Unable to fetch https://example.org/missing.js', $html );
	}
}
