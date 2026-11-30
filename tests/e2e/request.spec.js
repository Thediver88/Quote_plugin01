// @ts-check
/**
 * The request flow: cart link, form, and the order it creates (see tests/e2e/seed.php).
 * Each test gets a fresh browser context, so a fresh, empty cart.
 */
const { test, expect } = require( '@playwright/test' );

const TILE = '/product/sample-tile/';

/** Put the tile in the cart, as the add-to-cart form would. */
async function addTile( page, qty = '2', extra = {} ) {
	await page.goto( TILE );
	const id = String( await page.locator( 'form.cart [name="add-to-cart"]' ).first().getAttribute( 'value' ) );
	await page.request.post( TILE, { form: { 'add-to-cart': id, quantity: qty, ...extra } } );
}

async function adminLogin( page ) {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.locator( '#wp-submit' ).click();
}

/** Fill the form and send it. */
async function submitRequest( page, over = {} ) {
	const v = {
		name: 'Ada Lovelace',
		email: 'ada@example.com',
		address: 'Flat 10, Example Street 1',
		postcode: 'SW1A 1AA',
		country: 'GB',
		message: 'Need it by March.',
		...over,
	};
	await page.goto( '/request-a-quote/' );
	await page.locator( '#qtdesk-name' ).fill( v.name );
	await page.locator( '#qtdesk-email' ).fill( v.email );
	await page.locator( '#qtdesk-address' ).fill( v.address );
	await page.locator( '#qtdesk-postcode' ).fill( v.postcode );
	await page.locator( '#qtdesk-country' ).selectOption( v.country );
	await page.locator( '#qtdesk-message' ).fill( v.message );
	await page.locator( 'button[name="qtdesk_submit"]' ).click();
	await page.waitForLoadState( 'load' );
}

async function resetCounter( page ) {
	await page.goto( '/?qtdesk_reset_counter=1' );
}

test.describe( 'Cart link', () => {
	test( 'classic cart shows the link only when the cart has items', async ( { page } ) => {
		await page.goto( '/classic-cart/' );
		await expect( page.locator( 'a.qtdesk-quote-link' ) ).toHaveCount( 0 );
		await addTile( page );
		await page.goto( '/classic-cart/' );
		const link = page.locator( 'a.qtdesk-quote-link' );
		await expect( link ).toHaveText( 'Request a quote' );
		await expect( link ).toHaveAttribute( 'href', /request-a-quote/ );
	} );

	test( 'block cart shows the link and removes it when the cart is emptied without a reload', async ( { page } ) => {
		await addTile( page );
		await page.goto( '/cart/' );
		const link = page.locator( 'a.qtdesk-quote-link' );
		await expect( link ).toBeVisible();
		await page.locator( 'button.wc-block-cart-item__remove-link' ).first().click();
		await expect( link ).toHaveCount( 0 );
	} );
} );

