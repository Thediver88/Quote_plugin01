<?php
/**
 * Customer email: request received (plain text). Fixed text only.
 *
 * @package QuoteDesk
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
echo esc_html__( 'Hello,', 'cartwright-custom-order-quotes-for-woocommerce' ) . "\n\n";
echo esc_html__( 'We received your request for a quote on these products:', 'cartwright-custom-order-quotes-for-woocommerce' ) . "\n\n";
foreach ( $order->get_items() as $qtdesk_item ) {
	echo esc_html( '- ' . $qtdesk_item->get_name() . ' x ' . $qtdesk_item->get_quantity() ) . "\n";
}
echo "\n" . esc_html__( 'We will check it and send you the quote, with delivery and tax, as soon as we can.', 'cartwright-custom-order-quotes-for-woocommerce' ) . "\n";
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
echo "\n" . wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
