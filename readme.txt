=== Cartwright Custom Order Quotes for WooCommerce ===
Contributors: cartwrightplugins
Tags: woocommerce, quote, request a quote, flooring, tile
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let shoppers request a quote for large or made-to-measure tile, flooring and fabric orders. You price it, they pay it.

== Description ==

Some orders are too big or too custom for a normal checkout. Custom Order Quotes adds a "Request a quote" link to the cart. The shopper fills in a short form and the request arrives in your shop as a normal WooCommerce order with their cart, including what other plugins stored on each line (for example the room size and boxes from Cut & Pack for WooCommerce). You adjust prices and shipping in the usual order editor, press **Send quote to customer**, and the shopper gets an email with a secure link to pay on WooCommerce's own payment page.

* Works with the block cart and the classic cart.
* A quote is an order: customers, taxes, stock, emails, HPOS and your reports all behave as you know them. Requests are kept out of the Analytics revenue until they are paid.
* "Send quote" recalculates taxes, makes the order payable and sets a validity date (default 14 days). After that date the quote can no longer be paid.
* Nobody is emailed about automatic clean-up: requests nobody answered (default 30 days) and expired quotes are cancelled quietly once a day.
* Built-in protection against spam and mail flooding: a hidden trap field, limits per email address, per logged-in user and per network address, and an hourly cap on requests with a hard ceiling.
* Prices, limits and eligibility are always decided on the server.
* No tracking, no external requests, no ads.

Works well with Cut & Pack for WooCommerce and Sample Shelf for WooCommerce, but needs neither.

Settings are under WooCommerce > Settings > Custom Order Quotes. The two emails (new request to you, "we received your request" to the customer) are under WooCommerce > Settings > Emails.

== Installation ==

1. Make sure WooCommerce is active, then install and activate Custom Order Quotes.
2. A page called "Request a quote" is created for you. A "Request a quote" link now shows in the cart.
3. Check the settings under WooCommerce > Settings > Custom Order Quotes.

== Frequently Asked Questions ==

= How does the customer accept a quote? =
By paying it on WooCommerce's normal order payment page, using the link in the email. There is no separate "accept" step.

= Are taxes recalculated when I send a quote? =
Yes. "Send quote" always works out taxes again, so changes you made to lines or shipping are taxed correctly. Tax follows the customer's country exactly as at checkout. VAT-exempt business buyers are taxed on quotes; the quote does not apply VAT-exemption.

= Can I change prices before sending? =
Yes: edit the order like any other. Quantity changes on a Cut & Pack line are your responsibility; the price per line is yours to set.

= Do coupons work on quotes? =
Coupons are not applied. The codes in the cart are listed in a private order note, and coupon usage counts are not changed.

= Does a request reduce stock? =
No. Stock changes only when the quote is paid, as with any order.

= Do other plugins see requests? =
Plugins that listen to `woocommerce_new_order` can see requests. `woocommerce_checkout_create_order` and `woocommerce_checkout_order_processed` are not fired for quotes.

= What if a customer pays after the quote was cancelled? =
The payment page refuses expired quotes. If a payment gateway still confirms a payment after a cancellation, you get a paid order and handle it by hand.

= Why does the per-address limit not work behind my CDN or proxy? =
Custom Order Quotes only trusts the connection address your server sees, because forwarded headers can be faked. If all visitors arrive from your CDN's address, the limit is skipped. You can supply the real address with the `qtdesk_client_ip` filter once you know your setup is safe.

= What happens when I delete the plugin? =
Open requests are cancelled with a note, expired quotes are cancelled, quotes that are still valid get a note that they no longer expire, and nobody is emailed. With WooCommerce active, settings, counters, scheduled actions are removed and the request page is moved to the trash. Orders are never deleted. Delete the plugin while WooCommerce is active; otherwise the orders are left as they are. On a multisite network every site is cleaned.

= Does the form change my customer's saved address? =
No. The address typed into the request form is used for the quote only; a logged-in customer's saved address is left as it was.

== Privacy ==

Personal data lives only in the order (billing fields and the customer's message), so WooCommerce's export, erase and retention tools apply. Short-lived one-way hashes of the email address and, where available, the network address are kept for up to one hour to protect the form, then deleted. Suggested policy text is added under Settings > Privacy. Nothing is sent to other websites.

== Changelog ==

= 1.0.0 =
* First release: request form, quote orders, Send quote with expiry, emails, daily clean-up, abuse limits, privacy text and clean uninstall.
