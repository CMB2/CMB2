<?php
/**
 * Direct file access guards.
 *
 * These run the shipped files in a separate PHP process so WordPress (and
 * ABSPATH) is not loaded. The test case itself does not boot WordPress, so
 * it can run under the normal suite or on its own.
 *
 * @package   Tests_CMB2
 * @author    CMB2 team
 * @license   GPL-2.0+
 * @link      https://cmb2.io
 */

/**
 * A direct request exits. An include from WordPress, and a CLI include of
 * init.php outside WordPress, still load.
 */
class Test_CMB2_Direct_Access extends PHPUnit\Framework\TestCase {

	/**
	 * Run a PHP subprocess.
	 *
	 * @param string $args   Arguments after the PHP binary, already escaped.
	 * @param string $prepend Optional PHP source to run via auto_prepend_file.
	 * @param string $append  Optional PHP source to run via auto_append_file.
	 *                         auto_append_file does not run when the script exit()s.
	 * @return array{0:int,1:string} Exit code and combined stdout/stderr.
	 */
	private function run_php( $args, $prepend = '', $append = '' ) {
		$php   = PHP_BINARY ? PHP_BINARY : 'php';
		$cmd   = escapeshellarg( $php );
		$files = array();

		if ( '' !== $prepend ) {
			$files['prepend'] = tempnam( sys_get_temp_dir(), 'cmb2da' );
			file_put_contents( $files['prepend'], "<?php\n" . $prepend );
			$cmd .= ' -d auto_prepend_file=' . escapeshellarg( $files['prepend'] );
		}

		if ( '' !== $append ) {
			$files['append'] = tempnam( sys_get_temp_dir(), 'cmb2da' );
			file_put_contents( $files['append'], "<?php\n" . $append );
			$cmd .= ' -d auto_append_file=' . escapeshellarg( $files['append'] );
		}

		$cmd .= ' ' . $args;

		$output = array();
		$code   = 0;
		exec( $cmd . ' 2>&1', $output, $code );

		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}

		return array( $code, implode( "\n", $output ) );
	}

	/**
	 * @param string $source PHP source of a runner script that includes a CMB2 file.
	 * @return array{0:int,1:string}
	 */
	private function run_runner( $source ) {
		$runner = tempnam( sys_get_temp_dir(), 'cmb2run' );
		file_put_contents( $runner, "<?php\n" . $source );
		$result = $this->run_php( escapeshellarg( $runner ) );
		if ( file_exists( $runner ) ) {
			unlink( $runner );
		}
		return $result;
	}

	public function test_init_direct_request_exits_before_load() {
		$init = dirname( __DIR__ ) . '/init.php';
		list( $code, $out ) = $this->run_php(
			escapeshellarg( $init ),
			'register_shutdown_function( function () { echo defined( "CMB2_LOADED" ) ? "loaded" : "stopped"; } );',
			'echo "appended";'
		);

		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'stopped', $out );
	}

	/**
	 * Composer file-autoloads init.php while CLI tools run (#1270).
	 * That include has no ABSPATH and must not abort the process.
	 */
	public function test_init_included_outside_wordpress_still_loads() {
		$init   = dirname( __DIR__ ) . '/init.php';
		$source = 'require ' . var_export( $init, true ) . ';'
			. 'echo defined( "CMB2_LOADED" ) ? "loaded" : "missing";';

		list( $code, $out ) = $this->run_runner( $source );

		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'loaded', $out );
	}

	/**
	 * PHP registers top-level functions at compile time, so function_exists()
	 * is true even after exit(). auto_append_file runs only when the script
	 * is not exit()ed, which is the signal that runtime code was reached.
	 */
	public function test_procedural_files_exit_on_direct_request() {
		$root  = dirname( __DIR__ );
		$files = array(
			'bootstrap.php',
			'includes/helper-functions.php',
			'includes/rest-api/CMB2_REST_Controller.php',
			'example-functions.php',
		);

		foreach ( $files as $rel ) {
			list( $code, $out ) = $this->run_php(
				escapeshellarg( $root . '/' . $rel ),
				'',
				'echo "appended";'
			);

			$this->assertSame( 0, $code, $rel . "\n" . $out );
			$this->assertSame( '', $out, $rel );
		}
	}

	/**
	 * An include before ABSPATH exists must return to the caller. exit()
	 * would abort that process with status 0.
	 */
	public function test_included_without_abspath_returns_to_caller() {
		$root = dirname( __DIR__ );

		list( $code, $out ) = $this->run_runner(
			'require ' . var_export( $root . '/bootstrap.php', true ) . ';'
			. 'echo function_exists( "cmb2_bootstrap" ) ? "fn" : "nofn";'
			. 'echo "continued";'
		);
		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'fncontinued', $out );

		list( $code, $out ) = $this->run_runner(
			'require ' . var_export( $root . '/includes/helper-functions.php', true ) . ';'
			. 'echo function_exists( "cmb2_dir" ) ? "fn" : "nofn";'
			. 'echo "continued";'
		);
		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'fncontinued', $out );

		list( $code, $out ) = $this->run_runner(
			'require ' . var_export( $root . '/includes/rest-api/CMB2_REST_Controller.php', true ) . ';'
			. 'echo class_exists( "CMB2_REST_Controller", false ) ? "class" : "noclass";'
			. 'echo "continued";'
		);
		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'noclasscontinued', $out );

		list( $code, $out ) = $this->run_runner(
			'require ' . var_export( $root . '/example-functions.php', true ) . ';'
			. 'echo "continued";'
		);
		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'continued', $out );
	}

	public function test_included_files_still_load_when_abspath_is_defined() {
		$root = dirname( __DIR__ );

		list( $code, $out ) = $this->run_runner(
			'define( "ABSPATH", "/tmp/" );'
			. 'require ' . var_export( $root . '/bootstrap.php', true ) . ';'
			. 'echo function_exists( "cmb2_bootstrap" ) ? "defined" : "missing";'
		);
		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'defined', $out );

		list( $code, $out ) = $this->run_runner(
			'define( "ABSPATH", "/tmp/" );'
			. 'function add_action() {}'
			. 'require ' . var_export( $root . '/includes/helper-functions.php', true ) . ';'
			. 'echo function_exists( "cmb2_dir" ) ? "defined" : "missing";'
		);
		$this->assertSame( 0, $code, $out );
		$this->assertSame( 'defined', $out );
	}
}
