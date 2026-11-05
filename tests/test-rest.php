<?php

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ );
}

defined( 'ABSPATH' ) || exit;

$stored_alt = '';
$filters = array();
$updated_events = array();
$attachment = (object) array(
	'ID'             => 10,
	'post_type'      => 'attachment',
	'post_mime_type' => 'image/jpeg',
);

function absint( $value ) {
	return abs( (int) $value );
}

function wp_strip_all_tags( $value ) {
	$value = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $value );
	return strip_tags( $value );
}

function wp_slash( $value ) {
	return addslashes( $value );
}

function wp_unslash( $value ) {
	return stripslashes( $value );
}

function apply_filters( $hook, $value ) {
	global $filters;
	return isset( $filters[ $hook ] ) ? $filters[ $hook ]( $value ) : $value;
}

function has_filter( $hook ) {
	global $filters;
	return isset( $filters[ $hook ] );
}

function sanitize_text_field( $value ) {
	return strip_tags( $value );
}

function do_action( $hook, ...$args ) {
	global $updated_events;
	$updated_events[] = array( $hook, $args );
}

function get_post( $post_id ) {
	global $attachment;
	return 10 === $post_id ? $attachment : null;
}

function get_post_meta( $post_id, $key, $single ) {
	global $stored_alt;
	unset( $post_id, $key, $single );
	return $stored_alt;
}

function update_post_meta( $post_id, $key, $value ) {
	global $stored_alt;
	unset( $post_id, $key );
	$stored_alt = wp_unslash( $value );
	return true;
}

function __( $message, $domain ) {
	unset( $domain );
	return $message;
}

function rest_ensure_response( $value ) {
	return $value;
}

class WP_Error {
	public $code;
	public $data;

	public function __construct( $code, $message, $data ) {
		unset( $message );
		$this->code = $code;
		$this->data = $data;
	}
}

class Mock_Request {
	private $params;

	public function __construct( $params ) {
		$this->params = $params;
	}

	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}
}

class Bulk_Alt_Text_Editor {
	public static $invalidations = 0;

	public static function invalidate_image_counts() {
		++self::$invalidations;
	}
}

function assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, $message . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

require dirname( __DIR__ ) . '/includes/class-alt-text-rest.php';

$controller = new Bulk_Alt_Text_Editor_REST();
$cases = array(
	'C:\\pfad\\datei'                         => 'C:\\pfad\\datei',
	'He said "yes" and it\'s right'            => 'He said "yes" and it\'s right',
	'ends\\'                                   => 'ends\\',
	'5 < 10 Prozent'                            => '5 < 10 Prozent',
	'<script>alert(1)</script>Sauber'           => 'Sauber',
);

foreach ( $cases as $input => $expected ) {
	$stored_alt = '';
	$response = $controller->update_alt_text( new Mock_Request( array( 'id' => 10, 'alt_text' => $input ) ) );
	assert_same( true, $response['success'], 'REST success for ' . $input );
	assert_same( $expected, $stored_alt, 'Stored value for ' . $input );
	assert_same( $expected, $response['alt_text'], 'Response value for ' . $input );
}

assert_same( array( 'bulk_alt_text_editor_alt_text_updated', array( 10, 'Sauber', '' ) ), $updated_events[4], 'Successful update event' );
$filters['bulk_alt_text_editor_rest_sanitize_alt_text'] = function ( $value ) {
	return '<b>' . $value . '</b>';
};
assert_same( 'Text', $controller->sanitize_alt_text( 'Text' ), 'Filtered alt text sanitized again' );
$filters['bulk_alt_text_editor_rest_sanitize_alt_text'] = function () {
	return array( 'invalid' );
};
assert_same( 'Text', $controller->sanitize_alt_text( 'Text' ), 'Invalid filter result falls back' );

$attachment->post_mime_type = 'application/pdf';
$response = $controller->update_alt_text( new Mock_Request( array( 'id' => 10, 'alt_text' => 'PDF' ) ) );
assert_same( 'bulk_alt_text_editor_invalid_attachment', $response->code, 'Non-image rejection' );
assert_same( 5, Bulk_Alt_Text_Editor::$invalidations, 'Counter invalidations' );

echo "REST tests passed: 5 value cases, MIME fallback accepted\n";
