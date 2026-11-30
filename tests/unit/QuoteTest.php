<?php
/**
 * Tests for the quote expiry arithmetic.
 *
 * @package QuoteDesk
 */

use PHPUnit\Framework\TestCase;

/**
 * Qtdesk_Quote pure helpers.
 */
class QuoteTest extends TestCase {

	/**
	 * Expiry is N whole days after sending, and never less than one day.
	 */
	public function test_expiry_from() {
		// 1 Jan 1970 00:16:40 UTC: the quote lasts until the end of the last day (UTC).
		$this->assertSame( 15 * 86400 - 1, Qtdesk_Quote::expiry_from( 1000, 14 ) );
		$this->assertSame( 2 * 86400 - 1, Qtdesk_Quote::expiry_from( 1000, 0 ) );
		$this->assertSame( 2 * 86400 - 1, Qtdesk_Quote::expiry_from( 1000, -5 ) );
		// In the shop's time zone (Zurich is UTC+1 in January 1970) the day ends an hour earlier in UTC.
		$this->assertSame( 15 * 86400 - 1 - 3600, Qtdesk_Quote::expiry_from( 1000, 14, new DateTimeZone( 'Europe/Zurich' ) ) );
		// Late on the sending day the last valid day is still the full N days later.
		$this->assertSame( 15 * 86400 - 1, Qtdesk_Quote::expiry_from( 86399, 14 ) );
	}

	/**
	 * Only a stored, passed expiry counts as expired.
	 */
	public function test_is_expired() {
		$this->assertFalse( Qtdesk_Quote::is_expired( 0, 5000 ) );
		$this->assertFalse( Qtdesk_Quote::is_expired( 5000, 5000 ) );
		$this->assertFalse( Qtdesk_Quote::is_expired( 5001, 5000 ) );
		$this->assertTrue( Qtdesk_Quote::is_expired( 4999, 5000 ) );
		$this->assertFalse( Qtdesk_Quote::is_expired( '', 5000 ) );
	}

	/**
	 * Anything that is not an order is not a quote.
	 */
	public function test_is_quote_rejects_non_orders() {
		$this->assertFalse( Qtdesk_Quote::is_quote( null ) );
		$this->assertFalse( Qtdesk_Quote::is_quote( false ) );
		$this->assertFalse( Qtdesk_Quote::is_quote( 'order' ) );
	}
}
