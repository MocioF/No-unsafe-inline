<?php
/**
 * The file that turns on output buffering
 *
 * This file is a mu-plugin that turns on output buffering to buffer the
 * entire WP process. It collects the buffer's output in the final output
 * that the plugin will parse and manipulate.
 *
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/mu-plugin
 *
 * @link  https://profiles.wordpress.org/mociofiletto/
 * @link  https://stackoverflow.com/a/78469593/17718976
 * @since 1.0.0
 */

ob_start( 'no_unsafe_inline_mu_plugin_callback' );

add_action(
	'plugins_loaded',
	function () {
		/**
		 * To increase no-unsafe-inline action priority (late run),
		 * we need to remove this action added by WP's core to
		 * avoid that it will flush all buffers before manipulation.
		 * Using a priority of 0 for the manipulation function
		 * does not allow to capture the output added by other plugins
		 * via actions attached to the shutdown hook.
		 * This action is added in
		 * wp-includes/default-filters.php#L412 (WP version 6.5.5)
		 */
		remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );
		add_action(
			'shutdown',
			function () {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo no_unsafe_inline_collect_output();
				no_unsafe_inline_run_deferred_jobs();
			},
			200 // This huge value tries to execute this action after all actions added to the shutdown hook.
		);
	},
	10
);

/**
 * Collects the output of the WordPress process and processes it
 *
 * Called on shutdown. Returns the page to send to the browser.
 *
 * @since 1.4.0
 * @return string
 */
function no_unsafe_inline_collect_output() {
	global $nunil_flushing_inner_levels;

	$final = '';

	/**
	 * We'll need to get the number of ob levels we're in, so that
	 * we can iterate over each, collecting that buffer's output
	 * into the final output.
	 */
	$levels = ob_get_level();

	/**
	 * With output_buffering turned on, there will be one more level managed
	 * by "default output handler" upper in the stack.
	 * Some plugins can open an output buffering level with
	 * ob_start( 'callback') trusting that the callback will be executed to
	 * modify the output before it is sent to the browser.
	 * Those level will be lower in the stack than this mu-plugin's
	 * buffering level.
	 * Callbacks are executed only on ob_flush() and not on ob_get_clean().
	 * If we capture and destroy these buffering levels with ob_get_clean()
	 * those callbacks will never been called and the output captured and
	 * modified by this mu-plugin could be different from the real output
	 * that would have been sent to the browser with the mu-plugin not in
	 * place.
	 * So we need to flush the levels that are down in the stack untill we
	 * reach our ob_level and then capture its content with
	 * ob_get_contents() to manipulate it.
	 * To catch this mu-plugin's buffering level, we open it with a specific
	 * callback that doesn't do anything, ut allows us to locate it in the
	 * stack pile by its name.
	 *
	 * The for loop loops ob levels from the more internal one (when $i = 0)
	 * to the more external one.
	 * We calculate the $i value of our buffering level and then we flush
	 * all lower levels before capturing and modifying output.
	 *
	 * Not calling ob_get_clean on upper levels will respect the use of such
	 * a mechanics in another eventual mu-plugin that could open a buffer
	 * before this one (that will result in a level upper in the stack than
	 * the one opened by this mu-plugin).
	 *
	 * When PHP output_buffering is off and no other buffer was opened
	 * before this mu-plugin, our level is the outermost one ($key = 0):
	 * it has to be captured too, so $key is compared with null and not
	 * evaluated as a boolean.
	 */

	$key = no_unsafe_inline_search_by_name( 'no_unsafe_inline_mu_plugin_callback' );

	if ( null !== $key ) {
		/*
		 * While the inner levels are flushed, a page cache that stores the page in the
		 * callback of its own buffer can let the plugin process the page before storing
		 * it (no_unsafe_inline_process_page(), called by the plugin on a filter of the
		 * cache): the cached page then has the policy too.
		 */
		$nunil_flushing_inner_levels = true;
		for ( $i = ( ob_get_level() - 1 ); $i >= $key; $i-- ) {
			if ( $i !== $key ) {
				ob_end_flush();
			} else {
				$nunil_flushing_inner_levels = false;
				$final                      .= (string) ob_get_clean();
			}
		}
		$nunil_flushing_inner_levels = false;
	}

	return no_unsafe_inline_process_page( $final );
}

/**
 * Processes the page once: policy, manipulation of the HTML, <meta> with the policy
 *
 * The page is processed only once in a request: on shutdown, or before, on a filter
 * of a page cache that passes the final HTML just before storing it.
 * The second call returns the page unchanged, unless it receives the page that the
 * first call processed, or a part of it: a cache can process on its filter a copy
 * of the page (Hummingbird adds its comments) and then return the original one to
 * the next output buffer. Then the second call returns the processed page, so that
 * the visitor who generates the page receives the same page that the cache stores.
 *
 * @since 1.4.0
 * @param string $final The page.
 * @return string The processed page.
 */
