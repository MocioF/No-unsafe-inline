<?php declare(strict_types=1);
/**
 * Event handler and style attributes allowed by hash, with 'unsafe-hashes' (1.4.0).
 *
 * - Option use_unsafe-hashes: until 1.3.x it added 'unsafe-hashes' without any hash and the
 *   attributes were not captured, so the policy blocked all of them. The whitelisted
 *   attributes now stay in place and their hashes go in the policy.
 * - Without the option, the attributes inside a <template> (declarative shadow roots,
 *   templates cloned by scripts) are not reached by the injected script and stylesheet:
 *   they are captured and, when whitelisted, allowed by hash. Those outside are moved.
 */
final class Nunil_Attributes_By_HashTest extends \WP_UnitTestCase {

	const SHADOW_STYLE = 'font-weight: bold';

	const SHADOW_CLICK = 'go()';

	const PAGE_STYLE = 'color: red';

	const PAGE_CLICK = "this.textContent='ok'";

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private static function page(): string {
		return '<!DOCTYPE html><html><head><title>t</title></head><body>'
			. '<div id="host"><template shadowrootmode="open">'
			. '<p style="' . self::SHADOW_STYLE . '" onclick="' . self::SHADOW_CLICK . '">shadow</p>'
			. '</template></div>'
			. '<p style="' . self::PAGE_STYLE . '" onclick="' . self::PAGE_CLICK . '">document</p>'
			. '</body></html>';
	}

	/**
	 * @param array<string, mixed> $options Options of the plugin.
	 * @return void
	 */
	private static function set_options( array $options ): void {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), $options ) );
		wp_cache_flush();
	}

	private static function capture(): void {
		$capture = new \NUNIL\Nunil_Capture();
		$capture->load_html( self::page() );
		$capture->capture_handlers();
		$capture->capture_inline_style();
	}

	private static function whitelist_all(): void {
		global $wpdb;
		foreach ( array( 'inline_scripts', 'event_handlers' ) as $table ) {
			$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'nunil_' . $table . ' SET whitelist = 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		wp_cache_flush();
	}

	/**
	 * @return array{html: string, sources: array<string, array<string>>}
	 */
	private static function manipulate(): array {
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( self::page() );
		$sources = array();
		foreach ( $dom->get_local_csp() as $local ) {
			$sources[ $local['directive'] ][] = $local['source'];
		}
		return array(
			'html'    => strval( $dom->get_manipulated() ),
			'sources' => $sources,
		);
	}

	private static function hash( string $value ): string {
		return 'sha256-' . base64_encode( hash( 'sha256', $value, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a CSP hash.
	}

	public function test_attributes_inside_templates_are_captured(): void {
		global $wpdb;
		self::capture();
		$inline = $wpdb->prefix . 'nunil_inline_scripts';
		$events = $wpdb->prefix . 'nunil_event_handlers';
		foreach ( array( self::SHADOW_STYLE, self::PAGE_STYLE ) as $value ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$this->assertSame( 1, intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $inline WHERE script = %s", $value ) ) ), $value );
		}
		foreach ( array( self::SHADOW_CLICK, self::PAGE_CLICK ) as $value ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$this->assertSame( 1, intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $events WHERE script = %s", $value ) ) ), $value );
		}
	}

	public function test_without_option_attributes_in_templates_are_allowed_by_hash(): void {
		self::set_options( array( 'use_unsafe-hashes' => 0 ) );
		self::capture();
		self::whitelist_all();
		$result = self::manipulate();

		$this->assertStringContainsString( '<p style="' . self::SHADOW_STYLE . '" onclick="' . self::SHADOW_CLICK . '">shadow</p>', $result['html'], 'Left in place inside the template' );
		$this->assertStringNotContainsString( 'onclick="' . self::PAGE_CLICK . '"', $result['html'], 'Moved outside the templates' );
		$this->assertStringContainsString( 'data-nunil-ils=', $result['html'] );

		$style_src  = $result['sources']['style-src'] ?? array();
		$script_src = $result['sources']['script-src'] ?? array();
		$this->assertContains( 'unsafe-hashes', $style_src );
		$this->assertContains( self::hash( self::SHADOW_STYLE ), $style_src );
		$this->assertNotContains( self::hash( self::PAGE_STYLE ), $style_src, 'Moved: no hash' );
		$this->assertContains( 'unsafe-hashes', $script_src );
		$this->assertContains( self::hash( self::SHADOW_CLICK ), $script_src );
		$this->assertNotContains( self::hash( self::PAGE_CLICK ), $script_src, 'Moved: no hash' );
	}

	public function test_without_option_and_without_templates_no_unsafe_hashes(): void {
		self::set_options( array( 'use_unsafe-hashes' => 0 ) );
		$dom = new \NUNIL\Nunil_Manipulate_DOM();
		$dom->load_html( '<!DOCTYPE html><html><head><title>t</title></head><body><p style="color: red">x</p></body></html>' );
		foreach ( $dom->get_local_csp() as $local ) {
			$this->assertNotSame( 'unsafe-hashes', $local['source'] );
		}
	}

	public function test_with_option_whitelisted_attributes_stay_and_are_allowed_by_hash(): void {
		self::set_options( array( 'use_unsafe-hashes' => 1 ) );
		self::capture();
		self::whitelist_all();
		$result = self::manipulate();

		$this->assertStringContainsString( '<p style="' . self::PAGE_STYLE . '" onclick="' . self::PAGE_CLICK . '">document</p>', $result['html'], 'Left in place' );
		$this->assertStringNotContainsString( 'data-nunil-ils', $result['html'] );
		$this->assertStringNotContainsString( 'data-nunil-evh', $result['html'] );

		$style_src  = $result['sources']['style-src'] ?? array();
		$script_src = $result['sources']['script-src'] ?? array();
		$this->assertContains( 'unsafe-hashes', $style_src );
		$this->assertContains( 'unsafe-hashes', $script_src );
		foreach ( array( self::PAGE_STYLE, self::SHADOW_STYLE ) as $value ) {
			$this->assertContains( self::hash( $value ), $style_src, $value );
		}
		foreach ( array( self::PAGE_CLICK, self::SHADOW_CLICK ) as $value ) {
			$this->assertContains( self::hash( $value ), $script_src, $value );
		}
		$this->assertSame( 1, count( array_keys( $style_src, 'unsafe-hashes', true ) ), 'Once' );
	}

	public function test_with_option_not_whitelisted_attributes_are_blocked(): void {
		self::set_options( array( 'use_unsafe-hashes' => 1 ) );
		self::capture();
		$result = self::manipulate();

		$this->assertStringContainsString( 'style="' . self::PAGE_STYLE . '"', $result['html'] );
		$this->assertNotContains( 'unsafe-hashes', $result['sources']['style-src'] ?? array() );
		$this->assertNotContains( 'unsafe-hashes', $result['sources']['script-src'] ?? array() );
		$this->assertNotContains( self::hash( self::PAGE_STYLE ), $result['sources']['style-src'] ?? array() );
	}
}
