<?php
/**
 * Admin email: new quote request (HTML).
 *
 * @package QuoteDesk
 * @var WC_Order $order
 * @var bool     $overflow
 * @var string   $email_heading
 * @var string   $additional_content
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
?>
<?php if ( $overflow ) : ?>
	<p><?php esc_html_e( 'More requests are arriving than your hourly limit allows. They are saved as quote requests but customers get no confirmation email. You get this notice at most once an hour.', 'cartwright-custom-order-quotes-for-woocommerce' ); ?></p>
<?php endif; ?>
<p>
	<?php
	printf(
		/* translators: 1: order number, 2: customer name. */
		esc_html__( 'Quote request #%1$s from %2$s.', 'cartwright-custom-order-quotes-for-woocommerce' ),
		esc_html( $order->get_order_number() ),
		esc_html( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) )
	);
	?>
</p>
<ul>
	<?php foreach ( $order->get_items() as $qtdesk_item ) : ?>
		<li><?php echo esc_html( $qtdesk_item->get_name() . ' × ' . $qtdesk_item->get_quantity() ); ?></li>
	<?php endforeach; ?>
</ul>
<p><?php echo esc_html( $order->get_billing_email() ); ?></p>
<?php if ( $order->get_customer_note() ) : ?>
	<p><strong><?php esc_html_e( 'Message:', 'cartwright-custom-order-quotes-for-woocommerce' ); ?></strong> <?php echo wp_kses_post( nl2br( esc_html( $order->get_customer_note() ) ) ); ?></p>
<?php endif; ?>
<p><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Open the request, set your prices and send the quote', 'cartwright-custom-order-quotes-for-woocommerce' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
