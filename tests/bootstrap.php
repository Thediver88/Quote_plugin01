<?php
/**
 * Unit-test bootstrap. Loads pure PHP classes with minimal WordPress stand-ins.
 *
 * @package QuoteDesk
 */

define( 'ABSPATH', __DIR__ . '/' );

// Minimal stand-ins so the classes can be tested without WordPress or WooCommerce.
$GLOBALS['qtdesk_options'] = array();
$GLOBALS['qtdesk_filters'] = array();

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['qtdesk_options'] ) ? $GLOBALS['qtdesk_options'][ $name ] : $default;
}
function __( $text ) {
	return $text;
}
function _x( $text ) {
	return $text;
}
function apply_filters( $hook, $value ) {
	return isset( $GLOBALS['qtdesk_filters'][ $hook ] ) ? call_user_func( $GLOBALS['qtdesk_filters'][ $hook ], $value ) : $value;
}
function _n_noop( $single, $plural ) {
	return array( $single, $plural );
}
function absint( $n ) {
	return abs( (int) $n );
}
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( $text ) );
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/\s+/', ' ', strip_tags( $text ) ) );
}
function sanitize_textarea_field( $text ) {
	return trim( strip_tags( $text ) );
}
function sanitize_email( $email ) {
	return preg_replace( '/[^a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~@-]/', '', $email );
}
function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
}

require_once dirname( __DIR__ ) . '/includes/class-qtdesk-settings.php';
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
class WC_Order { // phpcs:ignore -- Stand-in so the type checks in Qtdesk_Quote can load.
	/**
	 * Meta stand-in.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public function get_meta( $key ) { // phpcs:ignore
		return '';
	}
}
require_once dirname( __DIR__ ) . '/includes/class-qtdesk-quote.php';
require_once dirname( __DIR__ ) . '/includes/class-qtdesk-sweep.php';
require_once dirname( __DIR__ ) . '/includes/class-qtdesk-limits.php';
require_once dirname( __DIR__ ) . '/includes/class-qtdesk-request.php';
require_once dirname( __DIR__ ) . '/includes/class-qtdesk-status.php';
