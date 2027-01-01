<?php

final class No_Unsafe_Inline_ActivatorTest extends \WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down() {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	function test_reset_tools() {
		$tools = get_option( 'no-unsafe-inline-tools' );

		$expected = array(
			'capture_enabled'   => 0,
			'test_policy'       => 0,
			'enable_protection' => 0,
		);

		$this->assertSame( $expected, $tools );
	}

	function test_default_options() {
		$default = get_option( 'no-unsafe-inline' );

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
		$plugin_options['script-src_mode']                   = 'nonce';
		$plugin_options['style-src_mode']                    = 'nonce';
		// $plugin_options['img-src_mode']                      = 'none';
		$plugin_options['sri_sha256']                        = 1;
		$plugin_options['sri_sha384']                        = 0;
		$plugin_options['sri_sha512']                        = 0;
		$plugin_options['sri_script']                        = 1;
		$plugin_options['sri_link']                          = 1;
		$plugin_options['inline_scripts_mode']               = 'nonce';
		$plugin_options['use_strict-dynamic']                = 1;
		$plugin_options['emulate_strict-dynamic']            = 0;
		$plugin_options['nonce_document_write']              = 0;
		// The home URL of the tests is http://example.org: upgrade-insecure-requests only with https.
		$plugin_options['no-unsafe-inline_upgrade_insecure'] = 0;
		$plugin_options['protect_admin']                     = 1;
		$plugin_options['admin_nonces']                      = 1;
		$plugin_options['capture_admin']                     = 1;
		$plugin_options['use_unsafe-hashes']                 = 0;
		$plugin_options['fix_setattribute_style']            = 1;
		$plugin_options['add_wl_by_cluster_to_db']           = 0;
		$plugin_options['normalize_tokens']                  = 1;
		$plugin_options['log_level']                         = 'error';
		$plugin_options['log_driver']                        = 'db';
		$plugin_options['remove_tables']                     = 0;
		$plugin_options['remove_options']                    = 0;
		$plugin_options['use_reports']                       = 0;
		$plugin_options['use_report-to']                     = 0;
		$plugin_options['use_report-uri']                    = 0;
		$plugin_options['add_Reporting-Endpoints']           = 0;
		$plugin_options['add_Report-To']                     = 0;
		$plugin_options['group_name']                        = 'csp-endpoint';
		$plugin_options['max_age']                           = 10886400;
		$plugin_options['max_response_header_size']          = 8192;
		$plugin_options['violation_reports_per_minute']      = 300;
		$plugin_options['use_require-trusted-types-for']     = 0;
		$plugin_options['use_trusted-types']                 = 0;
		$plugin_options['trusted-types']                     = '';

		$this->assertSame( $plugin_options, $default );
	}

	public function test_upgrade_insecure_requests_is_enabled_only_on_a_site_with_https(): void {
		delete_option( 'no-unsafe-inline' );
		update_option( 'home', 'https://example.org' );
		\NUNIL\no_unsafe_inline_activate( false );
		$options = (array) get_option( 'no-unsafe-inline' );
		$this->assertSame( 1, $options['no-unsafe-inline_upgrade_insecure'] );

		delete_option( 'no-unsafe-inline' );
		update_option( 'home', 'http://example.org' );
		\NUNIL\no_unsafe_inline_activate( false );
		$options = (array) get_option( 'no-unsafe-inline' );
		$this->assertSame( 0, $options['no-unsafe-inline_upgrade_insecure'] );
	}
}
