<?php
/**
 * Reading the rows a return is worked out from.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Traits\Returns;

use SugarCommerce\Tax\Table;

/**
 * A row as Returns describes it, whatever the caller left out, and a rate
 * as the returns keep and compare it.
 *
 * Part of Returns: only the class uses it.
 *
 * @since 1.0.0
 */
trait Rows {

	/**
	 * One row as the class describes it, every key there and of its type.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $row A row; any key missing.
	 *
	 * @return array{currency: string, country: string, state: string, rate_id: int|string, rate: float, reverse_charge: bool, vat_number: string, placed: string, orders: int, taxable: int, tax: int, refunds: int, refunded_taxable: int, refunded_tax: int}
	 */
	private static function read( mixed $row ): array {
		$row = (array) $row;
		$id  = $row['rate_id'] ?? 0;

		$read = [
			'currency'       => strtoupper( trim( (string) ( $row['currency'] ?? '' ) ) ),
			'country'        => strtoupper( trim( (string) ( $row['country'] ?? '' ) ) ),
			'state'          => trim( (string) ( $row['state'] ?? '' ) ),
			'rate_id'        => is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ? (int) $id : (string) $id,
			'rate'           => self::rate( (float) ( $row['rate'] ?? 0 ) ),
			'reverse_charge' => (bool) ( $row['reverse_charge'] ?? false ),
			'vat_number'     => trim( (string) ( $row['vat_number'] ?? '' ) ),
			'placed'         => trim( (string) ( $row['placed'] ?? '' ) ),
		];

		foreach ( self::SUMS as $sum ) {
			$read[ $sum ] = (int) ( $row[ $sum ] ?? 0 );
		}

		return $read;
	}

	/**
	 * A rate as the returns keep it: 0 to 100, to as many places as a
	 * rate may have (Table::DECIMALS).
	 *
	 * @since 1.0.0
	 *
	 * @param float $rate Percent.
	 *
	 * @return float
	 */
	private static function rate( float $rate ): float {
		return round( max( 0.0, min( 100.0, $rate ) ), Table::DECIMALS );
	}

	/**
	 * A rate as part of a key: the same rate is the same text however it
	 * was worked out.
	 *
	 * @since 1.0.0
	 *
	 * @param float $rate Percent.
	 *
	 * @return string
	 */
	private static function rate_key( float $rate ): string {
		return number_format( $rate, Table::DECIMALS, '.', '' );
	}
}
