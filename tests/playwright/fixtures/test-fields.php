<?php
/*
Plugin Name: CMB2 Integration Tests Fields
Plugin Author: CMB2
Description: Configures test fields for CMB2's internal integration tests.
*/

// Disable Gutenberg block editor for E2E tests — CMB2 metaboxes render
// reliably in the classic editor without complex panel/scroll handling.
add_filter( 'use_block_editor_for_post', '__return_false' );

// Test-only: CMB2's own strings in Brazilian Portuguese when the cmb2_e2e_locale=pt_BR
// cookie is set (core strings stay English). load_plugin_textdomain() only registers a
// path on current WordPress, so load the bundled .mo explicitly.
add_action( 'cmb2_init', function () {
	if ( isset( $_COOKIE['cmb2_e2e_locale'] ) && 'pt_BR' === $_COOKIE['cmb2_e2e_locale'] ) {
		load_textdomain( 'cmb2', cmb2_dir( 'languages/cmb2-pt_BR.mo' ) );
	}
}, 1 );

// DRY up the creation of the fields with some type-derived defaults, which can be overridden.
class CMB2_Integration_Box {
	protected $box;
	protected $hook;

	public function __construct($args = []) {
		$this->hook = 'cmb2_integration_tests_handle_box_' . md5(wp_generate_password());
		add_action('cmb2_admin_init', function () use ($args) {
			$this->box = new_cmb2_box($args);
			do_action($this->hook, $this->box);
		});
	}

	public function addField($type, $args = []) {
		$args = array_merge([
			'type' => $type,
			'id' => 'cmb2_integration_tests_field_' . $type,
			'name' => $type,
			'desc' => $type . ' Description',
		], $args);

		add_action($this->hook, function($box) use ($args) {
			$box->add_field($args);
		});
	}
}

add_action('plugins_loaded', function () {
	$prefix = 'cmb2_integration_tests_';

	$closed = new CMB2_Integration_Box([
		'id'            => $prefix . 'default_closed',
		'title'         => 'Default Closed',
		'object_types'  => [ 'post' ],
		'closed' => true,
	]);
	$closed->addField('text');

	$group = new CMB2_Integration_Box([
		'id'            => $prefix . 'group_repeatable',
		'title'         => 'Group Repeatable',
		'object_types'  => [ 'post' ],
	]);
	$group->addField('group', [
		'repeatable' => true,
		'fields' => [
			[ 'id' => 'first', 'name' => 'First', 'type' => 'text', 'repeatable' => true, 'default' => 'DEF-A' ],
			[ 'id' => 'second', 'name' => 'Second', 'type' => 'text', 'repeatable' => true ],
		],
	]);
	$group->addField('text', [
		'id'         => 'top_repeat',
		'name'       => 'Top Repeat',
		'repeatable' => true,
		'default'    => 'TOP-DEF',
	]);

	// Pages only, so the post screen the visual snapshots cover stays unchanged.
	$group_wysiwyg = new CMB2_Integration_Box([
		'id'            => $prefix . 'group_wysiwyg',
		'title'         => 'Group Wysiwyg',
		'object_types'  => [ 'page' ],
	]);
	$group_wysiwyg->addField('group', [
		'id'     => 'group_wysiwyg',
		'fields' => [
			[ 'id' => 'txt', 'name' => 'Text', 'type' => 'wysiwyg', 'options' => [ 'tinymce' => false ] ],
		],
	]);

	// Pages only, so the post screen the visual snapshots cover stays unchanged. Registered on
	// cmb2_init (not cmb2_admin_init) so the CMB2 REST API sees it too.
	add_action( 'cmb2_init', function () use ( $prefix ) {
		$box = new_cmb2_box( [
			'id'           => $prefix . 'date_formats',
			'title'        => 'Date Formats',
			'object_types' => [ 'page' ],
			'show_in_rest' => WP_REST_Server::ALLMETHODS,
		] );
		$day_first = [ 'date_format' => 'd/m/Y', 'time_format' => 'H:i' ];
		$box->add_field( [ 'id' => 'dmy_text_date', 'name' => 'Day-first date', 'type' => 'text_date', 'date_format' => 'd/m/Y', 'column' => true ] );
		$box->add_field( [ 'id' => 'dmy_date_timestamp', 'name' => 'Day-first date timestamp', 'type' => 'text_date_timestamp', 'date_format' => 'd/m/Y' ] );
		$box->add_field( [ 'id' => 'dmy_datetime', 'name' => 'Day-first date and time', 'type' => 'text_datetime_timestamp' ] + $day_first );
		$box->add_field( [ 'id' => 'dmy_datetime_tz', 'name' => 'Day-first date, time and zone', 'type' => 'text_datetime_timestamp_timezone' ] + $day_first );
		$box->add_field( [ 'id' => 'us_text_date', 'name' => 'US date', 'type' => 'text_date' ] );
		$box->add_field( [ 'id' => 'us_date_timestamp', 'name' => 'US date timestamp', 'type' => 'text_date_timestamp' ] );
		$box->add_field( [ 'id' => 'us_datetime', 'name' => 'US date and time', 'type' => 'text_datetime_timestamp' ] );
		$box->add_field( [ 'id' => 'named_month_date', 'name' => 'Month-name date', 'type' => 'text_date_timestamp', 'date_format' => 'F j, Y' ] );
	} );
});
