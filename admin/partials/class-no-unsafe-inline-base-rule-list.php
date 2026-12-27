<?php
/**
 * The class used to render the helper table in base rules tab.
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/admin
 */

namespace NUNIL\admin\partials;

defined( 'ABSPATH' ) || die( 'you do not have acces to this page!' );

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The class used to render the helper table in base rules tab.
 *
 * Extends WP_List_Table to show plugin logs.
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/admin
 */
class No_Unsafe_Inline_Base_Rule_List extends \WP_List_Table {

	/** Class constructor */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'nunil-ext-source',
				'plural'   => 'nunil-ext-sources',
				'ajax'     => false, // should this table support ajax?
			)
		);
	}

	/**
	 * Retrieve external sources from the database
	 *
	 * @since @1.0.0
	 *
	 * @return array<array{ID: int, directive: string, source: string, pages: int}>
	 */
	public static function get_sources() {
		$basesrc = new \NUNIL\Nunil_Base_Src_Rules();

		$result = $basesrc->get_db_entries();
		return $result;
	}

	/**
	 * Process any column for which no special method is defined.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $item Data in row.
	 * @param string               $column_name Column name.
	 * @return string|void
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'nunil-ext-directive':
				return esc_html( \NUNIL\Nunil_Lib_Utils::safe_strval( $item['directive'] ) );
			case 'nunil-ext-source':
				return esc_html( \NUNIL\Nunil_Lib_Utils::safe_strval( $item['source'] ) );
			case 'nunil-ext-pages':
				return esc_html( self::pages_label( \NUNIL\Nunil_Lib_Utils::safe_intval( $item['pages'] ?? 0 ) ) );
			default:
				return esc_html( print_r( $item, true ) ); // Show the whole array for troubleshooting purposes.
		}
	}

	/**
	 * Where a source was seen
	 *
	 * @since 1.4.0
	 * @param int $pages Nunil_Base_Src_Rules::PAGES_PUBLIC | PAGES_ADMIN, 0 if unknown.
	 * @return string
	 */
	public static function pages_label( $pages ) {
		$public = 0 !== ( $pages & \NUNIL\Nunil_Base_Src_Rules::PAGES_PUBLIC );
		$admin  = 0 !== ( $pages & \NUNIL\Nunil_Base_Src_Rules::PAGES_ADMIN );
		if ( $public && $admin ) {
			return __( 'public and admin', 'no-unsafe-inline' );
		}
		if ( $admin ) {
			return __( 'admin', 'no-unsafe-inline' );
		}
		if ( $public ) {
			return __( 'public', 'no-unsafe-inline' );
		}
		return __( 'not recorded', 'no-unsafe-inline' );
	}

	/**
	 * Render the bulk edit checkbox
	 *
	 * The attribute data-nunil-rules tells which field of the directive the source goes in when ticked:
	 * the admin base rules for a source seen only in admin pages, the base rules otherwise.
	 *
	 * @param array<string, mixed> $item Query row.
	 *
	 * @return string
	 */
	public function column_cb( $item ) {
		$pages = \NUNIL\Nunil_Lib_Utils::safe_intval( $item['pages'] ?? 0 );
		return sprintf(
			'<input type="checkbox" name="bulk-select[]" value="%s" data-nunil-rules="%s" />',
			esc_attr( \NUNIL\Nunil_Lib_Utils::safe_strval( $item['ID'] ) ),
			\NUNIL\Nunil_Base_Src_Rules::PAGES_ADMIN === $pages ? 'admin' : 'base'
		);
	}

	/**
	 * Associative array of columns
	 *
	 * @return array<string>
	 */
	public function get_columns() {
		$columns = array(
			'cb'                  => '<input type="checkbox" />',
			'nunil-ext-directive' => __( 'directive', 'no-unsafe-inline' ),
			'nunil-ext-source'    => __( 'source', 'no-unsafe-inline' ),
			'nunil-ext-pages'     => __( 'seen in pages', 'no-unsafe-inline' ),
		);

		return $columns;
	}

	/**
	 * Columns to make sortable.
	 *
	 * @return array<string, array<int, bool|string>>
	 */
	public function get_sortable_columns() {
		$sortable_columns = array(
			'nunil-ext-directive' => array( 'directive', true ),
			'nunil-ext-source'    => array( 'source', false ),
		);

		return $sortable_columns;
	}

	/**
	 * Handles data query and filter, sorting, and pagination.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function prepare_items() {
		$columns               = $this->get_columns();
		$hidden                = array();
		$sortable              = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );
		try {
			$this->items = self::get_sources();
		} catch ( \NUNIL\Nunil_Exception $ex ) {
			$ex->logexception();
		}
	}
}
