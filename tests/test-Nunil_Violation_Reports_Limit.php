<?php declare(strict_types=1);
/**
 * Limit of the CSP violation reports accepted from each client (option violation_reports_per_minute).
 */
final class Nunil_Violation_Reports_LimitTest extends \WP_UnitTestCase {

	/**
	 * REMOTE_ADDR before the test.
	 *
	 * @var string|null
	 */
	private $remote_addr;

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
		$this->remote_addr = $_SERVER['REMOTE_ADDR'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders
	}

	public function tear_down(): void {
		if ( null === $this->remote_addr ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->remote_addr;
		}
		remove_all_filters( 'no_unsafe_inline_violation_report_client' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Sets the option violation_reports_per_minute.
	 *
	 * @param int $value The value.
	 * @return void
	 */
	private function set_limit( int $value ): void {
		$options                                 = (array) get_option( 'no-unsafe-inline' );
		$options['violation_reports_per_minute'] = $value;
		update_option( 'no-unsafe-inline', $options );
	}

	/**
	 * Sends an empty report from an IP address and returns the HTTP status.
	 *
	 * @param string $ip The address of the client.
	 * @return int
	 */
	private function send_from( string $ip ): int {
		$_SERVER['REMOTE_ADDR'] = $ip;
		$request                = new \WP_REST_Request( 'POST', '/no-unsafe-inline/v1/capture-by-violation' );
		$request->set_header( 'Content-Type', 'application/reports+json' );
		$request->set_body( '[]' );
		$response = ( new \NUNIL\Nunil_Capture_CSP_Violations() )->capture_violations( $request );
		// An accepted report returns nothing (WordPress answers 200).
		return $response instanceof \WP_REST_Response ? $response->get_status() : 200;
	}

	/**
	 * Sanitizes the current options with some changes.
	 *
	 * @param array<string, mixed> $changes Changes to the options.
	 * @return array<mixed>
	 */
	private function sanitize( array $changes ): array {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$input  = array_merge( (array) get_option( 'no-unsafe-inline' ), $changes );
		return $admin->sanitize_options( $input );
	}

	public function test_default_on_activation(): void {
		$this->assertSame( 300, ( (array) get_option( 'no-unsafe-inline' ) )['violation_reports_per_minute'] );
	}

	public function test_settings_field(): void {
		$this->set_limit( 42 );
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		$admin  = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		ob_start();
		$admin->print_violation_reports_per_minute();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'name="no-unsafe-inline[violation_reports_per_minute]" value="42" min="0" max="100000"', $html );
	}

	public function test_update_from_1_3_adds_the_option_and_keeps_an_existing_value(): void {
		$plugin  = new \NUNIL\includes\No_Unsafe_Inline();
		$admin   = new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
		$options = (array) get_option( 'no-unsafe-inline' );
		unset( $options['violation_reports_per_minute'] );
		update_option( 'no-unsafe-inline', $options );

		$admin->add_new_options( '1.4.0', '1.3.1' );
		$this->assertSame( 300, ( (array) get_option( 'no-unsafe-inline' ) )['violation_reports_per_minute'] );

		$this->set_limit( 50 );
		$admin->add_new_options( '1.4.0', '1.3.1' );
		$this->assertSame( 50, ( (array) get_option( 'no-unsafe-inline' ) )['violation_reports_per_minute'] );
	}

	/**
	 * Values of the option and what is saved.
	 *
	 * @return array<string, array{0: mixed, 1: int, 2: bool}>
	 */
	public static function values_provider(): array {
		return array(
			'number'          => array( '50', 50, false ),
			'zero'            => array( '0', 0, false ),
			'highest'         => array( '100000', 100000, false ),
			'negative'        => array( '-1', 300, true ),
			'text'            => array( 'abc', 300, true ),
			'decimal'         => array( '2.5', 300, true ),
			'over the limit'  => array( '100001', 300, true ),
		);
	}

	/**
	 * @dataProvider values_provider
	 *
	 * @param mixed $value    The value sent by the form.
	 * @param int   $expected The value saved.
	 * @param bool  $error    True if an error is shown.
	 */
	public function test_sanitization( $value, int $expected, bool $error ): void {
		$options = $this->sanitize( array( 'violation_reports_per_minute' => $value ) );
		$this->assertSame( $expected, $options['violation_reports_per_minute'] );
		$codes = wp_list_pluck( get_settings_errors( 'no-unsafe-inline' ), 'code' );
		$this->assertSame( $error, in_array( 'violation_reports_per_minute', $codes, true ) );
	}

	public function test_the_request_after_the_limit_is_refused(): void {
		$this->set_limit( 3 );
		$statuses = array();
		for ( $i = 0; $i < 4; $i++ ) {
			$statuses[] = $this->send_from( '192.0.2.10' );
		}
		$this->assertNotSame( 429, $statuses[2] );
		$this->assertSame( 429, $statuses[3] );
		$this->assertNotSame( 429, $this->send_from( '192.0.2.11' ), 'Another IPv4 address has its own limit' );
	}

	public function test_zero_disables_the_limit(): void {
		$this->set_limit( 0 );
		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertNotSame( 429, $this->send_from( '192.0.2.20' ) );
		}
	}

