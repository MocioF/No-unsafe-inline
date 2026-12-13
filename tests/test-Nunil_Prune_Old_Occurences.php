<?php declare(strict_types=1);
/**
 * Deletion of the occurrences not seen for more than n days (fixed in 1.4.0: until 1.3.x
 * no occurrence was ever deleted).
 */

use NUNIL\Nunil_Lib_Db as DB;

final class Nunil_Prune_Old_OccurencesTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'nunil_occurences' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Inserts an occurrence last seen $age seconds ago, with the clock used by the plugin.
	 *
	 * @param int    $age   Seconds since the occurrence was last seen.
	 * @param string $table The internal table name.
	 * @return int The occurrence ID.
	 */
	private static function occurrence( $age, $table = 'inline_scripts' ): int {
		global $wpdb;
		static $item = 0;
		++$item;
		$id = DB::insert_occ_in_db( $item, $table, 'https://example.org/page-' . $item );
		$wpdb->update(
			$wpdb->prefix . 'nunil_occurences',
			array( 'lastseen' => wp_date( 'Y-m-d H:i:s', time() - $age ) ),
			array( 'ID' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		return $id;
	}

	/**
	 * IDs of the occurrences in the table.
	 *
	 * @return array<int>
	 */
	private static function ids(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( 'SELECT ID FROM ' . $wpdb->prefix . 'nunil_occurences ORDER BY ID' ) );
	}

	/**
	 * Site time zones far from UTC on both sides.
	 *
	 * @return array<string, array{string}>
	 */
	public function timezones(): array {
		return array(
			'UTC'                => array( 'UTC' ),
			'Pacific/Kiritimati' => array( 'Pacific/Kiritimati' ),
			'Etc/GMT+12'         => array( 'Etc/GMT+12' ),
			'Europe/Rome'        => array( 'Europe/Rome' ),
		);
	}

	/**
	 * @dataProvider timezones
	 */
	public function test_deletes_only_old_occurrences( string $timezone ): void {
		update_option( 'timezone_string', $timezone );
		$old    = self::occurrence( 181 * DAY_IN_SECONDS );
		$older  = self::occurrence( 400 * DAY_IN_SECONDS, 'event_handlers' );
		$recent = self::occurrence( 179 * DAY_IN_SECONDS );
		$now    = self::occurrence( 0 );

		$this->assertSame( 2, DB::delete_old_occurence( 180 ) );
		$this->assertSame( array( $recent, $now ), self::ids() );
		$this->assertNotContains( $old, self::ids() );
		$this->assertNotContains( $older, self::ids() );

		$this->assertSame( 0, DB::delete_old_occurence( 180 ) );
	}

	public function test_filter_by_table(): void {
		$script = self::occurrence( 200 * DAY_IN_SECONDS );
		$event  = self::occurrence( 200 * DAY_IN_SECONDS, 'event_handlers' );

		$this->assertSame( 1, DB::delete_old_occurence( 180, 'event_handlers' ) );
		$this->assertSame( array( $script ), self::ids() );
		$this->assertNotContains( $event, self::ids() );
	}

	public function test_prune_message(): void {
		$prune = new \NUNIL\Nunil_Prune_Db();
		self::occurrence( 200 * DAY_IN_SECONDS );
		self::occurrence( 300 * DAY_IN_SECONDS );
		self::occurrence( DAY_IN_SECONDS );

		$this->assertStringContainsString( 'Deleted 2 occurrences older than 180 days', $prune->prune_old_occurences() );
		$this->assertStringContainsString( 'No occurence found older than 180 days', $prune->prune_old_occurences() );
		$this->assertCount( 1, self::ids() );
	}
}
