<?php declare(strict_types=1);
/**
 * Base rules of the admin area and pages of the suggestions (1.4.0).
 *
 * Sources added to the base rules only when is_admin() (option
 * no-unsafe-inline-base-rule-admin), as 'unsafe-eval' for wp.template; the table of
 * suggestions tells whether a source was seen in public pages, admin pages or both.
 */
use NUNIL\Nunil_Base_Src_Rules as Rules;
use NUNIL\Nunil_Lib_Db as DB;
use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_Admin_Base_RulesTest extends \WP_UnitTestCase {

	/**
	 * The policy built by the last call of policy().
	 *
	 * @var string
	 */
	private $csp = '';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	private function admin(): \NUNIL\admin\No_Unsafe_Inline_Admin {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	public function test_base_rules_for_request(): void {
		$base  = array(
			'script-src_base_rule' => "'self'",
			'object-src_base_rule' => "'none'",
			'img-src_base_rule'    => "'self' data:",
		);
		$admin = array(
			'script-src_base_rule' => "'unsafe-eval'",
			'object-src_base_rule' => 'blob:',
			'img-src_base_rule'    => '',
			'media-src_base_rule'  => 'upload.wikimedia.org',
		);
		$this->assertSame( $base, Nunil_Public::base_rules_for_request( $base, $admin, false ), 'Public pages: the base rules' );
		$this->assertSame(
			array(
				'script-src_base_rule' => "'self' 'unsafe-eval'",
				'object-src_base_rule' => 'blob:',
				'img-src_base_rule'    => "'self' data:",
				'media-src_base_rule'  => 'upload.wikimedia.org',
			),
			Nunil_Public::base_rules_for_request( $base, $admin, true ),
			"Admin area: added, 'none' replaced, empty ignored"
		);
	}

	/**
	 * The policy of a page, in the public pages or in the admin area.
	 *
	 * @param bool $in_admin True for the admin area.
	 * @return string
	 */
	private function policy( bool $in_admin ): string {
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), array( 'enable_protection' => 1 ) ) );
		set_current_screen( $in_admin ? 'dashboard' : 'front' );
		$this->csp = '';
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$public->output_csp_headers( $public->filter_final_output( '<!DOCTYPE html><html><head><title>T</title></head><body></body></html>' ) );
		return $this->csp;
	}

	public function test_the_admin_sources_only_in_the_admin_area(): void {
		update_option(
			'no-unsafe-inline-base-rule',
			array_merge( (array) get_option( 'no-unsafe-inline-base-rule' ), array( 'script-src_base_rule' => "'self'" ) )
		);
		update_option( \NUNIL\includes\No_Unsafe_Inline::ADMIN_BASE_RULE_OPTION, array( 'script-src_base_rule' => "'unsafe-eval'" ) );
		$this->assertStringNotContainsString( "'unsafe-eval'", $this->policy( false ) );
		$this->assertMatchesRegularExpression( "/script-src 'self' 'unsafe-eval'/", $this->policy( true ) );
	}

	public function test_sanitization(): void {
		$rules = $this->admin()->sanitize_base_rule_admin(
			array(
				'script-src_base_rule' => "'unsafe-eval'; object-src *",
				'img-src_base_rule'    => "'unsafe-eval'",
			)
		);
		$this->assertSame( 'object-src *', $rules['script-src_base_rule'], 'No more a directive: object-src is read as a host' );
		$codes = wp_list_pluck( get_settings_errors( 'no-unsafe-inline-base-rule' ), 'code' );
		$this->assertContains( 'nunil-base-rule-sources-admin', $codes );
		$this->assertContains( 'nunil-base-rule-ineffective-admin', $codes );
		$this->assertStringContainsString( 'img-src (admin area)', implode( ' ', wp_list_pluck( get_settings_errors( 'no-unsafe-inline-base-rule' ), 'message' ) ) );
	}

	public function test_the_field_of_the_admin_rules(): void {
		update_option( \NUNIL\includes\No_Unsafe_Inline::ADMIN_BASE_RULE_OPTION, array( 'script-src_base_rule' => "'unsafe-eval'" ) );
		ob_start();
		$this->admin()->print_base_rule(
			array(
				'option_name' => 'script-src_base_rule',
				'label'       => 'Label',
			)
		);
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'name="no-unsafe-inline-base-rule[script-src_base_rule]"', $html );
		$this->assertStringContainsString( 'name="no-unsafe-inline-base-rule-admin[script-src_base_rule]"', $html );
		$this->assertStringContainsString( 'value="&#039;unsafe-eval&#039;"', $html );
	}

	public function test_page_kind(): void {
		$this->assertSame( Rules::PAGES_ADMIN, DB::page_kind( admin_url( 'post.php?post=1&action=edit' ) ) );
		$host = (string) wp_parse_url( admin_url(), PHP_URL_HOST );
		$this->assertSame( Rules::PAGES_ADMIN, DB::page_kind( str_replace( '//' . $host, '//' . strtoupper( $host ), admin_url() ) ), 'Host in capitals' );
		$this->assertSame( Rules::PAGES_ADMIN, DB::page_kind( 'blob' ), 'Documents created by scripts' );
		$this->assertSame( Rules::PAGES_PUBLIC, DB::page_kind( home_url( '/a-page/' ) ) );
		$this->assertSame( Rules::PAGES_PUBLIC, DB::page_kind( home_url( '/wp-admin-guide/' ) ), 'Not the admin area' );
	}

	/**
	 * Inserts an external resource as the capture does, from the given page.
	 *
	 * @param string $directive The directive.
	 * @param string $tagname   The tag.
	 * @param string $url       The URL.
	 * @param string $page_url  The page.
	 * @return int|false
	 */
	private static function capture_from( string $directive, string $tagname, string $url, string $page_url ) {
		$capture = new class() extends \NUNIL\Nunil_Capture {
			/**
			 * Inserts the resource.
			 *
			 * @param string $directive The directive.
			 * @param string $tagname   The tag.
			 * @param string $url       The URL.
			 * @param string $page_url  The page.
			 * @return int|false
			 */
			public function insert( $directive, $tagname, $url, $page_url ) {
				return $this->insert_external_tag_in_db( $directive, $tagname, $url, $page_url );
			}
		};
		return $capture->insert( $directive, $tagname, $url, $page_url );
	}

	public function test_pages_of_the_suggestions(): void {
		$admin  = admin_url( 'post.php?post=1&action=edit' );
		$public = home_url( '/a-page/' );
		// Images and media have no occurrences: the pages are recorded in the column.
		self::capture_from( 'img-src', 'img', 'https://public.example.com/a.png', $public );
		self::capture_from( 'img-src', 'img', 'https://admin.example.com/a.png', $admin );
		self::capture_from( 'img-src', 'img', 'https://both.example.com/a.png', $public );
		self::capture_from( 'img-src', 'img', 'https://both.example.com/a.png', $admin );
		self::capture_from( 'media-src', 'v-capt', 'https://upload.example.org/a.ogg', 'blob' );
		self::capture_from( 'script-src', 'script', 'https://scripts.example.com/a.js', $admin );
		// Two rows of the same host: the pages are joined.
		self::capture_from( 'img-src', 'img', 'https://admin.example.com/b.png', $public );
		DB::insert_ext_in_db( 'img-src', 'img', 'https://none.example.com/a.png' );
		wp_cache_flush();

		$pages = array();
		foreach ( ( new Rules() )->get_db_entries() as $entry ) {
			$pages[ $entry['directive'] . ' ' . $entry['source'] ] = $entry['pages'];
		}
		$this->assertSame( Rules::PAGES_PUBLIC, $pages['img-src https://public.example.com'] );
		$this->assertSame( Rules::PAGES_PUBLIC | Rules::PAGES_ADMIN, $pages['img-src https://admin.example.com'], 'Two rows of the host' );
		$this->assertSame( Rules::PAGES_PUBLIC | Rules::PAGES_ADMIN, $pages['img-src https://both.example.com'] );
		$this->assertSame( Rules::PAGES_ADMIN, $pages['media-src https://upload.example.org'], 'Documents created by scripts' );
		$this->assertSame( Rules::PAGES_ADMIN, $pages['script-src https://scripts.example.com'] );
		$this->assertSame( 0, $pages['img-src https://none.example.com'], 'Not recorded' );
		$this->assertSame( Rules::PAGES_PUBLIC | Rules::PAGES_ADMIN, $pages['img-src https:'], 'Scheme of all of them' );

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-base-rule-list.php';
		set_current_screen( 'settings_page_no-unsafe-inline' );
		// WP_List_Table reads $hook_suffix through WP_Screen::get(): undefined index with WordPress < 6.1.
		$GLOBALS['hook_suffix'] = isset( $GLOBALS['hook_suffix'] ) ? $GLOBALS['hook_suffix'] : ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin screen in a test.
		$list = new \NUNIL\admin\partials\No_Unsafe_Inline_Base_Rule_List();
		$this->assertStringContainsString( 'data-nunil-rules="admin"', $list->column_cb( array( 'ID' => 1, 'pages' => Rules::PAGES_ADMIN ) ) );
		$this->assertStringContainsString( 'data-nunil-rules="base"', $list->column_cb( array( 'ID' => 2, 'pages' => Rules::PAGES_PUBLIC | Rules::PAGES_ADMIN ) ) );
		$this->assertStringContainsString( 'data-nunil-rules="base"', $list->column_cb( array( 'ID' => 3, 'pages' => 0 ) ) );
		$this->assertSame( 'admin', $list->column_default( array( 'pages' => Rules::PAGES_ADMIN ), 'nunil-ext-pages' ) );
		$this->assertSame( 'public and admin', $list->column_default( array( 'pages' => 3 ), 'nunil-ext-pages' ) );
	}

	public function test_update_fills_the_pages_from_the_occurrences(): void {
		global $wpdb;
		$script = DB::insert_ext_in_db( 'script-src', 'script', 'https://scripts.example.com/a.js' );
		$style  = DB::insert_ext_in_db( 'style-src', 'link', 'https://styles.example.com/a.css' );
		$image  = DB::insert_ext_in_db( 'img-src', 'img', 'https://img.example.com/a.png' );
		DB::insert_occ_in_db( $script, 'external_scripts', admin_url( 'upload.php' ) );
		DB::insert_occ_in_db( $style, 'external_scripts', home_url( '/' ) );
		DB::insert_occ_in_db( $style, 'external_scripts', 'blob' );

		// As on a site with the tables of the plugin 1.3.x.
		update_option( 'no-unsafe-inline_db_version', '1.0' );
		delete_option( 'no-unsafe-inline_db_upgrading' );
		DB::maybe_upgrade_db();

		$pages = $wpdb->get_results( 'SELECT ID, pages FROM ' . $wpdb->prefix . 'nunil_external_scripts', OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( NO_UNSAFE_INLINE_DB_VERSION, get_option( 'no-unsafe-inline_db_version' ) );
		$this->assertSame( Rules::PAGES_ADMIN, intval( $pages[ $script ]->pages ) );
		$this->assertSame( Rules::PAGES_PUBLIC | Rules::PAGES_ADMIN, intval( $pages[ $style ]->pages ) );
		$this->assertSame( 0, intval( $pages[ $image ]->pages ), 'No occurrences for images' );
	}
}
