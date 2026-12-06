<?php
/**
 * Builds a known test store (run with `wp eval-file`). Safe to run repeatedly.
 *
 * @package QuoteDesk
 */

// phpcs:disable -- test fixture, not shipped.

update_option( 'woocommerce_currency', 'GBP' );
update_option( 'woocommerce_currency_pos', 'left' );
update_option( 'woocommerce_price_num_decimals', '2' );
update_option( 'woocommerce_calc_taxes', 'no' );
update_option( 'woocommerce_default_country', 'GB' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_pages_only', 'no' );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Cash on delivery' ) );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option( 'permalink_structure', '/%postname%/' );


function qtdesk_seed_clean( $sku ) {
	$id = wc_get_product_id_by_sku( $sku );
	if ( $id ) {
		wp_delete_post( $id, true );
	}
}

// A plain product the smoke test opens.
qtdesk_seed_clean( 'QD-TILE' );
$tile = new WC_Product_Simple();
$tile->set_name( 'Sample Tile' );
$tile->set_slug( 'sample-tile' );
$tile->set_sku( 'QD-TILE' );
$tile->set_regular_price( '30' );
$tile->set_manage_stock( true );
$tile->set_stock_quantity( 50 );
$tile->set_status( 'publish' );
$tile->save();

// Classic (shortcode) cart and checkout pages, alongside WooCommerce's block ones.
function qtdesk_seed_page( $slug, $title, $content ) {
	$page = get_page_by_path( $slug );
	$args = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_name'    => $slug,
		'post_title'   => $title,
		'post_content' => $content,
	);
	if ( $page ) {
		$args['ID'] = $page->ID;
	}
	return wp_insert_post( $args );
}
qtdesk_seed_page( 'classic-cart', 'Classic Cart', '[woocommerce_cart]' );
qtdesk_seed_page( 'classic-checkout', 'Classic Checkout', '[woocommerce_checkout]' );

// One UK zone with a flat rate, so classic checkout offers payment methods.
foreach ( WC_Shipping_Zones::get_zones() as $zone_data ) {
	$old_zone = new WC_Shipping_Zone( $zone_data['id'] );
	$old_zone->delete();
}
$zone = new WC_Shipping_Zone();
$zone->set_zone_name( 'United Kingdom' );
$zone->add_location( 'GB', 'country' );
$zone->save();
$instance_id = $zone->add_shipping_method( 'flat_rate' );
$method      = WC_Shipping_Zones::get_shipping_method( $instance_id );
update_option( $method->get_instance_option_key(), array( 'title' => 'Flat rate', 'tax_status' => 'none', 'cost' => '5', ) );


// A variable product whose only variation takes "Any" finish: the shopper's choice must survive into the order.
qtdesk_seed_clean( 'QD-PLANK' );
$plank = new WC_Product_Variable();
$plank->set_name( 'Sample Plank' );
$plank->set_slug( 'sample-plank' );
$plank->set_sku( 'QD-PLANK' );
$finish = new WC_Product_Attribute();
$finish->set_name( 'Finish' );
$finish->set_options( array( 'Natural', 'Smoked' ) );
$finish->set_visible( true );
$finish->set_variation( true );
$plank->set_attributes( array( $finish ) );
$plank->set_status( 'publish' );
$plank->save();
$plank_var = new WC_Product_Variation();
$plank_var->set_parent_id( $plank->get_id() );
$plank_var->set_attributes( array( 'finish' => '' ) );
$plank_var->set_regular_price( '40' );
$plank_var->set_status( 'publish' );
$plank_var->save();
WC_Product_Variable::sync( $plank->get_id() );

// A percentage coupon (the quote must not use it up) and a paying customer.
$old_coupon = wc_get_coupon_id_by_code( 'save10' );
if ( $old_coupon ) {
	wp_delete_post( $old_coupon, true );
}
$coupon = new WC_Coupon();
$coupon->set_code( 'save10' );
$coupon->set_discount_type( 'percent' );
$coupon->set_amount( '10' );
$coupon->save();

