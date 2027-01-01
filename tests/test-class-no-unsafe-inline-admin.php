<?php

final class No_Unsafe_Inline_AdminTest extends \WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down() {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	public function test_nunil_upgrade() {
		$real_file              = 'mu-plugin/no-unsafe-inline-output-buffering.php';
		$new_ver_mu_plugin_hash = md5_file( $real_file );

		$fake_file = fopen( WPMU_PLUGIN_DIR . '/no-unsafe-inline-output-buffering.php', 'w' );
		$txt       = "Just a line of text\n";
		fwrite( $fake_file, $txt );
		fclose( $fake_file );
		$fake_file           = WPMU_PLUGIN_DIR . '/no-unsafe-inline-output-buffering.php';
		$fake_mu_plugin_hash = md5_file( $fake_file );

		$this->assertSame(
			'e774ee31595929248c0cffdc1c5d6765',
			$fake_mu_plugin_hash
		);

		$this->assertFalse( $new_ver_mu_plugin_hash === $fake_mu_plugin_hash );

		$version_option = get_option( 'no-unsafe-inline_version' );

		$fake_version = '0.0.1';

		update_option( 'no-unsafe-inline_version', '0.0.1' );

		// sets old options
		$plugin_options                                      = array();
		$plugin_options['default-src_enabled']               = 1;
		$plugin_options['script-src_enabled']                = 1;
		$plugin_options['style-src_enabled']                 = 1;
		$plugin_options['img-src_enabled']                   = 1;
		$plugin_options['font-src_enabled']                  = 1;
		$plugin_options['connect-src_enabled']               = 1;
		$plugin_options['media-src_enabled']                 = 1;
		$plugin_options['object-src_enabled']                = 1;
		$plugin_options['child-src_enabled']                 = 1;
		$plugin_options['frame-src_enabled']                 = 1;
		$plugin_options['worker-src_enabled']                = 1;
		$plugin_options['manifest-src_enabled']              = 1;
		$plugin_options['base-uri_enabled']                  = 1;
		$plugin_options['form-action_enabled']               = 1;
		$plugin_options['frame-ancestors_enabled']           = 1;
		$plugin_options['external_host_mode']                = 'sch-host';
		$plugin_options['hash_in_script-src']                = 1;
		$plugin_options['hash_in_style-src']                 = 1;
		$plugin_options['hash_in_img-src']                   = 0;
		$plugin_options['hash_in_all']                       = 0;
		$plugin_options['sri_sha256']                        = 1;
		$plugin_options['sri_sha384']                        = 0;
		$plugin_options['sri_sha512']                        = 0;
		$plugin_options['sri_script']                        = 1;
		$plugin_options['sri_link']                          = 1;
		$plugin_options['inline_scripts_mode']               = 'nonce';
		$plugin_options['use_strict-dynamic']                = 0;
		$plugin_options['no-unsafe-inline_upgrade_insecure'] = 1;
		$plugin_options['protect_admin']                     = 1;
		$plugin_options['admin_nonces']                      = 1;
		$plugin_options['use_unsafe-hashes']                 = 0;
		$plugin_options['fix_setattribute_style']            = 1;
		$plugin_options['add_wl_by_cluster_to_db']           = 1;
		$plugin_options['log_level']                         = 'error';
		$plugin_options['log_driver']                        = 'db';
		$plugin_options['remove_tables']                     = 0;
		$plugin_options['remove_options']                    = 0;
		$plugin_options['use_reports']                       = 0;
		$plugin_options['group_name']                        = 'csp-endpoint';
		$plugin_options['max_age']                           = 10886400;
		$plugin_options['max_response_header_size']          = 8192;
		$plugin_options['violation_reports_per_minute']      = 300;

		update_option( 'no-unsafe-inline', $plugin_options );

		$options = get_option( 'no-unsafe-inline' );

		$this->assertSame(
			$options,
			$plugin_options
		);

		$assertvalue = array_key_exists( 'hash_in_script-src', $options );
		$this->assertTrue(
			$assertvalue
		);
		$assertvalue = array_key_exists( 'hash_in_style-src', $options );
		$this->assertTrue(
			$assertvalue
		);

