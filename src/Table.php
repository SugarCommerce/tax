<?php
/**
 * A shop's own tax rates: by country, or by state within one.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

use SugarCommerce\Tax\Traits\Table\Checks;

/**
 * The rates a shop owner keeps: each a country, a state or region within it
 * or none for the whole country, a rate and what the tax is called.
 *
 *     [ 'country' => 'US', 'state' => 'CA', 'rate' => 7.25, 'label' => 'Sales tax' ]
 *     [ 'country' => 'AU', 'state' => '',   'rate' => 10.0, 'label' => 'GST' ]
 *     [ 'country' => 'DE', 'state' => '',   'rate' => 19.0, 'label' => '' ]
 *
 * One table for everything a shop charges that is not in Rates, and for
 * anything in Rates it disagrees with: a row for Germany is Germany's rate,
 * whatever the built-in table says.
 *
 * **Which rate** a buyer pays is looked up in one order (lookup()): a row
 * for their country and state, then a row for their whole country, then
 * the standard VAT rate for a country whose VAT the shop charges, then
 * none. A buyer in Texas, in a shop with a row for California alone, pays
 * nothing; give the United States a row of its own and Texas pays that.
 *
 * **The reverse charge** is VAT's, and only VAT's: a business in the EU or
 * the UK with a VAT number the shop checked pays none, whether the rate came
 * from a row or the built-in table, and a business anywhere else pays what
 * a consumer does (charge(), Supply).
 *
 * **What a row may be** is check()'s to say, against the countries and the
 * regions the caller knows -- sugarcommerce/geo's, in a WordPress plugin;
 * this package needs neither. What is wrong comes back as codes, by row and
 * field, for the caller to word.
 *
 * @since 1.0.0
 */
final class Table {

	use Checks;

	/**
	 * Decimal places a rate may have: as many as Totals honours.
	 *
	 * 8.875% (New York City's sales tax) is three; a fifth would be lost
	 * in the arithmetic without anybody being told.
	 *
	 * @since 1.0.0
	 */
	public const int DECIMALS = 4;

	/**
	 * The longest a label may be: "Sales tax", "HST", "Consumption tax",
	 * with room to spare.
	 *
	 * @since 1.0.0
	 */
	public const int LABEL_LENGTH = 40;

	/**
	 * A row with no country.
	 *
	 * @since 1.0.0
	 */
	public const string NO_COUNTRY = 'no_country';

	/**
	 * A country the caller does not know.
	 *
	 * @since 1.0.0
	 */
	public const string UNKNOWN_COUNTRY = 'unknown_country';

	/**
	 * A state that is not one of its country's -- or any state at all,
	 * for a country with none.
	 *
	 * @since 1.0.0
	 */
	public const string UNKNOWN_STATE = 'unknown_state';

	/**
	 * A row with no rate.
	 *
	 * @since 1.0.0
	 */
	public const string NO_RATE = 'no_rate';

	/**
	 * A rate that is not a number from 0 to 100.
	 *
	 * @since 1.0.0
	 */
	public const string BAD_RATE = 'bad_rate';

	/**
	 * A rate finer than DECIMALS.
	 *
	 * @since 1.0.0
	 */
	public const string RATE_TOO_FINE = 'rate_too_fine';

	/**
	 * A label longer than LABEL_LENGTH.
	 *
	 * @since 1.0.0
	 */
	public const string LABEL_TOO_LONG = 'label_too_long';

	/**
	 * A second row for the same country and state.
	 *
	 * @since 1.0.0
	 */
	public const string DUPLICATE = 'duplicate';

	/**
	 * Where a rate came from: a row for the buyer's state.
	 *
	 * @since 1.0.0
	 */
	public const string FROM_STATE = 'state';

	/**
	 * A row for the buyer's whole country.
	 *
	 * @since 1.0.0
	 */
	public const string FROM_COUNTRY = 'country';

	/**
	 * The built-in standard VAT rate.
	 *
	 * @since 1.0.0
	 */
	public const string FROM_VAT = 'vat';

	/**
	 * The row for a buyer: their state's, else their whole country's.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows    Checked rows.
	 * @param string                           $country Two letters, either case.
	 * @param string                           $state   Their state or region; empty
	 *                                                  for none.
	 *
	 * @return array{country: string, state: string, rate: float, label: string}|null
	 */
	public static function find( array $rows, string $country, string $state = '' ): ?array {
		$country = strtoupper( trim( $country ) );
		$state   = strtoupper( trim( $state ) );
		$whole   = null;

		if ( '' === $country ) {
			return null;
		}

		foreach ( $rows as $row ) {
			if ( strtoupper( (string) ( $row['country'] ?? '' ) ) !== $country ) {
				continue;
			}

			$own = strtoupper( (string) ( $row['state'] ?? '' ) );

			if ( '' !== $state && $own === $state ) {
				return self::shaped( $row );
			}

			if ( '' === $own && null === $whole ) {
				$whole = self::shaped( $row );
			}
		}

		return $whole;
	}