test.describe( 'Request form', () => {
	test( 'an empty cart gets a friendly message and no form', async ( { page } ) => {
		await page.goto( '/request-a-quote/' );
		await expect( page.locator( 'body' ) ).toContainText( 'Your cart is empty' );
		await expect( page.locator( 'form.qtdesk-form' ) ).toHaveCount( 0 );
	} );

	test( 'missing fields show errors, linked to the fields, and keep what was typed', async ( { page } ) => {
		await addTile( page );
		await page.goto( '/request-a-quote/' );
		await page.locator( '#qtdesk-name' ).fill( 'Only A Name' );
		await page.locator( 'button[name="qtdesk_submit"]' ).click();
		await expect( page.locator( '#qtdesk-errors' ) ).toBeVisible();
		await expect( page.locator( '#qtdesk-email' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( page.locator( '#qtdesk-email-error' ) ).toBeVisible();
		await expect( page.locator( '#qtdesk-name' ) ).toHaveValue( 'Only A Name' );
	} );

	test( 'a form without its security token is refused and nothing is created', async ( { page } ) => {
		await addTile( page );
		await page.goto( '/request-a-quote/' );
		await page.locator( '[name="_qtdesk_nonce"]' ).evaluate( ( n ) => n.remove() );
		await page.locator( '#qtdesk-name' ).fill( 'Ada Lovelace' );
		await page.locator( '#qtdesk-email' ).fill( 'ada@example.com' );
		await page.locator( '#qtdesk-address' ).fill( 'Somewhere 1' );
		await page.locator( 'button[name="qtdesk_submit"]' ).click();
		await expect( page.locator( '#qtdesk-errors' ) ).toContainText( 'expired' );
		await page.goto( '/classic-cart/' );
		await expect( page.locator( '.cart_item' ) ).toHaveCount( 1 ); // The cart is untouched.
	} );

	test( 'a filled honeypot looks like success but creates nothing', async ( { page } ) => {
		await addTile( page );
		await page.goto( '/request-a-quote/' );
		await page.locator( '[name="qtdesk_website"]' ).evaluate( ( i ) => {
			i.value = 'http://spam.example';
		} );
		await page.locator( '#qtdesk-name' ).fill( 'Bot' );
		await page.locator( 'button[name="qtdesk_submit"]' ).click();
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		await page.goto( '/classic-cart/' );
		await expect( page.locator( '.cart_item' ) ).toHaveCount( 1 ); // A real request would have emptied it.
	} );

	test( 'a request creates a Quote requested order with the cart lines and data from other plugins, and leaves stock alone', async ( { page } ) => {
		await resetCounter( page );
		await addTile( page, '2', { qtdesk_cartdata: '1' } );
		await submitRequest( page, { email: 'lines@example.com', name: 'Lena Lines' } );
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );

		await page.goto( '/classic-cart/' );
		await expect( page.locator( 'body' ) ).toContainText( 'Your cart is currently empty' );

		await page.goto( TILE );
		await expect( page.locator( '.stock' ).first() ).toContainText( '50 in stock' );

		await adminLogin( page );
		await page.goto( '/wp-admin/admin.php?page=wc-orders&status=wc-qtdesk-requested&s=lines%40example.com' );
		const row = page.locator( 'tbody#the-list tr' ).filter( { hasText: 'Lena Lines' } ).first();
		await expect( row ).toBeVisible();
		await row.locator( 'a.order-view' ).first().click();
		await page.waitForLoadState( 'load' );
		await expect( page.locator( '#order_data' ) ).toContainText( 'Quote requested' );
		await expect( page.locator( '#order_line_items' ) ).toContainText( 'Sample Tile' );
		await expect( page.locator( '#order_line_items' ) ).toContainText( 'Test note' ); // Data stored by another plugin arrived.
		await expect( page.locator( '#order_line_items' ) ).toContainText( 'carried' );
		await expect( page.locator( 'body' ) ).toContainText( 'Need it by March.' );
	} );
} );

async function dump( page ) {
	await page.goto( '/?qtdesk_dump=1' );
	return ( await page.locator( 'body' ).innerText() ).split( '@@' );
}

async function userLogin( page, user ) {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( user );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.locator( '#wp-submit' ).click();
	await page.waitForLoadState( 'load' );
}

test.describe( 'Double submit', () => {
	test( 'the same form sent again with the same cart makes one order and leaves the cart alone', async ( { page } ) => {
		await resetCounter( page );
		await addTile( page, '2' );
		await page.goto( '/request-a-quote/' );
		await page.locator( '#qtdesk-name' ).fill( 'Dora Double' );
		await page.locator( '#qtdesk-email' ).fill( 'double@example.com' );
		await page.locator( '#qtdesk-address' ).fill( 'Twice Street 2' );
		await page.locator( '#qtdesk-postcode' ).fill( 'SW1A 1AA' );
		await page.locator( '#qtdesk-country' ).selectOption( 'GB' );
		const body = await page.evaluate( () => {
			const data = new URLSearchParams( new FormData( document.querySelector( 'form.qtdesk-form' ) ) );
			data.set( 'qtdesk_submit', '1' );
			return data.toString();
		} );
		const post = () => page.request.post( '/request-a-quote/', { data: body, headers: { 'content-type': 'application/x-www-form-urlencoded' }, maxRedirects: 0 } );
		await post(); // First send: the order is made and the cart emptied.
		await addTile( page, '2' ); // The shopper puts the same things back and sends the very same form (a reload or a second click).
		await post();
		const orders = ( await dump( page ) ).filter( ( o ) => o.includes( 'double@example.com' ) );
		expect( orders.length ).toBe( 1 );
		await page.goto( '/classic-cart/' );
		await expect( page.locator( '.cart_item' ) ).toHaveCount( 1 ); // The second send was recognised and did not empty the cart.
	} );

	test( 'the send button is switched off after the click', async ( { page } ) => {
		await addTile( page );
		await page.goto( '/request-a-quote/' );
		await page.locator( '#qtdesk-name' ).fill( 'Only A Name' );
		await page.evaluate( () => {
			document.querySelector( 'form.qtdesk-form' ).addEventListener( 'submit', ( e ) => e.preventDefault() );
		} );
		await page.locator( 'button[name="qtdesk_submit"]' ).click();
		await expect( page.locator( 'button[name="qtdesk_submit"]' ) ).toBeDisabled();
	} );
} );

test.describe( 'Order contents', () => {
	test( 'a variation chosen from "Any" keeps the shopper\'s choice', async ( { page } ) => {
		await resetCounter( page );
		await page.goto( '/?qtdesk_ids=1' );
		const [ , parent, variation ] = ( await page.locator( 'body' ).innerText() ).trim().split( ':' );
		await page.goto( `/?add-to-cart=${ parent }&variation_id=${ variation }&attribute_finish=Smoked&quantity=1` );
		await submitRequest( page, { email: 'plank@example.com', name: 'Pia Plank' } );
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		const order = ( await dump( page ) ).find( ( o ) => o.includes( 'plank@example.com' ) );
		expect( order ).toContain( 'Sample Plank' );
		expect( order ).toContain( 'Finish=Smoked' );
	} );

	test( 'coupons are only noted on the quote and not used up', async ( { page } ) => {
		await resetCounter( page );
		await addTile( page, '2' );
		await page.goto( '/?qtdesk_coupon=save10' );
		await page.goto( '/cart/' );
		await expect( page.locator( 'body' ) ).toContainText( /save10/i ); // The coupon really is in the cart.
		await submitRequest( page, { email: 'coupon@example.com', name: 'Cora Coupon' } );
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		const order = ( await dump( page ) ).find( ( o ) => o.includes( 'coupon@example.com' ) );
		expect( order ).toContain( 'save10' ); // In an order note.
		expect( order ).toContain( 'not applied' );
		await page.goto( '/?qtdesk_usage=1' );
		await expect( page.locator( 'body' ) ).toContainText( 'usage:0' );
	} );
} );

test.describe( 'Per-address limits', () => {
	test( 'one e-mail address can send three requests an hour, the fourth is refused', async ( { page } ) => {
		await resetCounter( page );
		for ( const qty of [ '1', '2', '3' ] ) {
			await addTile( page, qty ); // A different cart each time, so none is mistaken for a double click.
			await submitRequest( page, { email: 'limit@example.com' } );
			await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		}
		await addTile( page, '4' );
		await submitRequest( page, { email: 'limit@example.com' } );
		await expect( page.locator( '#qtdesk-errors' ) ).toContainText( 'several requests' );
		expect( ( await dump( page ) ).filter( ( o ) => o.includes( 'limit@example.com' ) ).length ).toBe( 3 );
		await resetCounter( page );
	} );

	test( 'a paying customer is not tagged as overflow when the shop-wide cap is reached', async ( { page } ) => {
		await resetCounter( page );
		await page.goto( '/?qtdesk_set_cap=1' );
		await addTile( page, '1' );
		await submitRequest( page, { email: 'guest1@example.com' } ); // Uses up the cap of 1.
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		await userLogin( page, 'payer' );
		await addTile( page, '2' );
		await submitRequest( page, { email: 'payer@example.com' } );
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		const rows = await dump( page );
		expect( rows.find( ( o ) => o.includes( 'payer@example.com' ) ) ).toContain( 'payer@example.com|qtdesk||1|GB' ); // No overflow tag.
		await page.goto( '/?qtdesk_set_cap=30' );
		await resetCounter( page );
	} );
} );

test.describe( 'Cart rules of other plugins', () => {
	test( 'a rule that blocks checkout also blocks the request, and nothing is created', async ( { page, context, baseURL } ) => {
		await resetCounter( page );
		await addTile( page );
		await context.addCookies( [ { name: 'qtdesk_block_cart', value: '1', url: baseURL } ] );
		await submitRequest( page, { email: 'block@example.com' } );
		await expect( page.locator( '#qtdesk-errors' ) ).toContainText( 'needs attention' );
		await context.clearCookies( { name: 'qtdesk_block_cart' } );
		await page.goto( '/?qtdesk_dump=1' );
		await expect( page.locator( 'body' ) ).not.toContainText( 'block@example.com' );
	} );
} );

test.describe( 'Shop-wide counter', () => {
	test( 'counts 1, 2, 3 on an empty hour without an object cache', async ( { page } ) => {
		await resetCounter( page );
		await page.goto( '/?qtdesk_bump=1' );
		await expect( page.locator( 'body' ) ).toContainText( 'bump:1,2,3' );
		await resetCounter( page );
	} );
} );

test.describe( 'Hourly limits', () => {
	test( 'over the cap requests are still saved; over the ceiling they are refused', async ( { page } ) => {
		await adminLogin( page );
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=qtdesk' );
		await page.locator( '#mainform' ).evaluate( ( f ) => {
			f.noValidate = true;
		} );
		await page.locator( '#qtdesk_global_cap' ).fill( '1' );
		const save = page.locator( 'button[name="save"]' );
		await save.evaluate( ( b ) => {
			b.removeAttribute( 'disabled' );
			b.removeAttribute( 'aria-disabled' );
		} );
		await Promise.all( [ page.waitForNavigation(), save.click( { force: true } ) ] );

		const shopper = await page.context().browser().newContext( { baseURL: page.url().split( '/wp-admin' )[ 0 ] } );
		const guest = await shopper.newPage();
		await resetCounter( guest );

		for ( const n of [ 1, 2 ] ) {
			await addTile( guest );
			await submitRequest( guest, { email: `cap${ n }@example.com` } );
			await expect( guest.locator( 'body' ) ).toContainText( 'Thank you' ); // 1 = normal, 2 = over the cap, saved quietly.
		}
		await addTile( guest );
		await submitRequest( guest, { email: 'cap3@example.com' } );
		await expect( guest.locator( '#qtdesk-errors' ) ).toContainText( 'We cannot take more requests' ); // Over the ceiling.
		await shopper.close();
		await page.goto( '/?qtdesk_dump=1' );
		const dump = await page.locator( 'body' ).innerText();
		expect( dump ).toContain( 'cap1@example.com|qtdesk||1|GB' ); // Within the cap: normal.
		expect( dump ).toContain( 'cap2@example.com|qtdesk|yes|1|GB' ); // Over the cap: saved quietly, tagged.
		expect( dump ).not.toContain( 'cap3@example.com' ); // Over the ceiling: nothing created.

		// Put the default back for any later test.
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=qtdesk' );
		await page.locator( '#qtdesk_global_cap' ).fill( '30' );
		await save.evaluate( ( b ) => {
			b.removeAttribute( 'disabled' );
			b.removeAttribute( 'aria-disabled' );
		} );
		await Promise.all( [ page.waitForNavigation(), save.click( { force: true } ) ] );
		await resetCounter( page );
	} );
} );

async function text( page, query ) {
	await page.goto( '/?' + query );
	return ( await page.locator( 'body' ).innerText() ).trim();
}

async function orderId( page, email ) {
	return ( await text( page, 'qtdesk_order_id=' + encodeURIComponent( email ) ) ).replace( 'id:', '' );
}

test.describe( 'Emails', () => {
	test( 'a request emails the shop and the customer, and the customer email repeats nothing typed', async ( { page } ) => {
		await resetCounter( page );
		await addTile( page, '2' );
		await submitRequest( page, { email: 'mail@example.com', name: 'Mallory <b>Injected</b>', message: 'Secret message text' } );
		await expect( page.locator( 'body' ) ).toContainText( 'Thank you' );
		const mails = ( await text( page, 'qtdesk_mails=1' ) ).replace( 'mails:', '' ).split( '@@' );
		const toCustomer = mails.find( ( m ) => m.startsWith( 'mail@example.com|' ) );
		const toShop = mails.find( ( m ) => m.includes( 'New quote request' ) );
		expect( toCustomer ).toBeTruthy();
		expect( toShop ).toBeTruthy();
		expect( toCustomer ).toContain( 'Sample Tile' );
		expect( toCustomer ).not.toContain( 'Mallory' );
		expect( toCustomer ).not.toContain( 'Injected' );
		expect( toCustomer ).not.toContain( 'Secret message text' );
		expect( toShop ).toContain( 'Secret message text' ); // The shop sees what the customer wrote.
	} );

	test( 'above the cap there is no customer email and only one shop notice an hour', async ( { page } ) => {
		await resetCounter( page );
		await page.goto( '/?qtdesk_set_cap=1' );
		for ( const n of [ 1, 2, 3 ] ) {
			await addTile( page, String( n ) );
			await submitRequest( page, { email: `cap${ n }@example.com` } ); // 1 normal, 2 and 3 over the cap but under the ceiling of 2.
		}
		const mails = ( await text( page, 'qtdesk_mails=1' ) ).replace( 'mails:', '' ).split( '@@' );
		expect( mails.filter( ( m ) => m.startsWith( 'cap1@example.com|' ) ).length ).toBe( 1 );
		expect( mails.filter( ( m ) => m.startsWith( 'cap2@example.com|' ) ).length ).toBe( 0 );
		expect( mails.filter( ( m ) => m.startsWith( 'cap3@example.com|' ) ).length ).toBe( 0 );
		// Both requests above the cap together produced exactly one shop notice.
		const overflowNotices = mails.filter( ( m ) => /New quote request/.test( m ) && /cap2|cap3/.test( m ) );
		expect( overflowNotices.length ).toBe( 1 );
		await page.goto( '/?qtdesk_set_cap=30' );
		await resetCounter( page );
	} );
} );

test.describe( 'Sending a quote', () => {
	test( 'Send quote makes the order payable, emails the pay link with the expiry, and re-sending overwrites the expiry', async ( { page, browser, baseURL } ) => {
		await resetCounter( page );
		await addTile( page, '2' );
		await submitRequest( page, { email: 'quote@example.com', name: 'Quinn Quote' } );
		const id = await orderId( page, 'quote@example.com' );
		await adminLogin( page );
		const send = async () => {
			await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ id }` );
			await page.locator( 'select[name="wc_order_action"]' ).selectOption( 'qtdesk_send_quote' );
			await Promise.all( [ page.waitForNavigation(), page.locator( 'button.save_order, .save_order' ).first().click() ] );
		};
		await send();
		const first = await text( page, 'qtdesk_state=' + id );
		expect( first ).toContain( 'state:pending' );
		const expires1 = Number( first.match( /expires:(\d+)/ )[ 1 ] );
		expect( expires1 ).toBeGreaterThan( Date.now() / 1000 + 13 * 86400 );
		const mails = ( await text( page, 'qtdesk_mails=1' ) ).replace( 'mails:', '' ).split( '@@' );
		const invoice = mails.filter( ( m ) => m.startsWith( 'quote@example.com|' ) ).pop();
		expect( invoice ).toContain( 'order-pay' );
		expect( invoice ).toContain( 'valid until' );

		// The customer (a guest with the link) can open the pay page.
		const payUrl = first.match( /payurl:(\S+)/ )[ 1 ];
		const guest = await browser.newContext();
		const gp = await guest.newPage();
		await gp.goto( payUrl );
		await expect( gp.locator( '#order_review, form#order_review' ) ).toBeVisible();

		// Sending again overwrites the expiry.
		await page.goto( '/?qtdesk_expire=' + id );
		await send();
		const second = await text( page, 'qtdesk_state=' + id );
		expect( Number( second.match( /expires:(\d+)/ )[ 1 ] ) ).toBeGreaterThan( Date.now() / 1000 + 13 * 86400 );

		// An expired quote cannot be paid.
		await page.goto( '/?qtdesk_expire=' + id );
		await gp.goto( payUrl );
		await expect( gp.locator( 'body' ) ).toContainText( 'This quote has expired' );
		await expect( gp.locator( '#place_order' ) ).toHaveCount( 0 );
		// Without the right order key the page does not reveal that the quote expired.
		await gp.goto( payUrl.replace( /key=[^&]+/, 'key=wc_order_wrong' ) );
		await expect( gp.locator( 'body' ) ).not.toContainText( 'This quote has expired' );
		await guest.close();
	} );
} );

test.describe( 'Daily clean-up', () => {
	test( 'cancels expired quotes and old untouched requests without emailing the customer, and leaves fresh ones', async ( { page } ) => {
		await resetCounter( page );
		await addTile( page, '1' );
		await submitRequest( page, { email: 'sweep@example.com', name: 'Old Request' } );
		const oldId = await orderId( page, 'sweep@example.com' );
		await page.goto( '/?qtdesk_age=' + oldId );
		await addTile( page, '2' );
		await submitRequest( page, { email: 'guest1@example.com', name: 'Fresh Request' } );
		const freshId = await orderId( page, 'guest1@example.com' );
		await page.goto( '/?qtdesk_sweep=1' );
		expect( await text( page, 'qtdesk_state=' + oldId ) ).toContain( 'state:cancelled' );
		expect( await text( page, 'qtdesk_state=' + freshId ) ).toContain( 'state:qtdesk-requested' );
		const mails = ( await text( page, 'qtdesk_mails=1' ) ).replace( 'mails:', '' ).split( '@@' );
		expect( mails.filter( ( m ) => /cancelled/i.test( m.split( '|' )[ 1 ] || '' ) ).length ).toBe( 0 );
	} );

	test( 'cancels expired sent quotes (also failed ones) quietly, keeps valid ones, even with deferred emails', async ( { page } ) => {
		await resetCounter( page );
		const ids = {};
		for ( const [ key, email ] of [ [ 'expired', 'sweep@example.com' ], [ 'valid', 'quote@example.com' ], [ 'failed', 'mail@example.com' ] ] ) {
			await addTile( page, '2' );
			await submitRequest( page, { email, name: 'Sweep ' + key } );
			ids[ key ] = await orderId( page, email );
		}
		await adminLogin( page );
		for ( const id of Object.values( ids ) ) {
			await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ id }` );
			await page.locator( 'select[name="wc_order_action"]' ).selectOption( 'qtdesk_send_quote' );
			await Promise.all( [ page.waitForNavigation(), page.locator( 'button.save_order, .save_order' ).first().click() ] );
		}
		await page.goto( '/?qtdesk_expire=' + ids.expired );
		await page.goto( '/?qtdesk_expire=' + ids.failed + '&to=failed' );
		await page.goto( '/?qtdesk_sweep=1&defer=1' );
		expect( await text( page, 'qtdesk_state=' + ids.expired ) ).toContain( 'state:cancelled' );
		expect( await text( page, 'qtdesk_state=' + ids.failed ) ).toContain( 'state:cancelled' );
		expect( await text( page, 'qtdesk_state=' + ids.valid ) ).toContain( 'state:pending' );
		const mails = ( await text( page, 'qtdesk_mails=1' ) ).replace( 'mails:', '' ).split( '@@' );
		expect( mails.filter( ( m ) => /cancelled/i.test( m.split( '|' )[ 1 ] || '' ) ).length ).toBe( 0 );
	} );
} );

