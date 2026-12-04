<?php
/**
 * Customer email: request received (HTML). Fixed text only: nothing the customer typed is repeated.
 *
 * @package QuoteDesk
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
?>
<p><?php esc_html_e( 'Hello,', 'cartwright-custom-order-quotes-for-woocommerce' ); ?></p>
<p><?php esc_html_e( 'We received your request for a quote on these products:', 'cartwright-custom-order-quotes-for-woocommerce' ); ?></p>
<ul>
	<?php foreach ( $order->get_items() as $qtdesk_item ) : ?>
		<li><?php echo esc_html( $qtdesk_item->get_name() . ' × ' . $qtdesk_item->get_quantity() ); ?></li>
	<?php endforeach; ?>
</ul>
<p><?php esc_html_e( 'We will check it and send you the quote, with delivery and tax, as soon as we can.', 'cartwright-custom-order-quotes-for-woocommerce' ); ?></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
