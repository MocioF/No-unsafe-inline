<?php
/**
 * Database Lib Class
 *
 * Class has static methods to operate DB operations.
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

use Error;
use NUNIL\Nunil_Exception;

/**
 * Class with static methods called while operating on db
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Lib_Db {

	/**
	 * Fields in log table
	 *
	 * @var string Comma separated log fields to order_by select query results.
	 */
	private static $allowed_logs_fields = 'level,message,created_at';

	/**
	 * Prefix tables
	 *
	 * @since 1.0.0
	 * @param string $table The internal table name.
	 * @return string
	 */
	private static function with_prefix( $table ): string {
		global $wpdb;
		if ( 0 === strpos( $table, 'nunil_', 0 ) ) {
			return strval( $wpdb->prefix ) . $table;
		} else {
			return strval( $wpdb->prefix ) . 'nunil_' . $table;
		}
	}

	/**
	 * Create inline scripts table name
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function inline_scripts_table() {
		return self::with_prefix( 'nunil_inline_scripts' );
	}

	/**
	 * Create external scripts table name
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function external_scripts_table() {
		return self::with_prefix( 'nunil_external_scripts' );
	}

	/**
	 * Create event handlers scripts table name
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function event_handlers_table() {
		return self::with_prefix( 'nunil_event_handlers' );
	}

	/**
	 * Create occurences table name
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function occurences_table() {
		return self::with_prefix( 'nunil_occurences' );
	}

	/**
	 * Create logs table name
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function logs_table() {
		return self::with_prefix( 'nunil_logs' );
	}

	/**
	 * Create SQL snippet based on hash length
	 *
	 * @since 1.0.0
	 * @param string $hash An sha supported hash digest.
	 * @return string
	 */
	private static function src_hash( $hash ) {
		switch ( strlen( $hash ) ) {
			case 44:
				return '`sha256` = %s';
			case 64:
				return '`sha384` = %s';
			case 88:
				return '`sha512` = %s';
			default:
				return '1';
		}
	}

	/**
	 * Creates the tables in the WordPress DB and register the DB version
	 *
	 * The new DB version is registered only if the tables have the expected structure
	 * (see check_schema()): if dbDelta fails, e.g. because the database user cannot alter
	 * the tables, the plugin keeps using the tables as in the previous version.
	 *
	 * @since 1.0.0
	 * @return bool False if the tables do not have the structure of the current version.
	 */
	public static function db_create() {
		global $wpdb;

		$db_version = get_option( 'no-unsafe-inline_db_version' );

		/**
		 * Requires a core wp file.
		 *
		 * We need this for dbDelta() to work.
		 */
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate        = $wpdb->get_charset_collate();
		$inline_scripts_table   = self::inline_scripts_table();
		$external_scripts_table = self::external_scripts_table();
		$event_handlers_table   = self::event_handlers_table();
		$occurences_table       = self::occurences_table();
		$logs_table             = self::logs_table();

		/*
		 * Since DB version 1.1 (plugin 1.4.0): the script column of inline_scripts and
		 * event_handlers is a LONGTEXT. As a TEXT it held up to 65535 bytes, and longer
		 * contents (some inline scripts of the block editor, with preloaded data or
		 * translations) could not be inserted.
		 * Since DB version 1.2 (plugin 1.4.0): normalized_sha256, the hash of the content with
		 * its tokens replaced (see Nunil_Lib_Utils::normalize_tokens()), NULL if the content
		 * has no tokens.
		 */
		$sql = "CREATE TABLE $inline_scripts_table (
				ID INT(11) NOT NULL AUTO_INCREMENT,
				directive VARCHAR(20) NOT NULL,
				tagname VARCHAR(50) NOT NULL,
				script LONGTEXT NOT NULL,
				sha256 CHAR(44) COLLATE ascii_bin,
				sha384 CHAR(64) COLLATE ascii_bin,
				sha512 CHAR(88) COLLATE ascii_bin,
				nilsimsa CHAR(64) COLLATE ascii_bin,
				normalized_sha256 CHAR(44) COLLATE ascii_bin,
				clustername VARCHAR(64) COLLATE ascii_bin NOT NULL DEFAULT 'Unclustered',
				whitelist TINYINT(1) NOT NULL DEFAULT '0',
				sticky TINYINT(1) NOT NULL DEFAULT '0',
				PRIMARY KEY  (ID),
				KEY sha256_ind (`sha256`),
				KEY sha384_ind (`sha384`),
				KEY sha512_ind (`sha512`),
				KEY normalized_sha256_ind (`normalized_sha256`)
				) $charset_collate;";
		dbDelta( $sql );

		$sql = "CREATE TABLE $external_scripts_table (
				ID INT(11) NOT NULL AUTO_INCREMENT,
				directive VARCHAR(20) NOT NULL,
				tagname VARCHAR(50) NOT NULL,
				src_attrib VARCHAR(768) NOT NULL,
				sha256 CHAR(44) COLLATE ascii_bin,
				sha384 CHAR(64) COLLATE ascii_bin,
				sha512 CHAR(88) COLLATE ascii_bin,
				whitelist TINYINT(1) NOT NULL DEFAULT '0',
				pages TINYINT(3) UNSIGNED NOT NULL DEFAULT '0',
				PRIMARY KEY  (ID),
				KEY src_attrib_ind (`src_attrib`)
				) $charset_collate;";
		dbDelta( $sql );

		$sql = "CREATE TABLE $event_handlers_table (
				ID INT(11) NOT NULL AUTO_INCREMENT,
				tagname VARCHAR(255),
				tagid VARCHAR(255),
				event_attribute VARCHAR(255),
				script LONGTEXT NOT NULL,
				sha256 CHAR(44) COLLATE ascii_bin,
				sha384 CHAR(64) COLLATE ascii_bin,
				sha512 CHAR(88) COLLATE ascii_bin,
				nilsimsa CHAR(64) COLLATE ascii_bin,
				normalized_sha256 CHAR(44) COLLATE ascii_bin,
				clustername VARCHAR(64) COLLATE ascii_bin NOT NULL DEFAULT 'Unclustered',
				whitelist TINYINT(1) NOT NULL DEFAULT '0',
				PRIMARY KEY  (ID),
				KEY sha256_ind (`sha256`),
				KEY sha384_ind (`sha384`),
				KEY sha512_ind (`sha512`),
				KEY normalized_sha256_ind (`normalized_sha256`)
				) $charset_collate;";
		dbDelta( $sql );

		/*
		 * Since DB version 1.1 (plugin 1.4.0): the page URL is a TEXT (URLs longer than 255
		 * characters could not be inserted) and is looked up through its sha256 (pageurl_hash),
		 * which is indexed together with dbtable and itemid.
		 */
		$sql = "CREATE TABLE $occurences_table (
				ID INT(11) NOT NULL AUTO_INCREMENT,
				dbtable VARCHAR(50),
				itemid INT(11) NOT NULL,
				pageurl TEXT,
				pageurl_hash CHAR(64) COLLATE ascii_bin,
				lastseen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY  (ID),
				KEY page_item_ind (pageurl_hash,dbtable,itemid),
				KEY item_ind (dbtable,itemid)
				) $charset_collate;";
		dbDelta( $sql );

		$sql = "CREATE TABLE $logs_table (
				level varchar(10) DEFAULT 'debug',
				message varchar(2000) NOT NULL,
				created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL
				) $charset_collate;";
		dbDelta( $sql );

		if ( NO_UNSAFE_INLINE_DB_VERSION !== $db_version ) {
			/*
			 * Changes of the data not managed by dbDelta (DB version 1.1).
			 *
			 * Hash of the page URL of the occurrences already recorded. It is computed
			 * again after the new version is registered, for rows inserted meanwhile by
			 * requests that still used the previous schema.
			 * Pages of the external resources (public, admin) from their occurrences,
			 * which exist only for scripts and stylesheets: the other rows get them when
			 * they are captured again.
			 * Normalized hashes of the inline contents and of the event handlers already
			 * recorded (DB version 1.2).
			 */
			$problems = self::check_schema( false );
			if ( array() !== $problems ) {
				Nunil_Lib_Log::error(
					sprintf(
						// translators: %1$s is the DB version; %2$s is the list of the problems found.
						esc_html__( 'The plugin tables could not be updated to the DB version %1$s: %2$s', 'no-unsafe-inline' ),
						NO_UNSAFE_INLINE_DB_VERSION,
						esc_html( implode( '; ', $problems ) )
					)
				);
				return false;
			}
			self::fill_occurences_pageurl_hash();
			self::fill_external_pages();
			update_option( 'no-unsafe-inline_db_version', NO_UNSAFE_INLINE_DB_VERSION );
			self::fill_occurences_pageurl_hash();
			// DB version 1.2, after the new version: the rows inserted from now on already have it.
			if ( ! is_string( $db_version ) || version_compare( $db_version, '1.2', '<' ) ) {
				self::compute_normalized_hashes();
			}
			self::$occ_hash_ready  = null;
			self::$ext_pages_ready = null;
		}
		return true;
	}

	/**
	 * Checks that the plugin tables have the structure of the current DB version
	 *
	 * Checks that all the tables exist and the changes of DB version 1.1: occurrences
	 * table (pageurl as TEXT, pageurl_hash and its indexes), script columns as LONGTEXT,
	 * pages column of the external resources.
	 *
	 * @since 1.4.0
	 * @param bool $check_rows Also check that no occurrence lacks pageurl_hash.
	 * @return array<string> The problems found; empty if the structure is right.
	 */
	public static function check_schema( $check_rows = true ) {
		global $wpdb;

		$problems = array();
		$tables   = array(
			self::inline_scripts_table(),
			self::external_scripts_table(),
			self::event_handlers_table(),
			self::occurences_table(),
			self::logs_table(),
		);

		$columns = array();
		foreach ( $tables as $table ) {
			/*
			 * SHOW COLUMNS instead of SHOW TABLES, which does not list temporary tables
			 * (used by the WordPress test suite).
			 */
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( 'SHOW COLUMNS FROM ' . $table, ARRAY_A );
			$wpdb->suppress_errors( $suppress );
			if ( ! is_array( $rows ) || array() === $rows ) {
				// translators: %s is a table name.
				$problems[] = sprintf( __( 'missing table %s', 'no-unsafe-inline' ), $table );
				continue;
			}
			foreach ( $rows as $row ) {
				if ( is_array( $row ) ) {
					$columns[ $table ][ Nunil_Lib_Utils::safe_strval( $row['Field'] ) ] = strtolower( Nunil_Lib_Utils::safe_strval( $row['Type'] ) );
				}
			}
		}
		foreach ( array( self::inline_scripts_table(), self::event_handlers_table() ) as $table ) {
			if ( isset( $columns[ $table ]['script'] ) && 'longtext' !== $columns[ $table ]['script'] ) {
				// translators: %1$s is a column name; %2$s is a table name; %3$s is a column type.
				$problems[] = sprintf( __( 'column %1$s in %2$s is not %3$s', 'no-unsafe-inline' ), 'script', $table, 'LONGTEXT' );
			}
		}
		foreach ( array( self::inline_scripts_table(), self::event_handlers_table() ) as $table ) {
			if ( isset( $columns[ $table ] ) && ! isset( $columns[ $table ]['normalized_sha256'] ) ) {
				// translators: %1$s is a column name; %2$s is a table name.
				$problems[] = sprintf( __( 'missing column %1$s in %2$s', 'no-unsafe-inline' ), 'normalized_sha256', $table );
			}
		}
		$external = self::external_scripts_table();
		if ( isset( $columns[ $external ] ) && ! isset( $columns[ $external ]['pages'] ) ) {
			// translators: %1$s is a column name; %2$s is a table name.
			$problems[] = sprintf( __( 'missing column %1$s in %2$s', 'no-unsafe-inline' ), 'pages', $external );
		}
		$occurences = self::occurences_table();
		if ( isset( $columns[ $occurences ] ) ) {
			$columns = $columns[ $occurences ];
			if ( ! isset( $columns['pageurl_hash'] ) ) {
				// translators: %1$s is a column name; %2$s is a table name.
				$problems[] = sprintf( __( 'missing column %1$s in %2$s', 'no-unsafe-inline' ), 'pageurl_hash', $occurences );
			}
			if ( isset( $columns['pageurl'] ) && 'text' !== $columns['pageurl'] ) {
				// translators: %1$s is a column name; %2$s is a table name; %3$s is a column type.
				$problems[] = sprintf( __( 'column %1$s in %2$s is not %3$s', 'no-unsafe-inline' ), 'pageurl', $occurences, 'TEXT' );
			}
			$indexes = array();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			foreach ( (array) $wpdb->get_results( 'SHOW INDEX FROM ' . $occurences, ARRAY_A ) as $row ) {
				if ( is_array( $row ) ) {
					$indexes[ Nunil_Lib_Utils::safe_strval( $row['Key_name'] ) ] = true;
				}
			}
			foreach ( array( 'page_item_ind', 'item_ind' ) as $index ) {
				if ( ! isset( $indexes[ $index ] ) ) {
					// translators: %1$s is an index name; %2$s is a table name.
					$problems[] = sprintf( __( 'missing index %1$s in %2$s', 'no-unsafe-inline' ), $index, $occurences );
				}
			}
			if ( $check_rows && isset( $columns['pageurl_hash'] ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				$without_hash = intval( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $occurences . ' WHERE `pageurl_hash` IS NULL AND `pageurl` IS NOT NULL' ) );
				if ( $without_hash > 0 ) {
					// translators: %d is a number of rows.
					$problems[] = sprintf( _n( '%d occurrence without the hash of the page URL', '%d occurrences without the hash of the page URL', $without_hash, 'no-unsafe-inline' ), $without_hash );
				}
			}
		}
		return $problems;
	}

	/**
	 * Creates or updates the tables if the DB version is not the current one
	 *
	 * Hooked on admin_init: the tables are created on activation, while an update of the
	 * plugin can change NO_UNSAFE_INLINE_DB_VERSION without a new activation.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function maybe_upgrade_db(): void {
		if ( NO_UNSAFE_INLINE_DB_VERSION === get_option( 'no-unsafe-inline_db_version' ) ) {
			return;
		}
		// One upgrade at a time: the lock expires after 10 minutes.
		$lock = 'no-unsafe-inline_db_upgrading';
		if ( ! add_option( $lock, time(), '', false ) ) {
			$started = intval( Nunil_Lib_Utils::safe_strval( get_option( $lock ) ) );
			if ( time() - $started < 600 ) {
				return;
			}
			update_option( $lock, time(), false );
		}
		// If the tables could not be updated, the lock stays: the update is tried again
		// after 10 minutes, not on every page of the administration.
		if ( self::db_create() ) {
			delete_option( $lock );
		}
	}

	/**
	 * Computes pageurl_hash for the occurrences that do not have it
	 *
	 * SHA2() of the database gives the same value as hash( 'sha256' ) of PHP on the same
	 * (UTF-8) string.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	private static function fill_occurences_pageurl_hash(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'UPDATE ' . self::occurences_table() . ' SET `pageurl_hash` = SHA2(`pageurl`, 256) WHERE `pageurl_hash` IS NULL AND `pageurl` IS NOT NULL' );
	}

	/**
	 * Whether the occurrences table has pageurl_hash (DB version 1.1 or later)
	 *
	 * Until the update of the tables (see maybe_upgrade_db()), the occurrences are looked
	 * up and inserted as in DB version 1.0.
	 *
	 * @since 1.4.0
	 * @var bool|null
	 */
	private static $occ_hash_ready = null;

	/**
	 * Whether the occurrences table has pageurl_hash
	 *
	 * @since 1.4.0
	 * @return bool
	 */
	private static function occ_hash_ready(): bool {
		if ( null === self::$occ_hash_ready ) {
			$db_version           = get_option( 'no-unsafe-inline_db_version' );
			self::$occ_hash_ready = is_string( $db_version ) && version_compare( $db_version, '1.1', '>=' );
		}
		return self::$occ_hash_ready;
	}

	/**
	 * The hash of a page URL, as stored in pageurl_hash
	 *
	 * @since 1.4.0
	 * @param string $page_url The page URL.
	 * @return string
	 */
	public static function pageurl_hash( $page_url ) {
		return hash( 'sha256', $page_url );
	}

	/**
	 * Whether the inline scripts and the event handlers have normalized_sha256
	 *
	 * Until the update of the tables (see maybe_upgrade_db()) the column is neither read
	 * nor written.
	 *
	 * @since 1.4.0
	 * @return bool
	 */
	public static function norm_ready(): bool {
		// Not cached: the option is autoloaded, and the tests change the DB version.
		$db_version = get_option( 'no-unsafe-inline_db_version' );
		return is_string( $db_version ) && version_compare( $db_version, '1.2', '>=' );
	}

	/**
	 * The hash of a content with its tokens replaced, as stored in normalized_sha256
	 *
	 * @since 1.4.0
	 * @param string $content The content.
	 * @param bool   $utf8    Convert the content to UTF-8, as for its hashes.
	 * @return string|null The hash, or null if the content has no tokens.
	 */
	public static function normalized_hash( $content, $utf8 ) {
		$normalized = Nunil_Lib_Utils::normalize_tokens( $content );
		if ( null === $normalized ) {
			return null;
		}
		$hash = Nunil_Capture::calculate_hash( 'sha256', $normalized, $utf8 );
		return $hash ? $hash : null;
	}

	/**
	 * Option with the fingerprint of the forms of the tokens used for normalized_sha256
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const NORMALIZED_TOKENS_OPTION = 'no-unsafe-inline_normalized_tokens';

	/**
	 * Computes again normalized_sha256 of the rows if the forms of the tokens changed
	 *
	 * The normalized hash of a row depends on the forms of the tokens in use: after a change
	 * of the filter no_unsafe_inline_normalized_tokens, or new forms in a new version, the
	 * hashes already recorded would not recognize the variants of the rows (they would be
	 * recorded as new rows). Hooked on admin_init, after the update of the tables; the
	 * fingerprint is stored when the hashes are computed.
	 *
	 * @since 1.4.0
	 * @return bool True if the hashes were computed again.
	 */
	public static function maybe_refresh_normalized_hashes(): bool {
		if ( ! self::norm_ready() ) {
			return false;
		}
		$stored = get_option( self::NORMALIZED_TOKENS_OPTION );
		if ( is_string( $stored ) && hash_equals( Nunil_Lib_Utils::normalized_tokens_fingerprint(), $stored ) ) {
			return false;
		}
		$changed = self::compute_normalized_hashes();
		Nunil_Lib_Log::info(
			sprintf(
				// translators: %d is the number of rows changed.
				esc_html__( 'The forms of the tokens replaced before comparing the inline contents have changed: the normalized hashes have been computed again (%d rows changed).', 'no-unsafe-inline' ),
				$changed
			)
		);
		return true;
	}

	/**
	 * Computes normalized_sha256 of all the rows with the forms of the tokens in use
	 *
	 * Used by the update to DB version 1.2 and when the forms of the tokens change.
	 * In PHP, a block of rows at a time: the tokens are found by a regular expression that
	 * the database cannot run in the same way on every version. A row is written only if
	 * its hash changes (NULL if it has no tokens any more). At the end the fingerprint of
	 * the forms is stored.
	 *
	 * @since 1.4.0
	 * @return int The number of rows changed.
	 */
	private static function compute_normalized_hashes(): int {
		global $wpdb;
		$changed = 0;
		foreach ( array( self::inline_scripts_table(), self::event_handlers_table() ) as $table ) {
			$is_inline = ( self::inline_scripts_table() === $table );
			$last_id   = 0;
			do {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT `ID`, `tagname`, `script`, `normalized_sha256` FROM ' . $table . ' WHERE `ID` > %d ORDER BY `ID` ASC LIMIT 200', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$last_id
					)
				);
				if ( ! is_array( $rows ) ) {
					break;
				}
				$n_rows = count( $rows );
				foreach ( $rows as $row ) {
					if ( ! is_object( $row ) || ! isset( $row->ID, $row->script ) ) {
						continue;
					}
					$last_id = intval( $row->ID );
					// As the hashes of the capture: UTF-8 for scripts, styles and event handlers.
					$utf8 = ! $is_inline || ( isset( $row->tagname ) && in_array( $row->tagname, array( 'script', 'style' ), true ) );
					$hash = self::normalized_hash( Nunil_Lib_Utils::safe_strval( $row->script ), $utf8 );
					$old  = isset( $row->normalized_sha256 ) ? Nunil_Lib_Utils::safe_strval( $row->normalized_sha256 ) : null;
					if ( ( null === $hash && null === $old ) || ( null !== $hash && null !== $old && hash_equals( $hash, $old ) ) ) {
						continue;
					}
					if ( null === $hash ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->query( $wpdb->prepare( 'UPDATE ' . $table . ' SET `normalized_sha256` = NULL WHERE `ID` = %d', $last_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					} else {
						$wpdb->update( $table, array( 'normalized_sha256' => $hash ), array( 'ID' => $last_id ), array( '%s' ), array( '%d' ) );
					}
					++$changed;
				}
			} while ( 200 === $n_rows );
		}
		update_option( self::NORMALIZED_TOKENS_OPTION, Nunil_Lib_Utils::normalized_tokens_fingerprint(), true );
		if ( $changed > 0 ) {
			wp_cache_delete( 'inline_rows', 'no-unsafe-inline' );
			wp_cache_delete( 'events_rows', 'no-unsafe-inline' );
		}
		return $changed;
	}

	/**
	 * Select ID of an inline content with the same normalized hash
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.4.0
	 * @param string $tagname         The tag name.
	 * @param string $normalized_hash The normalized hash.
	 * @return int|null
	 */
	public static function get_inl_id_by_normalized( $tagname, $normalized_hash ) {
		global $wpdb;
		$result = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT `ID` FROM ' . self::inline_scripts_table() . ' WHERE `tagname`=%s AND `normalized_sha256`=%s ORDER BY `ID` ASC LIMIT 1',
				$tagname,
				$normalized_hash
			)
		);
		return is_null( $result ) ? null : intval( $result );
	}

	/**
	 * Select ID of an event handler with the same normalized hash
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.4.0
	 * @param string $tagname         The tag name.
	 * @param string $tagid           The id attribute of the tag.
	 * @param string $event_attribute The event attribute.
	 * @param string $normalized_hash The normalized hash.
	 * @return int|null
	 */
	public static function get_evh_id_by_normalized( $tagname, $tagid, $event_attribute, $normalized_hash ) {
		global $wpdb;
		$result = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT `ID` FROM ' . self::event_handlers_table() . ' WHERE `tagname`=%s AND `tagid`=%s AND `event_attribute`=%s AND `normalized_sha256`=%s ORDER BY `ID` ASC LIMIT 1',
				$tagname,
				$tagid,
				$event_attribute,
				$normalized_hash
			)
		);
		return is_null( $result ) ? null : intval( $result );
	}

	/**
	 * Retrieves array of -src directive in external table.
	 * Used in \NUNIL\Nunil_Base_Src_Rules
	 *
	 * @since 1.0.0
	 * @access private
	 * @return array<string>
	 */
	public static function get_directive_in_ext() {
		global $wpdb;
		$sql = 'SELECT DISTINCT `directive` FROM ' . self::external_scripts_table();
		return $wpdb->get_results( $sql, ARRAY_N );
	}

	/**
	 * Select src attrib from external table for a directive
	 * Used in \NUNIL\Nunil_Base_Src_Rules
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $directive A -src directive.
	 * @return list<object{"src_attrib": string}>|null
	 */
	public static function get_attrs_for_dir_in_ext( $directive ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT ID, src_attrib' . ( self::ext_pages_ready() ? ', pages' : '' ) . ' FROM ' . self::external_scripts_table() . ' WHERE directive = %s',
			$directive
		);
		return $wpdb->get_results( $sql, OBJECT );
	}

	/**
	 * Whether the external resources have the pages column (current DB version)
	 *
	 * Until the update of the tables (see maybe_upgrade_db()) the column may be missing.
	 *
	 * @since 1.4.0
	 * @var bool|null
	 */
	private static $ext_pages_ready = null;

	/**
	 * Whether the external resources have the pages column
	 *
	 * @since 1.4.0
	 * @return bool
	 */
	public static function ext_pages_ready(): bool {
		if ( null === self::$ext_pages_ready ) {
			self::$ext_pages_ready = NO_UNSAFE_INLINE_DB_VERSION === get_option( 'no-unsafe-inline_db_version' );
		}
		return self::$ext_pages_ready;
	}

	/**
	 * The start of the URLs of the admin pages, as the occurrences record them
	 *
	 * @since 1.4.0
	 * @return string
	 */
	public static function admin_pages_prefix() {
		return Nunil_Lib_Utils::normalize_page_url( admin_url() );
	}

	/**
	 * The kind of a page: public or admin
	 *
	 * A page is an admin page if its URL starts with the URL of the admin area, or if it is
	 * "blob": the documents created by scripts, as the previews of the block editor, that
	 * the browsers report without the page that created them.
	 *
	 * @since 1.4.0
	 * @param string|null $page_url The page URL; null for the current page.
	 * @return int Nunil_Base_Src_Rules::PAGES_PUBLIC or PAGES_ADMIN.
	 */
	public static function page_kind( $page_url = null ) {
		$page_url = null === $page_url ? Nunil_Lib_Utils::get_page_url() : $page_url;
		if ( 'blob' === $page_url || 0 === strpos( Nunil_Lib_Utils::normalize_page_url( $page_url ), self::admin_pages_prefix() ) ) {
			return Nunil_Base_Src_Rules::PAGES_ADMIN;
		}
		return Nunil_Base_Src_Rules::PAGES_PUBLIC;
	}

	/**
	 * The pages of the external resources
	 *
	 * @since 1.4.0
	 * @return array<int, int> ID => Nunil_Base_Src_Rules::PAGES_PUBLIC | PAGES_ADMIN.
	 */
	public static function get_ext_pages() {
		global $wpdb;
		$pages = array();
		if ( ! self::ext_pages_ready() ) {
			return $pages;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( 'SELECT `ID`, `pages` FROM ' . self::external_scripts_table(), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$pages[ Nunil_Lib_Utils::safe_intval( $row['ID'] ?? 0 ) ] = Nunil_Lib_Utils::safe_intval( $row['pages'] ?? 0 );
			}
		}
		return $pages;
	}

	/**
	 * Records the kind of page where an external resource was seen
	 *
	 * @since 1.4.0
	 * @param int $id   The ID of the row.
	 * @param int $kind Nunil_Base_Src_Rules::PAGES_PUBLIC or PAGES_ADMIN.
	 * @return void
	 */
	public static function add_ext_pages( $id, $kind ) {
		global $wpdb;
		if ( ! self::ext_pages_ready() ) {
			return;
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE ' . self::external_scripts_table() . ' SET `pages` = `pages` | %d WHERE `ID` = %d AND (`pages` & %d) = 0', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$kind,
				$id,
				$kind
			)
		);
	}

	/**
	 * Fills the pages of the external resources from their occurrences
	 *
	 * The occurrences exist only for scripts and stylesheets (since 1.1.3).
	 *
	 * @since 1.4.0
	 * @return void
	 */
	private static function fill_external_pages(): void {
		global $wpdb;
		$admin = "(o.`pageurl` LIKE %s OR o.`pageurl` = 'blob')";
		$like  = $wpdb->esc_like( self::admin_pages_prefix() ) . '%';
		foreach ( array(
			Nunil_Base_Src_Rules::PAGES_ADMIN  => $admin,
			Nunil_Base_Src_Rules::PAGES_PUBLIC => 'NOT ' . $admin,
		) as $kind => $condition ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'UPDATE ' . self::external_scripts_table() . ' e SET e.`pages` = e.`pages` | %d WHERE EXISTS (SELECT 1 FROM ' . self::occurences_table() . " o WHERE o.`dbtable` = 'external_scripts' AND o.`itemid` = e.`ID` AND o.`pageurl` IS NOT NULL AND " . $condition . ')',
					$kind,
					$like
				)
			);
		}
	}

	/**
	 * Select ID of an event handlers script.
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $tagname The html tagname.
	 * @param string $tagid The id attribute of the html tag.
	 * @param string $event_attribute A event attribute of the html tag.
	 * @param string $hash The sha supported hash of the js event script.
	 * @return int|null
	 */
	public static function get_evh_id( $tagname, $tagid, $event_attribute, $hash ) {
		global $wpdb;
		$sql = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			'SELECT `ID` FROM ' . self::event_handlers_table() . ' WHERE `tagname`=%s AND `tagid`=%s AND `event_attribute`=%s AND ' . self::src_hash( $hash ),
			$tagname,
			$tagid,
			$event_attribute,
			$hash
		);

		$result = $wpdb->get_var( $sql );

		if ( ! is_null( $result ) ) {
			return intval( $result );
		} else {
			return null;
		}
	}

	/**
	 * Get the occurence id of an event handler or inline style/script in page.
	 *
	 * @since 1.0.0
	 * @access public
	 * @param int    $id The ID of the row in event_handler table.
	 * @param string $tbl_string One table identifier between 'event_handlers', 'inline_scripts', 'external_scripts'.
	 * @param string $page_url The URL to be logged in db (used when capturing violations).
	 * @return int|null The ID of the row in occurences
	 */
	public static function get_occ_id( $id, $tbl_string, $page_url = null ) {
		global $wpdb;

		$page_url = Nunil_Lib_Utils::normalize_page_url( is_null( $page_url ) ? Nunil_Lib_Utils::get_page_url() : $page_url );

		if ( self::occ_hash_ready() ) {
			$sql = $wpdb->prepare(
				'SELECT `ID` FROM ' . self::occurences_table() . ' WHERE `pageurl_hash`=%s AND `dbtable`=%s AND `itemid`=%d ORDER BY `ID` ASC LIMIT 1',
				self::pageurl_hash( $page_url ),
				$tbl_string,
				intval( $id )
			);
		} else {
			$sql = $wpdb->prepare(
				'SELECT `ID` FROM ' . self::occurences_table() . ' WHERE `dbtable`=%s AND `itemid`=%d AND `pageurl`=%s',
				$tbl_string,
				intval( $id ),
				$page_url
			);
		}
		$result = $wpdb->get_var( $sql );
		if ( ! is_null( $result ) ) {
			return intval( $result );
		} else {
			return null;
		}
	}

	/**
	 * Update lastseen field in occurences for an occurence ID
	 *
	 * @since 1.0.0
	 * @param int $occurrence_id The occurence id.
	 * @return void
	 */
	public static function update_lastseen( $occurrence_id ) {
		global $wpdb;
		if ( function_exists( 'wp_date' ) ) {
			$data = array(
				'lastseen' => wp_date( 'Y-m-d H:i:s' ),
			);
		} else {
			$data = array(
				'lastseen' => gmdate( 'Y-m-d H:i:s' ),
			);
		}
		$where  = array(
			'ID' => intval( $occurrence_id ),
		);
		$format = array( '%s' );
		$wpdb->update( self::occurences_table(), $data, $where, $format );
	}

	/**
	 * Select ID of an inline style attr.
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $tagname The html tagname.
	 * @param string $hash The sha supported hash of the js event script.
	 * @return int|null
	 */
	public static function get_inl_id( $tagname, $hash ) {
		global $wpdb;
		$sql = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			'SELECT `ID` FROM ' . self::inline_scripts_table() . ' WHERE `tagname`=%s AND ' . self::src_hash( $hash ) . ' LIMIT 1',
			$tagname,
			$hash
		);

		$result = $wpdb->get_var( $sql );

		if ( ! is_null( $result ) ) {
			return intval( $result );
		} else {
			return null;
		}
	}

	/**
	 * Select ID of an external style/script
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $directive The -src csp directive.
	 * @param string $tagname The html tagname.
	 * @param string $src_attrib The tag attrib in src_attrib.
	 * @return int|null
	 */
	public static function get_ext_id( $directive, $tagname, $src_attrib ) {
		global $wpdb;
		$sql    = $wpdb->prepare(
			'SELECT `ID` FROM ' . self::external_scripts_table() . ' WHERE `directive`=%s AND `tagname`=%s AND `src_attrib`=%s',
			$directive,
			$tagname,
			$src_attrib
		);
		$result = $wpdb->get_var( $sql );

		if ( ! is_null( $result ) ) {
			return intval( $result );
		} else {
			return null;
		}
	}

	/**
	 * True if a row of external_scripts is whitelisted
	 *
	 * @since 1.4.0
	 * @param int $id The ID of the row.
	 * @return bool
	 */
	public static function is_ext_whitelisted( $id ): bool {
		global $wpdb;
		$sql = $wpdb->prepare( 'SELECT `whitelist` FROM ' . self::external_scripts_table() . ' WHERE `ID` = %d', $id );
		return '1' === $wpdb->get_var( $sql );
	}

	/**
	 * Returns the column of a hash algorithm, or null if the algorithm is not supported
	 *
	 * @since 1.4.0
	 * @param string $algo One of sha256, sha384, sha512.
	 * @return string|null
	 */
	private static function hash_column( $algo ) {
		return in_array( $algo, array( 'sha256', 'sha384', 'sha512' ), true ) ? $algo : null;
	}

	/**
	 * Returns the IDs of the inline scripts and styles, by tag name and hash
	 *
	 * Used by the capture to look up the rows without a query for every element. When the same
	 * tag name and hash are in more rows, the lowest ID is kept.
	 *
	 * @since 1.4.0
	 * @param string $algo The hash in use (sha256, sha384, sha512).
	 * @return array<string, int> Keys are tagname . "\0" . hash.
	 */
	public static function get_inl_ids_by_hash( $algo ) {
		global $wpdb;
		$ids    = array();
		$column = self::hash_column( $algo );
		if ( null === $column ) {
			return $ids;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( 'SELECT `ID`, `tagname`, `' . $column . '` AS `hash` FROM ' . self::inline_scripts_table() . ' ORDER BY `ID` ASC', ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$key = Nunil_Lib_Utils::safe_strval( $row['tagname'] ) . "\0" . Nunil_Lib_Utils::safe_strval( $row['hash'] );
			if ( ! isset( $ids[ $key ] ) ) {
				$ids[ $key ] = intval( $row['ID'] );
			}
		}
		return $ids;
	}

	/**
	 * Returns the IDs of the event handlers, by tag name, tag id, event attribute and hash
	 *
	 * @since 1.4.0
	 * @param string $algo The hash in use (sha256, sha384, sha512).
	 * @return array<string, int> Keys are tagname, tagid, event_attribute and hash joined by "\0".
	 */
	public static function get_evh_ids_by_hash( $algo ) {
		global $wpdb;
		$ids    = array();
		$column = self::hash_column( $algo );
		if ( null === $column ) {
			return $ids;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( 'SELECT `ID`, `tagname`, `tagid`, `event_attribute`, `' . $column . '` AS `hash` FROM ' . self::event_handlers_table() . ' ORDER BY `ID` ASC', ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$key = implode( "\0", array( Nunil_Lib_Utils::safe_strval( $row['tagname'] ), Nunil_Lib_Utils::safe_strval( $row['tagid'] ), Nunil_Lib_Utils::safe_strval( $row['event_attribute'] ), Nunil_Lib_Utils::safe_strval( $row['hash'] ) ) );
			if ( ! isset( $ids[ $key ] ) ) {
				$ids[ $key ] = intval( $row['ID'] );
			}
		}
		return $ids;
	}

	/**
	 * Returns the IDs of the external resources, by directive, tag name and URL
	 *
	 * @since 1.4.0
	 * @return array<string, int> Keys are directive, tagname and src_attrib joined by "\0".
	 */
	public static function get_ext_ids() {
		global $wpdb;
		$ids = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( 'SELECT `ID`, `directive`, `tagname`, `src_attrib` FROM ' . self::external_scripts_table() . ' ORDER BY `ID` ASC', ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$key = implode( "\0", array( Nunil_Lib_Utils::safe_strval( $row['directive'] ), Nunil_Lib_Utils::safe_strval( $row['tagname'] ), Nunil_Lib_Utils::safe_strval( $row['src_attrib'] ) ) );
			if ( ! isset( $ids[ $key ] ) ) {
				$ids[ $key ] = intval( $row['ID'] );
			}
		}
		return $ids;
	}

	/**
	 * Returns the occurrences recorded for a page
	 *
	 * The page URL is compared as in get_occ_id(): through pageurl_hash (exact comparison)
	 * since DB version 1.1.
	 *
	 * @since 1.4.0
	 * @param string $page_url The page URL.
	 * @return array<string, int> Occurrence IDs; keys are dbtable . "\0" . itemid.
	 */
	public static function get_occ_ids_for_page( $page_url ) {
		global $wpdb;
		$ids      = array();
		$page_url = Nunil_Lib_Utils::normalize_page_url( $page_url );
		if ( self::occ_hash_ready() ) {
			$sql = $wpdb->prepare(
				'SELECT `ID`, `dbtable`, `itemid` FROM ' . self::occurences_table() . ' WHERE `pageurl_hash`=%s ORDER BY `ID` ASC',
				self::pageurl_hash( $page_url )
			);
		} else {
			$sql = $wpdb->prepare(
				'SELECT `ID`, `dbtable`, `itemid` FROM ' . self::occurences_table() . ' WHERE `pageurl`=%s ORDER BY `ID` ASC',
				$page_url
			);
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$key = Nunil_Lib_Utils::safe_strval( $row['dbtable'] ) . "\0" . intval( $row['itemid'] );
			if ( ! isset( $ids[ $key ] ) ) {
				$ids[ $key ] = intval( $row['ID'] );
			}
		}
		return $ids;
	}

	/**
	 * Updates the lastseen time of many occurrences with one query for every 500 IDs
	 *
	 * @since 1.4.0
	 * @param array<int> $occurrence_ids The occurrence IDs.
	 * @return void
	 */
	public static function update_lastseen_many( $occurrence_ids ) {
		global $wpdb;
		$occurrence_ids = array_values( array_unique( array_map( 'intval', $occurrence_ids ) ) );
		if ( empty( $occurrence_ids ) ) {
			return;
		}
		$lastseen = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s' ) : gmdate( 'Y-m-d H:i:s' );
		foreach ( array_chunk( $occurrence_ids, 500 ) as $chunk ) {
			// IDs are integers: no placeholder needed for them.
			$sql = $wpdb->prepare(
				'UPDATE ' . self::occurences_table() . ' SET `lastseen`=%s WHERE `ID` IN (' . implode( ',', $chunk ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$lastseen
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $sql );
		}
	}

	/**
	 * Insert a new inline script or style in inline_scripts table.
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $directive The CSP -src directive.
	 * @param string $tagname The HTML tagname.
	 * @param string $content The inline content.
	 * @param bool   $sticky  True if the script is sticky to the pages.
	 *                        Sticky (whitelisted) scripts will always be
	 *                        inserted in CSP for the page.
	 * @param bool   $utf8 Set to true only for inline js scripts.
	 * @param string $nilsimsa The Nilsimsa hexDigest.
	 * @return int The ID of inserted row; 0 if the row could not be inserted.
	 */
	public static function insert_inl_in_db( $directive, $tagname, $content, $sticky, $utf8, $nilsimsa = '' ) {
		global $wpdb;

		if ( '' === $nilsimsa ) {
			$lsh      = new \Beager\Nilsimsa( $content );
			$nilsimsa = $lsh->hexDigest();
		}

		$data   = array(
			'directive' => $directive,
			'tagname'   => $tagname,
			'script'    => $content,
			'sha256'    => Nunil_Capture::calculate_hash( 'sha256', $content, $utf8 ),
			'sha384'    => Nunil_Capture::calculate_hash( 'sha384', $content, $utf8 ),
			'sha512'    => Nunil_Capture::calculate_hash( 'sha512', $content, $utf8 ),
			'nilsimsa'  => $nilsimsa,
			'sticky'    => $sticky,
		);
		$format = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' );
		if ( self::norm_ready() ) {
			$data['normalized_sha256'] = self::normalized_hash( $content, $utf8 );
			$format[]                  = '%s';
		}

		// Not an error of an earlier query in the log.
		$wpdb->last_error = '';
		if ( false === $wpdb->insert( self::inline_scripts_table(), $data, $format ) ) {
			self::log_failed_script_insert(
				sprintf(
					// translators: %1$s is a tag name; %2$s is a hash.
					__( 'inline %1$s %2$s', 'no-unsafe-inline' ),
					$tagname,
					'sha256-' . $data['sha256']
				),
				$content
			);
			return 0;
		}

		return $wpdb->insert_id;
	}

	/**
	 * Logs that a script could not be inserted in the database
	 *
	 * The database layer of WordPress refuses a value longer than its column; the database
	 * refuses a query longer than max_allowed_packet. Without the row the script cannot be
	 * whitelisted.
	 *
	 * @since 1.4.0
	 * @param string $what    What the script is (tag or event attribute, hash).
	 * @param string $content The script.
	 * @return void
	 */
	private static function log_failed_script_insert( $what, $content ): void {
		global $wpdb;
		$reason = '' !== $wpdb->last_error ? $wpdb->last_error : __( 'no error message from the database', 'no-unsafe-inline' );
		Nunil_Lib_Log::error(
			sprintf(
				// translators: %1$s describes the script (tag and hash); %2$s is a number of bytes; %3$s is the reason of the failure.
				esc_html__( 'The %1$s (%2$s bytes) could not be inserted in the database: %3$s', 'no-unsafe-inline' ),
				esc_html( $what ),
				number_format_i18n( strlen( $content ) ),
				esc_html( $reason )
			)
		);
	}

	/**
	 * Insert a new external resource in external_scripts table.
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $directive The CSP -src directive.
	 * @param string $tagname The HTML tagname.
	 * @param string $src_attrib The content of the src or href HTML attrib.
	 * @return int The ID of inserted row
	 */
	public static function insert_ext_in_db( $directive, $tagname, $src_attrib ) {
		global $wpdb;

		$data   = array(
			'directive'  => $directive,
			'tagname'    => $tagname,
			'src_attrib' => $src_attrib,
		);
		$format = array( '%s', '%s', '%s' );

		$wpdb->insert( self::external_scripts_table(), $data, $format );

		return $wpdb->insert_id;
	}

	/**
	 * Insert a new event handlers in table.
	 * Used in \NUNIL\Nunil_Capture
	 *
	 * @since 1.0.0
	 * @access public
	 * @param array<string> $row The event handlers properties.
	 * @return int The ID of inserted row; 0 if the row could not be inserted.
	 */
	public static function insert_evh_in_db( $row ) {
		global $wpdb;

		$lsh = new \Beager\Nilsimsa( $row['script'] );

		$data = array(
			'tagname'         => $row['tagname'],
			'tagid'           => $row['tagid'],
			'event_attribute' => $row['event_attribute'],
			'script'          => $row['script'],
			'sha256'          => Nunil_Capture::calculate_hash( 'sha256', $row['script'], true ),
			'sha384'          => Nunil_Capture::calculate_hash( 'sha384', $row['script'], true ),
			'sha512'          => Nunil_Capture::calculate_hash( 'sha512', $row['script'], true ),
			'nilsimsa'        => $lsh->hexDigest(),
		);

		$format = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( self::norm_ready() ) {
			$data['normalized_sha256'] = self::normalized_hash( $row['script'], true );
			$format[]                  = '%s';
		}

		// Not an error of an earlier query in the log.
		$wpdb->last_error = '';
		if ( false === $wpdb->insert( self::event_handlers_table(), $data, $format ) ) {
			self::log_failed_script_insert(
				sprintf(
					// translators: %1$s is an event attribute; %2$s is a tag name; %3$s is a hash.
					__( 'event handler %1$s of %2$s %3$s', 'no-unsafe-inline' ),
					$row['event_attribute'],
					$row['tagname'],
					'sha256-' . $data['sha256']
				),
				$row['script']
			);
			return 0;
		}

		return $wpdb->insert_id;
	}

	/**
	 * Insert a newly found event handlers in occurences
	 *
	 * @since 1.0.0
	 * @access public
	 * @param int    $id The ID of the row in event_handler table.
	 * @param string $tbl_string One table identifier between 'event_handlers', 'inline_scripts'.
	 * @param string $page_url The URL to be logged in db (used when capturing violations).
	 * @return int The ID of the row in occurences
	 */
	public static function insert_occ_in_db( $id, $tbl_string, $page_url = null ) {
		global $wpdb;

		$page_url = Nunil_Lib_Utils::normalize_page_url( is_null( $page_url ) ? Nunil_Lib_Utils::get_page_url() : $page_url );

		$data   = array(
			'dbtable' => $tbl_string,
			'itemid'  => intval( $id ),
			'pageurl' => $page_url,
		);
		$format = array( '%s', '%d', '%s' );
		if ( self::occ_hash_ready() ) {
			$data['pageurl_hash'] = self::pageurl_hash( $page_url );
			$format[]             = '%s';
		}
		if ( function_exists( 'wp_date' ) ) {
			$data['lastseen'] = wp_date( 'Y-m-d H:i:s' );
		} else {
			$data['lastseen'] = gmdate( 'Y-m-d H:i:s' );
		}
		$format[] = '%s';

		$wpdb->insert( self::occurences_table(), $data, $format );

		return $wpdb->insert_id;
	}

	/**
	 * Inserts a log entry in the DB
	 *
	 * @param string $level One of debug, info, warning, error.
	 * @param string $message The message to log.
	 *
	 * @return int|false Inserted Id or false if error
	 */
	public static function insert_log( $level, $message ) {
		global $wpdb;

		$result = $wpdb->insert(
			self::logs_table(),
			array(
				'level'   => $level,
				'message' => $message,
			)
		);

		if ( false === $result ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'Could not insert the log: ' . $level . ' ' . $message );
			return $result;
		}

		return $wpdb->insert_id;
	}

	/**
	 * Return the total log entries
	 *
	 * @param string $search Search term.
	 * @param string $level Log level.
	 * @param string $date Log date.
	 * @return int Total log entries
	 */
	public static function get_total_logs( $search = '', $level = '', $date = '' ) {
		global $wpdb;
		$query = self::get_logs_query( 'created_at', 'asc', $search, $level, $date );
		$sql   = ' SELECT COUNT(*) FROM ( ' . $query . ' ) AS total_logs ';
		$total = $wpdb->get_var( $sql );
		return is_null( $total ) ? 0 : intval( $total );
	}

	/**
	 * Get the logs
	 *
	 * @param int    $offset Offset.
	 * @param int    $size Limit.
	 * @param string $order_by Ordering field.
	 * @param string $order_asc Sort: 'asc' or 'desc'.
	 * @param string $search Search term.
	 * @param string $level Log level.
	 * @param string $date Log date.
	 * @return array<array{"level": string, "message": string, "created_at": string}> The result with the logs
	 * @throws \NUNIL\Nunil_Exception If $order_by parameter is invalid.
	 */
	public static function get_logs( $offset, $size, $order_by = 'created_at', $order_asc = 'desc', $search = '', $level = '', $date = '' ) {
		global $wpdb;
		$query = self::get_logs_query( $order_by, $order_asc, $search, $level, $date );

		// conto i risultati.
		$num_results = $wpdb->get_var( 'SELECT COUNT(*) FROM ( ' . $query . ' ) AS total_logs ' );
		if ( $num_results <= $offset ) {
			$offset = 0; // If offset is greater than total results, reset to 0.
		}
		// $query is already prepared: it must not go through $wpdb->prepare() again.
		$sql     = $query . ' LIMIT ' . absint( $size ) . ' OFFSET ' . absint( $offset );
		$results = $wpdb->get_results( $sql, ARRAY_A );
		return $results;
	}

	/**
	 * Get logs query.
	 *
	 * This query is used by get_logs() and get_total_logs() methods.
	 *
	 * @param string $order_by Ordering field.
	 * @param string $order_asc Sort: 'asc' or 'desc'.
	 * @param string $search Search term.
	 * @param string $level Log level.
	 * @param string $date Log date.
	 * @return string The SQL query to get logs, already prepared.
	 * @throws \NUNIL\Nunil_Exception If $order_by parameter is invalid.
	 */
	public static function get_logs_query( $order_by = 'created_at', $order_asc = 'desc', $search = '', $level = '', $date = '' ) {
		global $wpdb;

		if ( ! in_array( $order_by, explode( ',', self::$allowed_logs_fields ), true ) ) {
			throw new Nunil_Exception(
				sprintf(
					// translators: %s is the order_by parameter.
					esc_html__( 'The order by [%s] field is not allowed', 'no-unsafe-inline' ),
					esc_html( $order_by )
				),
				3020,
				3
			);
		}
		$order_asc = 'asc' === $order_asc ? 'asc' : 'desc';

		$conditions = array();
		$values     = array();

		if ( '' !== $search ) {
			$conditions[] = '`message` LIKE %s';
			$values[]     = '%' . $wpdb->esc_like( $search ) . '%';
		}

		if ( '' !== $level ) {
			$conditions[] = '`level` = %s';
			$values[]     = $level;
		}

		if ( '' !== $date ) {
			// $date is "<operator>§<YYYY-MM-DD>", as built in the logs table search box.
			$operators  = array(
				'on'    => '=',
				'until' => '<=',
				'since' => '>=',
			);
			$date_parts = explode( '§', $date, 2 );
			if ( 2 === count( $date_parts )
				&& array_key_exists( $date_parts[0], $operators )
				&& 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_parts[1] ) ) {
				$conditions[] = 'DATE(`created_at`) ' . $operators[ $date_parts[0] ] . ' %s';
				$values[]     = $date_parts[1];
			}
		}

		$sql = 'SELECT ' . self::$allowed_logs_fields .
			' FROM ' . self::logs_table() .
			( empty( $conditions ) ? '' : ' WHERE ' . implode( ' AND ', $conditions ) ) .
			' ORDER BY `' . $order_by . '` ' . $order_asc;

		if ( ! empty( $values ) ) {
			$sql = $wpdb->prepare( $sql, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Reason: $sql contains only placeholders, whitelisted identifiers and the table name.
		}

		return $sql;
	}

	/**
	 * WhiteList a inline script
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $wl (true will Whiteliste, false to blacklist).
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function inl_whitelist( $id, $wl = true ) {
		$affected = self::whitelist( self::inline_scripts_table(), $id, $wl );
		return $affected;
	}

	/**
	 * WhiteList an external script
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $wl (true will Whiteliste, false to blacklist).
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function ext_whitelist( $id, $wl = true ) {
		$affected = self::whitelist( self::external_scripts_table(), $id, $wl );
		return $affected;
	}

	/**
	 * WhiteList an external script
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $wl (true will Whiteliste, false to blacklist).
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function evh_whitelist( $id, $wl = true ) {
		$affected = self::whitelist( self::event_handlers_table(), $id, $wl );
		return $affected;
	}

	/**
	 * WhiteList/BlackList a script
	 *
	 * @param string               $table The script table.
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $wl (true will Whiteliste, false to blacklist).
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function whitelist( $table, $id, $wl ) {
		global $wpdb;
		if ( ! is_array( $id ) ) {
			$my_ids   = array();
			$my_ids[] = $id;
		} else {
			$my_ids = $id;
		}
		$affected = 0;

		foreach ( $my_ids as $id ) {
			if ( self::external_scripts_table() !== $table ) {
				$sel_cluster = 'SELECT `clustername`, `tagname` FROM ' . $table . ' WHERE `ID` = %d';
				$row         = $wpdb->get_row(
					$wpdb->prepare(
						$sel_cluster,
						$id
					)
				);
				// Already processed with an ID of the same cluster (or deleted): nothing to do.
				if ( ! $row instanceof \stdClass ) {
					continue;
				}
				$clustername = $row->clustername;
				$tagname     = $row->tagname;

				// The rows added by the violation reports (tag v-capt) are whitelisted one by one:
				// until 1.3.x they were whitelisted with all the other rows of their cluster,
				// which may have been sent by anyone.
				if ( 'Unclustered' === $clustername || 'v-capt' === $tagname ) {
					$upd_wl   = 'UPDATE ' . $table . ' SET `whitelist` = %d WHERE `ID` = %d';
					$affected = $affected + $wpdb->query(
						$wpdb->prepare(
							$upd_wl,
							$wl,
							$id
						)
					);
				} else {
					$upd_wl   = 'UPDATE ' . $table . ' SET `whitelist` = %d WHERE `clustername` = %s AND `tagname` = %s';
					$affected = $affected + $wpdb->query(
						$wpdb->prepare(
							$upd_wl,
							$wl,
							$clustername,
							$tagname
						)
					);
				}
			} else {
				$upd_wl   = 'UPDATE ' . $table . ' SET `whitelist` = %d WHERE `ID` = %d';
				$affected = $affected + $wpdb->query(
					$wpdb->prepare(
						$upd_wl,
						$wl,
						$id
					)
				);
			}
		}
		return $affected;
	}

	/**
	 * Uncluster an inline event cluster
	 *
	 * @param string $id The inline script id or an ARRAY_N of script_id.
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function inl_uncluster( $id ) {
		$affected = self::uncluster( self::inline_scripts_table(), $id );
		return $affected;
	}

	/**
	 * Uncluster a event_handler script cluster
	 *
	 * @param string $id The event script id or an ARRAY_N of script_id.
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function evh_uncluster( $id ) {
		$affected = self::uncluster( self::event_handlers_table(), $id );
		return $affected;
	}

	/**
	 * Removes a cluster from database, setting it to 'Uncluster'
	 * in previously clustered script
	 *
	 * @param string               $table The script table (one of $this->tbl_inl $this->tbl_evh).
	 * @param string|array<string> $id The script id or an ARRAY_N of script_id.
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	public static function uncluster( $table, $id ) {
		global $wpdb;
		if ( ! is_array( $id ) ) {
			$my_ids   = array();
			$my_ids[] = $id;
		} else {
			$my_ids = $id;
		}
		$affected = 0;

		foreach ( $my_ids as $id ) {
			$sel_cluster = 'SELECT `clustername`, `tagname` FROM ' . $table . ' WHERE `ID` = %d';
			$row         = $wpdb->get_row(
				$wpdb->prepare(
					$sel_cluster,
					$id
				)
			);
			if ( ! $row instanceof \stdClass ) {
				continue;
			}
			$clustername = $row->clustername;
			$tagname     = $row->tagname;
			if ( 'Unclustered' !== $clustername ) {
				$upd_cl   = 'UPDATE ' . $table . ' SET `clustername` = \'Unclustered\' WHERE `clustername` = %s AND `tagname` = %s';
				$affected = $affected + $wpdb->query(
					$wpdb->prepare(
						$upd_cl,
						$clustername,
						$tagname
					)
				);
			}
		}
		return $affected;
	}

	/**
	 * Removes a script or a cluster of scripts from inline_scripts table
	 *
	 * @since 1.0.0
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to delete occurences records of the script.
	 * @return int The number of affected rows
	 */
	public static function inl_delete( $id, $delete_occurences = true ) {
		$affected = self::delete( self::inline_scripts_table(), $id, $delete_occurences );
		return $affected;
	}

	/**
	 * Removes a script or a cluster of scripts from event_handlers table
	 *
	 * @since 1.0.0
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to delete occurences records of the script.
	 * @return int The number of affected rows
	 */
	public static function evh_delete( $id, $delete_occurences = true ) {
		$affected = self::delete( self::event_handlers_table(), $id, $delete_occurences );
		return $affected;
	}

	/**
	 * Removes a script from external_scripts table
	 *
	 * @since 1.0.0
	 * @param string|array<string> $id The external script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to delete occurences records of the script.
	 * @return int The number of affected rows
	 */
	public static function ext_delete( $id, $delete_occurences = false ) {
		$affected = self::delete( self::external_scripts_table(), $id, $delete_occurences );
		return $affected;
	}

	/**
	 * Removes a script or a cluster of scripts
	 * from the database
	 *
	 * @param string               $table The script full table name.
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to remove entryes from occurences table.
	 * @since 1.0.0
	 *
	 * @return int The number of affected rows
	 */
	private static function delete( $table, $id, $delete_occurences ) {
		global $wpdb;
		if ( ! is_array( $id ) ) {
			$my_ids   = array();
			$my_ids[] = $id;
		} else {
			$my_ids = $id;
		}
		$affected = 0;

		foreach ( $my_ids as $id ) {
			if ( self::external_scripts_table() !== $table ) {
				$sel_cluster = 'SELECT `clustername`, `tagname` FROM ' . $table . ' WHERE `ID` = %d';
				$row         = $wpdb->get_row(
					$wpdb->prepare(
						$sel_cluster,
						$id
					)
				);
				// Already processed with an ID of the same cluster (or deleted): nothing to do.
				if ( ! $row instanceof \stdClass ) {
					continue;
				}
				$clustername = $row->clustername;
				$tagname     = $row->tagname;

				if ( 'Unclustered' === $clustername ) {
					$del_sc   = 'DELETE FROM ' . $table . ' WHERE `ID` = %d';
					$affected = $affected + $wpdb->query(
						$wpdb->prepare(
							$del_sc,
							$id
						)
					);
					if ( true === $delete_occurences ) {
						$del_sc_occ = 'DELETE FROM ' . self::occurences_table() . ' WHERE `itemid` = %d AND dbtable = %s';
						$wpdb->query(
							$wpdb->prepare(
								$del_sc_occ,
								$id,
								substr( $table, strlen( $wpdb->prefix . 'nunil_' ) )
							)
						);
					}
				} else {
					$sel_ids = 'SELECT `ID` FROM ' . $table . ' WHERE `clustername` = %s AND `tagname` = %s';
					$ids     = $wpdb->get_results(
						$wpdb->prepare(
							$sel_ids,
							$clustername,
							$tagname
						)
					);

					$del_cl   = 'DELETE FROM ' . $table . ' WHERE `clustername` = %s AND `tagname` = %s';
					$affected = $affected + $wpdb->query(
						$wpdb->prepare(
							$del_cl,
							$clustername,
							$tagname
						)
					);
					if ( true === $delete_occurences && ! empty( $ids ) ) {
						$in_str = '(';
						foreach ( $ids as $rid ) {
							$in_str = $in_str . "('" . substr( $table, strlen( $wpdb->prefix . 'nunil_' ) ) . "', $rid->ID), ";
						}
						$in_str = substr( $in_str, 0, strlen( $in_str ) - 2 );
						$in_str = $in_str . ')';

						$del_cl_occur = 'DELETE FROM ' . self::occurences_table() . ' WHERE (`dbtable`,`itemid`) IN ' . $in_str;
						$wpdb->query( $del_cl_occur );
					}
				}
			} else {
				$affected = self::ext_single_delete( $id, $delete_occurences );
			}
		}
		return $affected;
	}

	/**
	 * Removes a script from inline_scripts table
	 *
	 * @since 1.1.0
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to delete occurences records of the script.
	 * @return int The number of affected rows
	 */
	public static function inl_single_delete( $id, $delete_occurences = true ) {
		$affected = self::single_delete( self::inline_scripts_table(), $id, $delete_occurences );
		return $affected;
	}

	/**
	 * Removes a script from event_handlers table
	 *
	 * @since 1.1.0
	 *
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to delete occurences records of the script.
	 * @return int The number of affected rows
	 */
	public static function evh_single_delete( $id, $delete_occurences = true ) {
		$affected = self::single_delete( self::event_handlers_table(), $id, $delete_occurences );
		return $affected;
	}

	/**
	 * Removes a script from external_scripts table
	 *
	 * @since 1.1.0
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to delete occurences records of the script.
	 * @return int The number of affected rows
	 */
	public static function ext_single_delete( $id, $delete_occurences = false ) {
		$affected = self::single_delete( self::external_scripts_table(), $id, $delete_occurences );
		return $affected;
	}

	/**
	 * Removes a script or a cluster of scripts
	 * from the database
	 *
	 * @param string               $table The script full table name.
	 * @param string|array<string> $id The inline script id or an ARRAY_N of script_id.
	 * @param bool                 $delete_occurences True to remove entryes from occurences table.
	 * @since 1.1.0
	 *
	 * @return int The number of affected rows
	 */
	private static function single_delete( $table, $id, $delete_occurences ) {
		global $wpdb;
		if ( ! is_array( $id ) ) {
			$my_ids   = array();
			$my_ids[] = $id;
		} else {
			$my_ids = $id;
		}
		$affected = 0;
		foreach ( $my_ids as $id ) {
			$del_sc   = 'DELETE FROM ' . $table . ' WHERE `ID` = %d';
			$affected = $affected + $wpdb->query(
				$wpdb->prepare(
					$del_sc,
					$id
				)
			);

			if ( true === $delete_occurences ) {
				self::delete_asset_occurences( $table, $id );
			}
		}
		return $affected;
	}

	/**
	 * Truncate table
	 *
	 * @since 1.0.0
	 * @param string $table Internal table name.
	 * @return bool
	 */
	public static function truncate_table( $table ) {
		global $wpdb;
		$truncate = $wpdb->query( 'TRUNCATE TABLE ' . self::with_prefix( $table ) );
		return (bool) $truncate;
	}

	/**
	 * Performs query for database summary tables, showed in tools tab
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $table The table name.
	 * @return array<\stdClass>|null
	 */
	public static function get_database_summary_data( $table ) {
		global $wpdb;
		$result = null;
		switch ( $table ) {
			case 'global':
			case 'nunil_global':
				$result = $wpdb->get_results(
					'SELECT \'External Scripts\' AS \'type\', COUNT(`ID`) AS \'num\', '
					. '`whitelist`, \'--\' AS \'clusters\' FROM ' . self::external_scripts_table() . ' '
					. 'WHERE `directive` = \'script-src\' OR `directive` = \'style-src\' OR `directive` = \'worker-src\' '
					. 'GROUP BY `whitelist` '
					. 'UNION ALL '
					. 'SELECT \'Inline Scripts\' AS \'Type\', COUNT(`ID`) AS \'Num\', `whitelist`, '
					. 'COUNT(DISTINCT CASE WHEN `clustername` != \'Unclustered\' THEN `clustername` END) AS \'Clusters\' FROM ' . self::inline_scripts_table() . ' '
					. 'GROUP BY `whitelist` '
					. 'UNION ALL '
					. 'SELECT \'Events\' AS \'Type\', COUNT(`ID`) AS \'Num\', `whitelist`, '
					. 'COUNT(DISTINCT CASE WHEN `clustername` != \'Unclustered\' THEN `clustername` END) AS \'Clusters\' FROM ' . self::event_handlers_table() . ' '
					. 'GROUP BY `whitelist`;'
				);

				break;

			case 'external_scripts':
			case 'nunil_external_scripts':
				$result = $wpdb->get_results(
					'SELECT `directive`, `tagname`, '
					. 'CASE '
					. 'WHEN `tagname` =\'script\' THEN \'Yes\' '
					. 'WHEN `tagname` =\'styles\' THEN \'Yes\' '
					. 'ELSE \'No\' '
					. 'END AS \'nonceable\', '
					. 'CASE '
					. 'WHEN `directive` =\'script-src\' THEN `whitelist` '
					. 'WHEN `directive` =\'style-src\' THEN `whitelist` '
					. 'WHEN `directive` =\'worker-src\' THEN `whitelist` '
					. 'ELSE \'--\' '
					. 'END AS \'whitelist\', '
					. 'COUNT(`ID`) AS \'num\' FROM ' . self::with_prefix( $table ) . ' '
					. 'GROUP BY `whitelist`, `tagname`, `directive` '
					. 'ORDER BY `nonceable` DESC, `directive` ASC, `tagname` ASC, `num` ASC, `whitelist` ASC;'
				);
				break;

			case 'inline_scripts':
			case 'nunil_inline_scripts':
				$result = $wpdb->get_results(
					'SELECT `directive`, `tagname`, `clustername`, `whitelist`, COUNT(*) as \'num\' FROM ' . self::with_prefix( $table ) . ' '
					. 'GROUP BY `whitelist`, `clustername`, `tagname`, `directive` '
					. 'ORDER BY `directive` ASC, `tagname` ASC, `clustername` ASC, `num` ASC, `whitelist` ASC;'
				);
				break;

			case 'event_handlers':
			case 'nunil_event_handlers':
				$result = $wpdb->get_results(
					'SELECT `tagname`, `event_attribute`, `clustername`, `whitelist`, COUNT(`ID`) as \'num\' FROM ' . self::with_prefix( $table ) . ' '
					. 'GROUP BY `whitelist`, `clustername`, `tagname`, `event_attribute` '
					. 'ORDER BY `tagname` ASC, `event_attribute` ASC, `clustername` ASC, `num` ASC, `whitelist` ASC;'
				);
				break;
		}

		return $result;
	}

	/**
	 * Returns an array of rows of inline whitelisted entries
	 *
	 * @since 1.0.0
	 * @access public
	 * @return array<object{"sha256": string, "sha384": string, "sha512": string, "nilsimsa": string, "clustername": string, "whitelist": int, "tagname": string, "directive": string}>|null
	 */
	public static function get_inline_rows() {
		global $wpdb;
		$sql = 'SELECT sha256, sha384, sha512, nilsimsa, clustername, whitelist, tagname, directive' . ( self::norm_ready() ? ', normalized_sha256' : '' ) . ' FROM ' . self::inline_scripts_table();
		return $wpdb->get_results( $sql, OBJECT );
	}

	/**
	 * Returns an array of rows of event_handlers whitelisted entries
	 *
	 * @since 1.0.0
	 * @access public
	 * @return array<object{"sha256": string, "sha384": string, "sha512": string, "nilsimsa": string, "clustername": string, "whitelist": int, "event_attribute": string, "tagname": string, "tagid": int}>|null
	 */
	public static function get_events_rows() {
		global $wpdb;
		$sql = 'SELECT sha256, sha384, sha512, nilsimsa, clustername, whitelist, event_attribute, tagname, tagid' . ( self::norm_ready() ? ', normalized_sha256' : '' ) . ' FROM ' . self::event_handlers_table();
		return $wpdb->get_results( $sql, OBJECT );
	}

	/**
	 * Returns an array of rows of external whitelisted entries
	 *
	 * @since 1.0.0
	 * @access public
	 * @return array<object{"ID": int, "directive": string, "tagname": string, "src_attrib": string, "sha256": string, "sha384": string, "sha512": string, "whitelist": int}>|null
	 */
	public static function get_external_rows() {
		global $wpdb;
		$sql = 'SELECT `ID`, `directive`, `tagname`, `src_attrib`, `sha256`, `sha384`, `sha512`, `whitelist` FROM `'
			. self::external_scripts_table() . '`'
			. ' WHERE `whitelist`= 1 ';
		return $wpdb->get_results( $sql, OBJECT );
	}

	/**
	 * Cluster and whitelist an inline script
	 *
	 * @since 1.0.0
	 * @access public
	 * @param int    $id The script ID.
	 * @param string $clustername The clustername.
	 * @return int|false The number of rows updated, or false on error.
	 */
	public static function upd_inl_cl_wl( $id, $clustername ) {
		global $wpdb;
		$data = array(
			'clustername' => $clustername,
			'whitelist'   => 1,
		);
		return $wpdb->update( self::inline_scripts_table(), $data, array( 'ID' => $id ), array( '%s', '%d' ), array( '%d' ) );
	}

	/**
	 * Cluster and whitelist an event of an event handler
	 *
	 * @since 1.2.0
	 * @access public
	 * @param int    $id The script ID.
	 * @param string $clustername The clustername.
	 * @return int|false The number of rows updated, or false on error.
	 */
	public static function upd_evh_cl_wl( $id, $clustername ) {
		global $wpdb;
		$data = array(
			'clustername' => $clustername,
			'whitelist'   => 1,
		);
		return $wpdb->update( self::event_handlers_table(), $data, array( 'ID' => $id ), array( '%s', '%d' ), array( '%d' ) );
	}

	/**
	 * Get scrattrib and hashes from external_script id
	 *
	 * @since 1.0.0
	 * @param int $id The script ID.
	 * @return object{"src_attrib": string, "directive": string, "tagname": string, "sha256": string|null, "sha384": string|null, "sha512": string|null}|null
	 */
	public static function get_ext_hashes_from_id( $id ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT `src_attrib`, `directive`, `tagname`, `sha256`, `sha384`, `sha512`  FROM ' . self::external_scripts_table() . ' WHERE `ID` = %s',
			$id
		);

		return $wpdb->get_row( $sql, OBJECT );
	}

	/**
	 * Get whitelist status of an external script, identified by hashes
	 *
	 * 1 if another whitelisted row of the same directive has the same content (the same three
	 * hashes): a new URL of a whitelisted file (e.g. ?ver=<timestamp>) inherits its whitelist.
	 * Until 1.3.x the row was searched in every directive (a whitelisted img-src row with the
	 * same content whitelisted a script), also among the rows not whitelisted and the row itself,
	 * with LIMIT 1 and no order: the result depended on the order of the database.
	 *
	 * @since 1.0.0
	 * @since 1.4.0 Same directive, other rows, only whitelisted ones.
	 * @param object{"sha256": string, "sha384": string, "sha512": string} $data      Object with ext script hashes.
	 * @param string                                                       $directive The directive of the row.
	 * @param int                                                          $id        The ID of the row (excluded).
	 * @return int|null 1 if found, null otherwise.
	 */
	public static function get_ext_wl( $data, $directive, $id ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT `whitelist` FROM ' . self::external_scripts_table() . ' WHERE `sha256` = %s AND `sha384` = %s AND `sha512` = %s AND `directive` = %s AND `ID` <> %d AND `whitelist` = 1 LIMIT 1',
			$data->sha256,
			$data->sha384,
			$data->sha512,
			$directive,
			$id
		);
		$val = $wpdb->get_var( $sql );
		return is_null( $val ) ? null : intval( $val );
	}

	/**
	 * Update hashes of an external script
	 *
	 * @since 1.0.0
	 * @param array<string, string|int> $data  Array with ext script hashes and whitelist status.
	 * @param int                       $id The ID of script in DB table.
	 * @param array<string>             $format An array of formats to be mapped to each of the values in $data.
	 * @return int|false The number of rows updated, or false on error.
	 */
	public static function update_ext_hashes( $data, $id, $format ) {
		global $wpdb;
		return $wpdb->update( self::external_scripts_table(), $data, array( 'ID' => $id ), $format, array( '%d' ) );
	}

	/**
	 * Remove data tables from database
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function remove_data_tables() {
		global $wpdb;
		$structure = 'DROP TABLE IF EXISTS ' . self::inline_scripts_table();
		$wpdb->query( $structure );

		$structure = 'DROP TABLE IF EXISTS ' . self::external_scripts_table();
		$wpdb->query( $structure );

		$structure = 'DROP TABLE IF EXISTS ' . self::event_handlers_table();
		$wpdb->query( $structure );

		$structure = 'DROP TABLE IF EXISTS ' . self::occurences_table();
		$wpdb->query( $structure );

		$structure = 'DROP TABLE IF EXISTS ' . self::logs_table();
		$wpdb->query( $structure );
	}

	/**
	 * Unprepared sql for inline_list table
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $search String to be searched.
	 * @return string $sql The unprepared sql for get_inline_list and get_inline_total_num
	 */
	private static function get_inline_sql( $search = '' ) {
		global $wpdb;
		$wild      = '%';
		$do_search = ( $search ) ? $wpdb->prepare(
			' WHERE inl.`script` LIKE %s ',
			$wild . $wpdb->esc_like( $search ) . $wild
		) : '';

		return '' .
			'SELECT ' .
				'inl.`ID`, ' .
				'inl.`directive`, ' .
				'inl.`tagname`, ' .
				'inl.`script`, ' .
				'inl.`clustername`, ' .
				'inl.`whitelist`, ' .
				'case ' .
					'WHEN `clustername` = \'Unclustered\' THEN occ.pageurls ' .
					'ELSE GROUP_CONCAT(DISTINCT occ.pageurls SEPARATOR \'\\n\') ' . // (DISTINCT occ.pageurls ORDER BY occ.pageurls ASC SEPARATOR \'\\n\')
				'END AS pages, ' .
				'occ.lastseen AS lastseen, ' .
				'COUNT(inl.`id`) AS occurences ' .
			'FROM `' . self::inline_scripts_table() . '` AS inl ' .
				'LEFT OUTER JOIN ( ' .
					'SELECT ' .
						'`itemid`, ' .
						'GROUP_CONCAT(DISTINCT `' . self::occurences_table() . '`.`pageurl` SEPARATOR \'\\n\') AS pageurls, ' . // (DISTINCT `' . self::occurences_table() . '`.`pageurl` ORDER BY `pageurl` ASC SEPARATOR \'\\n\')
						'MAX(`lastseen`) as lastseen ' .
					'FROM `' . self::occurences_table() . '` ' .
					'WHERE `' . self::occurences_table() . '`.`dbtable` = \'inline_scripts\' ' .
					'GROUP BY itemid ' .
				') AS occ ' .
					'ON inl.id = occ.itemid ' .
					$do_search .
			'GROUP BY CASE ' .
				'WHEN clustername <> \'Unclustered\' THEN clustername ' .
				'ELSE `id` ' .
			'END ';
	}

	/**
	 * Get data of inline scripts for admin list table
	 *
	 * @since 1.0.0
	 * @param string $orderby ORDER BY statement.
	 * @param int    $per_page Number of results to retrieve.
	 * @param int    $paged Number of results for OFFSET.
	 * @param string $search String to be searched.
	 * @return array{'ID': int, 'directive': string, 'tagname': string, 'script': string, 'clustername': string,
	 *               'whitelist': int, 'pages': string, 'occurences': int, 'lastseen': int}|null
	 */
	public static function get_inline_list( $orderby, $per_page, $paged, $search = '' ) {
		global $wpdb;

		$sql = self::get_inline_sql( $search );
		$sql = $sql . $orderby;

		$limit = 'LIMIT %d OFFSET %d;';
		$sql   = $sql . $limit;

		$sql_prepared = $wpdb->prepare(
			$sql,
			$per_page,
			$paged
		);

		return $wpdb->get_results( $sql_prepared, ARRAY_A );
	}

	/**
	 * Get num of total query results.
	 *
	 * @since 1.0.0
	 * @param string $search String to be searched.
	 * @return int
	 */
	public static function get_inline_total_num( $search = '' ) {
		global $wpdb;

		$sql = self::get_inline_sql( $search );

		return $wpdb->query( $sql );
	}

	/**
	 * Unprepared sql for external_list table
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $search String to be searched.
	 * @return string $sql The unprepared sql for get_external_list and get_external_total_num
	 */
	private static function get_external_sql( $search = '' ) {
		global $wpdb;
		$wild      = '%';
		$do_search = ( $search ) ? $wpdb->prepare(
			' AND `src_attrib` LIKE %s ',
			$wild . $wpdb->esc_like( $search ) . $wild
		) : '';

		$sql = 'SELECT `ID`, `directive`, `tagname`, `src_attrib`, `sha256`, `sha384`, `sha512`, `whitelist` FROM '
			. self::external_scripts_table()
			. ' WHERE ( ( directive="script-src" or directive="style-src" or directive="worker-src" ) and src_attrib<>"blob:" ) ' . $do_search;
		return $sql;
	}

	/**
	 * Whitelisted external scripts without a hash for the given algorithms
	 *
	 * With script-src_mode = hash they are blocked: a hash allows an external script
	 * only through its integrity attribute. The hashes are computed when the script
	 * is captured, fetching it: they are missing if the fetch failed.
	 *
	 * @since 1.4.0
	 * @param array<string> $algos The algorithms of the integrity attribute (sha256, sha384, sha512).
	 * @return array<array{ID: int, src_attrib: string}>
	 */
	public static function get_whitelisted_scripts_without_hash( $algos ) {
		global $wpdb;
		$missing = array();
		foreach ( array( 'sha256', 'sha384', 'sha512' ) as $algo ) {
			if ( in_array( $algo, $algos, true ) ) {
				$missing[] = "( `{$algo}` IS NULL OR `{$algo}` = '' )";
			}
		}
		if ( array() === $missing ) {
			return array();
		}
		$sql    = 'SELECT `ID`, `src_attrib` FROM ' . self::external_scripts_table()
			. ' WHERE `whitelist` = 1 AND LOWER( `tagname` ) = \'script\' AND `directive` IN ( \'script-src\', \'script-src-elem\' ) AND '
			. implode( ' AND ', $missing ) . ' ORDER BY `src_attrib`';
		$rows   = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- no user input in the query.
		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( is_array( $row ) && isset( $row['ID'], $row['src_attrib'] ) ) {
					$result[] = array(
						'ID'         => Nunil_Lib_Utils::safe_intval( $row['ID'] ),
						'src_attrib' => Nunil_Lib_Utils::safe_strval( $row['src_attrib'] ),
					);
				}
			}
		}
		return $result;
	}

	/**
	 * Get data of external scripts for admin list table
	 *
	 * @since 1.0.0
	 * @param string $orderby ORDER BY statement.
	 * @param int    $per_page Number of results to retrieve.
	 * @param int    $paged Number of results for OFFSET.
	 * @param string $search String to be searched.
	 * @return array{'ID': int, 'directive': string, 'tagname': string, 'src_attrib': string,
	 *               'sha256': string, 'sha384': string, 'sha512': string, 'whitelist': int}|null
	 */
	public static function get_external_list( $orderby, $per_page, $paged, $search = '' ) {
		global $wpdb;

		$sql = self::get_external_sql( $search );
		$sql = $sql . $orderby;

		$limit = 'LIMIT %d OFFSET %d;';
		$sql   = $sql . $limit;

		$sql_prepared = $wpdb->prepare(
			$sql,
			$per_page,
			$paged
		);

		return $wpdb->get_results( $sql_prepared, ARRAY_A );
	}

	/**
	 * Get num of total query results.
	 *
	 * @since 1.0.0
	 * @param string $search String to be searched.
	 * @return int
	 */
	public static function get_external_total_num( $search = '' ) {
		global $wpdb;

		$sql = self::get_external_sql( $search );

		return $wpdb->query( $sql );
	}

	/**
	 * Unprepared sql for events_list table
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $search String to be searched.
	 * @return string $sql The unprepared sql for get_events_list and get_events_total_num
	 */
	private static function get_events_sql( $search = '' ) {
		global $wpdb;
		$wild      = '%';
		$do_search = ( $search ) ? $wpdb->prepare(
			' WHERE evh.`script` LIKE %s ',
			$wild . $wpdb->esc_like( $search ) . $wild
		) : '';

		return '' .
			'SELECT ' .
				'evh.`ID`, ' .
				'evh.`tagname`, ' .
				'evh.`tagid`, ' .
				'evh.`event_attribute`, ' .
				'evh.`script`, ' .
				'evh.`clustername`, ' .
				'evh.`whitelist`, ' .
				'CASE ' .
					'WHEN `clustername` = \'Unclustered\' THEN occ.pageurls ' .
					'ELSE GROUP_CONCAT(DISTINCT occ.pageurls ORDER BY occ.pageurls ASC SEPARATOR \'\\n\') ' .
				'END AS \'pages\', ' .
				'occ.lastseen AS \'lastseen\', ' .
				'COUNT(evh.`ID`) AS \'occurences\' ' .
			'FROM `' . self::event_handlers_table() . '` AS evh ' .
				'LEFT OUTER JOIN (' .
					'SELECT ' .
						'`itemid`, ' .
						'GROUP_CONCAT(DISTINCT `' . self::occurences_table() . '`.`pageurl` ORDER BY `pageurl` ASC SEPARATOR \'\\n\') AS \'pageurls\', ' .
						'MAX(`lastseen`) as lastseen ' .
					'FROM `' . self::occurences_table() . '` ' .
					'WHERE `' . self::occurences_table() . '`.`dbtable` = \'event_handlers\' ' .
					'GROUP BY itemid ' .
				') AS occ ' .
					'ON evh.ID = occ.itemid ' .
					$do_search .
			'GROUP BY CASE ' .
				'WHEN `clustername` <> \'Unclustered\' THEN `clustername` ' .
				'ELSE `ID` ' .
			'END ';
	}

	/**
	 * Get data of events scripts for admin list table
	 *
	 * @since 1.0.0
	 * @param string $orderby ORDER BY statement.
	 * @param int    $per_page Number of results to retrieve.
	 * @param int    $paged Number of results for OFFSET.
	 * @param string $search String to be searched.
	 * @return array{'ID': int, 'tagname': string, 'tagid': string, 'event_attribute': string, 'script': string,
	 *               'clustername': string, 'whitelist': int, 'pages': string, 'occurences': int, 'lastseen': int}|null
	 */
	public static function get_events_list( $orderby, $per_page, $paged, $search = '' ) {
		global $wpdb;

		$sql = self::get_events_sql( $search );
		$sql = $sql . $orderby;

		$limit = 'LIMIT %d OFFSET %d;';
		$sql   = $sql . $limit;

		$sql_prepared = $wpdb->prepare(
			$sql,
			$per_page,
			$paged
		);

		return $wpdb->get_results( $sql_prepared, ARRAY_A );
	}

	/**
	 * Get num of total query results.
	 *
	 * @since 1.0.0
	 * @param string $search String to be searched.
	 * @return int
	 */
	public static function get_events_total_num( $search = '' ) {
		global $wpdb;

		$sql = self::get_events_sql( $search );

		return $wpdb->query( $sql );
	}

	/**
	 * Delete the entries older than the given number of days.
	 * It has a LIMIT of 1000 to avoid impacting the DB
	 *
	 * @param int $days Number of days.
	 * @return int|bool Number of rows updated or false
	 */
	public static function delete_old_logs( $days ) {
		global $wpdb;

		$sql = $wpdb->prepare( 'DELETE FROM `' . self::logs_table() . '` WHERE `created_at` < DATE_SUB( NOW(), INTERVAL %d DAY) LIMIT 1000', $days );

		/**
		 * Query originale:
		 * $sql = $wpdb->prepare( 'DELETE FROM `' . self::logs_table() . '` WHERE `created_at` < DATE_SUB( NOW(), INTERVAL %d DAY) LIMIT 1000', $days );
		 *
		 * Questa funziona su sql-lite.
		 * $sql = $wpdb->prepare( 'DELETE FROM `' . self::logs_table() . '` WHERE `created_at` < DATE_SUB( NOW(), INTERVAL %d DAY)', $days );
		 *
		 * Quella in uso viene tradotta correttamente dal nuovo driver Sqlite
		 */
		return $wpdb->query( $sql );
	}

	/**
	 * Takes the rows added by the violation reports (tag v-capt) that are not whitelisted out of their clusters
	 *
	 * These rows are not clustered until they are whitelisted (see Nunil_Clustering::cluster_by_dbscan()).
	 * The table is marked as changed only if some rows changed: otherwise the persistent models
	 * would be trained again for nothing (e.g. at each update of the plugin from a 1.4.0 version
	 * lower than 1.4.0, such as 1.4.0-dev).
	 *
	 * @since 1.4.0
	 * @return int|false The number of rows changed, false on error.
	 */
	public static function uncluster_report_rows() {
		global $wpdb;
		$changed = $wpdb->query(
			'UPDATE ' . self::inline_scripts_table() . " SET `clustername` = 'Unclustered' WHERE `tagname` = 'v-capt' AND `whitelist` = 0 AND `clustername` <> 'Unclustered'"
		);
		if ( is_int( $changed ) && $changed > 0 ) {
			Nunil_Lib_Utils::set_last_modified( 'inline_scripts' );
		}
		return $changed;
	}

	/**
	 * Function to get an array of obj from inline_scripts made of
	 * ID and nilsimsa hexDigest
	 *
	 * @since 1.0.0
	 *
	 * @param string $table The scripts table to be clustered: one of inline_scripts or event_handlers.
	 * @param string $segmentation_field Optional: the field used to segment clustering.
	 * @param string $segmentation_value Optional: the value of the field used to segment clustering.
	 * @param string $tagname     Optional: the tagname we want to cluster.
	 * @param string $clustername Optional: the clustername we want to cluster.
	 * @since 1.4.0 The objects also have tagname and whitelist.
	 * @return array<\stdClass>
	 */
	public static function get_nilsimsa_hashes( $table, $segmentation_field = null, $segmentation_value = null, $tagname = null, $clustername = null ) {
		global $wpdb;

		$where = '';

		$limit = 100000;

		$args = array();

		if ( func_num_args() > 0 ) {
			if ( $segmentation_field ) {
				$where  = $where . " $segmentation_field = %s AND";
				$args[] = $segmentation_value;
			}

			if ( $tagname ) {
				$where  = $where . ' tagname = %s AND';
				$args[] = $tagname;
			}

			if ( $clustername ) {
				$where  = $where . ' clustername = %s AND';
				$args[] = $clustername;
			}
		}

		if ( '' !== $where ) {
			$where = substr( $where, 0, strlen( $where ) - 4 );
			$where = ' WHERE ' . $where;
		}
		$args[] = $limit;

		$hashes = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ID, nilsimsa, tagname, whitelist FROM ' . self::with_prefix( $table ) . $where . ' LIMIT %d',
				$args
			),
			OBJECT
		);

		return $hashes;
	}

	/**
	 * Get array of segmentation values in table
	 *
	 * @since 1.0.0
	 *
	 * @param string $segmentation_field The table field where to look for distinct values (directive or event_attribute).
	 * @param string $table The scripts table to be clustered: one of inline_scripts or event_handlers.
	 * @return array<array<string>>
	 */
	public static function get_segmentation_values( $segmentation_field, $table ) {
		global $wpdb;
		return $wpdb->get_results(
			'SELECT DISTINCT `' . $segmentation_field . '` FROM ' . self::with_prefix( $table ),
			ARRAY_A
		);
	}

	/**
	 * Get array of tagnames
	 *
	 * @since 1.0.0
	 *
	 * @param string $segmentation_field The table field where to look for distinct values (directive or event_attribute).
	 * @param string $segment The table field where to look for distinct values .
	 * @param string $table The scripts table to be clustered: one of inline_scripts or event_handlers.
	 * @return array<array{'tagname': string}>
	 */
	public static function get_tagnames( $segmentation_field, $segment, $table ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT DISTINCT `tagname` FROM '
			. self::with_prefix( $table )
			. ' WHERE `' . $segmentation_field . '` = %s',
			$segment
		);
		return $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * Update clustername or whitelist in database
	 *
	 * @param string                    $table The scripts table to be clustered: one of inline_scripts or event_handlers.
	 * @param array<string, string|int> $data Data to be update (clustername or whitelist).
	 * @param array<string, int>        $where Where (ID) to update clustername.
	 * @return void
	 */
	public static function update_cluster( $table, $data, $where ) {
		global $wpdb;
		$wpdb->update( self::with_prefix( $table ), $data, $where );
	}

	/**
	 * Get all clusters in table
	 *
	 * @since 1.0.0
	 * @param string $table The table name: one of inline_scripts or event_handlers.
	 * @return array<\stdClass>
	 */
	public static function get_clusters_in_table( $table ) {
		global $wpdb;
		return $wpdb->get_results(
			'SELECT DISTINCT `clustername` FROM '
			. self::with_prefix( $table )
			. ' WHERE `clustername` <> \'Unclustered\''
		);
	}

	/**
	 * Get max (1 or 0) whitelist in cluster
	 *
	 * @param string $table The table name: one of inline_scripts or event_handlers.
	 * @param string $clustername The name of the cluster.
	 * @return string
	 */
	public static function get_max_wl_in_cluster( $table, $clustername ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT MAX(`whitelist`) FROM '
			. self::with_prefix( $table )
			. ' WHERE `clustername` = %s',
			$clustername
		);
		return $wpdb->get_var( $sql );
	}


	/**
	 * Get orphaned occurences ID for table's scripts
	 *
	 * @param string $table The internal table name.
	 * @since 1.0.0
	 * @return array<\stdClass>|null
	 */
	public static function get_orpaned_occurences( $table ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			' SELECT inlineids.occ_id FROM ( '
			. 'SELECT ' . self::occurences_table() . '.`ID` AS \'occ_id\', '
			. self::with_prefix( $table ) . ' .`ID` AS \'scrID\' FROM ' . self::occurences_table()
			. ' LEFT JOIN ' . self::with_prefix( $table ) . ' ON ' . self::occurences_table() . '.`itemid` = ' . self::with_prefix( $table ) . '.`ID` '
			. 'WHERE ' . self::occurences_table() . '.`dbtable` = %s ) AS inlineids WHERE inlineids.scrID IS NULL;',
			$table
		);
		return $wpdb->get_results( $sql );
	}

	/**
	 * Delete single occurence
	 *
	 * @param string $id The occurence ID.
	 * @since 1.0.0
	 * @return int|false
	 */
	public static function delete_occurence( $id ) {
		global $wpdb;

		$sql = $wpdb->prepare(
			'DELETE FROM ' . self::occurences_table() . ' WHERE `ID` = %d',
			$id
		);
		return $wpdb->query( $sql );
	}

	/**
	 * Delete occurences older than n days
	 *
	 * The limit is calculated in PHP with the same clock used to write lastseen
	 * (wp_date(), the time zone of the site), and compared as a date: until 1.3.x
	 * lastseen was compared with a Unix timestamp, so no occurrence was ever deleted.
	 *
	 * @param int    $days How many days old are occurences to be deleted.
	 * @param string $table The internal table name.
	 * @return int|false The number of deleted rows, false on error.
	 */
	public static function delete_old_occurence( $days, $table = '' ) {
		global $wpdb;

		$limit = time() - intval( $days ) * DAY_IN_SECONDS;
		$sql   = $wpdb->prepare(
			'DELETE FROM ' . self::occurences_table() . ' WHERE `lastseen` < %s',
			function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s', $limit ) : gmdate( 'Y-m-d H:i:s', $limit )
		);
		if ( '' !== $table ) {
			$sql .= $wpdb->prepare(
				' AND `dbtable` = %s',
				$table
			);
		}
		return $wpdb->query( $sql );
	}


	/**
	 * Delete occurence of a single asset
	 *
	 * @param string $table The script full table name.
	 * @param string $asset_id The asset ID.
	 * @since 1.1.3
	 * @return int|false
	 */
	private static function delete_asset_occurences( $table, $asset_id ) {
		global $wpdb;
		$del_sc_occ = 'DELETE FROM ' . self::occurences_table() . ' WHERE `itemid` = %d AND dbtable = %s';
		$del_occur  = $wpdb->query(
			$wpdb->prepare(
				$del_sc_occ,
				$asset_id,
				substr( $table, strlen( $wpdb->prefix . 'nunil_' ) )
			)
		);
		return $del_occur;
	}

	/**
	 * Update the asset ID of an entry in occurences table
	 *
	 * @param string $table The script full table name.
	 * @param string $old_asset_id The old asset ID.
	 * @param string $new_asset_id The new asset ID.
	 * @since 1.1.5
	 * @return int|false
	 */
	private static function update_asset_occurences( $table, $old_asset_id, $new_asset_id ) {
		global $wpdb;
		$upd_sc_occ = 'UPDATE ' . self::occurences_table() . ' SET `itemid` = %d WHERE `itemid` = %d AND dbtable = %s';
		$upd_occur  = $wpdb->query(
			$wpdb->prepare(
				$upd_sc_occ,
				$new_asset_id,
				$old_asset_id,
				substr( $table, strlen( $wpdb->prefix . 'nunil_' ) )
			)
		);
		return $upd_occur;
	}

	/**
	 * Delete occurence of a single external asset
	 *
	 * @param string $asset_id The asset ID.
	 * @since 1.1.3
	 * @return int|false
	 */
	public static function ext_occurences_delete( $asset_id ) {
		$affected = self::delete_asset_occurences( self::external_scripts_table(), $asset_id );
		return $affected;
	}

	/**
	 * Delete occurence of a single inline asset
	 *
	 * @param string $asset_id The asset ID.
	 * @since 1.1.3
	 * @return int|false
	 */
	public static function inl_occurences_delete( $asset_id ) {
		$affected = self::delete_asset_occurences( self::inline_scripts_table(), $asset_id );
		return $affected;
	}

	/**
	 * Delete occurence of a single event handler
	 *
	 * @param string $asset_id The asset ID.
	 * @since 1.1.3
	 * @return int|false
	 */
	public static function evh_occurences_delete( $asset_id ) {
		$affected = self::delete_asset_occurences( self::event_handlers_table(), $asset_id );
		return $affected;
	}

	/**
	 * Update the asset id of an occurence of a single external asset
	 *
	 * @param string $old_asset_id The old asset ID.
	 * @param string $new_asset_id The new asset ID.
	 * @since 1.1.5
	 * @return int|false
	 */
	public static function ext_occurences_update( $old_asset_id, $new_asset_id ) {
		$affected = self::update_asset_occurences( self::external_scripts_table(), $old_asset_id, $new_asset_id );
		return $affected;
	}

	/**
	 * Update the asset id of an occurence of a single inline asset
	 *
	 * @param string $old_asset_id The old asset ID.
	 * @param string $new_asset_id The new asset ID.
	 * @since 1.1.5
	 * @return int|false
	 */
	public static function inl_occurences_update( $old_asset_id, $new_asset_id ) {
		$affected = self::update_asset_occurences( self::inline_scripts_table(), $old_asset_id, $new_asset_id );
		return $affected;
	}

	/**
	 * Update the asset id of an occurence of a single event handler
	 *
	 * @param string $old_asset_id The old asset ID.
	 * @param string $new_asset_id The new asset ID.
	 * @since 1.1.5
	 * @return int|false
	 */
	public static function evh_occurences_update( $old_asset_id, $new_asset_id ) {
		$affected = self::update_asset_occurences( self::event_handlers_table(), $old_asset_id, $new_asset_id );
		return $affected;
	}


	/**
	 * Select clustername in table with numerosity bigger than limit
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $table The internal table name.
	 * @param int    $limit The max allowed numerosity.
	 * @return array<\stdClass>|null
	 */
	public static function get_big_clusters( $table, $limit = 150 ) {
		$tables = array( 'inline_scripts', 'event_handlers' );
		if ( ! in_array( $table, $tables, true ) ) {
			return null;
		}
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT `clustername`, COUNT(`ID`) AS num FROM ' . self::with_prefix( $table ) .
			' GROUP BY `clustername` HAVING num > %d AND `clustername` <> \'Unclustered\';',
			$limit
		);
		return $wpdb->get_results( $sql );
	}

	/**
	 * Returns cluster numerosity
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $table The internal table name.
	 * @param string $clustername The name of the cluster.
	 * @return int
	 */
	private static function count_cluster_num( $table, $clustername ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM ' . self::with_prefix( $table ) . ' WHERE `clustername` = %s;',
			$clustername
		);
		return intval( $wpdb->get_var( $sql ) );
	}

	/**
	 * Retuns a list of scripts id to be pruned from database
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $table The internal table name.
	 * @param string $clustername The name of the cluster.
	 * @param int    $maxnum The number of ids not included (the $maxnum lastseen scripts of the cluster).
	 * @return array<\stdClass>|null
	 */
	public static function get_oldest_scripts_id( $table, $clustername, $maxnum = 150 ) {
		global $wpdb;

		$cl_numerosity = self::count_cluster_num( $table, $clustername );
		$limit         = max( 0, $cl_numerosity - $maxnum );

		$sql = $wpdb->prepare(
			'SELECT ' . self::with_prefix( $table ) . '.`ID`, `clustername`, MaxLastseen, `pageurl` FROM '
			. self::with_prefix( $table ) . ' LEFT JOIN ('
			. 'SELECT `dbtable`, `itemid`, `pageurl`, MAX(`lastseen`) AS MaxLastseen FROM ' . self::occurences_table()
			. ' WHERE `dbtable` = %s GROUP BY `itemid` ) AS occurences '
			. 'ON ' . self::with_prefix( $table ) . '.`ID` = occurences.`itemid` WHERE `clustername` = %s ORDER BY MaxLastseen ASC '
			. 'LIMIT %d;',
			$table,
			$clustername,
			$limit
		);
		return $wpdb->get_results( $sql );
	}

	/**
	 * The files of the plugin loaded in the pages, as they are recorded in external_scripts
	 *
	 * Paths from the folder of the plugin; %s is the suffix of the minified files
	 * (wp_scripts_get_suffix()). Used by the update to renew their rows (new version and hashes)
	 * and to delete the rows of the old versions: a file added to the plugin has to be added here,
	 * otherwise its whitelisted row is lost at every update.
	 *
	 * @since 1.4.0
	 * @var array<string, array{0: string, 1: string, 2: string}> Key => directive, tag name, path.
	 */
	const PLUGIN_ASSETS = array(
		'fix-style'          => array( 'script-src', 'script', 'includes/js/no-unsafe-inline-fix-style%s.js' ),
		'prefilter-override' => array( 'script-src', 'script', 'includes/js/no-unsafe-inline-prefilter-override%s.js' ),
		'strict-dynamic'     => array( 'script-src', 'script', 'includes/js/no-unsafe-inline-strict-dynamic%s.js' ),
		'admin-css'          => array( 'style-src', 'link', 'admin/css/no-unsafe-inline-admin%s.css' ),
		'admin-js'           => array( 'script-src', 'script', 'admin/js/no-unsafe-inline-admin%s.js' ),
	);

	/**
	 * Files removed from the plugin, whose rows are deleted by the update
	 *
	 * @since 1.4.0
	 * @var array<string>
	 */
	const REMOVED_PLUGIN_ASSETS = array(
		'includes/js/no-unsafe-inline-mutation-observer%s.js',
	);

	/**
	 * Returns the file names of the plugin assets, with the suffix of the minified files
	 *
	 * @since 1.4.0
	 * @param array<string> $paths Paths with %s for the suffix.
	 * @return array<string>
	 */
	private static function plugin_asset_names( array $paths ): array {
		$suffix = wp_scripts_get_suffix();
		return array_map(
			function ( $path ) use ( $suffix ) {
				return basename( sprintf( $path, $suffix ) );
			},
			$paths
		);
	}

	/**
	 * Returns a list of IDs of assets of plugin's last old version
	 *
	 * @since 1.1.0
	 * @access public
	 * @param string $ver The old version of the plugin.
	 * @return array<\stdClass>|null
	 */
	public static function get_last_nunil_ids( $ver ) {
		global $wpdb;
		$names = self::plugin_asset_names( array_column( self::PLUGIN_ASSETS, 2 ) );
		$likes = array();
		foreach ( $names as $name ) {
			$likes[] = '%' . $wpdb->esc_like( $name . '?ver=' . $ver );
		}
		$sql = $wpdb->prepare(
			'SELECT `ID` FROM ' . self::external_scripts_table() . ' WHERE '
			. implode( ' OR ', array_fill( 0, count( $likes ), '`src_attrib` LIKE %s' ) ) . ';',
			$likes
		);
		return $wpdb->get_results( $sql );
	}

	/**
	 * Set current plugin version in plugin's asset strings in external_scripts
	 *
	 * Only the ver= query argument is changed, so that the version string is
	 * not replaced elsewhere in the URL.
	 *
	 * @since 1.1.0
	 * @access public
	 * @param int    $id The ID of the script in external_scripts.
	 * @param string $old_ver The old version of the plugin.
	 * @param string $new_ver The current version of the plugin.
	 * @return void
	 */
	public static function update_nunil_version( $id, $old_ver, $new_ver ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::external_scripts_table() . ' '
				. 'SET '
				. '`src_attrib` = REPLACE(`src_attrib`, %s, %s ) '
				. 'WHERE (`ID` = %d );',
				'ver=' . $old_ver,
				'ver=' . $new_ver,
				$id
			)
		);
	}

	/**
	 * Deletes old versions nunil assets
	 *
	 * Deletes the rows of the plugin assets with another version, and those of the files removed
	 * from the plugin (REMOVED_PLUGIN_ASSETS): get_last_nunil_ids() does not return them, so they
	 * keep the old version.
	 *
	 * @since 1.1.0
	 * @access public
	 * @param string $ver The current version of the plugin.
	 * @return void
	 */
	public static function delete_legacy_nunil_assets( $ver ): void {
		global $wpdb;
		$names = self::plugin_asset_names( array_merge( array_column( self::PLUGIN_ASSETS, 2 ), self::REMOVED_PLUGIN_ASSETS ) );
		$likes = array();
		foreach ( $names as $name ) {
			$likes[] = '%' . $wpdb->esc_like( $name ) . '%';
		}
		$likes[] = '%' . $wpdb->esc_like( 'ver=' . $ver );
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . self::external_scripts_table() . ' WHERE ('
				. implode( ' OR ', array_fill( 0, count( $likes ) - 1, '`src_attrib` LIKE %s' ) )
				. ') AND `src_attrib` NOT LIKE %s;',
				$likes
			)
		);
	}

	/**
	 * Retuns the list of asset id from external table(s)
	 *
	 * @since 1.1.2
	 * @access public
	 * @param string $table The external table name.
	 * @return array<\stdClass>|null
	 */
	public static function get_external_assets_id( $table ) {
		global $wpdb;

		$sql = 'SELECT ' . self::with_prefix( $table ) . '.`ID`, `directive`, `tagname`, `whitelist`, ' . self::with_prefix( $table ) . '.`src_attrib` FROM '
			. self::with_prefix( $table )
			. ' WHERE 1'
			. ' ORDER BY `src_attrib` ASC;';

		return $wpdb->get_results( $sql );
	}

	/**
	 * Resize the src_attrib columns in external_scripts table
	 *
	 * Untill v1.1.3 src_attrib was set to a VARCHAR(255).
	 * MySQL after 5.0.3 support a VARCHAR to be max 64kb; this means that in a VARCHAR can be stored
	 * up to 65535 chars if the charset uses 1 byte per char,
	 * or less if a multi-byte character is in use:
	 *  up to 21844 chars for utf8 (3 bytes per char)
	 *  up to 16383 chars for utf8mb4 (max 4 bytes per char).
	 * However, the whole record has to respect the max row size that in MySQL is 64KB.
	 * WP can generate URLs longer than 255 characters as in wp-admin/load-styles.php?...
	 * The "true" max supported length of an URL is discussed here:
	 * https://stackoverflow.com/questions/417142/what-is-the-maximum-length-of-a-url-in-different-browsers
	 * Using the suggested value of 2000 chars, we colud set src_attrib to VARCHAR(8000) from v1.1.4
	 * One more issue is that src_attrib is indexed:
	 * 767 bytes in MySQL version 5.6 (and prior versions), is the stated prefix limitation for InnoDB tables.
	 * It's 1,000 bytes long for MyISAM tables.
	 * This limit has been increased to 3072 bytes In MySQL version 5.7 (and upwards).
	 * Actual WP recommends MySQL version 8.0 or greater OR MariaDB version 10.4 or greater.
	 * We set `src_attrib` VARCHAR(768) (3072/4).
	 *
	 * @since 1.1.4
	 * @access public
	 * @return void
	 */
	public static function extend_ext_src_attrib_size() {
		/**
		 * Requires a core wp file.
		 *
		 * We need this for dbDelta() to work.
		 */
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		$charset_collate        = $wpdb->get_charset_collate();
		$external_scripts_table = self::external_scripts_table();

		$sql = "CREATE TABLE $external_scripts_table (
				ID INT(11) NOT NULL AUTO_INCREMENT,
				directive VARCHAR(20) NOT NULL,
				tagname VARCHAR(50) NOT NULL,
				src_attrib VARCHAR(768) NOT NULL,
				sha256 CHAR(44) COLLATE ascii_bin,
				sha384 CHAR(64) COLLATE ascii_bin,
				sha512 CHAR(88) COLLATE ascii_bin,
				whitelist TINYINT(1) NOT NULL DEFAULT '0',
				pages TINYINT(3) UNSIGNED NOT NULL DEFAULT '0',
				PRIMARY KEY  (ID),
				KEY src_attrib_ind (`src_attrib`)
				) $charset_collate;";
		dbDelta( $sql );
	}

	/**
	 * Gets the external resources under a URL prefix
	 *
	 * Until 1.3.x the argument was a slug searched anywhere in the URL with LIKE and without
	 * escaping: "fo" matched the files of "foo", "_" was a wildcard and the slug "." of a
	 * single-file plugin matched every row.
	 *
	 * @since 1.1.5
	 * @since 1.4.0 A URL prefix (the folder of a plugin or theme, wp-admin, wp-includes).
	 * @param string $prefix The beginning of the URLs.
	 * @return array<object{'ID': string, 'directive': string, 'tagname': string, 'src_attrib': string}>|null
	 */
	public static function get_external_with_prefix( $prefix ) {
		global $wpdb;
		if ( '' === $prefix ) {
			return null;
		}
		$sql = $wpdb->prepare(
			'SELECT `ID`, `directive`, `tagname`, `src_attrib` FROM ' . self::external_scripts_table() . ' WHERE '
			. '`src_attrib` LIKE %s '
			. 'ORDER BY `ID` ASC;',
			$wpdb->esc_like( $prefix ) . '%'
		);
		return $wpdb->get_results( $sql );
	}

	/**
	 * Clears the hashes of an external resource
	 *
	 * @since 1.4.0
	 * @param int|string $id The ID.
	 * @return int|false
	 */
	public static function clear_ext_hashes( $id ) {
		global $wpdb;
		return $wpdb->update(
			self::external_scripts_table(),
			array(
				'sha256' => null,
				'sha384' => null,
				'sha512' => null,
			),
			array( 'ID' => $id ),
			null,
			array( '%d' )
		);
	}

	/**
	 * Updates the src_attrib of a script in external_scripts table
	 *
	 * @since 1.1.5
	 * @param string $id The id of the script to update.
	 * @param string $new_src_attrib The new src_attrib to set.
	 * @return int|bool
	 */
	public static function update_src_attrib( $id, $new_src_attrib ) {
		global $wpdb;
		return $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::external_scripts_table() .
				' SET `src_attrib` = %s WHERE `ID` = %d',
				$new_src_attrib,
				$id
			)
		);
	}

	/**
	 * Gets the distinct log dates.
	 *
	 * @return array<string>
	 */
	public static function get_logs_dates() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT CAST( `created_at` AS DATE)  FROM ' . self::logs_table() . ' ORDER BY `created_at` DESC;' );
	}

	/**
	 * Gets the distinct log levels.
	 *
	 * @return array<string>
	 */
	public static function get_logs_levels() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT `level` FROM ' . self::logs_table() . ' ORDER BY `level` DESC;' );
	}
}