test.describe( 'Uninstall', () => {
	test( 'cancels what is open without emails, notes valid quotes, removes the plugin data, keeps every order', async ( { page } ) => {
		await resetCounter( page );
		const paid = ( await text( page, 'qtdesk_make_orders=1' ) ).replace( 'ids:', '' ).split( ',' );
		const ids = {};
		for ( const [ key, email ] of [ [ 'open', 'sweep@example.com' ], [ 'valid', 'quote@example.com' ], [ 'expired', 'mail@example.com' ] ] ) {
			await addTile( page, '2' );
			await submitRequest( page, { email, name: 'Uninstall ' + key } );
			ids[ key ] = await orderId( page, email );
		}
		await adminLogin( page );
		for ( const id of [ ids.valid, ids.expired ] ) {
			await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ id }` );
			await page.locator( 'select[name="wc_order_action"]' ).selectOption( 'qtdesk_send_quote' );
			await Promise.all( [ page.waitForNavigation(), page.locator( 'button.save_order, .save_order' ).first().click() ] );
		}
		await page.goto( '/?qtdesk_expire=' + ids.expired );
		await page.goto( '/?qtdesk_set_cap=7' );
		expect( await text( page, 'qtdesk_info=1' ) ).toMatch( /page:1\|cap:set\|rows:[1-9]/ );

		await page.goto( '/?qtdesk_uninstall=1' );

		expect( await text( page, 'qtdesk_state=' + ids.open ) ).toContain( 'state:cancelled' );
		expect( await text( page, 'qtdesk_state=' + ids.expired ) ).toContain( 'state:cancelled' );
		const valid = await text( page, 'qtdesk_state=' + ids.valid );
		expect( valid ).toContain( 'state:pending' );
		expect( valid ).toContain( 'expires:0' );
		expect( await text( page, 'qtdesk_notes=' + ids.valid ) ).toContain( 'no longer expires' );
		expect( await text( page, 'qtdesk_info=1' ) ).toContain( 'page:0|cap:none|rows:0' );
		expect( await text( page, 'qtdesk_state=' + paid[ 0 ] ) ).toContain( 'state:processing' ); // Other orders are never touched.
		expect( await text( page, 'qtdesk_state=' + paid[ 1 ] ) ).toContain( 'state:completed' );
		const mails = ( await text( page, 'qtdesk_mails=1' ) ).replace( 'mails:', '' ).split( '@@' );
		expect( mails.filter( ( m ) => /cancelled/i.test( m.split( '|' )[ 1 ] || '' ) ).length ).toBe( 0 );

		await page.goto( '/?qtdesk_restore=1' ); // Put the test store back for any later tests.
	} );
} );

test.describe( 'Taxes on quotes', () => {
	test.afterEach( async ( { page } ) => {
		await page.goto( '/?qtdesk_taxoff=1' );
	} );

	const sendFromAdmin = async ( page, id ) => {
		await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ id }` );
		await page.locator( 'select[name="wc_order_action"]' ).selectOption( 'qtdesk_send_quote' );
		await Promise.all( [ page.waitForNavigation(), page.locator( 'button.save_order, .save_order' ).first().click() ] );
	};

	test( 'exclusive 20% tax with a coupon in the cart; after the shop edits a line and adds shipping, Send quote taxes the new amounts', async ( { page } ) => {
		await resetCounter( page );
		await page.goto( '/?qtdesk_taxon=excl' );
		await addTile( page, '10' ); // 10 x 30 = 300 net.
		await page.goto( '/?qtdesk_coupon=save10' );
		await submitRequest( page, { email: 'coupon@example.com', name: 'Tax Excl' } );
		const id = await orderId( page, 'coupon@example.com' );
		// The quote ignores the coupon: 300 + 20% = 360.
		expect( await text( page, 'qtdesk_state=' + id ) ).toContain( 'total:360' );

		await adminLogin( page );
		await page.goto( '/?qtdesk_edit=' + id );
		await sendFromAdmin( page, id );
		// (240 + 50 shipping) x 20% = 58 tax; 290 + 58 = 348.
		expect( await text( page, 'qtdesk_state=' + id ) ).toContain( 'total:348' );
	} );

	for ( const keep of [ false, true ] ) {
		test( `inclusive prices, shop in Switzerland, customer in Germany, location-adjusted prices ${ keep ? 'OFF' : 'ON' }: quote and Send quote equal a real checkout`, async ( { page } ) => {
			await resetCounter( page );
			await page.goto( '/?qtdesk_taxon=incl' + ( keep ? '&keep=1' : '' ) );
			await addTile( page, '1' );
			const real = ( await text( page, 'qtdesk_checkout_total=1' ) ).replace( 'real:', '' );
			expect( Number( real ) ).toBeGreaterThan( 0 );
			await submitRequest( page, { email: 'plank@example.com', name: 'Tax Incl', country: 'DE', postcode: '10115', address: 'Strasse 1' } );
			const id = await orderId( page, 'plank@example.com' );
			const quoted = ( await text( page, 'qtdesk_state=' + id ) ).match( /total:([\d.]+)/ )[ 1 ];
			expect( Number( quoted ) ).toBeCloseTo( Number( real ), 2 );
			await adminLogin( page );
			await sendFromAdmin( page, id );
			const sent = ( await text( page, 'qtdesk_state=' + id ) ).match( /total:([\d.]+)/ )[ 1 ];
			expect( Number( sent ) ).toBeCloseTo( Number( real ), 2 );
		} );
	}
} );

