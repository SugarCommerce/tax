<?php
/**
 * Naming a tax period as a return writes it.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Traits\Returns;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;

/**
 * A period, and the quarter a moment is in, in the seller's own time.
 *
 * Moments come in as UTC, as a database keeps them; a quarter is the
 * seller's, so a sale at 23:30 UTC on 30 September is in the fourth
 * quarter for a shop in Dublin in summer time and the third for one in
 * New York.
 *
 * Part of Returns: only the class uses it.
 *
 * @since 1.0.0
 */
trait Periods {

	/**
	 * A period as a return names it: "Q3.2026" when it is exactly a
	 * calendar quarter in the seller's time, its first and last days
	 * ("2026-07-01 – 2026-07-31") otherwise.
	 *
	 * @since 1.0.0
	 *
	 * @param string            $start The period's first moment, UTC.
	 * @param string            $end   The moment after it, UTC.
	 * @param DateTimeZone|null $zone  The seller's own time; UTC when null.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When a moment cannot be read.
	 */
	public static function period( string $start, string $end, ?DateTimeZone $zone = null ): string {
		$zone ??= new DateTimeZone( 'UTC' );
		$from   = self::moment( $start );
		$to     = self::moment( $end )->getTimestamp();
		$day    = $from->setTimezone( $zone );

		$first = '1' === $day->format( 'j' ) && '000000' === $day->format( 'His' ) && 1 === (int) $day->format( 'n' ) % 3;

		if ( $first && $day->modify( '+3 months' )->getTimestamp() === $to ) {
			return self::quarter( $start, $zone );
		}

		// The last day is the one the moment before the end is in.
		$last = ( new DateTimeImmutable( '@' . max( $from->getTimestamp(), $to - 1 ) ) )->setTimezone( $zone );

		return $day->format( 'Y-m-d' ) . ' – ' . $last->format( 'Y-m-d' );
	}

	/**
	 * The quarter a moment is in, in the seller's time: "Q3.2026", as an
	 * OSS return writes a tax period.
	 *
	 * @since 1.0.0
	 *
	 * @param string            $utc  A moment, UTC.
	 * @param DateTimeZone|null $zone The seller's own time; UTC when null.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the moment cannot be read.
	 */
	public static function quarter( string $utc, ?DateTimeZone $zone = null ): string {
		$at = self::moment( $utc )->setTimezone( $zone ?? new DateTimeZone( 'UTC' ) );

		return 'Q' . (string) (int) ceil( (int) $at->format( 'n' ) / 3 ) . '.' . $at->format( 'Y' );
	}

	/**
	 * A period as it sorts in time: "Q4.2025" before "Q1.2026", which as
	 * text it is not.
	 *
	 * @since 1.0.0
	 *
	 * @param string $period As period() or quarter() names it.
	 *
	 * @return string
	 */
	private static function in_order( string $period ): string {
		return 1 === preg_match( '/^Q([1-4])\.(\d{4})$/', $period, $match ) ? $match[2] . '-Q' . $match[1] : $period;
	}

	/**
	 * A moment written in UTC ("2026-07-01 00:00:00").
	 *
	 * An empty one is refused rather than read as now, as PHP would.
	 *
	 * @since 1.0.0
	 *
	 * @param string $utc A moment, UTC unless it names a zone of its own.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws InvalidArgumentException When it cannot be read.
	 */
	private static function moment( string $utc ): DateTimeImmutable {
		if ( '' === trim( $utc ) ) {
			throw new InvalidArgumentException( 'A moment is needed.' );
		}

		try {
			return new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			throw new InvalidArgumentException( 'A moment must be a date and time, UTC.', 0, $e );
		}
	}
}
