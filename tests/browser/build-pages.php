<?php
/**
 * Builds the pages of the browser tests: every page in tests/browser/pages/ is processed by
 * the plugin, with all its event handlers allowed, and written with its CSP header in
 * tests/browser/out/ (<name>.html and <name>.csp), once with nonces (protect-nonce) and once
 * with hashes (protect-sha256, <name>-sha256.*).
 *
 * Usage: WP_TESTS_SKIP_INSTALL=1 php tests/browser/build-pages.php (see make browser-test).
 * It uses the database of the PHPUnit tests (WP_TESTS_DIR), as the benchmarks.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions

require dirname( __DIR__ ) . '/benchmark/bootstrap.php';

global $wpdb;

$nunil_out = __DIR__ . '/out';
if ( ! is_dir( $nunil_out ) ) {
	mkdir( $nunil_out );
}

Nunil_Bench_Runner::delete_models();
$nunil_runner = new Nunil_Bench_Runner();
$nunil_runner->hook( false );

foreach ( array( 'protect-nonce' => '', 'protect-sha256' => '-sha256' ) as $nunil_config => $nunil_suffix ) {
	Nunil_Bench_Fixtures::configure( $nunil_config );
	foreach ( (array) glob( __DIR__ . '/pages/*.html' ) as $nunil_page ) {
		$nunil_page = (string) $nunil_page;
		$nunil_html = (string) file_get_contents( $nunil_page );
		// The modes of the policy on the <script> of fix-style.js, as WordPress prints it.
		$nunil_html = str_replace( '<script src="/js/no-unsafe-inline-fix-style.js"', '<script' . \NUNIL\includes\No_Unsafe_Inline::fix_style_modes() . ' src="/js/no-unsafe-inline-fix-style.js"', $nunil_html );

		foreach ( array( 'inline_scripts', 'event_handlers', 'external_scripts', 'occurences' ) as $nunil_table ) {
			$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'nunil_' . $nunil_table ); // phpcs:ignore WordPress.DB
		}

		// Every event handler, inline script, <style> and style attribute of the page is allowed,
		// except the elements marked with data-not-whitelisted (as a content not yet whitelisted on a site).
		$nunil_doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$nunil_doc->loadHTML( $nunil_html );
		libxml_clear_errors();
		foreach ( $nunil_doc->getElementsByTagName( '*' ) as $nunil_element ) {
			$nunil_tag = strtolower( $nunil_element->tagName );
			$nunil_inl = array();
			if ( $nunil_element->hasAttribute( 'data-not-whitelisted' ) ) {
				continue;
			}
			if ( ( 'script' === $nunil_tag && ! $nunil_element->hasAttribute( 'src' ) ) || 'style' === $nunil_tag ) {
				$nunil_inl[] = array( 'script' === $nunil_tag ? 'script-src' : 'style-src', $nunil_tag, $nunil_element->textContent, true );
			}
			if ( $nunil_element->hasAttribute( 'style' ) ) {
				$nunil_inl[] = array( 'style-src', $nunil_tag, $nunil_element->getAttribute( 'style' ), false );
			}
			foreach ( $nunil_inl as $nunil_item ) {
				$nunil_id = \NUNIL\Nunil_Lib_Db::insert_inl_in_db( $nunil_item[0], $nunil_item[1], $nunil_item[2], 0, $nunil_item[3] );
				$wpdb->update( $wpdb->prefix . 'nunil_inline_scripts', array( 'whitelist' => 1 ), array( 'ID' => $nunil_id ) ); // phpcs:ignore WordPress.DB
			}

			// The scripts of the plugin (/js/, served from includes/js/) are allowed, as on a site.
			if ( 'script' === $nunil_tag && 0 === strpos( $nunil_element->getAttribute( 'src' ), '/js/' ) ) {
				$nunil_id = \NUNIL\Nunil_Lib_Db::insert_ext_in_db( 'script-src', 'script', 'http://example.org' . $nunil_element->getAttribute( 'src' ) );
				$wpdb->update( $wpdb->prefix . 'nunil_external_scripts', array( 'whitelist' => 1 ), array( 'ID' => $nunil_id ) ); // phpcs:ignore WordPress.DB
			}

			foreach ( iterator_to_array( $nunil_element->attributes ) as $nunil_attribute ) {
				if ( 0 !== strpos( $nunil_attribute->name, 'on' ) ) {
					continue;
				}
				$nunil_script = $nunil_attribute->value;
				$wpdb->insert( // phpcs:ignore WordPress.DB
					$wpdb->prefix . 'nunil_event_handlers',
					array(
						'tagname'         => $nunil_element->tagName,
						'tagid'           => $nunil_element->getAttribute( 'id' ),
						'event_attribute' => $nunil_attribute->name,
						'script'          => $nunil_script,
						'sha256'          => \NUNIL\Nunil_Capture::calculate_hash( 'sha256', $nunil_script, true ),
						'sha384'          => \NUNIL\Nunil_Capture::calculate_hash( 'sha384', $nunil_script, true ),
						'sha512'          => \NUNIL\Nunil_Capture::calculate_hash( 'sha512', $nunil_script, true ),
						'nilsimsa'        => ( new \Beager\Nilsimsa( $nunil_script ) )->hexDigest(),
						'clustername'     => 'Unclustered',
						'whitelist'       => 1,
					)
				);
			}
		}
		foreach ( array( 'event_handlers', 'inline_scripts', 'external_scripts' ) as $nunil_table ) {
			\NUNIL\Nunil_Lib_Utils::set_last_modified( $nunil_table );
		}

		$nunil_result = $nunil_runner->run( $nunil_html );
		$nunil_name   = basename( $nunil_page, '.html' ) . $nunil_suffix;
		file_put_contents( $nunil_out . '/' . $nunil_name . '.html', $nunil_result['final'] );
		file_put_contents( $nunil_out . '/' . $nunil_name . '.csp', $nunil_result['csp'] );
		fwrite( STDOUT, $nunil_name . "\n" );
	}
}