function no_unsafe_inline_process_page( $final ) {
	/* @var string $nunil_csp_meta The <meta> to inject in page. */
	global $nunil_csp_meta, $nunil_page_processed, $nunil_processed_page;

	if ( true === $nunil_page_processed ) {
		if ( is_array( $nunil_processed_page ) && '' !== $final && false !== strpos( $nunil_processed_page['input'], $final ) ) {
			return $nunil_processed_page['output'];
		}
		return $final;
	}
	$nunil_page_processed = true;
	$nunil_processed_page = null;
	$nunil_csp_meta       = '';

	$tools = (array) get_option( 'no-unsafe-inline-tools' );
	if ( ( isset( $tools['test_policy'] ) && 1 === $tools['test_policy'] ) ||
		( isset( $tools['enable_protection'] ) && 1 === $tools['enable_protection'] ) ||
		( isset( $tools['capture_enabled'] ) && 1 === $tools['capture_enabled'] )
	) {
		/**
		 * Apply any filters to the final output
		 */
		$manipulated = apply_filters( 'no_unsafe_inline_final_output', $final );

		do_action( 'nunil_output_csp_headers', $manipulated );

		/**
		 * Inject meta http-equiv="Content-Security-Policy" if variable is set
		 */
		$output               = apply_filters( 'no_unsafe_inline_meta_injector', $manipulated );
		$nunil_processed_page = array(
			'input'  => $final,
			'output' => $output,
		);
		return $output;
	}
	return $final;
}

/**
 * Callback of the ob_start
 *
 * The name is used to detect the buffer level started by the mu-plugin.
 *
 * @param string $data String present in the output buffer.
 * @return string
 */
function no_unsafe_inline_mu_plugin_callback( $data ) {
	return $data;
}

/**
 * Search for callback name in the 2 dimensional array returned by ob_get_status( true )
 *
 * Returns the array key (0 is the outermost buffer level).
 *
 * @param string $name The name of the callback.
 * @return int|null The buffer level, or null if no buffer uses the callback.
 */
function no_unsafe_inline_search_by_name( $name ) {
	$ob_status = ob_get_status( true );
	foreach ( $ob_status as $key => $val ) {
		if ( $val['name'] === $name ) {
			return intval( $key );
		}
	}
	return null;
}

/**
 * Sends the page to the browser and then runs the deferred jobs
 *
 * The deferred jobs (capture of the page, insertion of the items whitelisted
 * by cluster) are queued as Fibers in the global $nunil_fibers.
 * The output is flushed and, when the SAPI allows it (PHP-FPM, LiteSpeed),
 * the response is closed before running them: the visitor doesn't wait for
 * the database writes.
 * Output sent by callbacks hooked on shutdown after this one (priority > 200)
 * is discarded once the response is closed: the closing can be disabled with
 * the filter no_unsafe_inline_finish_request.
 *
 * @since 1.4.0
 * @return void
 */
function no_unsafe_inline_run_deferred_jobs() {
	global $nunil_fibers;

	$jobs = array();
	if ( class_exists( 'Fiber' ) && is_array( $nunil_fibers ) ) {
		foreach ( $nunil_fibers as $fiber ) {
			if ( $fiber instanceof Fiber ) {
				$jobs[] = $fiber;
			}
		}
	}

	wp_ob_end_flush_all();

	if ( array() === $jobs ) {
		return;
	}

	no_unsafe_inline_finish_request();

	foreach ( $jobs as $fiber ) {
		if ( ! $fiber->isStarted() ) {
			$fiber->start();
		}
		if ( $fiber->isSuspended() ) {
			$fiber->resume();
		}
	}
}

/**
 * Closes the response to the browser, if the SAPI allows it
 *
 * @since 1.4.0
 * @return bool True if the response was closed.
 */
function no_unsafe_inline_finish_request() {
	/**
	 * Filters whether to close the response before running the deferred jobs.
	 *
	 * @since 1.4.0
	 * @param bool $finish True to close the response (default).
	 */
	if ( false === apply_filters( 'no_unsafe_inline_finish_request', true ) ) {
		return false;
	}
	// The jobs write to the database: they must end even if the visitor goes away.
	ignore_user_abort( true );
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		return fastcgi_finish_request();
	}
	if ( function_exists( 'litespeed_finish_request' ) ) {
		return litespeed_finish_request();
	}
	return false;
}
