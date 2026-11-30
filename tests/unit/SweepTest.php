<?php
/**
 * Tests for which quote orders the daily clean-up cancels.
 *
 * @package QuoteDesk
 */

use PHPUnit\Framework\TestCase;

/**
 * Qtdesk_Sweep::should_cancel().
 */
class SweepTest extends TestCase {

	const NOW = 10000000;

	/**
	 * An unanswered request is cancelled only after the set number of days.
	 */
	public function test_untouched_request() {
		$day = 86400;
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'qtdesk-requested', 0, self::NOW - 29 * $day, self::NOW, 30 ) );
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'qtdesk-requested', 0, self::NOW - 30 * $day, self::NOW, 30 ) );
		$this->assertTrue( Qtdesk_Sweep::should_cancel( 'qtdesk-requested', 0, self::NOW - 31 * $day, self::NOW, 30 ) );
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'qtdesk-requested', 0, 0, self::NOW, 30 ) ); // No creation date: leave it.
	}

	/**
	 * A sent quote is cancelled once its expiry has passed, and not before.
	 */
	public function test_sent_quote() {
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'pending', self::NOW + 100, 0, self::NOW, 30 ) );
		$this->assertTrue( Qtdesk_Sweep::should_cancel( 'pending', self::NOW - 1, 0, self::NOW, 30 ) );
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'pending', 0, 0, self::NOW, 30 ) ); // Never sent.
	}

	/**
	 * A failed payment follows the same rule: only when the quote has expired.
	 */
	public function test_failed_quote() {
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'failed', self::NOW + 100, 0, self::NOW, 30 ) );
		$this->assertTrue( Qtdesk_Sweep::should_cancel( 'failed', self::NOW - 1, 0, self::NOW, 30 ) );
		$this->assertFalse( Qtdesk_Sweep::should_cancel( 'failed', 0, 0, self::NOW, 30 ) );
	}

	/**
	 * Paid, finished or cancelled orders are never touched.
	 */
	public function test_other_statuses_are_left_alone() {
		foreach ( array( 'processing', 'completed', 'on-hold', 'cancelled', 'refunded' ) as $status ) {
			$this->assertFalse( Qtdesk_Sweep::should_cancel( $status, self::NOW - 1, 1, self::NOW, 30 ), $status );
		}
	}

	/**
	 * Cancellation emails are switched off only for orders the clean-up cancelled.
	 */
	public function test_silence_email() {
		$flagged = new class() extends WC_Order {
			/**
			 * Meta stand-in.
			 *
			 * @param string $key Key.
			 * @return string
			 */
			public function get_meta( $key ) {
				return '_qtdesk_auto_cancelled' === $key ? 'yes' : '';
			}
		};
		$plain = new WC_Order();
		$this->assertFalse( Qtdesk_Sweep::silence_email( true, $flagged ) );
		$this->assertTrue( Qtdesk_Sweep::silence_email( true, $plain ) );
		$this->assertTrue( Qtdesk_Sweep::silence_email( true, null ) );
		$this->assertFalse( Qtdesk_Sweep::silence_email( false, $plain ) );
	}
}
