<?php
/**
 * Merges the code coverage of the parts of the test suite into one report.
 *
 * Usage:
 *   php bin/merge-coverage.php --fingerprint
 *   php bin/merge-coverage.php [--format=html,xml,clover,text] [--output=<directory>] [--force] <file.cov>...
 *
 * --fingerprint prints a fingerprint of the source files of the plugin (the files
 * measured by the coverage, see phpunit.xml.dist): make coverage saves it next to each
 * part (<file.cov>.fp) when the part is run.
 *
 * Without --fingerprint, the files written by phpunit --coverage-php are merged and the
 * reports are written in the output directory (default build/coverage): html/ (HTML
 * report), xml/ (PHPUnit XML), clover.xml; text is printed. A part whose fingerprint
 * differs from the current source files is refused, because its line numbers may not
 * match them any more (and the HTML report shows the current files): run that part
 * again, or use --force.
 *
 * The coverage classes are those of vendor/ (phpunit/php-code-coverage), the same that
 * wrote the parts.
 *
 * @package No_unsafe-inline
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DevelopmentFunctions, WordPress.PHP.DiscouragedPHPFunctions

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

const NUNIL_COVERAGE_ROOT = __DIR__ . '/..';

/**
 * Directories of the repository that the coverage does not measure (phpunit.xml.dist).
 */
const NUNIL_COVERAGE_EXCLUDED = array( '.git', '.github', 'assets', 'bin', 'build', 'docs', 'node_modules', 'tests', 'tools', 'vendor' );

/**
 * A fingerprint of the PHP files measured by the coverage
 *
 * @return string
 */
function nunil_coverage_fingerprint(): string {
	$root  = (string) realpath( NUNIL_COVERAGE_ROOT );
	$files = array();
	$it    = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
			function ( SplFileInfo $file, string $key, RecursiveDirectoryIterator $iterator ) use ( $root ): bool {
				if ( $iterator->hasChildren() ) {
					$relative = ltrim( substr( $file->getPathname(), strlen( $root ) ), DIRECTORY_SEPARATOR );
					return ! in_array( strtok( $relative, DIRECTORY_SEPARATOR ), NUNIL_COVERAGE_EXCLUDED, true );
				}
				return 'php' === $file->getExtension();
			}
		)
	);
	foreach ( $it as $file ) {
		if ( ! $file instanceof SplFileInfo ) {
			continue;
		}
		$files[ substr( $file->getPathname(), strlen( $root ) ) ] = hash_file( 'sha256', $file->getPathname() );
	}
	ksort( $files );
	return hash( 'sha256', (string) json_encode( $files ) );
}

/**
 * Runs the command
 *
 * @param array<int, string> $args The arguments of the command line.
 * @return int The exit status.
 */
function nunil_coverage_main( array $args ): int {

	if ( in_array( '--fingerprint', $args, true ) ) {
		echo nunil_coverage_fingerprint(), "\n";
		return 0;
	}

	require NUNIL_COVERAGE_ROOT . '/vendor/autoload.php';

	$formats = array( 'html' );
	$output  = NUNIL_COVERAGE_ROOT . '/build/coverage';
	$force   = false;
	$parts   = array();
	foreach ( $args as $arg ) {
		if ( 0 === strpos( $arg, '--format=' ) ) {
			$formats = array_filter( array_map( 'trim', explode( ',', substr( $arg, 9 ) ) ) );
		} elseif ( 0 === strpos( $arg, '--output=' ) ) {
			$output = substr( $arg, 9 );
		} elseif ( '--force' === $arg ) {
			$force = true;
		} elseif ( 0 === strpos( $arg, '--' ) ) {
			fwrite( STDERR, "Unknown option: $arg\n" );
			return 1;
		} else {
			$parts[] = $arg;
		}
	}

	$unknown = array_diff( $formats, array( 'html', 'xml', 'clover', 'text' ) );
	if ( array() !== $unknown || array() === $formats ) {
		fwrite( STDERR, 'Formats: html, xml, clover, text. Unknown: ' . implode( ', ', $unknown ) . "\n" );
		return 1;
	}
	if ( array() === $parts ) {
		fwrite( STDERR, "No coverage files: run make coverage, or the parts (make coverage-default, coverage-multisite, coverage-golden).\n" );
		return 1;
	}

	$current  = nunil_coverage_fingerprint();
	$coverage = null;
	foreach ( $parts as $part ) {
		if ( ! is_file( $part ) ) {
			fwrite( STDERR, "Not found: $part\n" );
			return 1;
		}
		$fingerprint = is_file( $part . '.fp' ) ? trim( (string) file_get_contents( $part . '.fp' ) ) : '';
		if ( $fingerprint !== $current ) {
			$reason = '' === $fingerprint ? 'it has no fingerprint' : 'the source files changed after it was run';
			if ( ! $force ) {
				fwrite( STDERR, "$part: $reason; run it again, or use --force.\n" );
				return 1;
			}
			fwrite( STDERR, "Warning: $part: $reason.\n" );
		}
		$data = include $part;
		if ( ! $data instanceof \SebastianBergmann\CodeCoverage\CodeCoverage ) {
			fwrite( STDERR, "Not a coverage file of phpunit --coverage-php: $part\n" );
			return 1;
		}
		if ( null === $coverage ) {
			$coverage = $data;
		} else {
			$coverage->merge( $data );
		}
		fwrite( STDERR, 'Merged ' . $part . "\n" );
	}

	foreach ( $formats as $format ) {
		switch ( $format ) {
			case 'html':
				( new \SebastianBergmann\CodeCoverage\Report\Html\Facade( 50, 90, 'No unsafe-inline' ) )->process( $coverage, $output . '/html' );
				fwrite( STDERR, "HTML report: $output/html/index.html\n" );
				break;
			case 'xml':
				( new \SebastianBergmann\CodeCoverage\Report\Xml\Facade( \PHPUnit\Runner\Version::id() ) )->process( $coverage, $output . '/xml' );
				fwrite( STDERR, "XML report: $output/xml\n" );
				break;
			case 'clover':
				( new \SebastianBergmann\CodeCoverage\Report\Clover() )->process( $coverage, $output . '/clover.xml', 'No unsafe-inline' );
				fwrite( STDERR, "Clover report: $output/clover.xml\n" );
				break;
			case 'text':
				echo ( new \SebastianBergmann\CodeCoverage\Report\Text() )->process( $coverage, false );
				break;
		}
	}
	return 0;
}

exit( nunil_coverage_main( array_slice( $argv, 1 ) ) );
