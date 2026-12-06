<?php
/**
 * The daily clean-up: cancels expired quotes and old untouched requests.
 *
 * @package QuoteDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs once a day through Action Scheduler (bundled with WooCommerce).
 */
class Qtdesk_Sweep {

	const HOOK  = 'qtdesk_daily';
	const GROUP = 'qtdesk';
	const BATCH = 100;

	const META_AUTO = '_qtdesk_auto_cancelled';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'action_scheduler_init', array( __CLASS__, 'schedule' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		// Automatic cancellations never email the customer (or the shop), however emails are sent.
		add_filter( 'woocommerce_email_enabled_customer_cancelled_order', array( __CLASS__, 'silence_email' ), 10, 2 );
		add_filter( 'woocommerce_email_enabled_cancelled_order', array( __CLASS__, 'silence_email' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'clear_flag' ), 10, 4 );
	}

	/**
	 * Once a cancelled order is brought back, a later cancellation is a normal one again.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function clear_flag( $order_id, $from, $to, $order = null ) {
		unset( $order_id, $to );
		if ( 'cancelled' === $from && $order instanceof WC_Order && 'yes' === $order->get_meta( self::META_AUTO ) ) {
			$order->delete_meta_data( self::META_AUTO );
			$order->save();
		}
	}

	/**
	 * Switch off cancellation emails for orders the clean-up cancelled.
	 *
	 * @param bool  $enabled Whether the email is enabled.
	 * @param mixed $order   Order.
	 * @return bool
	 */
	public static function silence_email( $enabled, $order = null ) {
		if ( $order instanceof WC_Order && 'yes' === $order->get_meta( self::META_AUTO ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * Cancel an order quietly.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $note  Order note.
	 */
	private static function cancel( $order, $note ) {
		$order->update_meta_data( self::META_AUTO, 'yes' );
		$order->save();
		$order->update_status( 'cancelled', $note );
	}

	/**
	 * Make sure the daily action exists.
	 */
	public static function schedule() {
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return; // Avoid a lookup on every shop page; the admin or cron will create it.
		}
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Remove the scheduled actions (deactivation and uninstall).
	 */
	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Whether a quote order should be cancelled.
	 *
	 * @param string $status         Order status without the "wc-" prefix.
	 * @param int    $expires        Stored expiry (Unix), 0 if none.
	 * @param int    $created        Order creation time (Unix).
	 * @param int    $now            Current time (Unix).
	 * @param int    $untouched_days Days after which an unanswered request is cancelled.
	 * @return bool
	 */
	public static function should_cancel( $status, $expires, $created, $now, $untouched_days ) {
		switch ( $status ) {
			case 'qtdesk-requested':
				return (int) $created > 0 && ( (int) $now - (int) $created ) > ( max( 1, (int) $untouched_days ) * 86400 );
			case 'pending':
			case 'failed':
				// A failed payment on a quote that is still valid is left for the customer to retry.
				return Qtdesk_Quote::is_expired( $expires, $now );
		}
		return false;
	}

	/**
	 * Cancel what should be cancelled (at most one batch per run) and clear old counter rows.
	 */
	public static function run() {
		$now  = time();
		$left = self::BATCH;

		$untouched = wc_get_orders(
			array(
				'status'       => array( Qtdesk_Status::KEY ),
				'limit'        => $left,
				'date_created' => '<' . ( $now - ( Qtdesk_Settings::autocancel_days() * DAY_IN_SECONDS ) ),
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by status and date; one batch.
					array(
						'key'   => '_qtdesk_quote',
						'value' => 'yes',
					),
				),
			)
		);
		foreach ( $untouched as $order ) {
			if ( self::should_cancel( $order->get_status(), 0, $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0, $now, Qtdesk_Settings::autocancel_days() ) ) {
				self::cancel( $order, __( 'Quote request cancelled automatically: nobody answered it in time.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
				--$left;
			}
		}

		if ( $left > 0 ) {
			$sent = wc_get_orders(
				array(
					'status'     => array( 'pending', 'failed' ),
					'limit'      => $left,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by status and a numeric expiry; one batch.
						array(
							'key'   => '_qtdesk_quote',
							'value' => 'yes',
						),
						array(
							'key'     => Qtdesk_Quote::META_EXPIRES,
							'value'   => $now,
							'compare' => '<',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
			foreach ( $sent as $order ) {
				if ( self::should_cancel( $order->get_status(), Qtdesk_Quote::expires( $order ), 0, $now, 0 ) ) {
					self::cancel( $order, __( 'Quote cancelled automatically: it expired.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
					--$left;
				}
			}
		}

		Qtdesk_Limits::purge_old_buckets();

		// A full batch means there may be more: run again soon.
		if ( $left <= 0 && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
	}
}
