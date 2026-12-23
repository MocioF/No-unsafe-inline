<?php declare(strict_types=1);
/**
 * Network activation and deactivation, new and deleted sites (multisite).
 */
final class Nunil_NetworkTest extends \WP_UnitTestCase {

	/**
	 * The number of sites asked to get_sites() by the plugin.
	 *
	 * @var array<mixed>
	 */
	private $numbers = array();

	public function tear_down(): void {
		remove_all_actions( 'parse_site_query' );
		\NUNIL\no_unsafe_inline_deactivate( true );
		parent::tear_down();
	}

	/**
	 * Records the number of sites of the queries.
	 *
	 * @param \WP_Site_Query $query The query.
	 * @return void
	 */
	public function record_number( $query ): void {
		$this->numbers[] = $query->query_vars['number'];
	}

	public function test_network_activation_and_deactivation_ask_for_all_the_sites(): void {
		add_action( 'parse_site_query', array( $this, 'record_number' ) );
		\NUNIL\no_unsafe_inline_activate( true );
		\NUNIL\no_unsafe_inline_deactivate( true );
		$this->assertSame( array( 0, 0 ), $this->numbers, 'Until 1.3.x the default of get_sites(): 100 sites' );
	}

	public function test_network_activation_sets_up_every_site(): void {
		$site = self::factory()->blog->create();
		\NUNIL\no_unsafe_inline_activate( true );

		switch_to_blog( $site );
		$tools   = get_option( 'no-unsafe-inline-tools' );
		$options = get_option( 'no-unsafe-inline' );
		restore_current_blog();

		$this->assertSame( 0, $tools['enable_protection'] );
		$this->assertIsArray( $options );
	}

	public function test_a_new_site_is_set_up_when_the_plugin_is_network_active(): void {
		update_site_option( 'active_sitewide_plugins', array( 'no-unsafe-inline/no-unsafe-inline.php' => time() ) );
		try {
			$site = self::factory()->blog->create();
		} finally {
			update_site_option( 'active_sitewide_plugins', array() );
		}
		switch_to_blog( $site );
		$options = get_option( 'no-unsafe-inline' );
		restore_current_blog();
		$this->assertIsArray( $options );
	}

	public function test_network_deactivation_removes_the_data_of_the_sites_that_ask_for_it(): void {
		$remove = self::factory()->blog->create();
		$keep   = self::factory()->blog->create();
		$local  = self::factory()->blog->create();
		\NUNIL\no_unsafe_inline_activate( true );

		foreach ( array( $remove, $local ) as $site ) {
			switch_to_blog( $site );
			$options                   = (array) get_option( 'no-unsafe-inline' );
			$options['remove_options'] = 1;
			update_option( 'no-unsafe-inline', $options );
			restore_current_blog();
		}
		switch_to_blog( $local );
		update_option( 'active_plugins', array( NO_UNSAFE_INLINE_PLUGIN_BASENAME ) );
		restore_current_blog();

		\NUNIL\no_unsafe_inline_deactivate( true );

		switch_to_blog( $remove );
		$this->assertFalse( get_option( 'no-unsafe-inline' ), 'Until 1.3.x the network deactivation ignored remove_options' );
		restore_current_blog();
		switch_to_blog( $keep );
		$this->assertIsArray( get_option( 'no-unsafe-inline' ) );
		restore_current_blog();
		switch_to_blog( $local );
		$this->assertIsArray( get_option( 'no-unsafe-inline' ), 'Still active on the site' );
		update_option( 'active_plugins', array() );
		restore_current_blog();
	}
}
