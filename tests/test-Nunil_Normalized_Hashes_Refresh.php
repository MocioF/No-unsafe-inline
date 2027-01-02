<?php declare(strict_types=1);
/**
 * The normalized hashes are computed again when the forms of the tokens change (plugin 1.4.0).
 */

use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\Nunil_Lib_Utils as Utils;

final class Nunil_Normalized_Hashes_RefreshTest extends \WP_UnitTestCase {

	const UUID = '123e4567-e89b-12d3-a456-426614174000';

	public function set_up(): void {
		parent::set_up();
		Utils::reset_normalized_tokens();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'no_unsafe_inline_normalized_tokens' );
		Utils::reset_normalized_tokens();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'nunil_' . $name;
	}

	private static function add_uuid_form(): void {
		add_filter(
			'no_unsafe_inline_normalized_tokens',
			function ( $forms ) {
				$forms[] = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
				return $forms;
			}
		);
		Utils::reset_normalized_tokens();
	}

	/**
	 * Inserts an inline script and an event handler with a UUID, and a script with a nonce.
	 *
	 * @return array<string, int>
	 */
	private static function insert_rows(): array {
		global $wpdb;
		$ids = array();
		foreach (
			array(
				'uuid'  => 'var id = "' . self::UUID . '";',
				'nonce' => 'var n = "0123456789";',
			) as $key => $script
		) {
			$wpdb->insert(
				self::table( 'inline_scripts' ),
				array(
					'directive'         => 'script-src',
					'tagname'           => 'script',
					'script'            => $script,
					'sha256'            => $key,
					'normalized_sha256' => DB::normalized_hash( $script, true ),
				)
			);
			$ids[ $key ] = (int) $wpdb->insert_id;
		}
		$handler = 'go("' . self::UUID . '")';
		$wpdb->insert(
			self::table( 'event_handlers' ),
			array(
				'tagname'           => 'a',
				'event_attribute'   => 'onclick',
				'script'            => $handler,
				'sha256'            => 'evh',
				'normalized_sha256' => DB::normalized_hash( $handler, true ),
			)
		);
		$ids['evh'] = (int) $wpdb->insert_id;
		return $ids;
	}

	private static function normalized( string $table, int $id ): ?string {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT `normalized_sha256` FROM ' . $table . ' WHERE `ID` = %d', $id ) ); // phpcs:ignore WordPress.DB
		return null === $value ? null : (string) $value;
	}

	public function test_the_fingerprint_is_stored_by_the_creation_of_the_tables(): void {
		$this->assertSame( Utils::normalized_tokens_fingerprint(), get_option( DB::NORMALIZED_TOKENS_OPTION ) );
		$this->assertFalse( DB::maybe_refresh_normalized_hashes() );
	}

	public function test_a_new_form_computes_the_hashes_again(): void {
		$ids   = self::insert_rows();
		$nonce = self::normalized( self::table( 'inline_scripts' ), $ids['nonce'] );
		$this->assertNull( self::normalized( self::table( 'inline_scripts' ), $ids['uuid'] ) );
		$this->assertNull( self::normalized( self::table( 'event_handlers' ), $ids['evh'] ) );
		$this->assertNotNull( $nonce );

		self::add_uuid_form();
		$this->assertTrue( DB::maybe_refresh_normalized_hashes(), 'Until 1.4.0-dev the rows kept the hashes computed with the old forms' );

		$this->assertSame( DB::normalized_hash( 'var id = "' . self::UUID . '";', true ), self::normalized( self::table( 'inline_scripts' ), $ids['uuid'] ) );
		$this->assertSame( DB::normalized_hash( 'go("' . self::UUID . '")', true ), self::normalized( self::table( 'event_handlers' ), $ids['evh'] ) );
		$this->assertSame( $nonce, self::normalized( self::table( 'inline_scripts' ), $ids['nonce'] ) );
		$this->assertSame( Utils::normalized_tokens_fingerprint(), get_option( DB::NORMALIZED_TOKENS_OPTION ) );

		// Once: the forms did not change again.
		$this->assertFalse( DB::maybe_refresh_normalized_hashes() );
	}

	public function test_a_removed_form_clears_the_hashes(): void {
		self::add_uuid_form();
		DB::maybe_refresh_normalized_hashes();
		$ids = self::insert_rows();
		$this->assertNotNull( self::normalized( self::table( 'inline_scripts' ), $ids['uuid'] ) );

		remove_all_filters( 'no_unsafe_inline_normalized_tokens' );
		Utils::reset_normalized_tokens();
		$this->assertTrue( DB::maybe_refresh_normalized_hashes() );

		$this->assertNull( self::normalized( self::table( 'inline_scripts' ), $ids['uuid'] ) );
		$this->assertNull( self::normalized( self::table( 'event_handlers' ), $ids['evh'] ) );
		$this->assertNotNull( self::normalized( self::table( 'inline_scripts' ), $ids['nonce'] ) );
	}

	public function test_nothing_is_done_before_db_version_1_2(): void {
		update_option( 'no-unsafe-inline_db_version', '1.1' );
		self::add_uuid_form();
		$this->assertFalse( DB::maybe_refresh_normalized_hashes() );
		update_option( 'no-unsafe-inline_db_version', NO_UNSAFE_INLINE_DB_VERSION );
	}

	public function test_a_site_without_the_fingerprint_computes_the_hashes_once(): void {
		// A site updated to a 1.4.0 development version before the fingerprint existed.
		delete_option( DB::NORMALIZED_TOKENS_OPTION );
		$this->assertTrue( DB::maybe_refresh_normalized_hashes() );
		$this->assertFalse( DB::maybe_refresh_normalized_hashes() );
	}
}
