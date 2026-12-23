<?php declare(strict_types=1);
/**
 * External resources updated after the update of a plugin or of the core (Nunil_Script_Upgrader).
 */
use NUNIL\Nunil_Script_Upgrader as Upgrader;

final class Nunil_Script_UpgraderTest extends \WP_UnitTestCase {

	/**
	 * Answers of the simulated server: URL => status (0 = network error).
	 *
	 * @var array<string, int>
	 */
	private $answers = array();

	/**
	 * Files of the test plugins.
	 *
	 * @var array<string>
	 */
	private $files = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$this->answers = array();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		delete_transient( 'nunil_upgrading_assets' );
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				rmdir( dirname( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The simulated server.
	 *
	 * @param false|array<mixed>|\WP_Error $response The response.
	 * @param array<mixed>                 $args     The arguments.
	 * @param string                       $url      The URL.
	 * @return array<mixed>|\WP_Error
	 */
	public function answer( $response, $args, $url ) {
		$status = isset( $this->answers[ $url ] ) ? $this->answers[ $url ] : 404;
		if ( 0 === $status ) {
			return new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		return array(
			'headers'  => array(),
			'body'     => 'content of ' . $url,
			'response' => array(
				'code'    => $status,
				'message' => 200 === $status ? 'OK' : 'Not Found',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Creates a plugin with a version.
	 *
	 * @param string $slug    The slug.
	 * @param string $version The version.
	 * @return string The plugin file, relative to the plugins folder.
	 */
	private function plugin( string $slug, string $version ): string {
		$file = WP_PLUGIN_DIR . '/' . $slug . '/' . $slug . '.php';
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		file_put_contents( $file, "<?php\n/**\n * Plugin Name: " . $slug . "\n * Version: " . $version . "\n */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->files[] = $file;
		return $slug . '/' . $slug . '.php';
	}

	/**
	 * Adds an external row with hashes.
	 *
	 * @param string $directive The directive.
	 * @param string $tagname   The tag name.
	 * @param string $url       The URL.
	 * @return int
	 */
	private static function external( string $directive, string $tagname, string $url ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'nunil_external_scripts',
			array(
				'directive'  => $directive,
				'tagname'    => $tagname,
				'src_attrib' => $url,
				'sha256'     => 'old256',
				'sha384'     => 'old384',
				'sha512'     => 'old512',
				'whitelist'  => 1,
			)
		);
		return intval( $wpdb->insert_id );
	}

	/**
	 * A row of external_scripts.
	 *
	 * @param int $id The ID.
	 * @return array<string, mixed>|null
	 */
	private static function row( int $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'nunil_external_scripts WHERE ID = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * URLs with a new version.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public function urls(): array {
		return array(
			'ver'            => array( 'https://example.org/a.js?ver=1.2', '1.2', '1.3', 'https://example.org/a.js?ver=1.3' ),
			'other params'   => array( 'https://example.org/a.js?x=1.2&ver=1.2&y=2', '1.2', '1.3', 'https://example.org/a.js?x=1.2&ver=1.3&y=2' ),
			'longer version' => array( 'https://example.org/a.js?ver=11.2', '1.2', '1.3', 'https://example.org/a.js?ver=11.2' ),
			'in the path'    => array( 'https://example.org/jquery-1.2.min.js?ver=1.2', '1.2', '1.3', 'https://example.org/jquery-1.2.min.js?ver=1.3' ),
			'fragment'       => array( 'https://example.org/a.css?ver=1.2#x', '1.2', '1.3', 'https://example.org/a.css?ver=1.3#x' ),
			'encoded'        => array( 'https://example.org/a.js?ver=1.0%2Bbuild', '1.0+build', '2.0+build', 'https://example.org/a.js?ver=2.0%2Bbuild' ),
			'no ver'         => array( 'https://example.org/a.js?v=1.2', '1.2', '1.3', 'https://example.org/a.js?v=1.2' ),
			'no old version' => array( 'https://example.org/a.js?ver=1.2', '', '1.3', 'https://example.org/a.js?ver=1.2' ),
			'dollar'         => array( 'https://example.org/a.js?ver=1', '1', '$1', 'https://example.org/a.js?ver=$1' ),
		);
	}

	/**
	 * The new URL.
	 *
	 * @dataProvider urls
	 * @param string $url     The URL.
	 * @param string $oldver  The old version.
	 * @param string $newver  The new version.
	 * @param string $new_url The new URL.
	 * @return void
	 */
	public function test_new_src_attrib( string $url, string $oldver, string $newver, string $new_url ): void {
		$this->assertSame( $new_url, Upgrader::new_src_attrib( $url, $oldver, $newver ) );
	}

	public function test_the_old_version_is_recorded_without_temp_backup(): void {
		$plugin = $this->plugin( 'nunil-foo', '1.0' );
		Upgrader::set_info_from_upgrader_pre_install( true, array( 'plugin' => $plugin ) );
		$this->assertSame(
			array(
				array(
					'type'   => 'plugin',
					'slug'   => 'nunil-foo',
					'oldver' => '1.0',
				),
			),
			get_transient( 'nunil_upgrading_assets' ),
			'temp_backup exists only since WordPress 6.3'
		);
	}

	public function test_a_plugin_update(): void {
		$plugin = $this->plugin( 'nunil-foo', '1.0' );
		$this->plugin( 'nunil-foo-extra', '1.0' );
		$base = trailingslashit( plugins_url() );

		$updated  = self::external( 'script-src', 'script', $base . 'nunil-foo/a.js?ver=1.0' );
		$removed  = self::external( 'script-src', 'script', $base . 'nunil-foo/removed.js?ver=1.0' );
		$timeout  = self::external( 'script-src', 'script', $base . 'nunil-foo/slow.js?ver=1.0' );
		$image    = self::external( 'img-src', 'img', $base . 'nunil-foo/logo.png?ver=1.0' );
		$extra    = self::external( 'script-src', 'script', $base . 'nunil-foo-extra/a.js?ver=1.0' );
		$no_hash  = self::external( 'img-src', 'img', $base . 'nunil-foo/slow.png?ver=1.0' );
		$this->answers[ $base . 'nunil-foo/a.js?ver=1.1' ]    = 200;
		$this->answers[ $base . 'nunil-foo/slow.js?ver=1.1' ] = 0;
		$this->answers[ $base . 'nunil-foo/logo.png?ver=1.1' ] = 200;
		$this->answers[ $base . 'nunil-foo/slow.png?ver=1.1' ] = 0;

		Upgrader::set_info_from_upgrader_pre_install( true, array( 'plugin' => $plugin ) );
		$this->plugin( 'nunil-foo', '1.1' );
		Upgrader::update_external_script_entries(
			new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() ),
			array(
				'action'  => 'update',
				'type'    => 'plugin',
				'bulk'    => true,
				'plugins' => array( $plugin ),
			)
		);

		$row = self::row( $updated );
		$this->assertSame( $base . 'nunil-foo/a.js?ver=1.1', $row['src_attrib'] );
		$this->assertSame( \NUNIL\Nunil_Capture::calculate_hash( 'sha256', 'content of ' . $base . 'nunil-foo/a.js?ver=1.1', false ), $row['sha256'], 'Hashes of the new file' );

		$this->assertNull( self::row( $removed ), 'Not in the new version (404)' );

		$row = self::row( $timeout );
		$this->assertSame( $base . 'nunil-foo/slow.js?ver=1.1', $row['src_attrib'], 'Kept after a network error' );
		$this->assertNull( $row['sha256'], 'Without the hashes of the old file' );
		$this->assertNull( $row['sha512'] );

		$this->assertSame( $base . 'nunil-foo/logo.png?ver=1.1', self::row( $image )['src_attrib'] );
		$this->assertSame( 'old256', self::row( $image )['sha256'], 'No hashes needed: untouched' );
		$this->assertNotNull( self::row( $no_hash ), 'Kept after a network error (until 1.3.x deleted)' );

		$this->assertSame( $base . 'nunil-foo-extra/a.js?ver=1.0', self::row( $extra )['src_attrib'], 'Another plugin whose slug begins with the same letters' );
		$this->assertFalse( get_transient( 'nunil_upgrading_assets' ) );
	}

	public function test_a_single_file_plugin_changes_nothing(): void {
		$other = self::external( 'script-src', 'script', trailingslashit( plugins_url() ) . 'nunil-foo/a.js?ver=1.0' );
		set_transient(
			'nunil_upgrading_assets',
			array(
				array(
					'type'   => 'plugin',
					'slug'   => '.',
					'oldver' => '1.0',
				),
			)
		);
		Upgrader::update_external_script_entries(
			new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() ),
			array(
				'action'  => 'update',
				'type'    => 'plugin',
				'bulk'    => true,
				'plugins' => array( 'hello.php' ),
			)
		);
		$this->assertSame( trailingslashit( plugins_url() ) . 'nunil-foo/a.js?ver=1.0', self::row( $other )['src_attrib'], 'Until 1.3.x the slug "." matched every row' );
		$this->assertSame( 'old256', self::row( $other )['sha256'] );
	}

	public function test_a_core_update_reads_the_new_version_from_the_file(): void {
		global $wp_version;
		$installed = $wp_version;
		$asset     = self::external( 'style-src', 'link', includes_url( 'css/dashicons.min.css?ver=0.1' ) );
		$admin     = self::external( 'script-src', 'script', site_url( '/wp-admin/js/common.js?ver=0.1' ) );
		$plugin    = self::external( 'script-src', 'script', trailingslashit( plugins_url() ) . 'x/a.js?ver=0.1' );
		$this->answers[ includes_url( 'css/dashicons.min.css?ver=' . $installed ) ] = 200;
		$this->answers[ site_url( '/wp-admin/js/common.js?ver=' . $installed ) ]   = 200;

		$wp_version = '0.1'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- during update_core() the global is the old version.
		try {
			Upgrader::set_info_from_core_upgrader();
			Upgrader::update_external_script_entries(
				new \Core_Upgrader( new \Automatic_Upgrader_Skin() ),
				array(
					'action' => 'update',
					'type'   => 'core',
				)
			);
		} finally {
			$wp_version = $installed; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		$this->assertSame( includes_url( 'css/dashicons.min.css?ver=' . $installed ), self::row( $asset )['src_attrib'] );
		$this->assertSame( site_url( '/wp-admin/js/common.js?ver=' . $installed ), self::row( $admin )['src_attrib'] );
		$this->assertSame( trailingslashit( plugins_url() ) . 'x/a.js?ver=0.1', self::row( $plugin )['src_attrib'] );
	}
}
