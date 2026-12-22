<?php declare(strict_types=1);
/**
 * "Use hashes" button of the notice about nonces and page caches.
 */
final class Nunil_Use_HashesTest extends \WP_UnitTestCase {

	/**
	 * The admin part of the plugin.
	 *
	 * @var \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private $admin;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		update_option( 'active_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php' ) );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		delete_option( \NUNIL\Nunil_Page_Cache_Check::OPTION );
		$plugin      = new \NUNIL\includes\No_Unsafe_Inline();
		$this->admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		unset( $_GET['nunil-hashes'], $_GET['tab'] );
	}

	public function tear_down(): void {
		unset( $_GET['nunil-hashes'], $_GET['tab'] );
		delete_option( \NUNIL\Nunil_Page_Cache_Check::OPTION );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Adds an external script to the database.
	 *
	 * @param string $src       The address.
	 * @param bool   $with_hash True to store its hashes.
	 * @param int    $whitelist 1 if whitelisted.
	 * @return void
	 */
	private static function external_script( string $src, bool $with_hash, int $whitelist = 1 ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'nunil_external_scripts',
			array(
				'directive'  => 'script-src',
				'tagname'    => 'script',
				'src_attrib' => $src,
				'sha256'     => $with_hash ? str_repeat( 'a', 43 ) . '=' : null,
				'sha384'     => $with_hash ? str_repeat( 'b', 64 ) : null,
				'sha512'     => $with_hash ? str_repeat( 'c', 86 ) . '==' : null,
				'whitelist'  => $whitelist,
			)
		);
	}

	public function test_hash_mode_options(): void {
		$options = \NUNIL\Nunil_Page_Cache::hash_mode_options(
			array(
				'inline_scripts_mode' => 'nonce',
				'script-src_mode'     => 'nonce',
				'style-src_mode'      => 'nonce',
				'other'               => 'kept',
			)
		);
		$this->assertSame( 'sha256', $options['inline_scripts_mode'] );
		$this->assertSame( 'hash', $options['script-src_mode'] );
		$this->assertSame( 'none', $options['style-src_mode'], 'No hashes for external stylesheets in CSP3' );
		$this->assertSame( 'kept', $options['other'] );
		$this->assertFalse( \NUNIL\Nunil_Page_Cache::uses_nonces( $options ) );

		$this->assertSame( 'sha384', \NUNIL\Nunil_Page_Cache::hash_mode_options( array( 'inline_scripts_mode' => 'sha384' ) )['inline_scripts_mode'] );
	}

	public function test_scripts_without_hash(): void {
		self::external_script( 'https://example.org/b.js', false );
		self::external_script( 'https://example.org/a.js', false );
		self::external_script( 'https://example.org/ok.js', true );
		self::external_script( 'https://example.org/not-whitelisted.js', false, 0 );
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'nunil_external_scripts', array( 'directive' => 'style-src', 'tagname' => 'link', 'src_attrib' => 'https://example.org/s.css', 'whitelist' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.Arrays.ArrayDeclarationSpacing

		$missing = \NUNIL\Nunil_Page_Cache::scripts_without_hash( array( 'sri_sha256' => 1 ) );
		$this->assertSame( array( 'https://example.org/a.js', 'https://example.org/b.js' ), array_column( $missing, 'src_attrib' ), 'Whitelisted scripts only, sorted' );

		$this->assertSame( array( 'sha256' ), \NUNIL\Nunil_Page_Cache::sri_algorithms( array() ), 'sha256 by default' );
		$this->assertSame( array( 'sha384', 'sha512' ), \NUNIL\Nunil_Page_Cache::sri_algorithms( array( 'sri_sha384' => 1, 'sri_sha512' => 1 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	public function test_the_notice_offers_the_button_with_nonces_and_a_cache(): void {
		$this->assertStringNotContainsString( 'nunil-use-hashes-form', $this->admin->page_cache_notice(), 'No cache' );

		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		$notice = $this->admin->page_cache_notice();
		$this->assertStringContainsString( 'nunil-use-hashes-form', $notice );
		$this->assertStringContainsString( 'data-nunil-missing="0"', $notice );
		$this->assertStringContainsString( 'name="action" value="nunil_use_hashes"', $notice );
		$this->assertStringContainsString( 'nunil_use_hashes_nonce', $notice );
		$this->assertStringNotContainsString( 'nunil-scripts-without-hash', $notice );

		self::external_script( 'https://example.org/a.js?x=1&y=2', false );
		$notice = $this->admin->page_cache_notice();
		$this->assertStringContainsString( 'data-nunil-missing="1"', $notice );
		$this->assertStringContainsString( 'nunil-scripts-without-hash', $notice );
		$this->assertStringContainsString( 'tab=external', $notice );
		$this->assertStringContainsString( '<code>https://example.org/a.js?x=1&amp;y=2</code>', $notice );
	}

	public function test_the_notice_also_after_a_failed_check_without_a_known_cache(): void {
		update_option(
			\NUNIL\Nunil_Page_Cache_Check::OPTION,
			array(
				'status' => 'repeated_nonce',
				'time'   => time(),
				'url'    => home_url( '/' ),
				'detail' => '',
			)
		);
		$this->assertStringContainsString( 'nunil-use-hashes-form', $this->admin->page_cache_notice(), 'A cache of a proxy or a CDN' );
	}

	public function test_long_lists_are_cut(): void {
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		for ( $i = 0; $i < 13; $i++ ) {
			self::external_script( 'https://example.org/' . $i . '.js', false );
		}
		$notice = $this->admin->page_cache_notice();
		$this->assertSame( 10, substr_count( $notice, '<li><a ' ) );
		$this->assertStringContainsString( 'and 3 more scripts', $notice );
		$this->assertStringContainsString( 'data-nunil-missing="13"', $notice );
	}

	public function test_apply_hash_mode_and_the_notice_after(): void {
		update_option( 'active_plugins', array( 'w3-total-cache/w3-total-cache.php' ) );
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), array( 'sri_script' => 0, 'sri_sha256' => 0 ) ) );

		$options = $this->admin->apply_hash_mode();
		$this->assertSame( 'sha256', $options['inline_scripts_mode'] );
		$this->assertSame( 'hash', $options['script-src_mode'] );
		$this->assertSame( 'none', $options['style-src_mode'] );
		$this->assertSame( 1, $options['sri_script'], 'Subresource Integrity enabled by sanitize_options()' );
		$this->assertSame( 1, $options['sri_sha256'] );

		$notice = $this->admin->page_cache_notice();
		$this->assertStringNotContainsString( 'nunil-use-hashes-form', $notice, 'No nonces any more' );
		$this->assertStringNotContainsString( 'nunil-hashes-enabled-notice', $notice, 'Only after the button' );

		$_GET['nunil-hashes'] = '1';
		self::external_script( 'https://example.org/a.js', false );
		$notice = $this->admin->page_cache_notice();
		$this->assertStringContainsString( 'nunil-hashes-enabled-notice', $notice );
		$this->assertStringContainsString( 'Rehash', $notice );
		$this->assertStringContainsString( '<code>https://example.org/a.js</code>', $notice );
	}

	public function test_the_table_marks_missing_hashes(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-external-list.php';
		// WP_List_Table reads $hook_suffix through WP_Screen::get(): undefined index with WordPress < 6.1.
		$GLOBALS['hook_suffix'] = isset( $GLOBALS['hook_suffix'] ) ? $GLOBALS['hook_suffix'] : ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin screen in a test.
		$table                  = new \NUNIL\admin\partials\No_Unsafe_Inline_External_List();
		$item  = array(
			'ID'         => 1,
			'directive'  => 'script-src',
			'tagname'    => 'script',
			'src_attrib' => 'https://example.org/a.js',
			'sha256'     => null,
			'sha384'     => '',
			'sha512'     => null,
			'whitelist'  => 1,
		);
		foreach ( array( 'column_sha256', 'column_sha384', 'column_sha512' ) as $column ) {
			$this->assertStringContainsString( 'nunil-hash-missing', $table->$column( $item ), $column );
		}
		$item['directive'] = 'img-src';
		$item['tagname']   = 'img';
		$this->assertStringNotContainsString( 'nunil-hash-missing', $table->column_sha256( $item ), 'Not needed' );
	}
}
