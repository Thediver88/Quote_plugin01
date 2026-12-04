<?php
/**
 * Sending a quote: the order action, the expiry date and the payment guard.
 *
 * @package QuoteDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * A quote is a normal order. "Send quote" recalculates it, makes it payable and emails the pay link.
 */
class Qtdesk_Quote {

	const ACTION       = 'qtdesk_send_quote';
	const META_EXPIRES = '_qtdesk_expires';

	/**
	 * Hook into WooCommerce.
	 */
	public static function init() {
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'add_action' ), 10, 2 );
		add_action( 'woocommerce_order_action_' . self::ACTION, array( __CLASS__, 'send' ) );
		add_filter( 'woocommerce_order_needs_payment', array( __CLASS__, 'needs_payment' ), 10, 2 );
		add_action( 'before_woocommerce_pay', array( __CLASS__, 'expired_notice' ) );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'email_expiry_line' ), 10, 4 );
	}

	/**
	 * The expiry time for a quote sent now: the very end of the last valid day in the shop's time zone,
	 * so the date shown to the customer is the last day they can still pay.
	 *
	 * @param int               $now  Current time (Unix).
	 * @param int               $days Days the quote stays valid.
	 * @param DateTimeZone|null $zone Shop time zone (UTC when omitted).
	 * @return int
	 */
	public static function expiry_from( $now, $days, $zone = null ) {
		$date = new DateTime( '@' . (int) $now );
		$date->setTimezone( $zone ? $zone : new DateTimeZone( 'UTC' ) );
		$date->modify( '+' . max( 1, (int) $days ) . ' days' );
		$date->setTime( 23, 59, 59 );
		return $date->getTimestamp();
	}

	/**
	 * Whether an expiry time has passed. No expiry stored means not expired.
	 *
	 * @param int $expires Stored expiry (Unix), 0 if none.
	 * @param int $now     Current time (Unix).
	 * @return bool
	 */
	public static function is_expired( $expires, $now ) {
		return (int) $expires > 0 && (int) $now > (int) $expires;
	}

	/**
	 * Whether an order came from the request form.
	 *
	 * @param mixed $order Order or anything else.
	 * @return bool
	 */
	public static function is_quote( $order ) {
		return $order instanceof WC_Order && 'yes' === $order->get_meta( '_qtdesk_quote' );
	}

	/**
	 * Stored expiry of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	public static function expires( $order ) {
		return (int) $order->get_meta( self::META_EXPIRES );
	}

	/**
	 * Offer "Send quote" on requested quotes and on quotes already sent (to send them again).
	 *
	 * @param array $actions Order actions.
	 * @param mixed $order   Order (passed by recent WooCommerce versions).
	 * @return array
	 */
	public static function add_action( $actions, $order = null ) {
		global $theorder;
		$order = $order instanceof WC_Order ? $order : $theorder;
		if ( self::is_quote( $order ) && in_array( $order->get_status(), array( Qtdesk_Status::SLUG, 'pending' ), true ) ) {
			$actions[ self::ACTION ] = __( 'Send quote to customer', 'cartwright-custom-order-quotes-for-woocommerce' );
		}
		return $actions;
	}

	/**
	 * Recalculate, make payable, store the expiry and email the pay link.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function send( $order ) {
		if ( ! self::is_quote( $order ) || ! in_array( $order->get_status(), array( Qtdesk_Status::SLUG, 'pending' ), true ) ) {
			return;
		}
		// Taxes are always worked out again, so edits to lines or shipping are taxed correctly.
		$order->calculate_totals( true );
		if ( ! is_email( $order->get_billing_email() ) ) {
			$order->add_order_note( __( 'The quote was not sent: the order has no valid customer email address.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
			$order->save();
			return;
		}
		if ( (float) $order->get_total() <= 0 ) {
			// Nothing to pay means no pay link: keep the request open and tell the shop why.
			$order->add_order_note( __( 'The quote was not sent: the total is zero. Set the prices first, then send it again.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
			$order->save();
			return;
		}
		$expires = self::expiry_from( time(), Qtdesk_Settings::valid_days(), wp_timezone() );
		$order->update_meta_data( self::META_EXPIRES, $expires );
		$order->delete_meta_data( Qtdesk_Sweep::META_AUTO );
		$order->set_status( 'pending' );
		$order->add_order_note(
			sprintf(
				/* translators: %s: date. */
				__( 'Quote sent to the customer. Valid until %s.', 'cartwright-custom-order-quotes-for-woocommerce' ),
				wp_date( get_option( 'date_format' ), $expires )
			)
		);
		$order->save();

		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['WC_Email_Customer_Invoice'] ) ) {
			$emails['WC_Email_Customer_Invoice']->trigger( $order->get_id(), $order );
		}
		/**
		 * Fires after a quote was sent.
		 *
		 * @param WC_Order $order Order.
		 */
		do_action( 'qtdesk_quote_sent', $order );
	}

	/**
	 * A quote past its expiry cannot be paid.
	 *
	 * @param bool     $needs Whether the order needs payment.
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function needs_payment( $needs, $order ) {
		if ( $needs && self::is_quote( $order ) && self::is_expired( self::expires( $order ), time() ) ) {
			return false;
		}
		return $needs;
	}

	/**
	 * Tell the customer why an expired quote cannot be paid.
	 */
	public static function expired_notice() {
		global $wp;
		$order_id = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the order key.
		if ( self::is_quote( $order ) && is_string( $key ) && hash_equals( (string) $order->get_order_key(), $key ) && self::is_expired( self::expires( $order ), time() ) ) {
			wc_print_notice( esc_html__( 'This quote has expired. Please contact the shop for a new one.', 'cartwright-custom-order-quotes-for-woocommerce' ), 'error' );
		}
	}

	/**
	 * Add the expiry date above the order table in the invoice email.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the email goes to the shop.
	 * @param bool     $plain_text    Whether it is plain text.
	 * @param WC_Email $email         Email.
	 */
	public static function email_expiry_line( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! self::is_quote( $order ) || ! $email || 'customer_invoice' !== $email->id ) {
			return;
		}
		$expires = self::expires( $order );
		if ( $expires <= 0 || 'pending' !== $order->get_status() ) {
			return;
		}
		/* translators: %s: date. */
		$text = sprintf( __( 'This quote is valid until %s.', 'cartwright-custom-order-quotes-for-woocommerce' ), wp_date( get_option( 'date_format' ), $expires ) );
		if ( $plain_text ) {
			echo esc_html( $text ) . "\n\n";
		} else {
			echo '<p>' . esc_html( $text ) . '</p>';
		}
	}
}