$payer = get_user_by( 'login', 'payer' );
$payer_id = $payer ? $payer->ID : wp_insert_user( array( 'user_login' => 'payer', 'user_pass' => 'password', 'user_email' => 'payer@example.com', 'role' => 'customer' ) );
$payer_customer = new WC_Customer( $payer_id );
$payer_customer->set_is_paying_customer( true );
$payer_customer->save();

// A quote request, as the request form will create it later.
foreach ( wc_get_orders( array( 'billing_email' => 'buyer@example.com', 'limit' => -1 ) ) as $old_order ) {
	$old_order->delete( true );
}
$quote = wc_create_order( array( 'status' => 'qtdesk-requested' ) );
$quote->add_product( wc_get_product( $tile->get_id() ), 2 );
$quote->set_billing_email( 'buyer@example.com' );
$quote->set_billing_first_name( 'Quentin' );
$quote->calculate_totals();
$quote->save();


// Test helper (mu-plugin): resets the hourly counter and mimics another plugin that stores data on cart lines.
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents(
	WPMU_PLUGIN_DIR . '/qtdesk-e2e-helper.php',
	<<<'PHP'
<?php
// Written by tests/e2e/seed.php. Test stores only.
add_action(
	'init',
	function () {
		if ( isset( $_GET['qtdesk_reset_counter'] ) ) {
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'qtdesk\\_hits\\_%'" );
			foreach ( array( 'lines@example.com', 'cap1@example.com', 'cap2@example.com', 'cap3@example.com', 'ada@example.com', 'block@example.com', 'paying@example.com', 'double@example.com', 'plank@example.com', 'coupon@example.com', 'limit@example.com', 'guest1@example.com', 'payer@example.com', 'mail@example.com', 'quote@example.com', 'sweep@example.com' ) as $mail ) {
				delete_transient( 'qtdesk_email_' . substr( hash_hmac( 'sha256', strtolower( $mail ), wp_salt( 'auth' ) ), 0, 32 ) );
			}
			delete_option( 'qtdesk_test_mails' );
			delete_transient( 'qtdesk_overflow_notice' );
			echo 'counter reset';
			exit;
		}
		if ( isset( $_GET['qtdesk_order_id'] ) ) {
			$found = wc_get_orders( array( 'billing_email' => sanitize_email( wp_unslash( $_GET['qtdesk_order_id'] ) ), 'limit' => 1, 'orderby' => 'id', 'order' => 'DESC', 'return' => 'ids' ) );
			echo 'id:' . ( $found ? $found[0] : 0 );
			exit;
		}
		if ( isset( $_GET['qtdesk_state'] ) ) {
			$o = wc_get_order( absint( $_GET['qtdesk_state'] ) );
			echo 'state:' . $o->get_status() . '|expires:' . (int) $o->get_meta( '_qtdesk_expires' ) . '|total:' . $o->get_total() . '|payurl:' . $o->get_checkout_payment_url();
			exit;
		}
		if ( isset( $_GET['qtdesk_expire'] ) ) {
			$o = wc_get_order( absint( $_GET['qtdesk_expire'] ) );
			$o->update_meta_data( '_qtdesk_expires', time() - 10 );
			if ( ! empty( $_GET['to'] ) ) {
				$o->set_status( sanitize_key( wp_unslash( $_GET['to'] ) ) );
			}
			$o->save();
			echo 'expired';
			exit;
		}
		if ( isset( $_GET['qtdesk_age'] ) ) {
			$o = wc_get_order( absint( $_GET['qtdesk_age'] ) );
			$o->set_date_created( time() - 40 * DAY_IN_SECONDS );
			$o->save();
			echo 'aged';
			exit;
		}
		if ( isset( $_GET['qtdesk_uninstall'] ) ) {
			if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
				define( 'WP_UNINSTALL_PLUGIN', 'cartwright-custom-order-quotes-for-woocommerce/cartwright-custom-order-quotes-for-woocommerce.php' );
			}
			// Mimic a plugin that is not loaded: its status is unknown to WordPress and WooCommerce.
			global $wp_post_statuses;
			unset( $wp_post_statuses['wc-qtdesk-requested'] );
			remove_filter( 'wc_order_statuses', array( 'Qtdesk_Status', 'add_to_list' ) );
			include QTDESK_PATH . 'uninstall.php';
			echo 'uninstalled';
			exit;
		}
		if ( isset( $_GET['qtdesk_storage'] ) ) {
			if ( 'legacy' !== $_GET['qtdesk_storage'] ) {
				// Make sure the order tables exist before switching them on.
				wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
			}
			global $wpdb;
			// WooCommerce refuses some switches through update_option(), so write the rows directly.
			foreach ( array( 'woocommerce_custom_orders_table_data_sync_enabled' => 'no', 'woocommerce_custom_orders_table_enabled' => 'legacy' === $_GET['qtdesk_storage'] ? 'no' : 'yes' ) as $name => $value ) {
				add_option( $name, $value );
				$wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
			}
			wp_cache_flush();
			echo 'storage:' . sanitize_key( $_GET['qtdesk_storage'] );
			exit;
		}
		if ( isset( $_GET['qtdesk_storage_now'] ) ) {
			echo 'hpos:' . ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'yes' : 'no' ) . '|option:' . get_option( 'woocommerce_custom_orders_table_enabled' );
			exit;
		}
		if ( isset( $_GET['qtdesk_make_orders'] ) ) {
			$ids = array();
			foreach ( array( 'processing', 'completed', 'pending' ) as $status ) {
				$o = wc_create_order( array( 'status' => $status ) );
				$o->add_product( wc_get_product( wc_get_product_id_by_sku( 'QD-TILE' ) ), 1 );
				$o->calculate_totals();
				$o->set_status( $status );
				$o->save();
				$ids[] = $o->get_id();
			}
			echo 'ids:' . implode( ',', $ids );
			exit;
		}
		if ( isset( $_GET['qtdesk_restore'] ) ) {
			Qtdesk_Request::create_page();
			update_option( 'qtdesk_global_cap', 30 );
			echo 'restored';
			exit;
		}
		if ( isset( $_GET['qtdesk_info'] ) ) {
			global $wpdb;
			$hits = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'qtdesk\\_hits\\_%' OR option_name LIKE '\\_transient\\_qtdesk\\_%'" );
			echo 'page:' . ( get_page_by_path( 'request-a-quote' ) ? 1 : 0 ) . '|cap:' . ( false === get_option( 'qtdesk_global_cap', false ) ? 'none' : 'set' ) . '|rows:' . $hits;
			exit;
		}
		if ( isset( $_GET['qtdesk_notes'] ) ) {
			$notes = wc_get_order_notes( array( 'order_id' => absint( $_GET['qtdesk_notes'] ) ) );
			echo 'notes:' . implode( '@@', wp_list_pluck( $notes, 'content' ) );
			exit;
		}
		if ( isset( $_GET['qtdesk_taxoff'] ) || isset( $_GET['qtdesk_taxon'] ) ) {
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_tax_rates" );
			$wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_tax_rate_locations" );
			update_option( 'woocommerce_calc_taxes', 'no' );
			update_option( 'woocommerce_prices_include_tax', 'no' );
			update_option( 'woocommerce_default_country', 'GB' );
			update_option( 'woocommerce_adjust_non_base_location_prices', 'yes' );
			if ( isset( $_GET['qtdesk_taxon'] ) ) {
				// Mode "excl": 20% everywhere, prices without tax. Mode "incl": shop in Switzerland (8.1%), prices with tax, Germany 19%.
				update_option( 'woocommerce_calc_taxes', 'yes' );
				$rates = array( array( '', '20.0000', 'VAT' ) );
				if ( 'incl' === $_GET['qtdesk_taxon'] ) {
					update_option( 'woocommerce_prices_include_tax', 'yes' );
					update_option( 'woocommerce_default_country', 'CH' );
					update_option( 'woocommerce_adjust_non_base_location_prices', ! empty( $_GET['keep'] ) ? 'no' : 'yes' );
					$rates = array( array( 'CH', '8.1000', 'CH VAT' ), array( 'DE', '19.0000', 'DE VAT' ) );
				}
				foreach ( $rates as $r ) {
					WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => $r[0], 'tax_rate' => $r[1], 'tax_rate_name' => $r[2], 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => '' ) );
				}
			}
			WC_Cache_Helper::invalidate_cache_group( 'taxes' );
			echo 'tax set';
			exit;
		}
		if ( isset( $_GET['qtdesk_edit'] ) ) {
			// Like a shop owner: cheaper line, shipping added, no "Recalculate" pressed.
			$o     = wc_get_order( absint( $_GET['qtdesk_edit'] ) );
			$items = $o->get_items();
			$item  = reset( $items );
			$item->set_subtotal( 240 );
			$item->set_total( 240 );
			$item->save();
			$ship = new WC_Order_Item_Shipping();
			$ship->set_method_title( 'Quote shipping' );
			$ship->set_total( 50 );
			$o->add_item( $ship );
			$o->save();
			echo 'edited';
			exit;
		}
		if ( isset( $_GET['qtdesk_core_cancel'] ) ) {
			// WooCommerce's own "cancel unpaid orders" job, with the order untouched for an hour.
			update_option( 'woocommerce_hold_stock_minutes', 1 );
			$o = wc_get_order( absint( $_GET['qtdesk_core_cancel'] ) );
			$o->set_date_modified( time() - HOUR_IN_SECONDS );
			$o->save();
			wc_cancel_unpaid_orders();
			echo 'core ran';
			exit;
		}
		if ( isset( $_GET['qtdesk_sweep'] ) ) {
			if ( ! empty( $_GET['defer'] ) ) {
				add_filter( 'woocommerce_defer_transactional_emails', '__return_true' );
			}
			Qtdesk_Sweep::run();
			echo 'swept';
			exit;
		}
		if ( isset( $_GET['qtdesk_mails'] ) ) {
			$rows = array();
			foreach ( (array) get_option( 'qtdesk_test_mails', array() ) as $m ) {
				preg_match_all( '/href="([^"]+)"/', $m['message'], $links );
				$rows[] = $m['to'] . '|' . $m['subject'] . '|' . preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m['message'] ) ) . ' LINKS ' . implode( ' ', $links[1] );
			}
			echo 'mails:' . implode( '@@', $rows );
			exit;
		}
		if ( isset( $_GET['qtdesk_ids'] ) ) {
			$p = wc_get_product( wc_get_product_id_by_sku( 'QD-PLANK' ) );
			$c = $p->get_children();
			echo 'ids:' . $p->get_id() . ':' . $c[0];
			exit;
		}
		if ( isset( $_GET['qtdesk_set_cap'] ) ) {
			update_option( 'qtdesk_global_cap', (int) $_GET['qtdesk_set_cap'] );
			echo 'cap set';
			exit;
		}
		if ( isset( $_GET['qtdesk_usage'] ) ) {
			$c = new WC_Coupon( 'save10' );
			echo 'usage:' . (int) $c->get_usage_count();
			exit;
		}
		if ( isset( $_GET['qtdesk_bump'] ) ) {
			$a = Qtdesk_Limits::bump_global();
			$b = Qtdesk_Limits::bump_global();
			$c = Qtdesk_Limits::bump_global();
			echo "bump:$a,$b,$c";
			exit;
		}
		if ( isset( $_GET['qtdesk_dump'] ) ) {
			$out = array();
			foreach ( wc_get_orders( array( 'status' => 'qtdesk-requested', 'limit' => 20, 'orderby' => 'id', 'order' => 'ASC' ) ) as $o ) {
				$items = array();
				foreach ( $o->get_items() as $it ) {
					$meta = array();
					foreach ( $it->get_formatted_meta_data( '_', true ) as $md ) {
						$meta[] = $md->display_key . '=' . wp_strip_all_tags( $md->display_value );
					}
					$items[] = $it->get_name() . '[' . implode( '&', $meta ) . ']';
				}
				$notes = array();
				foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id() ) ) as $n ) {
					$notes[] = $n->content;
				}
				$out[] = $o->get_billing_email() . '|' . $o->get_created_via() . '|' . $o->get_meta( '_qtdesk_overflow' ) . '|' . count( $o->get_items() ) . '|' . $o->get_billing_country() . '|' . implode( ',', $items ) . '|' . implode( '~', $notes );
			}
			echo 'dump:' . implode( '@@', $out );
			exit;
		}
	}
);
add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) {
		$list   = (array) get_option( 'qtdesk_test_mails', array() );
		$list[] = array(
			'to'      => is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : $atts['to'],
			'subject' => $atts['subject'],
			'message' => $atts['message'],
		);
		update_option( 'qtdesk_test_mails', $list, false );
		return true;
	},
	10,
	2
);
add_action(
	'wp_loaded',
	function () {
		if ( isset( $_GET['qtdesk_checkout_total'] ) ) {
			// What a real checkout of the current cart would charge for a German customer.
			WC()->customer->set_billing_country( 'DE' );
			WC()->customer->set_shipping_country( 'DE' );
			WC()->customer->set_billing_postcode( '10115' );
			WC()->customer->set_shipping_postcode( '10115' );
			WC()->cart->calculate_totals();
			$data     = array( 'billing_first_name' => 'Real', 'billing_last_name' => 'Checkout', 'billing_email' => 'real@example.com', 'billing_country' => 'DE', 'billing_postcode' => '10115', 'billing_address_1' => 'Strasse 1', 'billing_city' => 'Berlin', 'payment_method' => '', 'shipping_method' => array(), 'ship_to_different_address' => 0 );
			$order_id = WC()->checkout()->create_order( $data );
			$real     = wc_get_order( $order_id );
			echo 'real:' . $real->get_total();
			$real->delete( true );
			exit;
		}
		if ( isset( $_GET['qtdesk_coupon'] ) && function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->add_discount( sanitize_text_field( wp_unslash( $_GET['qtdesk_coupon'] ) ) );
		}
	},
	30
);
add_action(
	'woocommerce_check_cart_items',
	function () {
		if ( ! empty( $_COOKIE['qtdesk_block_cart'] ) ) {
			wc_add_notice( 'Blocked by a test rule.', 'error' );
		}
	}
);
add_filter(
	'woocommerce_add_cart_item_data',
	function ( $data ) {
		if ( isset( $_REQUEST['qtdesk_cartdata'] ) ) {
			$data['qtdesk_test'] = 'carried';
		}
		return $data;
	}
);
add_action(
	'woocommerce_checkout_create_order_line_item',
	function ( $item, $key, $values ) {
		if ( ! empty( $values['qtdesk_test'] ) ) {
			$item->add_meta_data( 'Test note', $values['qtdesk_test'] );
		}
	},
	10,
	3
);
PHP
);

// The request page (activation may have run before WooCommerce was active).
Qtdesk_Request::create_page();

flush_rewrite_rules();
// WP-CLI can't detect mod_rewrite, so write Apache's rules ourselves (wp-env serves via Apache).
file_put_contents(
	ABSPATH . '.htaccess',
	"# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase /\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n</IfModule>\n# END WordPress\n"
);
WP_CLI::success( 'Custom Order Quotes test store ready.' );
