<?php declare(strict_types=1);
/**
 * AJAX actions of the admin pages: nonce, capability and answer.
 *
 * Run with: phpunit --group ajax (WordPress leaves the group out of the default run).
 *
 * @group ajax
 */
final class Nunil_Ajax_ActionsTest extends WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$GLOBALS['hook_suffix']              = isset( $GLOBALS['hook_suffix'] ) ? $GLOBALS['hook_suffix'] : ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin screen in a test.
		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
		add_filter( 'pre_http_request', array( $this, 'no_http' ), 10, 3 );
		/*
		 * No update checks on admin_init: with the requests refused, wp_version_check() of
		 * WordPress before 7.2 raises a warning ("could not establish a secure connection to
		 * WordPress.org"), which fails the test. The hooks are restored after each test.
		 */
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTP_X_REQUESTED_WITH'] );
		remove_filter( 'pre_http_request', array( $this, 'no_http' ), 10 );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * No request leaves the test (check of the page cache, SRI).
	 *
	 * @param false|array<mixed>|\WP_Error $response The response.
	 * @param array<mixed>                 $args     The arguments.
	 * @param string                       $url      The URL.
	 * @return \WP_Error
	 */
	public function no_http( $response, $args, $url ) {
		return new \WP_Error( 'http_request_failed', 'No requests in the tests' );
	}

	/**
	 * Runs an action and returns how it ended.
	 *
	 * @param string $action The action.
	 * @return array{stop: bool, message: string, response: string}
	 */
	private function ajax( string $action ): array {
		$this->_last_response = '';
		$stop                 = false;
		$message              = '';
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieStopException $e ) {
			$stop    = true;
			$message = $e->getMessage();
		} catch ( WPAjaxDieContinueException $e ) {
			$message = $e->getMessage();
		}
		return array(
			'stop'     => $stop,
			'message'  => $message,
			'response' => (string) $this->_last_response,
		);
	}

	/**
	 * The actions of the tools tab with their nonce.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function tool_actions(): array {
		return array(
			'clustering'      => array( 'nunil_trigger_clustering', 'nunil_trigger_clustering_nonce' ),
			'clean database'  => array( 'nunil_clean_database', 'nunil_trigger_clean_database' ),
			'prune database'  => array( 'nunil_prune_database', 'nunil_trigger_prune_database' ),
			'check cache'     => array( 'nunil_check_page_cache', 'nunil_check_page_cache' ),
			'test classifier' => array( 'nunil_test_classifier', 'nunil_test_classifier_nonce' ),
		);
	}

	/**
	 * Without a valid nonce: 403 with the message (until 1.3.x exit() with status 200).
	 *
	 * @dataProvider tool_actions
	 * @param string $action The action.
	 * @return void
	 */
	public function test_a_tool_action_needs_its_nonce( string $action ): void {
		$this->_setRole( 'administrator' );
		$result = $this->ajax( $action );
		$this->assertTrue( $result['stop'] );
		$this->assertSame( 'Nope! Security check failed!', $result['message'] );

		$_POST['nonce'] = 'forged';
		$this->assertSame( 'Nope! Security check failed!', $this->ajax( $action )['message'] );
	}

	/**
	 * Only for users who can manage options.
	 *
	 * @dataProvider tool_actions
	 * @param string $action The action.
	 * @param string $nonce  The nonce.
	 * @return void
	 */
	public function test_a_tool_action_needs_manage_options( string $action, string $nonce ): void {
		$this->_setRole( 'editor' );
		$_POST['nonce'] = wp_create_nonce( $nonce );
		$result         = $this->ajax( $action );
		$this->assertTrue( $result['stop'] );
		$this->assertSame( 'User is not allowed to perform this action', $result['message'] );
	}

	/**
	 * With nonce and capability: a JSON report.
	 *
	 * @dataProvider tool_actions
	 * @param string $action The action.
	 * @param string $nonce  The nonce.
	 * @return void
	 */
	public function test_a_tool_action_answers_with_a_report( string $action, string $nonce ): void {
		$this->_setRole( 'administrator' );
		$_POST['nonce'] = wp_create_nonce( $nonce );
		$result         = $this->ajax( $action );
		$this->assertFalse( $result['stop'] );
		$json = json_decode( $result['response'], true );
		$this->assertIsArray( $json, $result['response'] );
		$this->assertArrayHasKey( 'report', $json );
	}

	public function test_clean_database_empties_the_tables(): void {
		global $wpdb;
		\NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', 'var a = 1;', false, true );
		$this->_setRole( 'administrator' );
		$_POST['nonce'] = wp_create_nonce( 'nunil_trigger_clean_database' );
		$this->ajax( 'nunil_clean_database' );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'nunil_inline_scripts' ) ); // phpcs:ignore WordPress.DB
	}

	public function test_check_page_cache_without_answers_from_the_site(): void {
		$tools                      = (array) get_option( 'no-unsafe-inline-tools' );
		$tools['enable_protection'] = 1;
		update_option( 'no-unsafe-inline-tools', $tools );
		$this->_setRole( 'administrator' );
		$_POST['nonce'] = wp_create_nonce( 'nunil_check_page_cache' );
		$json           = json_decode( $this->ajax( 'nunil_check_page_cache' )['response'], true );
		$this->assertSame( 'failed', $json['status'] );
		$this->assertFalse( $json['problem'], 'A failed request is not a problem of the cache' );
	}

	public function test_summary_tables(): void {
		$this->_setRole( 'editor' );
		$this->assertSame( 'User is not allowed to perform this action', $this->ajax( 'nunil_update_summary_tables' )['message'] );

		$this->_setRole( 'administrator' );
		$json = json_decode( $this->ajax( 'nunil_update_summary_tables' )['response'], true );
		$this->assertSame( array( 'global', 'external', 'inline', 'events' ), array_keys( $json ) );
	}

	public function test_dismiss_notice(): void {
		$this->_setRole( 'administrator' );
		$_POST['notice']    = 'script-delay';
		$_POST['signature'] = 'abc';
		$result             = $this->ajax( 'nunil_dismiss_notice' );
		$this->assertTrue( $result['stop'], 'Without nonce' );
		$this->assertSame( '-1', $result['message'] );

		$_POST['nonce'] = wp_create_nonce( 'nunil_dismiss_notice' );
		$this->assertTrue( json_decode( $this->ajax( 'nunil_dismiss_notice' )['response'], true )['success'] );

		$_POST['notice'] = 'unknown';
		$this->assertFalse( json_decode( $this->ajax( 'nunil_dismiss_notice' )['response'], true )['success'] );

		$this->_setRole( 'editor' );
		$_POST['nonce']  = wp_create_nonce( 'nunil_dismiss_notice' );
		$_POST['notice'] = 'script-delay';
		$this->assertSame( 'User is not allowed to perform this action', $this->ajax( 'nunil_dismiss_notice' )['message'] );
	}

	public function test_site_health_page_cache(): void {
		$this->_setRole( 'administrator' );
		$this->assertSame( '-1', $this->ajax( 'health-check-nunil-page-cache' )['message'], 'Without nonce' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'health-check-site-status' );
		$json                 = json_decode( $this->ajax( 'health-check-nunil-page-cache' )['response'], true );
		$this->assertTrue( $json['success'] );
		$this->assertSame( 'nunil-page-cache', $json['data']['test'] );

		$this->_setRole( 'subscriber' );
		$_POST['_ajax_nonce'] = wp_create_nonce( 'health-check-site-status' );
		$this->assertFalse( json_decode( $this->ajax( 'health-check-nunil-page-cache' )['response'], true )['success'] );
	}

	public function test_logs(): void {
		$this->_setRole( 'editor' );
		$this->assertFalse( json_decode( $this->ajax( 'nunil_fetch_logs' )['response'], true )['success'] );

		$this->_setRole( 'administrator' );
		$this->assertSame( '-1', $this->ajax( 'nunil_display_logs' )['message'], 'Without nonce' );
		$this->assertSame( '-1', $this->ajax( 'nunil_fetch_logs' )['message'], 'Without nonce' );

		$_POST['_ajax_nunil_logs_nonce'] = wp_create_nonce( 'ajax-nunil-logs-nonce' );
		$json                            = json_decode( $this->ajax( 'nunil_display_logs' )['response'], true );
		$this->assertTrue( $json['success'] );
		$this->assertArrayHasKey( 'display', json_decode( $json['data'], true ) );
	}
}
