<?php

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ );
}

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

$object_cache = array( 'options' => array( 'notoptions' => array() ) );
$options_db   = array();
$external_cache = false;

function absint( $value ) {
	return abs( (int) $value );
}

function wp_using_ext_object_cache() {
	global $external_cache;
	return $external_cache;
}

function wp_cache_get( $key, $group = '' ) {
	global $object_cache;
	return isset( $object_cache[ $group ][ $key ] ) ? $object_cache[ $group ][ $key ] : false;
}

function wp_cache_set( $key, $value, $group = '' ) {
	global $object_cache;
	$object_cache[ $group ][ $key ] = $value;
	return true;
}

function wp_cache_get_multiple( $keys, $group = '' ) {
	$values = array();
	foreach ( $keys as $key ) {
		$values[ $key ] = wp_cache_get( $key, $group );
	}
	return $values;
}

function wp_cache_set_multiple( $values, $group = '', $expire = 0 ) {
	unset( $expire );
	foreach ( $values as $key => $value ) {
		wp_cache_set( $key, $value, $group );
	}
	return array_fill_keys( array_keys( $values ), true );
}

function wp_prime_option_caches( $names ) {
	global $wpdb, $object_cache, $options_db;
	$missing = array();
	foreach ( $names as $name ) {
		if ( ! array_key_exists( $name, $object_cache['options'] ) ) {
			$missing[] = $name;
		}
	}
	if ( empty( $missing ) ) {
		return;
	}
	++$wpdb->query_count;
	foreach ( $missing as $name ) {
		if ( array_key_exists( $name, $options_db ) ) {
			$object_cache['options'][ $name ] = $options_db[ $name ];
		} else {
			$object_cache['options']['notoptions'][ $name ] = true;
		}
	}
}

function get_option( $name, $default = false ) {
	global $object_cache;
	if ( isset( $object_cache['options']['notoptions'][ $name ] ) ) {
		return $default;
	}
	return array_key_exists( $name, $object_cache['options'] ) ? $object_cache['options'][ $name ] : $default;
}

function delete_transient( $key ) {
	global $options_db, $object_cache;
	unset(
		$options_db[ '_transient_' . $key ],
		$options_db[ '_transient_timeout_' . $key ],
		$object_cache['options'][ '_transient_' . $key ],
		$object_cache['options'][ '_transient_timeout_' . $key ]
	);
	return true;
}

function wp_is_post_revision( $post_id ) {
	unset( $post_id );
	return false;
}

function wp_is_post_autosave( $post_id ) {
	unset( $post_id );
	return false;
}

class WP_Post {
	public $post_content = '';
	public $post_type = 'post';
}

class Mock_WPDB {
	public $posts = 'wp_posts';
	public $options = 'wp_options';
	public $query_count = 0;
	public $prepared_args = array();
	public $contents = array();

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->prepared_args = $args;
		return $query;
	}

	public function get_col( $query ) {
		unset( $query );
		++$this->query_count;
		return $this->contents;
	}

	public function query( $query ) {
		global $options_db;
		unset( $query );
		++$this->query_count;
		foreach ( array_chunk( $this->prepared_args, 3 ) as $row ) {
			$options_db[ $row[0] ] = $row[1];
		}
		return count( $this->prepared_args ) / 3;
	}
}

function assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, $message . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

$wpdb = new Mock_WPDB();
$wpdb->contents = array(
	'<img class="wp-image-1 wp-image-2"><span class="wp-image-1"></span>',
	'<img class="wp-image-2"><img class="wp-image-50">',
	'<img class="wp-image-500">',
);

require dirname( __DIR__ ) . '/includes/class-usage-lookup.php';

$ids = range( 1, 50 );
$lookup = new Bulk_Alt_Text_Editor_Usage_Lookup( 12 * HOUR_IN_SECONDS );
$lookup->preload_usage_counts( $ids );

assert_same( 3, $wpdb->query_count, 'Cold cache query count' );
assert_same( 1, $lookup->get_usage_count( 1 ), 'Image 1 count' );
assert_same( 2, $lookup->get_usage_count( 2 ), 'Image 2 count' );
assert_same( 0, $lookup->get_usage_count( 3 ), 'Image 3 count' );
assert_same( 1, $lookup->get_usage_count( 50 ), 'Image 50 count' );
assert_same( 3, $wpdb->query_count, 'In-memory lookup query count' );

$object_cache = array( 'options' => array( 'notoptions' => array() ) );
$wpdb->query_count = 0;
$lookup = new Bulk_Alt_Text_Editor_Usage_Lookup( 12 * HOUR_IN_SECONDS );
$lookup->preload_usage_counts( $ids );

assert_same( 1, $wpdb->query_count, 'Warm cache query count' );
assert_same( 2, $lookup->get_usage_count( 2 ), 'Warm image 2 count' );

$external_cache = true;
$object_cache = array( 'options' => array( 'notoptions' => array() ), 'transient' => array() );
$wpdb->query_count = 0;
$lookup = new Bulk_Alt_Text_Editor_Usage_Lookup( 12 * HOUR_IN_SECONDS );
$lookup->preload_usage_counts( $ids );
assert_same( 1, $wpdb->query_count, 'External cache cold query count' );

$wpdb->query_count = 0;
$lookup = new Bulk_Alt_Text_Editor_Usage_Lookup( 12 * HOUR_IN_SECONDS );
$lookup->preload_usage_counts( $ids );
assert_same( 0, $wpdb->query_count, 'External cache warm query count' );
assert_same( 1, $lookup->get_usage_count( 50 ), 'External cache image 50 count' );

echo "Usage tests passed: options cold=3 warm=1, external cold=1 warm=0\n";