		$assertvalue = array_key_exists( 'hash_in_img-src', $options );
		$this->assertTrue(
			$assertvalue
		);

		$assertvalue = array_key_exists( 'hash_in_all', $options );
		$this->assertTrue(
			$assertvalue
		);

		$plugin = new \NUNIL\includes\No_Unsafe_Inline();

		$admin = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$admin->nunil_upgrade();

		$expected = $new_ver_mu_plugin_hash;
		$new_file = WPMU_PLUGIN_DIR . '/no-unsafe-inline-output-buffering.php';
		$response = md5_file( $new_file );

		$this->assertSame(
			$response,
			$expected
		);

		$options = get_option( 'no-unsafe-inline' );

		$assertvalue = ! array_key_exists( 'hash_in_script-src', $options );
		$this->assertTrue(
			$assertvalue
		);

		$assertvalue = ! array_key_exists( 'hash_in_style-src', $options );
		$this->assertTrue(
			$assertvalue
		);

		$assertvalue = ! array_key_exists( 'hash_in_img-src', $options );
		$this->assertTrue(
			$assertvalue
		);

		$assertvalue = ! array_key_exists( 'hash_in_all', $options );
		$this->assertTrue(
			$assertvalue
		);

		$this->assertSame(
			$options['script-src_mode'],
			'hash'
		);

		$this->assertSame(
			$options['style-src_mode'],
			'none'
		);

		/**
		 * $this->assertSame(
		 *	$options['img-src_mode'],
		 *	'none'
		 *);
		 *
		 */
	}

	/**
	 * The plugin's own assets stay in external_scripts, with the new
	 * version and new hashes, after renew_plugin_assets(); the removed ones are deleted.
	 *
	 * @dataProvider provide_versions
	 *
	 * @param string $old_ver Old plugin version.
	 * @param string $new_ver New plugin version.
	 */
	public function test_renew_plugin_assets( $old_ver, $new_ver ) {
		global $wpdb;

		$suffix = wp_scripts_get_suffix();
		$base   = plugins_url( '/', NO_UNSAFE_INLINE_PLUGIN );
		$assets = array(
			array( 'script-src', 'script', "includes/js/no-unsafe-inline-fix-style$suffix.js" ),
			array( 'script-src', 'script', "includes/js/no-unsafe-inline-prefilter-override$suffix.js" ),
			array( 'script-src', 'script', "includes/js/no-unsafe-inline-strict-dynamic$suffix.js" ),
			array( 'script-src', 'script', "includes/js/no-unsafe-inline-mutation-observer$suffix.js" ),
			array( 'script-src', 'script', "admin/js/no-unsafe-inline-admin$suffix.js" ),
			array( 'style-src', 'link', "admin/css/no-unsafe-inline-admin$suffix.css" ),
		);
		foreach ( $assets as $asset ) {
			\NUNIL\Nunil_Lib_Db::insert_ext_in_db( $asset[0], $asset[1], $base . $asset[2] . '?ver=' . $old_ver );
		}

		// The assets are hashed again: answer without network requests.
		$fake_response = function () {
			return array(
				'headers'  => array(),
				'body'     => 'console.log("asset");',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $fake_response );

		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$admin->renew_plugin_assets( $new_ver, $old_ver );

		remove_filter( 'pre_http_request', $fake_response );

		$rows = $wpdb->get_results( 'SELECT `src_attrib`, `sha256` FROM ' . $wpdb->prefix . 'nunil_external_scripts' );

		// no-unsafe-inline-mutation-observer.js was removed in 1.4.0: its row is deleted.
		$this->assertCount( count( $assets ) - 1, $rows );
		foreach ( $rows as $row ) {
			$this->assertStringNotContainsString( 'mutation-observer', $row->src_attrib );
			$this->assertStringEndsWith( '?ver=' . $new_ver, $row->src_attrib );
			$this->assertNotEmpty( $row->sha256, $row->src_attrib );
		}
	}

	public function provide_versions() {
		return array(
			'release'              => array( '1.3.0', '1.3.1' ),
			'to development'       => array( '1.3.0', '1.3.1-dev' ),
			'development to final' => array( '1.3.1-dev', '1.3.1' ),
		);
	}

}
