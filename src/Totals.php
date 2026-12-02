<?php
/**
 * An order's figures: each line's subtotal, discount, tax and total, and theirs together.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

use InvalidArgumentException;
use SugarCommerce\Money\Money;

/**
 * The arithmetic between a basket and what is charged for it.
 *
 * Given each line's amount and its tax rate, and a discount, this works out
 * what each line comes to and what the order does, in minor units, so that
 * every column adds up: the lines' discounts sum to the order's, their tax
 * to its tax, their totals to its total. Nothing is rounded twice.
 *
 * **The discount** is worked out once, on the order -- a percentage of
 * what it applies to, or a fixed amount no larger than that -- and spread
 * over the lines it applies to in proportion to what each costs
 * (Money::allocate_by()). Per line, 10% off three lines of 3.33 would be
 * 0.33 three times; once, it is the 1.00 the buyer was promised.
 *
 * **The tax** is worked out once per rate, on what the lines at that rate
 * come to after their discount, and spread over them the same way. That
 * is how a VAT invoice states it -- each rate, what was taxed at it, and
 * the tax -- and it keeps the order's tax exactly the rate of its total.
 *
 * **Prices that include tax** (`$inclusive`) are what a buyer in Europe
 * expects to see: the price is what they pay, and the tax is the part of
 * it that is the state's -- 20% VAT inside 12.00 is 2.00, not 2.40. The
 * line's subtotal is the price as listed and its total is that less the
 * discount; the tax is inside both. Prices that exclude it have the tax
 * added: subtotal, less discount, plus tax. Either way `amount_subtotal`
 * is what the prices add up to as the shop listed them -- which is what
 * Stripe means by it too, so orders from either sum the same way.
 *
 * @since 1.0.0
 */
final class Totals {

	/**
	 * Decimal places of a rate that are honoured, as a power of ten: 25.5%
	 * is 255,000 of these.
	 *
	 * @since 1.0.0
	 */
	private const int RATE_SCALE = 10_000;

	/**
	 * Work out an order.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int|string, array{amount: int, rate?: float|int, discountable?: bool}> $lines
	 *        Each line by a key of the caller's: `amount`, what it costs
	 *        (unit price × quantity, minor units, as listed); `rate`, its tax
	 *        rate in percent (0 when it is not taxed); `discountable`,
	 *        whether the discount applies to it (true).
	 * @param array{percent?: float|int, amount?: int} $discount
	 *        `percent` off what it applies to, or a fixed `amount` off it in
	 *        minor units; empty for none.
	 * @param bool $inclusive Whether the amounts already include their tax.
	 *
	 * @return array{
	 *     lines: array<int|string, array{amount_subtotal: int, amount_discount: int, amount_tax: int, amount_total: int, rate: float}>,
	 *     rates: array<string, array{rate: float, net: int, tax: int}>,
	 *     amount_subtotal: int,
	 *     amount_discount: int,
	 *     amount_tax: int,
	 *     amount_total: int
	 * } The lines by the same keys, in the same order; each rate's net and
	 *   tax, for an invoice; and the order's four figures.
	 *
	 * @throws InvalidArgumentException When an amount is not a whole number
	 *                                  of nought or more, or a rate or a
	 *                                  percentage is not between 0 and 100.
	 */
	public static function calculate( array $lines, array $discount = [], bool $inclusive = false ): array {
		$amounts      = [];
		$rates        = [];
		$discountable = [];

		foreach ( $lines as $key => $line ) {
			$amount = $line['amount'] ?? null;

			if ( ! is_int( $amount ) || $amount < 0 ) {
				throw new InvalidArgumentException( 'A line\'s amount must be a whole number of nought or more.' );
			}

			$amounts[ $key ] = $amount;
			$rates[ $key ]   = self::rate( $line['rate'] ?? 0 );

			if ( (bool) ( $line['discountable'] ?? true ) ) {
				$discountable[ $key ] = $amount;
			}
		}

		$discounts = self::discounts( $discountable, $discount ) + array_fill_keys( array_keys( $amounts ), 0 );
		$taxes     = array_fill_keys( array_keys( $amounts ), 0 );
		$summary   = [];

		// One rate at a time: what the lines at it come to after their
		// discount, the tax on that, and the tax shared back out.
		foreach ( array_unique( $rates ) as $rate ) {
			$bases = [];

			foreach ( $rates as $key => $line_rate ) {
				if ( $line_rate === $rate ) {
					$bases[ $key ] = $amounts[ $key ] - $discounts[ $key ];
				}
			}

			$base = array_sum( $bases );
			$tax  = $inclusive ? self::included( $base, $rate ) : self::added( $base, $rate );

			if ( $tax > 0 ) {
				foreach ( Money::allocate_by( $tax, $bases ) as $key => $share ) {
					$taxes[ $key ] = $share;
				}
			}

			$summary[ self::label( $rate ) ] = [
				'rate' => $rate,
				'net'  => $inclusive ? $base - $tax : $base,
				'tax'  => $tax,
			];
		}

		$out = [];

		foreach ( $amounts as $key => $amount ) {
			$out[ $key ] = [
				'amount_subtotal' => $amount,
				'amount_discount' => $discounts[ $key ],
				'amount_tax'      => $taxes[ $key ],
				'amount_total'    => $amount - $discounts[ $key ] + ( $inclusive ? 0 : $taxes[ $key ] ),
				'rate'            => $rates[ $key ],
			];
		}

		return [
			'lines'           => $out,
			'rates'           => $summary,
			'amount_subtotal' => array_sum( array_column( $out, 'amount_subtotal' ) ),
			'amount_discount' => array_sum( array_column( $out, 'amount_discount' ) ),
			'amount_tax'      => array_sum( array_column( $out, 'amount_tax' ) ),
			'amount_total'    => array_sum( array_column( $out, 'amount_total' ) ),
		];
	}

