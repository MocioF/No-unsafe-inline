<?php declare(strict_types=1);
/**
 * Actions of the tables of the whitelist tabs (process_bulk_action()) and the "Use hashes"
 * button (admin-post.php): nonces and capability.
 *
 * Until 1.3.x a bulk action in GET (?action=whitelist-bulk&_wpnonce=anything) with the
 * selection in POST ran without verifying any nonce: a form on another site could whitelist,
 * blacklist, delete or hash the rows.
 */
final class Nunil_List_Table_ActionsTest extends \WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-inline-list.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-events-list.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-external-list.php';
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		// WP_List_Table reads $hook_suffix through WP_Screen::get(): undefined index with WordPress < 6.1.
		$GLOBALS['hook_suffix'] = isset( $GLOBALS['hook_suffix'] ) ? $GLOBALS['hook_suffix'] : ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin screen in a test.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The tables: class, plural (nonce of the bulk actions), field of the selection, table, single nonce.
	 *
	 * @return array<string, array{string, string, string, string, string}>
	 */
	public function tables(): array {
		return array(
			'inline'   => array( 'No_Unsafe_Inline_Inline_List', 'nunil-inl-scripts', 'inl-select', 'inline_scripts', 'whitelist_inl_script_nonce' ),
			'events'   => array( 'No_Unsafe_Inline_Events_List', 'nunil-evh-scripts', 'evh-select', 'event_handlers', 'whitelist_evh_script_nonce' ),
			'external' => array( 'No_Unsafe_Inline_External_List', 'nunil-ext-scripts', 'ext-select', 'external_scripts', 'whitelist_ext_script_nonce' ),
		);
	}

	/**
	 * Adds a row not whitelisted.
	 *
	 * @param string $table The table.
	 * @return int
	 */
	private static function row( string $table ): int {
		switch ( $table ) {
			case 'inline_scripts':
				return \NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', 'alert(document.cookie)', false, true );
			case 'event_handlers':
				return \NUNIL\Nunil_Lib_Db::insert_evh_in_db(
					array(
						'tagname'         => 'img',
						'tagid'           => '',
						'event_attribute' => 'onerror',
						'script'          => 'alert(document.cookie)',
					)
				);
			default:
				return intval( \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', 'https://evil.example.net/x.js' ) );
		}
	}

	/**
	 * The whitelist column of a row.
	 *
	 * @param string $table The table.
	 * @param int    $id    The ID.
	 * @return string|null
	 */
	private static function whitelist( string $table, int $id ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT whitelist FROM ' . $wpdb->prefix . 'nunil_' . $table . ' WHERE ID = %d', $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Runs process_bulk_action() of a table.
	 *
	 * @param string $class The class.
	 * @return bool True if it died.
	 */
	private static function process( string $class ): bool {
		$_REQUEST = array_merge( $_GET, $_POST );
		$class    = '\\NUNIL\\admin\\partials\\' . $class;
		$list     = new $class();
		try {
			$list->process_bulk_action();
		} catch ( WPDieException $e ) {
			return true;
		}
		return false;
	}

	/**
	 * A bulk action in GET with a forged nonce does nothing.
	 *
	 * @dataProvider tables
	 * @param string $class  The class.
	 * @param string $plural The plural.
	 * @param string $field  The field of the selection.
	 * @param string $table  The table.
	 * @return void
	 */
	public function test_a_bulk_action_in_get_is_refused( string $class, string $plural, string $field, string $table ): void {
		$id    = self::row( $table );
		$_GET  = array(
			'action'   => 'whitelist-bulk',
			'_wpnonce' => 'forged',
		);
		$_POST = array( $field => array( strval( $id ) ) );
		$this->assertTrue( self::process( $class ) );
		$this->assertSame( '0', strval( self::whitelist( $table, $id ) ) );

		$_GET['action'] = 'delete-bulk';
		$this->assertTrue( self::process( $class ) );
		$this->assertNotNull( self::whitelist( $table, $id ), 'Not deleted' );
	}

	/**
	 * A bulk action with the nonce of the form.
	 *
	 * @dataProvider tables
	 * @param string $class  The class.
	 * @param string $plural The plural.
	 * @param string $field  The field of the selection.
	 * @param string $table  The table.
	 * @return void
	 */
	public function test_a_bulk_action_with_the_nonce_of_the_form( string $class, string $plural, string $field, string $table ): void {
		$id    = self::row( $table );
		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'bulk-' . $plural ),
			'action'   => 'whitelist-bulk',
			$field     => array( strval( $id ) ),
		);
		$this->assertFalse( self::process( $class ) );
		$this->assertSame( '1', strval( self::whitelist( $table, $id ) ) );

		$_POST['_wpnonce'] = 'forged';
		$_POST['action']   = 'blacklist-bulk';
		$this->assertTrue( self::process( $class ) );
		$this->assertSame( '1', strval( self::whitelist( $table, $id ) ) );
	}

	/**
	 * A single action needs its nonce.
	 *
	 * @dataProvider tables
	 * @param string $class  The class.
	 * @param string $plural The plural.
	 * @param string $field  The field of the selection.
	 * @param string $table  The table.
	 * @param string $nonce  The nonce of the whitelist action.
	 * @return void
	 */
	public function test_a_single_action_needs_its_nonce( string $class, string $plural, string $field, string $table, string $nonce ): void {
		$id   = self::row( $table );
		$_GET = array(
			'action'    => 'whitelist',
			'_wpnonce'  => 'forged',
			'script_id' => strval( $id ),
		);
		$this->assertTrue( self::process( $class ) );
		$this->assertSame( '0', strval( self::whitelist( $table, $id ) ) );

		$_GET['_wpnonce'] = wp_create_nonce( $nonce );
		$this->assertFalse( self::process( $class ) );
		$this->assertSame( '1', strval( self::whitelist( $table, $id ) ) );
	}

	/**
	 * Only for users who can manage options.
	 *
	 * @dataProvider tables
	 * @param string $class  The class.
	 * @param string $plural The plural.
	 * @param string $field  The field of the selection.
	 * @param string $table  The table.
	 * @param string $nonce  The nonce of the whitelist action.
	 * @return void
	 */
	public function test_only_for_administrators( string $class, string $plural, string $field, string $table, string $nonce ): void {
		$id = self::row( $table );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET = array(
			'action'    => 'whitelist',
			'_wpnonce'  => wp_create_nonce( $nonce ),
			'script_id' => strval( $id ),
		);
		$this->assertTrue( self::process( $class ) );
		$this->assertSame( '0', strval( self::whitelist( $table, $id ) ) );
	}


	/**
	 * The tables are marked as modified (models trained again) only after a change.
	 *
	 * @dataProvider tables
	 * @param string $class  The class.
	 * @param string $plural The plural.
	 * @param string $field  The field of the selection.
	 * @param string $table  The table.
	 * @param string $nonce  The nonce of the whitelist action.
	 * @return void
	 */
	public function test_the_table_is_marked_as_modified_only_after_a_change( string $class, string $plural, string $field, string $table, string $nonce ): void {
		$id    = self::row( $table );
		$times = array(
			'event_handlers'   => 1,
			'external_scripts' => 1,
			'inline_scripts'   => 1,
			'logs'             => 1,
			'occurences'       => 1,
		);
		update_option( 'no-unsafe-inline-dbtables-mtime', $times );

		$this->assertFalse( self::process( $class ), 'A view of the tab' );
		$this->assertSame( $times, get_option( 'no-unsafe-inline-dbtables-mtime' ), 'Until 1.3.x: inline_scripts for external, event_handlers for events' );

		$_GET = array(
			'action'    => 'whitelist',
			'_wpnonce'  => wp_create_nonce( $nonce ),
			'script_id' => strval( $id ),
		);
		$this->assertFalse( self::process( $class ) );
		$changed = (array) get_option( 'no-unsafe-inline-dbtables-mtime' );
		foreach ( $times as $name => $time ) {
			if ( $name === $table ) {
				$this->assertGreaterThan( 1, $changed[ $name ] );
			} else {
				$this->assertSame( 1, $changed[ $name ], $name );
			}
		}
	}

	public function test_use_hashes_needs_nonce_and_capability(): void {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$before = get_option( 'no-unsafe-inline' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		try {
			$admin->use_hashes();
			$this->fail( 'Without nonce' );
		} catch ( WPDieException $e ) {
			$this->assertSame( $before, get_option( 'no-unsafe-inline' ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['nunil_use_hashes_nonce'] = wp_create_nonce( 'nunil_use_hashes' );
		try {
			$admin->use_hashes();
			$this->fail( 'Without manage_options' );
		} catch ( WPDieException $e ) {
			$this->assertSame( $before, get_option( 'no-unsafe-inline' ) );
		}
	}
}
