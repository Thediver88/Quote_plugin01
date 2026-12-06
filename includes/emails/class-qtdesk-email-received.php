<?php
/**
 * Email to the customer: we received your request.
 *
 * @package QuoteDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Confirms the request. It never repeats anything the customer typed: only a fixed text and the names of
 * the products from the shop's own catalogue.
 */
class Qtdesk_Email_Received extends WC_Email {

	/**
	 * Set up the email.
	 */
	public function __construct() {
		$this->id             = 'qtdesk_received';
		$this->title          = __( 'Quote request received', 'cartwright-custom-order-quotes-for-woocommerce' );
		$this->description    = __( 'Sent to the customer to confirm that their quote request arrived.', 'cartwright-custom-order-quotes-for-woocommerce' );
		$this->template_html  = 'emails/qtdesk-customer-received.php';
		$this->template_plain = 'emails/plain/qtdesk-customer-received.php';
		$this->template_base  = QTDESK_PATH . 'templates/';
		$this->placeholders   = array( '{order_number}' => '' );
		$this->customer_email = true;
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'We received your quote request', 'cartwright-custom-order-quotes-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Thank you for your request', 'cartwright-custom-order-quotes-for-woocommerce' );
	}

	/**
	 * Send the email to the address on the request.
	 *
	 * @param WC_Order $order The quote order.
	 */
	public function trigger( $order ) {
		$this->setup_locale();
		$this->object                         = $order;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_number}'] = $order->get_order_number();
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain text body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/**
	 * Values passed to the templates.
	 *
	 * @param bool $plain Whether the plain text template is used.
	 * @return array
	 */
	private function template_args( $plain ) {
		return array(
			'order'              => $this->object,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}
}
