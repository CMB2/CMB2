<?php
/**
 * CMB2_Types tests
 *
 * @package   Tests_CMB2
 * @author    CMB2 team
 * @license   GPL-2.0+
 * @link      https://cmb2.io
 */

require_once( 'test-cmb-types-base.php' );

class Test_CMB2_Types_Display extends Test_CMB2_Types_Base {

	/**
	 * Set up the test fixture
	 */
	public function set_up() {
		parent::set_up();
	}

	public function tear_down() {
		parent::tear_down();
	}

	// public function test_repeatable_field() {}

	public function test_text() {
		$this->assertDisplayFieldMatches( 'text', __FUNCTION__ );
	}

	public function test_hidden() {
		$this->assertDisplayFieldMatches( 'hidden', __FUNCTION__ );
	}

	public function test_text_small() {
		$this->assertDisplayFieldMatches( 'text_small', __FUNCTION__ );
	}

	public function test_text_medium() {
		$this->assertDisplayFieldMatches( 'text_medium', __FUNCTION__ );
	}

	public function test_text_email() {
		$this->assertDisplayFieldMatches( 'text_email', __FUNCTION__ );
	}

	public function test_text_url() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'text_url', $value, '<a href="http://' . $value . '" rel="nofollow">http://' . $value . '</a>' );
	}

	public function test_text_money() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'text_money', $value, '$' . $value );
	}

	public function test_text_money_escapes_stored_value() {
		$value = '<strong>stored value</strong>';
		update_post_meta( $this->post_id, $this->text_type_field['id'], $value );

		$output = $this->capture_render( array( $this->get_field_object( 'text_money' ), 'render_column' ) );

		$this->assertStringContainsString( '$&lt;strong&gt;stored value&lt;/strong&gt;', $output );
		$this->assertStringNotContainsString( '<strong>', $output );
	}

	public function test_textarea() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'textarea_small', $value, '<p>' . $value . '</p>' );
	}

	public function test_textarea_small() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'textarea_small', $value, '<p>' . $value . '</p>' );
	}

	public function test_textarea_code() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'textarea_code', $value, '<pre class="cmb2-code">' . $value . '</pre>' );
	}

	public function test_textarea_code_escapes_stored_value() {
		$payload = '</xmp><b>x</b> &amp; &nbsp; &#039;';
		update_post_meta( $this->post_id, $this->text_type_field['id'], $payload );

		$output = $this->capture_render( array( $this->get_field_object( 'textarea_code' ), 'render_column' ) );

		$this->assertStringContainsString( '<pre class="cmb2-code">&lt;/xmp&gt;&lt;b&gt;x&lt;/b&gt; &amp;amp; &amp;nbsp; &amp;#039;</pre>', $output );
		$this->assertStringNotContainsString( '</xmp><b>x</b>', $output );
		$this->assertStringNotContainsString( '<xmp class="cmb2-code">', $output );
		$this->assertSame( $payload, html_entity_decode( $this->get_textarea_code_column_contents( $output ), ENT_QUOTES, 'UTF-8' ) );
	}

	public function test_textarea_code_display_substitutes_invalid_utf8() {
		$display        = CMB2_Field_Display::get( $this->get_field_object( 'textarea_code' ) );
		$display->value = "before\xC3\x28after";

		$output = $this->capture_render( array( $display, 'display' ) );

		$this->assertSame( "before\xEF\xBF\xBD(after", html_entity_decode( $this->get_textarea_code_column_contents( $output ), ENT_QUOTES, 'UTF-8' ) );
	}

	public function test_default_text_display_escapes_stored_value() {
		$value = '<strong>stored value</strong>';
		update_post_meta( $this->post_id, $this->text_type_field['id'], $value );

		$output = $this->capture_render( array( $this->get_field_object( 'text' ), 'render_column' ) );

		$this->assertStringContainsString( '&lt;strong&gt;stored value&lt;/strong&gt;', $output );
		$this->assertStringNotContainsString( '<strong>', $output );
	}

	private function get_textarea_code_column_contents( $output ) {
		preg_match( '/<pre class="cmb2-code">(.*?)<\/pre>/s', $output, $matches );
		return isset( $matches[1] ) ? $matches[1] : '';
	}

	public function test_wysiwyg() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'textarea_small', $value, '<p>' . $value . '</p>' );
	}

	public function test_text_date() {
		$value = time();
		$this->assertDisplayFieldMatches( 'text_date', $value, date( 'm/d/Y', $value ) );
	}

	/**
	 * A stored day-first text_date string is displayed as saved.
	 */
	public function test_text_date_day_first_string_display() {
		update_post_meta( $this->post_id, $this->text_type_field['id'], '25/12/2026' );

		$field = $this->get_field_object( array(
			'type'        => 'text_date',
			'date_format' => 'd/m/Y',
		) );

		$this->assertHTMLstringsAreEqual(
			'<div class="cmb-column cmb-type-text-date cmb2-id-field-test-field" data-fieldtype="text_date">25/12/2026</div>',
			$this->capture_render( array( $field, 'render_column' ) )
		);

		delete_post_meta( $this->post_id, $this->text_type_field['id'] );
	}

	public function test_text_date_timestamp() {
		$value = time();
		$this->assertDisplayFieldMatches( 'text_date_timestamp', $value, date( 'm/d/Y', $value ) );
	}

	public function test_text_time() {
		$value = time();
		$this->assertDisplayFieldMatches( 'text_time', $value, date( 'h:i A', $value ) );
	}

	public function test_text_datetime_timestamp() {
		$value = time();
		$this->assertDisplayFieldMatches( 'text_datetime_timestamp', $value, date( 'm/d/Y', $value ) );
	}

	public function test_text_datetime_timestamp_timezone() {
		if ( version_compare( phpversion(), '5.3', '<' ) ) {
			$this->assertTrue( true );
			return;
		}

		$test_value = new DateTime();
		$tz = new DateTimeZone( 'America/New_York' );
		$test_value->setTimezone( $tz );
		$test_value->setTime( $test_value->format( 'H' ), $test_value->format( 'i' ), '00' );

		$time = $test_value->getTimestamp();
		$expected = json_encode( $test_value );

		$object = $this->get_field_object( 'text_datetime_timestamp_timezone' );
		$sanitizer_args = array(
			'date' => date( 'm/d/Y', $time ),
			'time' => date( 'h:i A', $time ),
			'timezone' => $tz->getName(),
		);

		$sanitizer = new CMB2_Sanitize( $object, $sanitizer_args );

		$saved_value = $sanitizer->text_datetime_timestamp_timezone();

		$this->assertSame( $expected, $saved_value );

		$expected = $test_value->format( 'm/d/Y h:i A' ) . ', ' . $tz->getName();
		$this->assertDisplayFieldMatches(
			'text_datetime_timestamp_timezone',
			$saved_value,
			$expected
		);
	}

	public function test_select_timezone() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'select_timezone', $value );
	}

	public function test_colorpicker() {
		$value = __FUNCTION__;
		$this->assertDisplayFieldMatches( 'colorpicker', $value, '<span class="cmb2-colorpicker-swatch"><span style="background-color:' . $value . '"></span> ' . $value . '</span>' );
	}

	public function test_title() {
		$this->assertDisplayFieldMatches( 'title', '' );
	}

	public function test_select() {
		$this->assertOptionDisplayFieldMatches( 'select', 'two' );
	}

	public function test_taxonomy_select() {
		$this->text_type_field['taxonomy'] = 'category';
		$this->assertDisplayFieldMatches( 'taxonomy_select', '', '<a href="">test_category</a>' );
	}

	public function test_radio() {
		$this->assertOptionDisplayFieldMatches( 'radio', 'two' );
	}

	public function test_radio_inline() {
		$this->assertOptionDisplayFieldMatches( 'radio_inline', 'two', false, '<div class="cmb-column cmb-type-radio-inline cmb2-id-options-test-field cmb-inline" data-fieldtype="radio_inline">Two</div>' );
	}

	public function test_multicheck() {
		$this->assertOptionDisplayFieldMatches( 'multicheck', array( 'one', 'two' ), 'One, Two' );
	}

	public function test_multicheck_inline() {
		$this->assertOptionDisplayFieldMatches( 'multicheck_inline', array( 'one', 'two' ), true, '<div class="cmb-column cmb-type-multicheck-inline cmb2-id-options-test-field cmb-inline" data-fieldtype="multicheck_inline">One, Two</div>' );
	}

	public function test_checkbox() {
		$value = 'on';
		$this->assertDisplayFieldMatches( 'checkbox', $value );
	}

	public function test_taxonomy_radio() {
		$this->text_type_field['taxonomy'] = 'category';
		$this->assertDisplayFieldMatches( 'taxonomy_radio', '', '<a href="">test_category</a>' );
	}

	public function test_taxonomy_radio_inline() {
		$this->text_type_field['taxonomy'] = 'category';
		$this->assertDisplayFieldMatches( 'taxonomy_radio_inline', '', true, '<div class="cmb-column cmb-type-taxonomy-radio-inline cmb2-id-field-test-field cmb-inline" data-fieldtype="taxonomy_radio_inline"><a href="">test_category</a></div>' );
	}

	public function test_taxonomy_multicheck() {
		$this->text_type_field['taxonomy'] = 'category';
		$this->assertDisplayFieldMatches( 'taxonomy_multicheck', '', '<div class="cmb2-taxonomy-terms-category"><a href="">test_category</a></div>' );
	}

	public function test_taxonomy_multicheck_inline() {
		$this->text_type_field['taxonomy'] = 'category';
		$this->assertDisplayFieldMatches( 'taxonomy_multicheck_inline', '', true, '<div class="cmb-column cmb-type-taxonomy-multicheck-inline cmb2-id-field-test-field cmb-inline" data-fieldtype="taxonomy_multicheck_inline"><div class="cmb2-taxonomy-terms-category"><a href="">test_category</a></div></div>' );
	}

	/**
	 * @group cmb2-ajax-embed
	 */
	public function test_oembed() {
		$vid = 'EOfy5LDpEHo';
		$args = array(
			'src'       => 'http://www.youtube.com/embed/' . $vid . '?feature=oembed',
			'url'       => 'https://www.youtube.com/watch?v=' . $vid,
			'field_id'  => 'field_test_field',
			'object_id' => $this->post_id,
		);

		update_post_meta( $this->post_id, $this->text_type_field['id'], $args['url'] );

		$result_verifiers = array(
			'connected' => array(
				'<div class="cmb-column cmb-type-oembed cmb2-id-field-test-field" data-fieldtype="oembed"><div class="cmb2-oembed"><iframe ',
				'src="www.youtube.com/embed/' . $vid . '?feature=oembed"',
				'</iframe></div></div>',
			),
			'no_connection' => array(
				'<div class="cmb-column cmb-type-oembed cmb2-id-field-test-field" data-fieldtype="oembed"><p class="ui-state-error-text">' . sprintf( esc_html__( 'No oEmbed Results Found for %1$s. View more info at %2$s.', 'cmb2' ), '<a href="www.youtube.com/watch?v=' . $vid . '">www.youtube.com/watch?v=' . $vid . '</a>', '<a href="codex.wordpress.org/Embeds" target="_blank">codex.wordpress.org/Embeds</a>' ) . '</p></div>',
			),
		);

		$cb = array( $this->get_field_object( 'oembed' ), 'render_column' );
		$actual_field = $this->capture_render( $cb );

		$this->assertVerifiersMatch( $result_verifiers, $actual_field );

		delete_post_meta( $this->post_id, $this->text_type_field['id'] );
	}

	public function test_file_list() {
		$images = get_attached_media( 'image', $this->post_id );
		$attach_1_url = get_permalink( $this->attachment_id );
		$attach_2_url = get_permalink( $this->attachment_id2 );

		$this->assertDisplayFieldMatches(
			'file_list',
			array(
				$this->attachment_id => $attach_1_url,
				$this->attachment_id2 => $attach_2_url,
			),
			'<ul class="cmb2-display-file-list"><li><div class="file-status"><span>File: <strong><a href="' . $attach_1_url . '">' . CMB2_Utils::get_file_name_from_path( $attach_1_url ) . '</a></strong></span></div></li><li><div class="file-status"><span>File: <strong><a href="' . $attach_2_url . '">' . CMB2_Utils::get_file_name_from_path( $attach_2_url ) . '</a></strong></span></div></li></ul>'
		);
	}

	public function test_file_list_skips_non_scalar_values() {
		$attach_1_url = get_permalink( $this->attachment_id );

		$this->assertDisplayFieldMatches(
			'file_list',
			array(
				$this->attachment_id  => $attach_1_url,
				$this->attachment_id2 => array( 'unexpected' ),
			),
			'<ul class="cmb2-display-file-list"><li><div class="file-status"><span>File: <strong><a href="' . $attach_1_url . '">' . CMB2_Utils::get_file_name_from_path( $attach_1_url ) . '</a></strong></span></div></li></ul>'
		);
	}

	public function test_file() {
		$images = get_attached_media( 'image', $this->post_id );
		$attach_1_url = get_permalink( $this->attachment_id );

		$field_id = $this->text_type_field['id'];
		update_post_meta( $this->post_id, $field_id . '_id', $this->attachment_id );

		$this->assertDisplayFieldMatches(
			'file',
			$attach_1_url,
			'<div class="file-status"><span>File: <strong><a href="' . $attach_1_url . '">' . CMB2_Utils::get_file_name_from_path( $attach_1_url ) . '</a></strong></span></div>'
		);
	}

	protected function assertOptionDisplayFieldMatches( $type, $value, $value_display = false, $string = false ) {
		$args = $this->options_test['fields'][0];
		$field_id = $args['id'];
		update_post_meta( $this->post_id, $field_id, $value );

		$value_display = $value_display ? $value_display : $args['options'][ $value ];
		$args['type'] = $type;

		$args['column'] = true;

		$field = new CMB2_Field( array(
			'field_args' => $args,
			'object_id' => $this->post_id,
		) );

		$string = $string ? $string : '<div class="cmb-column cmb-type-' . str_replace( '_', '-', $type ) . ' cmb2-id-' . str_replace( '_', '-', $field_id ) . '" data-fieldtype="' . $type . '">' . $value_display . '</div>';

		$this->assertHTMLstringsAreEqual(
			$string,
			$this->capture_render( array( $field, 'render_column' ) )
		);

	}
	protected function assertDisplayFieldMatches( $type, $value, $value_display = false, $string = false ) {
		$field_id = $this->text_type_field['id'];
		if ( false !== $value ) {
			update_post_meta( $this->post_id, $field_id, $value );
		}

		$value_display = $value_display ? $value_display : $value;
		$string = $string ? $string : '<div class="cmb-column cmb-type-' . str_replace( '_', '-', $type ) . ' cmb2-id-' . str_replace( '_', '-', $field_id ) . '" data-fieldtype="' . $type . '">' . $value_display . '</div>';

		$this->assertHTMLstringsAreEqual(
			$string,
			$this->capture_render( array( $this->get_field_object( $type ), 'render_column' ) )
		);
	}

	protected function get_field_object( $type = '' ) {
		$args = $this->text_type_field;

		if ( $type ) {
			if ( is_string( $type ) ) {
				$args['type'] = $type;
			} elseif ( is_array( $type ) ) {
				$args = wp_parse_args( $type, $args );
			}
		}

		$args['column'] = true;

		return new CMB2_Field( array(
			'field_args' => $args,
			'object_id' => $this->post_id,
		) );
	}
}