	/**
	 * What a discount takes off, line by line.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int|string, int>                   $amounts  What each line it applies to costs.
	 * @param array{percent?: float|int, amount?: int} $discount The discount.
	 *
	 * @return array<int|string, int> Each line's share; none when nothing is taken off.
	 *
	 * @throws InvalidArgumentException When the discount is not one.
	 */
	public static function discounts( array $amounts, array $discount ): array {
		$base = array_sum( $amounts );

		if ( isset( $discount['percent'] ) ) {
			$percent = $discount['percent'];

			if ( ! is_int( $percent ) && ! is_float( $percent ) || ! is_finite( (float) $percent ) || $percent < 0 || $percent > 100 ) {
				throw new InvalidArgumentException( 'A discount\'s percentage must be between 0 and 100.' );
			}

			$off = Money::percentage( $base, (float) $percent );
		} elseif ( isset( $discount['amount'] ) ) {
			if ( ! is_int( $discount['amount'] ) || $discount['amount'] < 0 ) {
				throw new InvalidArgumentException( 'A discount\'s amount must be a whole number of nought or more.' );
			}

			// Never more than there is to take it off: a £10 code on a £6
			// basket makes it free, not £4 owed to the buyer.
			$off = min( $discount['amount'], $base );
		} else {
			$off = 0;
		}

		if ( $off < 1 || $base < 1 ) {
			return [];
		}

		return Money::allocate_by( $off, $amounts );
	}

	/**
	 * The tax added to an amount that does not include it.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $net  Minor units.
	 * @param float $rate Percent.
	 *
	 * @return int Rounded half up.
	 */
	public static function added( int $net, float $rate ): int {
		return $rate > 0 && $net > 0 ? Money::percentage( $net, $rate ) : 0;
	}

	/**
	 * The tax inside an amount that includes it.
	 *
	 * gross × rate ÷ (100 + rate), in integers and rounded half up: 12.00
	 * at 20% holds 2.00, 10.00 holds 1.67. Through a float, 25.5% inside a
	 * round amount misses the half it should round up from.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $gross Minor units.
	 * @param float $rate  Percent.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When the amount is too large to work
	 *                                  out exactly.
	 */
	public static function included( int $gross, float $rate ): int {
		if ( $rate <= 0 || $gross < 1 ) {
			return 0;
		}

		$scaled      = (int) round( $rate * self::RATE_SCALE );
		$denominator = 100 * self::RATE_SCALE + $scaled;

		if ( $gross > intdiv( PHP_INT_MAX, $scaled ) ) {
			throw new InvalidArgumentException( 'That amount is larger than this system can work tax out of exactly.' );
		}

		$product = $gross * $scaled;
		$tax     = intdiv( $product, $denominator );

		if ( 2 * ( $product % $denominator ) >= $denominator ) {
			++$tax;
		}

		return $tax;
	}

	/**
	 * A rate, checked.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $rate Percent.
	 *
	 * @return float
	 *
	 * @throws InvalidArgumentException When it is not between 0 and 100.
	 */
	private static function rate( mixed $rate ): float {
		if ( ! is_int( $rate ) && ! is_float( $rate ) || ! is_finite( (float) $rate ) || $rate < 0 || $rate > 100 ) {
			throw new InvalidArgumentException( 'A tax rate must be a percentage between 0 and 100.' );
		}

		return round( (float) $rate, 4 );
	}

	/**
	 * A rate as a key: 20, 25.5.
	 *
	 * @since 1.0.0
	 *
	 * @param float $rate Percent.
	 *
	 * @return string
	 */
	private static function label( float $rate ): string {
		return rtrim( rtrim( number_format( $rate, 4, '.', '' ), '0' ), '.' );
	}
}
