<?php declare(strict_types=1);
/**
 * Saving of the persistent models (Rubix\ML\Classifiers\Nunil_Knn_Trainer).
 *
 * Since 1.4.0 update() does not train and save the model for every new sample: the models
 * updated in a request are trained again from the database and saved once, at shutdown.
 */

use Rubix\ML\Classifiers\Nunil_Knn_Trainer;

final class Nunil_Knn_Trainer_SaveTest extends \WP_UnitTestCase {

	/**
	 * Models saved, by type.
	 *
	 * @var array<string, int>
	 */
	private $saved = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		Nunil_Bench_Runner::delete_models();
		Nunil_Knn_Trainer::save_pending_models();
		$this->saved = array();
		add_action( 'no_unsafe_inline_knn_model_saved', array( $this, 'count_save' ) );
	}

	public function tear_down(): void {
		remove_action( 'no_unsafe_inline_knn_model_saved', array( $this, 'count_save' ) );
		remove_action( 'shutdown', array( Nunil_Knn_Trainer::class, 'save_pending_models' ), PHP_INT_MAX );
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	public function count_save( $model_type ): void {
		$this->saved[ $model_type ] = ( $this->saved[ $model_type ] ?? 0 ) + 1;
	}

	private function rbx_file( Nunil_Knn_Trainer $trainer ): string {
		$property = new ReflectionProperty( $trainer, 'rbx_file_name' );
		nunil_test_accessible( $property );
		return $property->getValue( $trainer );
	}

	public function test_update_saves_once_at_shutdown(): void {
		$script = new Nunil_Knn_Trainer( 'script' );
		$event  = new Nunil_Knn_Trainer( 'event' );
		$script->get_trained();
		$event->get_trained();
		$this->saved = array();

		for ( $i = 0; $i < 5; $i++ ) {
			$script->update( bin2hex( random_bytes( 32 ) ), 'Cl_1' );
		}
		$event->update( bin2hex( random_bytes( 32 ) ), 'Cl_1' );

		$this->assertSame( array(), $this->saved, 'update() does not save the model' );
		$this->assertSame( PHP_INT_MAX, has_action( 'shutdown', array( Nunil_Knn_Trainer::class, 'save_pending_models' ) ) );

		Nunil_Knn_Trainer::save_pending_models();
		$this->assertSame( array( 'script' => 1, 'event' => 1 ), $this->saved, 'one save for every model updated' );

		Nunil_Knn_Trainer::save_pending_models();
		$this->assertSame( array( 'script' => 1, 'event' => 1 ), $this->saved, 'nothing left to save' );
	}

	public function test_saved_model_is_trained_from_the_database(): void {
		$trainer = new Nunil_Knn_Trainer( 'script' );
		$trainer->get_trained();
		$trainer->update( bin2hex( random_bytes( 32 ) ), 'Cl_1' );
		Nunil_Knn_Trainer::save_pending_models();

		$file  = $this->rbx_file( $trainer );
		$saved = file_get_contents( $file );

		// The same model, trained again from the database and saved.
		$trainer->save_trained();
		$this->assertSame( $saved, file_get_contents( $file ) );
	}

	public function test_no_temporary_file_is_left(): void {
		$trainer = new Nunil_Knn_Trainer( 'style' );
		$trainer->save_trained();
		$trainer->save_trained();

		$file = $this->rbx_file( $trainer );
		$this->assertFileExists( $file );
		$this->assertSame( array(), glob( $file . '.*.tmp' ) );
		$this->assertInstanceOf( \Rubix\ML\Classifiers\KNearestNeighbors::class, $trainer->get_trained() );
	}
}
