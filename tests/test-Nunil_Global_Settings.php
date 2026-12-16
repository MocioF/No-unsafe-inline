<?php declare(strict_types=1);
/**
 * The option no-unsafe-inline-global-settings changes only the settings it contains (1.4.0).
 */
final class Nunil_Global_SettingsTest extends \WP_UnitTestCase {

	public function tear_down(): void {
		delete_option( 'no-unsafe-inline-global-settings' );
		parent::tear_down();
	}

	public function test_defaults_without_option(): void {
		$settings = new \NUNIL\Nunil_Global_Settings();
		$this->assertSame( 60, $settings->dbscan_epsilon_inl );
		$this->assertSame( 30, $settings->knn_k_inl );
		$this->assertSame(
			array(
				'inline_rows'   => 60,
				'events_rows'   => 60,
				'external_rows' => 60,
			),
			$settings->expire_secs
		);
	}

	public function test_partial_option_keeps_the_other_defaults(): void {
		update_option(
			'no-unsafe-inline-global-settings',
			array(
				'knn_k_inl'   => 10,
				'expire_secs' => array( 'events_rows' => 5 ),
			)
		);
		$settings = new \NUNIL\Nunil_Global_Settings();
		$this->assertSame( 10, $settings->knn_k_inl );
		$this->assertSame( 60, $settings->dbscan_epsilon_inl, 'Until 1.3.x it was undefined' );
		$this->assertSame( 600, $settings->clustering_time_limit );
		$this->assertSame(
			array(
				'inline_rows'   => 60,
				'events_rows'   => 5,
				'external_rows' => 60,
			),
			$settings->expire_secs
		);
	}

	public function test_invalid_values_and_unknown_keys_are_ignored(): void {
		update_option(
			'no-unsafe-inline-global-settings',
			array(
				'dbscan_epsilon_inl' => '0',
				'knn_k_inl'          => -3,
				'knn_k_evh'          => 'abc',
				'dbscan_epsilon_evh' => 4.5,
				'expire_secs'        => 'x',
				'unknown'            => 1,
			)
		);
		$settings = new \NUNIL\Nunil_Global_Settings();
		$this->assertSame( 0, $settings->dbscan_epsilon_inl, 'A numeric string is accepted' );
		$this->assertSame( 30, $settings->knn_k_inl );
		$this->assertSame( 3, $settings->knn_k_evh );
		$this->assertSame( 60, $settings->dbscan_epsilon_evh );
		$this->assertSame( 60, $settings->expire_secs['inline_rows'] );
		$this->assertObjectNotHasProperty( 'unknown', $settings );
	}

	public function test_option_not_an_array(): void {
		update_option( 'no-unsafe-inline-global-settings', 'broken' );
		$this->assertSame( 60, ( new \NUNIL\Nunil_Global_Settings() )->dbscan_epsilon_inl );
	}
}
