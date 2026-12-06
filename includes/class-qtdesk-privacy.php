<?php
/**
 * Suggested text for the shop's privacy policy.
 *
 * @package QuoteDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a section to Settings > Privacy > Policy Guide.
 */
class Qtdesk_Privacy {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
	}

	/**
	 * Register the suggested text.
	 */
	public static function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Quote requests', 'cartwright-custom-order-quotes-for-woocommerce' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'When you ask for a quote we save your name, email address, phone number, delivery address, your message and the products in your cart as an order in our shop. We use them only to answer your request. They are kept and can be exported or erased like any other order.', 'cartwright-custom-order-quotes-for-woocommerce' ) . '</p>';
		$text .= '<p>' . esc_html__( 'To protect the form against abuse we keep short-lived one-way hashes of your email address and, where available, your network address for up to one hour. It cannot be turned back into the original and is deleted automatically. Nothing is sent to other websites.', 'cartwright-custom-order-quotes-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Cartwright Custom Order Quotes for WooCommerce', 'cartwright-custom-order-quotes-for-woocommerce' ), wp_kses_post( $text ) );
	}
}