	/**
	 * The rate a buyer pays, and where it came from.
	 *
	 * Their state's row, then their country's row, then the standard VAT
	 * rate where the shop charges VAT in their country, then nothing.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows    Checked rows.
	 * @param string                           $country Two letters.
	 * @param string                           $state   Their state or region, or ''.
	 * @param array<string, float|int>         $vat     The standard rates of the
	 *                                                  countries whose VAT the shop
	 *                                                  charges: country => percent.
	 *
	 * @return array{rate: float, label: string, country: string, state: string, from: string, vat: bool}|null
	 *         `state` is the row's: empty unless the rate is a state's.
	 *         `label` is the row's, which may be empty, and empty for the
	 *         built-in VAT rate. `vat` is whether the country is one whose
	 *         VAT rules apply -- the EU's and the UK's. Null for a buyer who
	 *         pays none.
	 */
	public static function lookup( array $rows, string $country, string $state, array $vat ): ?array {
		$country = strtoupper( trim( $country ) );
		$row     = self::find( $rows, $country, $state );

		if ( null !== $row ) {
			return [
				'rate'    => $row['rate'],
				'label'   => $row['label'],
				'country' => $country,
				'state'   => $row['state'],
				'from'    => '' !== $row['state'] ? self::FROM_STATE : self::FROM_COUNTRY,
				'vat'     => Rates::has( $country ),
			];
		}

		$vat = array_change_key_case( $vat, CASE_UPPER );

		if ( '' === $country || ! isset( $vat[ $country ] ) || ! is_numeric( $vat[ $country ] ) ) {
			return null;
		}

		return [
			'rate'    => self::bounded( (float) $vat[ $country ] ),
			'label'   => '',
			'country' => $country,
			'state'   => '',
			'from'    => self::FROM_VAT,
			'vat'     => Rates::has( $country ),
		];
	}

	/**
	 * How a buyer's sale is taxed, and at what rate.
	 *
	 * lookup(), then Supply::treatment() on what it found: outside when
	 * there is no rate for the buyer, reverse charged for a business the
	 * shop has evidence of in another EU country or the UK (rate nought),
	 * at the rate for everybody else.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows     Checked rows.
	 * @param string                           $country  The buyer's, two letters.
	 * @param string                           $state    The buyer's state, or ''.
	 * @param array<string, float|int>         $vat      As lookup().
	 * @param string                           $seller   The shop's country.
	 * @param bool                             $business Whether the buyer is a
	 *                                                   business the shop has
	 *                                                   evidence of.
	 *
	 * @return array{treatment: string, rate: float, label: string, state: string, from: string, vat: bool}
	 *         `from` is empty, and `rate` nought, outside.
	 */
	public static function charge( array $rows, string $country, string $state, array $vat, string $seller, bool $business ): array {
		$found = self::lookup( $rows, $country, $state, $vat );

		if ( null === $found ) {
			return [
				'treatment' => Supply::OUTSIDE,
				'rate'      => 0.0,
				'label'     => '',
				'state'     => '',
				'from'      => '',
				'vat'       => Rates::has( $country ),
			];
		}

		$treatment = Supply::treatment( $country, $seller, $business, [ $found['country'] ] );

		return [
			'treatment' => $treatment,
			'rate'      => Supply::STANDARD === $treatment ? $found['rate'] : 0.0,
			'label'     => $found['label'],
			'state'     => $found['state'],
			'from'      => $found['from'],
			'vat'       => $found['vat'],
		];
	}

	/**
	 * The countries a table has a row for.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows Checked rows.
	 *
	 * @return array<int, string>
	 */
	public static function countries( array $rows ): array {
		return array_values( array_unique( array_map( static fn( $row ): string => strtoupper( (string) ( $row['country'] ?? '' ) ), $rows ) ) );
	}

	/**
	 * The countries with a row for one of their states, and those states:
	 * where a buyer has to say which state they are in.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows Checked rows.
	 *
	 * @return array<string, array<int, string>> Country => its states with rows.
	 */
	public static function states( array $rows ): array {
		$states = [];

		foreach ( $rows as $row ) {
			$state = (string) ( $row['state'] ?? '' );

			if ( '' !== $state ) {
				$states[ strtoupper( (string) ( $row['country'] ?? '' ) ) ][] = $state;
			}
		}

		return $states;
	}

	/**
	 * Whether a buyer in a country has to say which state they are in.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows    Checked rows.
	 * @param string                           $country Two letters.
	 *
	 * @return bool
	 */
	public static function needs_state( array $rows, string $country ): bool {
		return isset( self::states( $rows )[ strtoupper( trim( $country ) ) ] );
	}

	/**
	 * A row in the shape lookup() reads.
	 *
	 * @param array<string, mixed> $row A checked row.
	 *
	 * @return array{country: string, state: string, rate: float, label: string}
	 */
	private static function shaped( array $row ): array {
		return [
			'country' => strtoupper( (string) ( $row['country'] ?? '' ) ),
			'state'   => (string) ( $row['state'] ?? '' ),
			'rate'    => self::bounded( is_numeric( $row['rate'] ?? null ) ? (float) $row['rate'] : 0.0 ),
			'label'   => (string) ( $row['label'] ?? '' ),
		];
	}

	/**
	 * A rate kept from 0 to 100.
	 *
	 * @param float $rate Percent.
	 *
	 * @return float
	 */
	private static function bounded( float $rate ): float {
		return max( 0.0, min( 100.0, $rate ) );
	}
}
