<?php
/**
 * Static utility functions
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class with static utility functions used by the plugin
 */
class Nunil_Lib_Utils {

	/**
	 * Get the current page URL
	 *
	 * @since  1.0.0
	 * @access public
	 * @return string
	 */
	public static function get_page_url() {
		$protocol = is_ssl() ? 'https://' : 'http://';
		if ( isset( $_SERVER['HTTP_HOST'] ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			$myurl = ( $protocol ) . sanitize_text_field( wp_unslash( self::safe_strval( $_SERVER['HTTP_HOST'] ) ) ) . sanitize_text_field( wp_unslash( self::safe_strval( $_SERVER['REQUEST_URI'] ) ) );
		} else {
			$myurl = '';
		}
		return $myurl;
	}

	/**
	 * Query parameters removed from the page URLs recorded in the occurrences
	 *
	 * Parameters added by campaigns and social networks, which do not change the page.
	 * A name ending with * is a prefix.
	 *
	 * @since 1.4.0
	 * @var array<string>
	 */
	const TRACKING_PARAMS = array( 'utm_*', 'fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'yclid', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl', 'srsltid' );

	/**
	 * Forms of the tokens replaced by normalize_tokens()
	 *
	 * The nonces of WordPress (10 hexadecimal characters: wp_create_nonce(), REST API,
	 * Heartbeat, Plupload) and the Unix times (as the time of userSettings). Regular
	 * expressions without delimiters; a token is replaced only when it is a whole string
	 * between quotes. Filter: no_unsafe_inline_normalized_tokens.
	 *
	 * @since 1.4.0
	 * @var array<string>
	 */
	const NORMALIZED_TOKENS = array( '[0-9a-f]{10}', '[0-9]{9,10}' );

	/**
	 * What a token becomes in the normalized content
	 *
	 * A NUL character: it cannot be in the text of a script parsed from HTML (the parser
	 * replaces it), so a normalized content cannot be written directly.
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const NORMALIZED_TOKEN = "\0";

	/**
	 * Replaces the variable tokens of an inline content, to recognize its variants
	 *
	 * A token is replaced only when it is a whole string between quotes (single or double,
	 * not escaped) and it has one of the forms of NORMALIZED_TOKENS, or of the filter
	 * no_unsafe_inline_normalized_tokens. A token can contain only letters, digits, "_",
	 * "-", "+", "/" and "=": a form of the filter that matches other characters is ignored
	 * for that string. So two contents with the same normalized text differ only in the
	 * value of some tokens, never in their code: numbers outside the strings and parts of
	 * longer strings (URLs, names) are not replaced.
	 *
	 * @since 1.4.0
	 * @param string $content The content.
	 * @return string|null The normalized content, or null if it has no tokens.
	 */
	public static function normalize_tokens( $content ) {
		$pattern = self::normalized_tokens_pattern();
		if ( '' === $pattern || ( false === strpos( $content, '"' ) && false === strpos( $content, "'" ) ) ) {
			return null;
		}
		$count      = 0;
		$normalized = preg_replace_callback(
			$pattern,
			function ( $matches ) use ( &$count ) {
				if ( 1 !== preg_match( '~^[A-Za-z0-9_+/=-]+$~', $matches[2] ) ) {
					return $matches[0];
				}
				++$count;
				return $matches[1] . self::NORMALIZED_TOKEN . $matches[1];
			},
			$content
		);
		return ( is_string( $normalized ) && $count > 0 ) ? $normalized : null;
	}

	/**
	 * The regular expression of the tokens replaced by normalize_tokens()
	 *
	 * Built at the first use from NORMALIZED_TOKENS and the filter
	 * no_unsafe_inline_normalized_tokens; the forms that are not valid regular expressions
	 * are ignored. An empty string if there are no valid forms.
	 *
	 * @since 1.4.0
	 * @return string
	 */
	public static function normalized_tokens_pattern(): string {
		if ( null === self::$normalized_tokens_pattern ) {
			$forms = apply_filters( 'no_unsafe_inline_normalized_tokens', self::NORMALIZED_TOKENS );
			$valid = array();
			foreach ( (array) $forms as $form ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( is_string( $form ) && '' !== $form && false === strpos( $form, '~' ) && false !== @preg_match( '~^(?:' . $form . ')$~', '' ) ) {
					$valid[] = '(?:' . $form . ')';
				}
			}
			self::$normalized_tokens_pattern = array() === $valid ? '' : '~(?<!\\\\)(["\'])(' . implode( '|', $valid ) . ')\1~';
		}
		return self::$normalized_tokens_pattern;
	}

	/**
	 * Fingerprint of the forms of the tokens in use
	 *
	 * Stored with the normalized hashes of the rows: when it changes (filter
	 * no_unsafe_inline_normalized_tokens, or new forms in a new version), the normalized
	 * hashes already recorded are computed again (Nunil_Lib_Db::maybe_refresh_normalized_hashes()).
	 *
	 * @since 1.4.0
	 * @return string
	 */
	public static function normalized_tokens_fingerprint(): string {
		return md5( self::normalized_tokens_pattern() );
	}

	/**
	 * Forgets the forms of the tokens read from the filter (for the tests)
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public static function reset_normalized_tokens(): void {
		self::$normalized_tokens_pattern = null;
	}

	/**
	 * The regular expression of the tokens, built at the first use
	 *
	 * @since 1.4.0
	 * @var string|null
	 */
	private static $normalized_tokens_pattern = null;

	/**
	 * Normalizes a page URL before it is recorded in, or looked up in, the occurrences
	 *
	 * Lowercases the scheme and the host, removes the default port, the fragment and the
	 * tracking parameters (filter no_unsafe_inline_tracking_params). The path, the
	 * encoding and the order of the other parameters do not change: they can tell apart
	 * different pages. The result can be changed with the filter no_unsafe_inline_page_url.
	 *
	 * @since 1.4.0
	 * @param string $url The page URL.
	 * @return string
	 */
	public static function normalize_page_url( $url ) {
		$original = $url;

		$hash = strpos( $url, '#' );
		if ( false !== $hash ) {
			$url = substr( $url, 0, $hash );
		}

		if ( 1 === preg_match( '/^([a-z][a-z0-9+.\-]*):\/\/([^\/?]*)(.*)$/is', $url, $parts ) ) {
			$scheme    = strtolower( $parts[1] );
			$authority = $parts[2];
			$rest      = $parts[3];

			$at       = strrpos( $authority, '@' );
			$userinfo = false === $at ? '' : substr( $authority, 0, $at + 1 );
			$hostport = strtolower( false === $at ? $authority : substr( $authority, $at + 1 ) );
			if ( ( 'http' === $scheme && ':80' === substr( $hostport, -3 ) ) || ( 'https' === $scheme && ':443' === substr( $hostport, -4 ) ) ) {
				$hostport = substr( $hostport, 0, (int) strrpos( $hostport, ':' ) );
			}
			$url = $scheme . '://' . $userinfo . $hostport . self::remove_tracking_params( $rest );
		} else {
			$url = self::remove_tracking_params( $url );
		}

		/**
		 * Filters the page URL recorded in the occurrences.
		 *
		 * @since 1.4.0
		 * @param string $url      The normalized URL.
		 * @param string $original The URL before the normalization.
		 */
		return self::safe_strval( apply_filters( 'no_unsafe_inline_page_url', $url, $original ) );
	}

	/**
	 * Removes the tracking parameters from the query of a path
	 *
	 * @since 1.4.0
	 * @param string $path_query A path with an optional query string (no fragment).
	 * @return string
	 */
	private static function remove_tracking_params( $path_query ) {
		$question = strpos( $path_query, '?' );
		if ( false === $question ) {
			return $path_query;
		}

		/**
		 * Filters the query parameters removed from the page URLs recorded in the occurrences.
		 *
		 * A name ending with * is a prefix. Names are compared without distinguishing case.
		 *
		 * @since 1.4.0
		 * @param array<string> $params The parameter names.
		 */
		$names    = apply_filters( 'no_unsafe_inline_tracking_params', self::TRACKING_PARAMS );
		$exact    = array();
		$prefixes = array();
		foreach ( (array) $names as $name ) {
			$name = strtolower( self::safe_strval( $name ) );
			if ( '' === $name ) {
				continue;
			}
			if ( '*' === substr( $name, -1 ) ) {
				$prefixes[] = (string) substr( $name, 0, -1 );
			} else {
				$exact[ $name ] = true;
			}
		}

		$kept = array();
		foreach ( explode( '&', substr( $path_query, $question + 1 ) ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$equal = strpos( $pair, '=' );
			$key   = strtolower( urldecode( false === $equal ? $pair : substr( $pair, 0, $equal ) ) );
			if ( isset( $exact[ $key ] ) ) {
				continue;
			}
			foreach ( $prefixes as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( $key, $prefix ) ) {
					continue 2;
				}
			}
			$kept[] = $pair;
		}

		$path = substr( $path_query, 0, $question );
		return array() === $kept ? $path : $path . '?' . implode( '&', $kept );
	}

	/**
	 * Displays a message
	 *
	 * @since  1.0.0
	 * @access public
	 * @param string $message  The message to show.
	 * @param string $type     Default: success, values: success, warning, error.
	 * @return void
	 */
	public static function show_message( $message, $type = 'success' ): void {
		$notice = array(
			'type'    => $type,
			'message' => $message,
		);
		set_transient( self::message_transient(), $notice );
	}

	/**
	 * The transient of the admin notices of the current user
	 *
	 * Until 1.3.x one transient for the whole site: the message of an action of an
	 * administrator could be shown to another one.
	 *
	 * @since 1.4.0
	 * @return string
	 */
	public static function message_transient(): string {
		return 'no_unsafe_inline_admin_notice_' . strval( get_current_user_id() );
	}

	/**
	 * Clean the transients used to show notice messages
	 *
	 * @since  1.0.0
	 * @access public
	 * @return void
	 */
	public static function clean_messages() {
		delete_transient( self::message_transient() );
	}

	/**
	 * Checks if all values in array are integers
	 *
	 * @since 1.0.0
	 * @param mixed $myarray The array to check.
	 * @return bool True if all values of $array are integers, false otherwise
	 * @phpstan-assert-if-true array<string> $myarray
	 */
	public static function is_array_of_integer_strings( $myarray ) {
		if ( ! is_array( $myarray ) ) {
			return false;
		}
		foreach ( $myarray as $value ) {
			if ( ! is_numeric( $value ) ) {
				return false;
			}
			if ( ! is_string( $value ) ) {
				return false;
			}
			if ( ! ctype_digit( $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * True if the policy uses nonces for the scripts (external or inline)
	 *
	 * @since 1.4.0
	 * @param array<mixed> $options The options of the plugin.
	 * @return bool
	 */
	public static function script_nonces_in_use( array $options ): bool {
		return ( isset( $options['script-src_mode'] ) && 'nonce' === $options['script-src_mode'] )
			|| ( isset( $options['inline_scripts_mode'] ) && 'nonce' === $options['inline_scripts_mode'] );
	}

	/**
	 * Returns true if sha hashes are needed for a resource
	 *
	 * We need to hash only
	 * <script> to use it both for CSP source values and in SRI
	 * <link> to use it in SRI
	 * scripts added by scripts (tag v-capt, from the violation reports), since 1.4.0: their
	 * integrity is set by no-unsafe-inline-fix-style.js and their hashes go in script-src in
	 * hash mode. Their hashes are computed only by the actions of the administration, never
	 * when a report arrives (Nunil_Capture::insert_external_tag_in_db()).
	 *
	 * @since 1.1.2
	 * @param string $directive The CSP src- directive.
	 * @param string $tagname The HTML tag name.
	 * @return bool
	 */
	public static function is_resource_hash_needed( $directive, $tagname ): bool {
		if (
			( ( 'script' === $tagname || 'v-capt' === $tagname ) && ( 'script-src' === $directive || 'script-src-elem' === $directive ) ) ||
			( 'link' === $tagname && ( 'style-src' === $directive || 'style-src-elem' === $directive ) ) ||
			( 'worker-src' === $directive )
			) {
			return true;
		}
		return false;
	}

	/**
	 * Casts $var to admitted type for strval or returns null
	 *
	 * @since 1.1.2
	 * @param mixed $myvar The var to get string value from.
	 * @return bool|float|int|resource|string|null
	 */
	public static function cast_strval( $myvar ) {
		$new_var = $myvar;
		if (
			is_bool( $new_var ) ||
			is_float( $new_var ) ||
			is_int( $new_var ) ||
			is_resource( $new_var ) ||
			is_string( $new_var ) ||
			null === $new_var
			) {
			return( $new_var );
		} else {
			return null;
		}
	}

	/**
	 * Returns a string from mixed
	 *
	 * @since 1.2.6
	 * @param mixed $myvar The var to get string value from.
	 * @return string
	 */
	public static function safe_strval( $myvar ) {
		return strval( self::cast_strval( $myvar ) );
	}

	/**
	 * Casts $var to admitted type for intval or returns null
	 *
	 * @since 1.1.2
	 * @param mixed $myvar The var to get int value from.
	 * @return array<mixed>|bool|float|int|resource|string|null
	 */
	public static function cast_intval( $myvar ) {
		$new_var = $myvar;
		if (
			is_array( $new_var ) ||
			is_bool( $new_var ) ||
			is_float( $new_var ) ||
			is_int( $new_var ) ||
			is_resource( $new_var ) ||
			is_string( $new_var ) ||
			null === $new_var
			) {
			return( $new_var );
		} else {
			return null;
		}
	}

	/**
	 * Returns a int from mixed
	 *
	 * @since 1.2.6
	 * @param mixed $myvar The var to get int value from.
	 * @return int
	 */
	public static function safe_intval( $myvar ) {
		return intval( self::cast_intval( $myvar ) );
	}

	/**
	 * Writes in a WP_Option the last time plugin tables have been modified
	 *
	 * @param string $table_name The internal (unprefixed) table name.
	 * @return void
	 */
	public static function set_last_modified( $table_name ) {
		$nunil_lm_opt = 'no-unsafe-inline-dbtables-mtime';
		$now          = time();

		// Without the option only the table changed is marked (until 1.3.x all of them, so all the models were trained again).
		$default       = array(
			'event_handlers'   => 0,
			'external_scripts' => 0,
			'inline_scripts'   => 0,
			'logs'             => 0,
			'occurences'       => 0,
		);
		$last_modifies = get_option( $nunil_lm_opt, $default );
		if ( is_array( $last_modifies ) && array_key_exists( $table_name, $last_modifies ) ) {
			$last_modifies[ $table_name ] = $now;
			update_option( $nunil_lm_opt, $last_modifies, true );
		}
	}

	/**
	 * Checks if all elements of array are strings
	 *
	 * @param mixed $value The array to check.
	 * @phpstan-assert-if-true array<string> $value
	 */
	public static function is_one_dimensional_string_array( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $element ) {
			if ( is_array( $element ) || ! is_string( $element ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check if an array is a list of stdClass objects.
	 *
	 * @param array<mixed> $myarray The array to check.
	 * @return bool True if the array is a list of stdClass objects, false otherwise.
	 * @phpstan-assert-if-true array<\stdClass> $myarray
	 */
	public static function is_list_of_std_class( array $myarray ): bool {
		if ( ! array_is_list( $myarray ) ) {
			return false;
		}
		foreach ( $myarray as $item ) {
			if ( ! ( $item instanceof \stdClass ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Move a value to a position in array
	 *
	 * @param array<int, mixed> $simplearray The array to be reordered.
	 * @param mixed             $value The value to be searched.
	 * @param integer           $newpos The new array key.
	 * @return void
	 */
	public static function move_array_element( &$simplearray, $value, $newpos ) {
		$oldpos = array_search( $value, $simplearray, true );
		if ( false === $oldpos ) {
			return;
		}
		array_splice( $simplearray, max( $newpos, 0 ), 0, array_splice( $simplearray, max( $oldpos, 0 ), 1 ) );
	}

	/**
	 * Sanitize a string
	 *
	 * @param mixed $value The value to sanitize.
	 * @param bool  $lower If true, the string is converted to lowercase.
	 * @return string
	 */
	public static function sanitize_text( $value, $lower = true ): string {
		$sanitized_string = sanitize_text_field( wp_unslash( strval( self::cast_strval( $value ) ) ) );
		if ( $lower ) {
			return strtolower( $sanitized_string );
		} else {
			return $sanitized_string;
		}
	}

	/**
	 * Sanitizes a list of CSP sources (a base rule)
	 *
	 * The list goes as it is in the policy: a source with ";" or "," would end the directive
	 * or the policy ("'self'; object-src *" added a directive). The CSP grammar allows only
	 * visible ASCII characters except ";" and "," in a directive value: the sources with
	 * other characters are dropped. Tags are removed; percent-encoded octets are kept
	 * (sanitize_text_field() removed them: https://example.org/a%20b became /ab).
	 *
	 * @since 1.4.0
	 * @param mixed         $value   The list of sources.
	 * @param array<string> $dropped Gets the sources dropped.
	 * @return string The sources, separated by a space.
	 */
	public static function sanitize_source_list( $value, &$dropped = array() ): string {
		$dropped = array();
		$kept    = array();
		$tokens  = preg_split( '/\s+/', wp_strip_all_tags( self::safe_strval( $value ) ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( is_array( $tokens ) ? $tokens : array() as $token ) {
			if ( 1 === preg_match( '/^[\x21-\x2B\x2D-\x3A\x3C-\x7E]+$/', $token ) ) {
				$kept[] = $token;
			} else {
				$dropped[] = $token;
			}
		}
		return implode( ' ', $kept );
	}

	/**
	 * Whether a URL belongs to a source that does not support Subresource Integrity
	 *
	 * An entry without "/" is compared with the host of the URL, without case and at the dots
	 * between its labels: "fonts.googleapis" matches fonts.googleapis.com and
	 * fonts.googleapis.cn, not myfonts.googleapis.com, and not a URL that has it only in the
	 * path or in the query. An entry with "/" (as "example.com/static/") is a prefix of the host
	 * followed by the path. A scheme at the start of an entry is ignored.
	 *
	 * @since 1.4.0
	 * @param string       $url     The URL of the resource.
	 * @param array<mixed> $sources The entries (filter no_unsafe_inline_not_sri_sources).
	 * @return bool
	 */
	public static function is_not_sri_source( $url, $sources ): bool {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || ! isset( $parts['host'] ) || '' === $parts['host'] ) {
			return false;
		}
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		$path = isset( $parts['path'] ) ? $parts['path'] : '';
		foreach ( $sources as $source ) {
			$entry = strtolower( trim( self::safe_strval( $source ) ) );
			$entry = (string) preg_replace( '#^(?:[a-z][a-z0-9+.-]*:)?//#', '', $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( false !== strpos( $entry, '/' ) ) {
				if ( 0 === strpos( $host . strtolower( $path ), $entry ) ) {
					return true;
				}
				continue;
			}
			if ( false !== strpos( '.' . $host . '.', '.' . trim( $entry, '.' ) . '.' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The sources of a base rule that have no effect in its directive
	 *
	 * Nonces, hashes, 'unsafe-inline', 'unsafe-hashes' and 'report-sample' act only in the
	 * directives of scripts and styles (and in default-src, their fallback); 'unsafe-eval',
	 * 'wasm-unsafe-eval', 'strict-dynamic' and 'inline-speculation-rules' only in those of
	 * scripts. With other sources, 'none' is ignored.
	 *
	 * @since 1.4.0
	 * @param string $directive The directive.
	 * @param string $sources   The sanitized source list.
	 * @return array<string> The sources with no effect.
	 */
	public static function ineffective_sources( $directive, $sources ): array {
		$directive = strtolower( $directive );
		$scripts   = 'default-src' === $directive || 0 === strpos( $directive, 'script-src' );
		$styles    = $scripts || 0 === strpos( $directive, 'style-src' );
		$tokens    = preg_split( '/\s+/', $sources, -1, PREG_SPLIT_NO_EMPTY );
		$tokens    = is_array( $tokens ) ? $tokens : array();
		$found     = array();
		foreach ( $tokens as $token ) {
			$lower = strtolower( $token );
			if ( "'none'" === $lower ) {
				if ( count( $tokens ) > 1 ) {
					$found[] = $token;
				}
				continue;
			}
			$inline = in_array( $lower, array( "'unsafe-inline'", "'unsafe-hashes'", "'report-sample'" ), true ) || 1 === preg_match( "/^'(?:nonce|sha256|sha384|sha512)-/", $lower );
			$script = in_array( $lower, array( "'unsafe-eval'", "'wasm-unsafe-eval'", "'strict-dynamic'", "'inline-speculation-rules'" ), true );
			if ( ( $inline && ! $styles ) || ( $script && ! $scripts ) ) {
				$found[] = $token;
			}
		}
		return $found;
	}

	/**
	 * Sanitizes the value of the trusted-types directive
	 *
	 * Only policy names (letters, digits and - # = _ / @ . %), 'allow-duplicates', 'none'
	 * and *: the value goes as it is in the policy.
	 *
	 * @since 1.4.0
	 * @param mixed         $value   The value.
	 * @param array<string> $dropped Gets the values dropped.
	 * @return string
	 */
	public static function sanitize_trusted_types( $value, &$dropped = array() ): string {
		$dropped = array();
		$kept    = array();
		$tokens  = preg_split( '/\s+/', wp_strip_all_tags( self::safe_strval( $value ) ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( is_array( $tokens ) ? $tokens : array() as $token ) {
			if ( 1 === preg_match( '/^[A-Za-z0-9\-#=_\/@.%]+$/', $token ) || in_array( strtolower( $token ), array( "'allow-duplicates'", "'none'", '*' ), true ) ) {
				$kept[] = $token;
			} else {
				$dropped[] = $token;
			}
		}
		return implode( ' ', $kept );
	}

	/**
	 * A valid name for the Reporting API (report-to directive, Reporting-Endpoints)
	 *
	 * The names are keys of the Reporting-Endpoints dictionary (RFC 8941): a lowercase
	 * letter or *, then lowercase letters, digits, _ - . *; a name that is not valid makes
	 * the whole header not valid. Upper case letters are lowered, the other characters
	 * become "-", the characters before the first letter are removed.
	 *
	 * @since 1.4.0
	 * @param mixed $name The name.
	 * @return string The valid name, '' if nothing is left.
	 */
	public static function reporting_name( $name ): string {
		$valid = strtolower( trim( self::safe_strval( $name ) ) );
		$valid = (string) preg_replace( '/[^a-z0-9_.*-]+/', '-', $valid );
		return (string) preg_replace( '/^[^a-z*]+/', '', $valid );
	}

	/**
	 * Characters of a script shown in the lists of the administration
	 *
	 * @since 1.4.0
	 * @var int
	 */
	const CODE_PREVIEW_LENGTH = 20000;

	/**
	 * The beginning of a script, for the lists of the administration
	 *
	 * Some inline scripts (for example those of the block editor, with preloaded data or
	 * translations) are hundreds of kilobytes long: highlighted whole they would make the
	 * list slow and heavy.
	 *
	 * @since 1.4.0
	 * @param string $code The script.
	 * @return array{code: string, note: string} The code to show and, if it is cut, an escaped
	 *                                           note with the length of the script.
	 */
	public static function code_preview( $code ): array {
		$length = mb_strlen( $code, 'UTF-8' );
		if ( $length <= self::CODE_PREVIEW_LENGTH ) {
			return array(
				'code' => $code,
				'note' => '',
			);
		}
		return array(
			'code' => mb_substr( $code, 0, self::CODE_PREVIEW_LENGTH, 'UTF-8' ),
			'note' => '<p class="nunil-code-truncated">' . esc_html(
				sprintf(
					// translators: %1$s is the number of characters shown; %2$s is the length of the script.
					__( 'Showing the first %1$s of %2$s characters.', 'no-unsafe-inline' ),
					number_format_i18n( self::CODE_PREVIEW_LENGTH ),
					number_format_i18n( $length )
				)
			) . '</p>',
		);
	}
}