test.describe( 'WooCommerce unpaid-order clean-up', () => {
	test( 'WooCommerce does not cancel a sent quote that is waiting for payment', async ( { page } ) => {
		await resetCounter( page );
		await addTile( page, '2' );
		await submitRequest( page, { email: 'quote@example.com', name: 'Core Cancel' } );
		const id = await orderId( page, 'quote@example.com' );
		await adminLogin( page );
		await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ id }` );
		await page.locator( 'select[name="wc_order_action"]' ).selectOption( 'qtdesk_send_quote' );
		await Promise.all( [ page.waitForNavigation(), page.locator( 'button.save_order, .save_order' ).first().click() ] );
		await page.goto( '/?qtdesk_core_cancel=' + id );
		expect( await text( page, 'qtdesk_state=' + id ) ).toContain( 'state:pending' );
	} );
} );

test.describe( 'Uninstall on both order storages', () => {
	for ( const storage of [ 'legacy', 'hpos' ] ) {
		test( `with ${ storage } storage only the open request is cancelled; paid and other orders are untouched`, async ( { page } ) => {
			try {
				await page.goto( '/?qtdesk_storage=' + storage );
				// Prove the switch took effect, or this test would pass on the wrong storage.
				expect( await text( page, 'qtdesk_storage_now=1' ) ).toContain( 'hpos:' + ( 'legacy' === storage ? 'no' : 'yes' ) );
				await resetCounter( page );
				const ids = ( await text( page, 'qtdesk_make_orders=1' ) ).replace( 'ids:', '' ).split( ',' );
				await addTile( page, '2' );
				await submitRequest( page, { email: 'sweep@example.com', name: 'Storage ' + storage } );
				const requestId = await orderId( page, 'sweep@example.com' );
				expect( await text( page, 'qtdesk_state=' + requestId ) ).toContain( 'state:qtdesk-requested' );

				await page.goto( '/?qtdesk_uninstall=1' );

				expect( await text( page, 'qtdesk_state=' + requestId ) ).toContain( 'state:cancelled' );
				expect( await text( page, 'qtdesk_state=' + ids[ 0 ] ) ).toContain( 'state:processing' );
				expect( await text( page, 'qtdesk_state=' + ids[ 1 ] ) ).toContain( 'state:completed' );
				expect( await text( page, 'qtdesk_state=' + ids[ 2 ] ) ).toContain( 'state:pending' );
			} finally {
				await page.goto( '/?qtdesk_restore=1' );
				await page.goto( '/?qtdesk_storage=hpos' );
			}
		} );
	}
} );
