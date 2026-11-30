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

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'action_scheduler_init', array( __CLASS__, 'schedule' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Make sure the daily action exists.
	 */
	public static function schedule() {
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

		// These cancellations must not email the customer.
		add_filter( 'woocommerce_email_enabled_cancelled_order', '__return_false' );

		$untouched = wc_get_orders(
			array(
				'status'       => array( Qtdesk_Status::KEY ),
				'limit'        => $left,
				'date_created' => '<' . ( $now - ( Qtdesk_Settings::autocancel_days() * DAY_IN_SECONDS ) ),
				'meta_key'     => '_qtdesk_quote', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded by status and date; one batch.
				'meta_value'   => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $untouched as $order ) {
			if ( self::should_cancel( $order->get_status(), 0, $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0, $now, Qtdesk_Settings::autocancel_days() ) ) {
				$order->update_status( 'cancelled', __( 'Quote request cancelled automatically: nobody answered it in time.', 'quote-desk-for-woocommerce' ) );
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
					$order->update_status( 'cancelled', __( 'Quote cancelled automatically: it expired.', 'quote-desk-for-woocommerce' ) );
					--$left;
				}
			}
		}

		remove_filter( 'woocommerce_email_enabled_cancelled_order', '__return_false' );

		Qtdesk_Limits::purge_old_buckets();

		// A full batch means there may be more: run again soon.
		if ( $left <= 0 && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
	}
}
