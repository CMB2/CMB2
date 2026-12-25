<?php
/**
 * CMB2 JS registration tests
 *
 * @package   Tests_CMB2
 * @author    CMB2 team
 * @license   GPL-2.0+
 * @link      https://cmb2.io
 */

require_once( 'cmb-tests-base.php' );
require_once( 'test-cmb-types-base.php' );

class Test_CMB2_JS_State extends CMB2_JS {
	public static function reset() {
		parent::$enqueued = false;
		parent::$registered_early = null;
	}
}

/**
 * @see https://github.com/CMB2/CMB2/issues/1581
 */
class Test_CMB2_JS_Registration extends CMB2TestCase {

	protected $dependencies;

	public function set_up() {
		parent::set_up();
		$this->dependencies = Test_CMB2_JS::dependencies();
		Test_CMB2_JS_State::reset();
		$GLOBALS['wp_scripts'] = null;
	}

	public function tear_down() {
		Test_CMB2_JS::set_dependencies( $this->dependencies );
		Test_CMB2_JS_State::reset();
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['current_screen'] = null;
		parent::tear_down();
	}

	/**
	 * Core's unregistered-dependency notice (WP 6.9.1+) fails the test through
	 * WP_UnitTestCase's unexpected `_doing_it_wrong` check.
	 */
	public function test_footer_dependent_prints_after_cmb2_scripts_without_notice() {
		CMB2_Hookup::register_scripts();
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0', true );

		$this->print_head();

		$this->assertTrue( wp_script_is( 'cmb2-scripts', 'registered' ) );
		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'done' ) );

		$this->print_footer();

		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-dependent' );
	}

	public function test_head_dependent_waits_for_footer() {
		CMB2_Hookup::register_scripts();
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0' );

		$this->print_head();

		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'done' ), 'cmb2-scripts must not print in the head.' );
		$this->assertFalse( wp_script_is( 'cmb2-dependent', 'done' ), 'The dependent must wait for the footer.' );

		$this->print_footer();

		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-dependent' );
	}

	/**
	 * The block editor screens fire `wp_print_scripts` while building the
	 * iframe assets, before `admin_enqueue_scripts`, so the head print that
	 * follows never fires it again.
	 */
	public function test_head_dependent_waits_for_footer_after_block_editor_iframe_assets() {
		// The function reads both globals without initializing them.
		wp_scripts();
		wp_styles();
		_wp_get_iframed_editor_assets();

		CMB2_Hookup::register_scripts();
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0' );

		$this->print_head();

		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'done' ) );
		$this->assertFalse( wp_script_is( 'cmb2-dependent', 'done' ) );

		$this->print_footer();

		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-dependent' );
	}

	public function test_indirect_head_dependents_wait_for_footer() {
		CMB2_Hookup::register_scripts();
		wp_register_script( 'cmb2-middle', 'https://example.com/middle.js', array( 'cmb2-scripts' ), '1.0' );
		wp_enqueue_script( 'cmb2-top', 'https://example.com/top.js', array( 'cmb2-middle' ), '1.0' );

		$this->print_head();

		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'done' ) );
		$this->assertFalse( wp_script_is( 'cmb2-middle', 'done' ) );
		$this->assertFalse( wp_script_is( 'cmb2-top', 'done' ) );

		$this->print_footer();

		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-middle' );
		$this->assertPrintedBefore( 'cmb2-middle', 'cmb2-top' );
	}

	public function test_deferred_head_dependent_waits_for_footer() {
		CMB2_Hookup::register_scripts();
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0', array( 'strategy' => 'defer' ) );

		$this->print_head();

		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'done' ) );
		$this->assertFalse( wp_script_is( 'cmb2-dependent', 'done' ) );

		$this->print_footer();

		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-dependent' );
	}

	public function test_direct_print_of_dependent_waits_for_enqueue() {
		CMB2_Hookup::register_scripts();
		wp_register_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0' );

		ob_start();
		wp_print_scripts( 'cmb2-dependent' );
		ob_end_clean();

		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'done' ) );
		$this->assertFalse( wp_script_is( 'cmb2-dependent', 'done' ) );
	}

	public function test_unrelated_head_scripts_stay_in_head() {
		CMB2_Hookup::register_scripts();
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0' );
		wp_enqueue_script( 'not-cmb2', 'https://example.com/other.js', array( 'jquery' ), '1.0' );

		$this->print_head();

		$this->assertTrue( wp_script_is( 'not-cmb2', 'done' ) );
		$this->assertTrue( wp_script_is( 'jquery', 'done' ), 'jquery is shared with CMB2 but must not be held back.' );
	}

	public function late_form_screens() {
		return array(
			'front end' => array( 'front', 'wp_enqueue_scripts' ),
			'admin'     => array( 'dashboard', 'admin_enqueue_scripts' ),
		);
	}

	/**
	 * A form can create its box while the page content renders, after the head printed.
	 *
	 * @dataProvider late_form_screens
	 */
	public function test_head_dependent_with_box_created_after_the_head( $screen, $hook ) {
		// The test bootstrap defines WP_ADMIN; a front screen makes is_admin() false.
		set_current_screen( $screen );
		// Boxes hooked up by other tests register the handle too.
		remove_action( $hook, array( 'CMB2_Hookup', 'register_scripts' ), 8 );
		$this->assertFalse( wp_script_is( 'cmb2-scripts', 'registered' ) );

		do_action( $hook, 'index.php' );
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0' );

		$this->print_head();
		$this->assertFalse( wp_script_is( 'cmb2-dependent', 'done' ) );

		cmb2_get_metabox_form( array(
			'id'           => 'test_cmb2_js_late_form',
			'object_types' => array( 'post' ),
			'fields'       => array(),
		), 1 );

		$this->print_footer();
		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-dependent' );
	}

	/**
	 * A form rendered before the head has added field dependencies that aren't
	 * registered until enqueue().
	 */
	public function test_early_registration_leaves_field_dependencies_to_enqueue() {
		CMB2_JS::add_dependencies( 'not-registered-yet' );
		CMB2_JS::register();
		wp_enqueue_script( 'cmb2-dependent', 'https://example.com/dependent.js', array( 'cmb2-scripts' ), '1.0' );

		$this->print_head();

		wp_register_script( 'not-registered-yet', 'https://example.com/late.js', array(), '1.0' );
		$this->print_footer();
		$this->assertPrintedBefore( 'not-registered-yet', 'cmb2-scripts' );
		$this->assertPrintedBefore( 'cmb2-scripts', 'cmb2-dependent' );
	}

	public function test_enqueue_applies_field_dependencies_to_early_registration() {
		CMB2_Hookup::register_scripts();

		CMB2_JS::add_dependencies( 'jquery-ui-sortable' );
		CMB2_JS::enqueue();

		$script = wp_scripts()->query( 'cmb2-scripts' );
		$this->assertContains( 'jquery-ui-sortable', $script->deps );
		$this->assertTrue( wp_script_is( 'cmb2-scripts', 'enqueued' ) );
	}

	public function test_enqueue_leaves_third_party_registration_alone() {
		wp_register_script( 'cmb2-scripts', 'https://example.com/theirs.js', array( 'their-dep' ), '1.0', true );

		CMB2_Hookup::register_scripts();
		CMB2_JS::add_dependencies( 'jquery-ui-sortable' );
		CMB2_JS::enqueue();

		$script = wp_scripts()->query( 'cmb2-scripts' );
		$this->assertSame( 'https://example.com/theirs.js', $script->src );
		$this->assertSame( array( 'their-dep' ), $script->deps );
	}

	public function test_replacement_registered_after_register_is_left_alone() {
		CMB2_Hookup::register_scripts();

		wp_deregister_script( 'cmb2-scripts' );
		wp_register_script( 'cmb2-scripts', 'https://example.com/theirs.js', array( 'their-dep' ), '1.0' );
		wp_register_script( 'their-dep', 'https://example.com/their-dep.js', array(), '1.0' );
		wp_enqueue_script( 'cmb2-scripts' );

		$this->print_head();

		$this->assertTrue( wp_script_is( 'cmb2-scripts', 'done' ), 'A replacement handle prints where its owner put it.' );

		CMB2_JS::add_dependencies( 'jquery-ui-sortable' );
		CMB2_JS::enqueue();

		$this->assertSame( array( 'their-dep' ), wp_scripts()->query( 'cmb2-scripts' )->deps );
	}

	protected function print_head() {
		ob_start();
		print_head_scripts();
		ob_end_clean();
	}

	protected function print_footer() {
		CMB2_JS::enqueue();
		ob_start();
		wp_scripts()->do_footer_items();
		ob_end_clean();
	}

	protected function assertPrintedBefore( $first, $second ) {
		$done = wp_scripts()->done;
		$this->assertContains( $first, $done );
		$this->assertContains( $second, $done );
		$this->assertLessThan( array_search( $second, $done, true ), array_search( $first, $done, true ), "{$first} must print before {$second}." );
	}
}