	public function test_the_filter_receives_the_option_and_has_the_last_word(): void {
		$this->set_limit( 7 );
		$received = null;
		$filter   = function ( $limit ) use ( &$received ) {
			$received = $limit;
			return 1;
		};
		add_filter( 'no_unsafe_inline_violation_reports_per_minute', $filter );
		$first  = $this->send_from( '192.0.2.30' );
		$second = $this->send_from( '192.0.2.30' );
		remove_filter( 'no_unsafe_inline_violation_reports_per_minute', $filter );

		$this->assertSame( 7, $received );
		$this->assertNotSame( 429, $first );
		$this->assertSame( 429, $second );
	}

	public function test_the_client_filter_separates_the_clients_behind_a_proxy(): void {
		$this->set_limit( 1 );
		$forwarded = '';
		add_filter(
			'no_unsafe_inline_violation_report_client',
			function ( $ip ) use ( &$forwarded ) {
				return '10.0.0.5' === $ip ? $forwarded : $ip;
			}
		);
		$forwarded = '198.51.100.1';
		$this->assertNotSame( 429, $this->send_from( '10.0.0.5' ) );
		$forwarded = '198.51.100.2';
		$this->assertNotSame( 429, $this->send_from( '10.0.0.5' ), 'Another client behind the proxy has its own limit' );
		$forwarded = '198.51.100.1';
		$this->assertSame( 429, $this->send_from( '10.0.0.5' ), 'The first client is over the limit' );
	}

	public function test_the_client_filter_counts_ipv6_per_64_network(): void {
		$this->set_limit( 1 );
		$forwarded = '';
		add_filter(
			'no_unsafe_inline_violation_report_client',
			function () use ( &$forwarded ) {
				return $forwarded;
			}
		);
		$forwarded = '2001:db8:7::1';
		$this->assertNotSame( 429, $this->send_from( '10.0.0.5' ) );
		$forwarded = '2001:db8:7::2';
		$this->assertSame( 429, $this->send_from( '10.0.0.5' ), 'Same /64' );
	}

	public function test_the_client_filter_can_count_ipv6_per_wider_network(): void {
		$this->set_limit( 1 );
		$this->assertNotSame( 429, $this->send_from( '2001:db8:aa:1100::1' ) );
		$this->assertNotSame( 429, $this->send_from( '2001:db8:aa:11ff::1' ), 'Without the filter: another /64 of the same /56' );

		// The example of the readme: the address of the /56 network.
		add_filter(
			'no_unsafe_inline_violation_report_client',
			function ( $ip ) {
				$packed = inet_pton( $ip );
				if ( false === $packed || 16 !== strlen( $packed ) ) {
					return $ip;
				}
				return inet_ntop( substr( $packed, 0, 7 ) . str_repeat( "\0", 9 ) );
			}
		);
		$this->assertNotSame( 429, $this->send_from( '2001:db8:bb:2200::1' ) );
		$this->assertSame( 429, $this->send_from( '2001:db8:bb:22ff:1::9' ), 'With the filter: same /56' );
		$this->assertNotSame( 429, $this->send_from( '2001:db8:bb:2300::1' ), 'Another /56 has its own limit' );
		$this->assertNotSame( 429, $this->send_from( '192.0.2.77' ), 'IPv4 unchanged' );
	}

	public function test_an_invalid_address_from_the_filter_is_ignored(): void {
		$this->set_limit( 1 );
		add_filter(
			'no_unsafe_inline_violation_report_client',
			function () {
				return 'not an address ' . wp_rand();
			}
		);
		$this->assertNotSame( 429, $this->send_from( '192.0.2.9' ) );
		$this->assertSame( 429, $this->send_from( '192.0.2.9' ), 'Counted by REMOTE_ADDR' );
	}

	public function test_ipv6_addresses_of_the_same_64_network_share_the_limit(): void {
		$this->set_limit( 2 );
		$this->assertNotSame( 429, $this->send_from( '2001:db8:1:2::1' ) );
		$this->assertNotSame( 429, $this->send_from( '2001:db8:1:2:aaaa:bbbb:cccc:dddd' ) );
		$this->assertSame( 429, $this->send_from( '2001:db8:1:2:ffff::9' ), 'The third address of the same /64 is over the limit' );
		$this->assertNotSame( 429, $this->send_from( '2001:db8:1:3::1' ), 'Another /64 has its own limit' );
	}

	/**
	 * Addresses and the client counted for them.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function clients_provider(): array {
		return array(
			'IPv4'              => array( '192.0.2.1', '192.0.2.1' ),
			'IPv6'              => array( '2001:db8:1:2:3:4:5:6', '2001:db8:1:2::/64' ),
			'IPv6 compressed'   => array( '2001:db8::1', '2001:db8::/64' ),
			'IPv6 upper case'   => array( '2001:DB8:0:0:FFFF::1', '2001:db8::/64' ),
			'IPv4 mapped'       => array( '::ffff:192.0.2.1', '192.0.2.1' ),
			'IPv6 loopback'     => array( '::1', '::/64' ),
			'no address'        => array( '', '' ),
		);
	}

	/**
	 * @dataProvider clients_provider
	 *
	 * @param string $ip       The address.
	 * @param string $expected The client counted.
	 */
	public function test_rate_limit_client( string $ip, string $expected ): void {
		$this->assertSame( $expected, \NUNIL\Nunil_Capture_CSP_Violations::rate_limit_client( $ip ) );
	}
}
