<?php declare(strict_types=1);
/**
 * Deferred jobs of the mu-plugin (no_unsafe_inline_run_deferred_jobs()).
 *
 * Since 1.4.0 the mu-plugin flushes the page and closes the response, when the SAPI allows it,
 * before running the jobs queued in $nunil_fibers.
 *
 * @requires PHP >= 8.1
 */

final class Nunil_Deferred_JobsTest extends \WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		if ( ! function_exists( 'no_unsafe_inline_run_deferred_jobs' ) ) {
			// The mu-plugin opens its own output buffer when it is loaded.
			$level = ob_get_level();
			require_once dirname( __DIR__ ) . '/mu-plugin/no-unsafe-inline-output-buffering.php';
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	public function tear_down(): void {
		global $nunil_fibers;
		$nunil_fibers = array();
		remove_all_filters( 'no_unsafe_inline_finish_request' );
		parent::tear_down();
	}

	/**
	 * Runs the jobs and reopens the output buffers that wp_ob_end_flush_all() closes.
	 *
	 * @return void
	 */
	private function run_jobs() {
		$levels = ob_get_level();
		no_unsafe_inline_run_deferred_jobs();
		for ( $i = ob_get_level(); $i < $levels; $i++ ) {
			ob_start();
		}
	}

	public function test_jobs_run_in_order_after_the_output_is_flushed() {
		global $nunil_fibers;
		$log          = array();
		$nunil_fibers = array(
			new \Fiber(
				function () use ( &$log ) {
					$log[] = 'first:' . ob_get_level();
				}
			),
			'not a fiber',
			new \Fiber(
				function () use ( &$log ) {
					$log[] = 'second';
				}
			),
		);

		$this->run_jobs();

		$this->assertSame( array( 'first:0', 'second' ), $log );
	}

	public function test_suspended_job_is_resumed() {
		global $nunil_fibers;
		$log          = array();
		$nunil_fibers = array(
			new \Fiber(
				function () use ( &$log ) {
					$log[] = 'start';
					\Fiber::suspend();
					$log[] = 'end';
				}
			),
		);

		$this->run_jobs();

		$this->assertSame( array( 'start', 'end' ), $log );
	}

	public function test_finish_request_can_be_disabled() {
		add_filter( 'no_unsafe_inline_finish_request', '__return_false' );
		$this->assertFalse( no_unsafe_inline_finish_request() );
	}

	public function test_finish_request_without_fastcgi() {
		if ( function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' ) ) {
			$this->markTestSkipped( 'The SAPI can close the response.' );
		}
		$previous = ignore_user_abort();
		$this->assertFalse( no_unsafe_inline_finish_request() );
		$this->assertSame( 1, ignore_user_abort() );
		ignore_user_abort( (bool) $previous );
	}
}
