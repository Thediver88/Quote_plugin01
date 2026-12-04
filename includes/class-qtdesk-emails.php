<?php
/**
 * Registers the two Custom Order Quotes emails and sends them when a request arrives.
 *
 * @package QuoteDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Both emails are normal WooCommerce emails: the shop can switch them off and change their texts under
 * WooCommerce > Settings > Emails.
 */
class Qtdesk_Emails {

	/**
	 * Hook into WooCommerce.
	 */
	public static function init() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register' ) );
		add_action( 'qtdesk_request_created', array( __CLASS__, 'send' ), 10, 2 );
	}

	/**
	 * Add the email classes (loaded now, because they extend WC_Email).
	 *
	 * @param array $emails Email classes.
	 * @return array
	 */
	public static function register( $emails ) {
		require_once QTDESK_PATH . 'includes/emails/class-qtdesk-email-new-request.php';
		require_once QTDESK_PATH . 'includes/emails/class-qtdesk-email-received.php';
		$emails['Qtdesk_Email_New_Request'] = new Qtdesk_Email_New_Request();
		$emails['Qtdesk_Email_Received']    = new Qtdesk_Email_Received();
		return $emails;
	}

	/**
	 * Send the emails for a new request.
	 *
	 * @param WC_Order $order    The new quote order.
	 * @param bool     $overflow Whether it was saved quietly above the hourly cap.
	 */
	public static function send( $order, $overflow ) {
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['Qtdesk_Email_New_Request'] ) ) {
			$emails['Qtdesk_Email_New_Request']->trigger( $order, (bool) $overflow );
		}
		// Above the cap the customer gets the normal success page but no email: a flood must not become a mail bomb.
		if ( ! $overflow && isset( $emails['Qtdesk_Email_Received'] ) ) {
			$emails['Qtdesk_Email_Received']->trigger( $order );
		}
	}
}
