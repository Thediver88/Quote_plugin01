<?php
/**
 * Email to the shop: a new quote request.
 *
 * @package QuoteDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sent to the shop when a request arrives. Above the hourly cap it is sent at most once an hour.
 */
class Qtdesk_Email_New_Request extends WC_Email {

	/**
	 * Whether the current message is the "above the cap" notice.
	 *
	 * @var bool
	 */
	public $overflow = false;

	/**
	 * Set up the email.
	 */
	public function __construct() {
		$this->id             = 'qtdesk_new_request';
		$this->title          = __( 'New quote request', 'cartwright-custom-order-quotes-for-woocommerce' );
		$this->description    = __( 'Sent to the shop when a customer asks for a quote.', 'cartwright-custom-order-quotes-for-woocommerce' );
		$this->template_html  = 'emails/qtdesk-admin-new-request.php';
		$this->template_plain = 'emails/plain/qtdesk-admin-new-request.php';
		$this->template_base  = QTDESK_PATH . 'templates/';
		$this->placeholders   = array( '{order_number}' => '' );
		$this->customer_email = false;
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient' ) ? $this->get_option( 'recipient' ) : get_option( 'admin_email' );
	}

	/**
	 * Settings: the standard email fields plus the recipient.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$fields            = array(
			'recipient' => array(
				'title'       => __( 'Recipient(s)', 'cartwright-custom-order-quotes-for-woocommerce' ),
				'type'        => 'text',
				/* translators: %s: admin email. */
				'description' => sprintf( __( 'Enter recipients (comma separated) for this email. Defaults to %s.', 'cartwright-custom-order-quotes-for-woocommerce' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
				'placeholder' => '',
				'default'     => '',
				'desc_tip'    => true,
			),
		);
		$this->form_fields = array_merge( array_slice( $this->form_fields, 0, 2, true ), $fields, array_slice( $this->form_fields, 2, null, true ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}]: New quote request #{order_number}', 'cartwright-custom-order-quotes-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'New quote request', 'cartwright-custom-order-quotes-for-woocommerce' );
	}

	/**
	 * Send the email.
	 *
	 * @param WC_Order $order    The quote order.
	 * @param bool     $overflow Whether it was saved above the hourly cap.
	 */
	public function trigger( $order, $overflow = false ) {
		$this->setup_locale();
		$this->overflow = (bool) $overflow;
		if ( $this->overflow && get_transient( 'qtdesk_overflow_notice' ) ) {
			$this->restore_locale();
			return;
		}
		$this->object                         = $order;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		if ( $this->is_enabled() && $this->get_recipient() ) {
			if ( $this->overflow ) {
				set_transient( 'qtdesk_overflow_notice', 1, HOUR_IN_SECONDS );
			}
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
		return wc_get_template_html(
			$this->template_html,
			$this->template_args( false ),
			'',
			$this->template_base
		);
	}

	/**
	 * Plain text body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			$this->template_args( true ),
			'',
			$this->template_base
		);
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
			'overflow'           => $this->overflow,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => true,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}
}
