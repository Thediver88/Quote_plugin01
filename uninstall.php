<?php
/**
 * Runs when the plugin is deleted.
 *
 * Quote requests nobody answered are cancelled (with a note), sent quotes past their expiry are
 * cancelled, and quotes that were still valid get a note that they no longer expire. Nobody is
 * emailed. Then the plugin's settings, counters, transients, scheduled actions and request page
 * are removed. Orders are never deleted. Uninstall with WooCommerce active, so the orders can be
 * tidied up; without it they are left untouched.
 *
 * @package QuoteDesk
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up one site.
 */
$qtdesk_clean_site = static function () {
	global $wpdb;

	if ( function_exists( 'wc_get_orders' ) ) {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		// Nobody is emailed about these cancellations.
		add_filter( 'woocommerce_email_enabled_customer_cancelled_order', '__return_false' );
		add_filter( 'woocommerce_email_enabled_cancelled_order', '__return_false' );

		// The plugin is not loaded during uninstall: make its order status known to WordPress and
		// WooCommerce. Without it a legacy-storage query would drop the unknown status and match every order.
		if ( ! class_exists( 'Qtdesk_Status' ) ) {
			require_once plugin_dir_path( __FILE__ ) . 'includes/class-qtdesk-status.php';
		}
		if ( ! has_filter( 'wc_order_statuses', array( 'Qtdesk_Status', 'add_to_list' ) ) ) {
			add_filter( 'wc_order_statuses', array( 'Qtdesk_Status', 'add_to_list' ) );
		}
		foreach ( Qtdesk_Status::register_post_status( array() ) as $qtdesk_key => $qtdesk_args ) {
			if ( ! get_post_status_object( $qtdesk_key ) ) {
				register_post_status( $qtdesk_key, $qtdesk_args );
			}
		}

		$now = time();

		// 1. Unanswered requests. Collect the IDs first, then re-check every order before touching it.
		$request_ids = array();
		$page        = 1;
		$more        = true;
		while ( $more ) {
			$batch       = wc_get_orders(
				array(
					'status' => array( 'qtdesk-requested' ),
					'limit'  => 100,
					'paged'  => $page,
					'return' => 'ids',
				)
			);
			$request_ids = array_merge( $request_ids, $batch );
			$more        = count( $batch ) >= 100;
			++$page;
		}
		foreach ( $request_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order && $order->has_status( 'qtdesk-requested' ) && 'yes' === $order->get_meta( '_qtdesk_quote' ) ) {
				$order->update_status( 'cancelled', __( 'Quote request cancelled because Custom Order Quotes was uninstalled.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
			}
		}

		// 2. Sent quotes: expired ones are cancelled, valid ones get a note. Collect the IDs first.
		$ids  = array();
		$page = 1;
		$more = true;
		while ( $more ) {
			$batch = wc_get_orders(
				array(
					'status'     => array( 'pending', 'failed' ),
					'limit'      => 100,
					'paged'      => $page,
					'return'     => 'ids',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-off clean-up on uninstall.
						array(
							'key'   => '_qtdesk_quote',
							'value' => 'yes',
						),
					),
				)
			);
			$ids   = array_merge( $ids, $batch );
			$more  = count( $batch ) >= 100;
			++$page;
		}

		foreach ( $ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || 'yes' !== $order->get_meta( '_qtdesk_quote' ) || ! $order->has_status( array( 'pending', 'failed' ) ) ) {
				continue;
			}
			$expires = (int) $order->get_meta( '_qtdesk_expires' );
			if ( $expires > 0 && $expires < $now ) {
				$order->update_status( 'cancelled', __( 'Quote cancelled because it had expired and Custom Order Quotes was uninstalled.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
			} elseif ( $expires > 0 ) {
				$order->delete_meta_data( '_qtdesk_expires' );
				$order->add_order_note( __( 'Custom Order Quotes was uninstalled: this quote no longer expires.', 'cartwright-custom-order-quotes-for-woocommerce' ) );
				$order->save();
			}
		}
	}

	// The scheduled clean-up, including any queued run.
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'qtdesk_daily', array(), 'qtdesk' );
	}

	// The request page (only if it still holds the plugin's shortcode).
	$page_id = (int) get_option( 'qtdesk_page_id' );
	if ( $page_id > 0 ) {
		$page = get_post( $page_id );
		if ( $page && 'page' === $page->post_type && has_shortcode( $page->post_content, 'qtdesk_request' ) ) {
			wp_trash_post( $page_id );
		}
	}

	// Settings.
	foreach ( array( 'qtdesk_valid_days', 'qtdesk_autocancel_days', 'qtdesk_global_cap', 'qtdesk_ip_limit', 'qtdesk_button_text', 'qtdesk_page_id', 'qtdesk_overflow_notice' ) as $option ) {
		delete_option( $option );
	}
	// Email settings.
	delete_option( 'woocommerce_qtdesk_new_request_settings' );
	delete_option( 'woocommerce_qtdesk_received_settings' );

	// Counters and transients (a transient also has a timeout row).
	foreach ( array( 'qtdesk\_hits\_', '\_transient\_qtdesk\_', '\_transient\_timeout\_qtdesk\_' ) as $prefix ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $prefix . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off clean-up on uninstall.
	}
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $qtdesk_site_id ) {
		switch_to_blog( $qtdesk_site_id );
		$qtdesk_clean_site();
		restore_current_blog();
	}
} else {
	$qtdesk_clean_site();
}
