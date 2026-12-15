<?php declare(strict_types=1);
/**
 * Lookups in memory during a capture (NUNIL\Nunil_Capture::begin_batch()).
 *
 * The rows are looked up in maps loaded once and the lastseen times of the occurrences are
 * written at the end of the capture: the content of the tables must be the same as with a
 * query for every element.
 */
final class Nunil_Capture_BatchTest extends \WP_UnitTestCase {

	/**
	 * Values of $_SERVER changed by the tests.
	 *
	 * @var array<string, mixed>
	 */
	private $server = array();

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'HTTP_HOST', 'REQUEST_URI' ) as $key ) {
			$this->server[ $key ] = $_SERVER[ $key ] ?? null;
		}
		\NUNIL\no_unsafe_inline_activate( false );
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = '/batch-page/';
		$options                = (array) get_option( 'no-unsafe-inline' );
		$options['script-src_enabled'] = 1;
		$options['style-src_enabled']  = 1;
		update_option( 'no-unsafe-inline', $options );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		foreach ( $this->server as $key => $value ) {
			if ( null === $value ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}
		parent::tear_down();
	}

	private function count_rows( string $table, string $where = '1=1' ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return intval( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'nunil_' . $table . ' WHERE ' . $where ) );
	}

	private function capture( string $body ): void {
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( '<!DOCTYPE html><html><head><title>T</title></head><body>' . $body . '</body></html>' );
		$capture->capture_tags( \NUNIL\Nunil_Captured_Tags::get_captured_tags() );
		$capture->capture_handlers();
	}

	public function test_repeated_content_is_inserted_once(): void {
		$this->capture(
			'<script>var a = 1;</script><p>x</p><script>var a = 1;</script>'
			. '<button id="b1" onclick="go()">1</button><button id="b1" onclick="go()">2</button>'
		);
		$this->assertSame( 1, $this->count_rows( 'inline_scripts', "tagname = 'script'" ) );
		$this->assertSame( 1, $this->count_rows( 'occurences', "dbtable = 'inline_scripts'" ) );
		$this->assertSame( 1, $this->count_rows( 'event_handlers' ) );
		$this->assertSame( 1, $this->count_rows( 'occurences', "dbtable = 'event_handlers'" ) );
	}

	public function test_second_capture_updates_lastseen_without_new_rows(): void {
		global $wpdb;
		$body = '<script>var b = 2;</script><button id="b2" onclick="stop()">x</button>';
		$this->capture( $body );
		$wpdb->query( 'UPDATE ' . $wpdb->prefix . "nunil_occurences SET lastseen = '2001-01-01 00:00:00'" );

		$this->capture( $body );

		$this->assertSame( 1, $this->count_rows( 'inline_scripts', "tagname = 'script'" ) );
		$this->assertSame( 2, $this->count_rows( 'occurences' ) );
		$this->assertSame( 0, $this->count_rows( 'occurences', "lastseen = '2001-01-01 00:00:00'" ), 'lastseen updated at the end of the capture' );
	}

	public function test_lookups_use_few_queries(): void {
		global $wpdb;
		$scripts = '';
		for ( $i = 0; $i < 20; $i++ ) {
			$scripts .= '<script>var c' . $i . ' = ' . $i . ';</script>';
		}
		$this->capture( $scripts );

		$selects = 0;
		$counter = function ( $query ) use ( &$selects ) {
			if ( 0 === stripos( ltrim( $query ), 'SELECT' ) && false !== strpos( $query, 'nunil_' ) ) {
				++$selects;
			}
			return $query;
		};
		add_filter( 'query', $counter );
		$this->capture( $scripts );
		remove_filter( 'query', $counter );

		// One query for the inline scripts, one for the occurrences of the page (and none for each element).
		$this->assertLessThanOrEqual( 4, $selects );
		$this->assertSame( 20, $this->count_rows( 'occurences', "dbtable = 'inline_scripts'" ) );
	}

	public function test_row_inserted_after_the_map_is_loaded_is_found(): void {
		$capture = new \NUNIL\Nunil_Capture();
		$begin   = new ReflectionMethod( $capture, 'begin_batch' );
		$end     = new ReflectionMethod( $capture, 'end_batch' );
		$insert  = new ReflectionMethod( $capture, 'insert_inline_content_in_db' );
		foreach ( array( $begin, $end, $insert ) as $method ) {
			nunil_test_accessible( $method );
		}

		$begin->invoke( $capture );
		$insert->invoke( $capture, 'script-src', 'script', 'var first = 1;' ); // Loads the map.
		// Another process inserts a content after the map has been loaded.
		\NUNIL\Nunil_Lib_Db::insert_inl_in_db( 'script-src', 'script', 'var other = 2;', false, true );
		$insert->invoke( $capture, 'script-src', 'script', 'var other = 2;' );
		$end->invoke( $capture );

		$this->assertSame( 1, $this->count_rows( 'inline_scripts', "script = 'var other = 2;'" ), 'not inserted twice' );
	}

	public function test_without_batch_works_as_before(): void {
		// The CSP violation reports insert single items, outside a capture.
		$capture = new \NUNIL\Nunil_Capture();
		$insert  = new ReflectionMethod( $capture, 'insert_inline_content_in_db' );
		nunil_test_accessible( $insert );
		$insert->invoke( $capture, 'script-src', 'script', 'var d = 4;' );
		$insert->invoke( $capture, 'script-src', 'script', 'var d = 4;' );

		$this->assertSame( 1, $this->count_rows( 'inline_scripts', "script = 'var d = 4;'" ) );
		$this->assertSame( 1, $this->count_rows( 'occurences', "dbtable = 'inline_scripts'" ) );
	}
}
