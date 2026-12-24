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
		return array(
			'headers'  => array(),
			'body'     => 'window.nunilSchedule = 1;',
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
}
