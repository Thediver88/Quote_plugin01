<?php
/**
 * Admin email: new quote request (plain text).
 *
 * @package QuoteDesk
 * @var WC_Order $order
 * @var bool     $overflow
 * @var string   $email_heading
 * @var string   $additional_content
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
if ( $overflow ) {
	echo esc_html__( 'More requests are arriving than your hourly limit allows. They are saved as quote requests but customers get no confirmation email. You get this notice at most once an hour.', 'cartwright-custom-order-quotes-for-woocommerce' ) . "\n\n";
}
/* translators: 1: order number, 2: customer name. */
echo esc_html( sprintf( __( 'Quote request #%1$s from %2$s.', 'cartwright-custom-order-quotes-for-woocommerce' ), $order->get_order_number(), trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ) ) . "\n\n";
foreach ( $order->get_items() as $qtdesk_item ) {
	echo esc_html( '- ' . $qtdesk_item->get_name() . ' x ' . $qtdesk_item->get_quantity() ) . "\n";
}
echo "\n" . esc_html( $order->get_billing_email() ) . "\n";
if ( $order->get_customer_note() ) {
	echo "\n" . esc_html__( 'Message:', 'cartwright-custom-order-quotes-for-woocommerce' ) . ' ' . esc_html( $order->get_customer_note() ) . "\n";
}
echo "\n" . esc_url_raw( $order->get_edit_order_url() ) . "\n";
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
echo "\n" . wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
