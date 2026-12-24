<?php declare(strict_types=1);
/**
 * Smoke test of the admin pages: every tab, its help tabs and its table are rendered
 * without PHP notices (converted to exceptions by phpunit.xml.dist), with the values of the
 * database escaped.
 *
 * Each test runs in its own process: the pages include their partials with require_once.
 * No request leaves the test: the latest version of the plugin on WordPress.org (support box
 * of the Tools tab) is answered by pre_http_request. With WordPress < 6.2 a real request loaded
 * Requests 1.x, whose deprecations with PHP 8.1+ were written by the process and failed the test.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Nunil_Admin_PagesTest extends \WP_UnitTestCase {

	/**
	 * A tag name stored as it is by a conforming HTML parser.
	 */
	const TAG = 'x<img"src=x';

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		\NUNIL\no_unsafe_inline_activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::data();
		$this->http_requests = array();
		add_filter( 'pre_http_request', array( $this, 'answer_http_request' ), 10, 3 );
	}

	/**
	 * URLs of the HTTP requests of the test.
	 *
	 * @var array<string>
	 */
	private $http_requests = array();

	/**
	 * The latest version of the plugin given by the simulated WordPress.org.
	 *
	 * @var string|null Null: WordPress.org does not answer.
	 */
	private $latest_version = '1.3.1';

	/**
	 * Answers the HTTP requests of the test without the network.
	 *
	 * @param false|array<mixed>|\WP_Error $pre  The answer.
	 * @param array<mixed>                 $args The arguments of the request.
	 * @param string                       $url  The URL.
	 * @return array<mixed>|\WP_Error
	 */
	public function answer_http_request( $pre, $args, $url ) {
		unset( $pre, $args );
		$this->http_requests[] = $url;
		if ( 0 !== strpos( $url, 'https://api.wordpress.org/plugins/info/1.0/no-unsafe-inline.json' ) || null === $this->latest_version ) {
			return new \WP_Error( 'http_request_failed', 'No network in the test' );
		}
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( array( 'version' => $this->latest_version ) ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function tear_down(): void {
		$_GET = array();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Rows in every table, with values to escape.
	 *
	 * @return void
	 */
	private static function data(): void {
		global $wpdb;
		$inline = \NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'style-src', self::TAG, 'color:red', false, false );
		\NUNIL\Nunil_Lib_Db::insert_occ_in_db( $inline, 'inline_scripts', 'https://example.org/?a=<b>' );
		\NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', '</script><script>alert(1)</script>', false, true );
		\NUNIL\Nunil_Lib_Db::insert_evh_in_db(
			array(
				'tagname'         => self::TAG,
				'tagid'           => '"><b>id',
				'event_attribute' => 'onclick',
				'script'          => 'alert("<b>")',
			)
		);
		\NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', 'https://cdn.example.com/a.js?x="><b>' );
		\NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'img-src', 'v-capt', 'data:' );
		$wpdb->query( 'UPDATE ' . $wpdb->prefix . "nunil_inline_scripts SET clustername = 'Cl_<b>'" ); // phpcs:ignore WordPress.DB
		\NUNIL\Nunil_Lib_Log::error( esc_html( 'a <b> in the log' ) );
	}

	/**
	 * Renders a tab of the plugin page, as WordPress does.
	 *
	 * @param string|null $tab The tab.
	 * @return array{html: string, help: array<array<string, mixed>>}
	 */
	private function render( $tab ): array {
		$_GET = array( 'page' => 'no-unsafe-inline' );
		if ( null !== $tab ) {
			$_GET['tab'] = $tab;
		}
		$_REQUEST              = $_GET;
		$GLOBALS['plugin_page'] = 'no-unsafe-inline'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin page in a test.
		$GLOBALS['pagenow']     = 'options-general.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'settings_page_no-unsafe-inline' );
		$GLOBALS['hook_suffix'] = 'settings_page_no-unsafe-inline'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin screen in a test.

		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$admin->register_options();
		$admin->register_tools_status();
		$admin->register_base_rule();
		$admin->nunil_set_screen();

		ob_start();
		$admin->nunil_manage_options();
		$html = (string) ob_get_clean();

		$screen = get_current_screen();
		return array(
			'html' => $html,
			'help' => null === $screen ? array() : $screen->get_help_tabs(),
		);
	}

	/**
	 * The tabs: tab, a text of the page, the ids of the help tabs.
	 *
	 * @return array<string, array{string|null, string, array<string>}>
	 */
	public function tabs(): array {
		return array(
			'tools'     => array( null, 'nunil_tools_operation_report', array( 'nunil-tools-overview', 'nunil-tools-capture', 'nunil-tools-clustering', 'nunil-tools-test-policy', 'nunil-tools-enable-protection', 'nunil-tools-clean-database' ) ),
			'base-rule' => array( 'base-rule', 'default-src', array( 'nunil-base-rule' ) ),
			'external'  => array( 'external', 'cdn.example.com', array() ),
			'inline'    => array( 'inline', 'Cl_&lt;b&gt;', array() ),
			'events'    => array( 'events', 'onclick', array() ),
			'settings'  => array( 'settings', 'violation_reports_per_minute', array() ),
			'logs'      => array( 'logs', 'nunil-logs', array( 'nunil-logs-table' ) ),
		);
	}

	/**
	 * A tab is rendered.
	 *
	 * @dataProvider tabs
	 * @param string|null   $tab  The tab.
	 * @param string        $text A text of the page.
	 * @param array<string> $help Ids of help tabs that must be there.
	 * @return void
	 */
	public function test_a_tab_is_rendered( $tab, string $text, array $help ): void {
		$page = $this->render( $tab );

		$this->assertStringContainsString( 'nav-tab-wrapper', $page['html'] );
		$this->assertStringContainsString( $text, $page['html'] );
		$this->assertNotEmpty( $page['help'], 'Help tabs' );
		foreach ( $page['help'] as $id => $help_tab ) {
			$this->assertNotSame( '', trim( wp_strip_all_tags( (string) $help_tab['content'] ) ), 'Help tab ' . $id );
		}
		foreach ( $help as $id ) {
			$this->assertArrayHasKey( $id, $page['help'] );
		}
		if ( 'logs' === $tab ) {
			$this->assertStringContainsString( 'newest first', (string) $page['help']['nunil-logs-table']['content'], 'Not the help of the log options of the Settings tab' );
		}
	}

	/**
	 * The values of the database are escaped.
	 *
	 * @dataProvider tabs
	 * @param string|null $tab The tab.
	 * @return void
	 */
	public function test_the_values_are_escaped( $tab ): void {
		$html = $this->render( $tab )['html'];
		$this->assertStringNotContainsString( self::TAG, $html, 'Tag name' );
		$this->assertStringNotContainsString( '"><b>', $html, 'Tag id, URL' );
		$this->assertStringNotContainsString( 'Cl_<b>', $html, 'Cluster' );
		$this->assertStringNotContainsString( '</script><script>alert(1)', $html, 'Inline content' );
		$this->assertStringNotContainsString( 'a <b> in the log', $html, 'Log' );
	}

	/**
	 * The latest version of the plugin is asked to WordPress.org once, then kept.
	 *
	 * @return void
	 */
	public function test_the_latest_version_is_kept(): void {
		$html = $this->render( null )['html'];
		$this->assertSame( array( 'https://api.wordpress.org/plugins/info/1.0/no-unsafe-inline.json' ), $this->http_requests );
		$this->assertSame( '1.3.1', get_transient( \NUNIL\Nunil_Admin_Support_Box::LATEST_VERSION_TRANSIENT ) );
		$this->assertStringContainsString( 'class="nunil_req_ok">' . NO_UNSAFE_INLINE_VERSION . '<', $html );

		$this->render( null );
		$this->assertCount( 1, $this->http_requests, 'Asked again' );
	}

	/**
	 * Without an answer from WordPress.org: version unknown, not asked again at once.
	 *
	 * @return void
	 */
	public function test_a_failed_request_is_kept(): void {
		$this->latest_version = null;
		$html                 = $this->render( null )['html'];
		$this->assertSame( '', get_transient( \NUNIL\Nunil_Admin_Support_Box::LATEST_VERSION_TRANSIENT ) );
		$this->assertStringContainsString( 'class="nunil_req_unknown">' . NO_UNSAFE_INLINE_VERSION . '<', $html );
		$this->render( null );
		$this->assertCount( 1, $this->http_requests, 'Asked again' );
	}
}
