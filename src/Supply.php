<?php
/**
 * How a digital sale is taxed: at the buyer's rate, reverse charged, or not at all.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

/**
 * Which of three ways a sale of something digital is taxed.
 *
 *  - STANDARD: VAT at the buyer's country's rate, charged by the seller.
 *    A consumer anywhere the seller charges VAT, and a business in the
 *    seller's own country.
 *  - REVERSE_CHARGE: no VAT on the invoice; the buyer accounts for it
 *    themselves. A business, with a VAT number the seller has checked, in
 *    another country than the seller's -- an EU member state or the UK,
 *    whose VAT rules these are. A business anywhere else, in a country the
 *    seller charges a tax of its own in (a US state's sales tax,
 *    Australia's GST), pays it like anybody else.
 *  - OUTSIDE: no VAT, because the seller does not charge it where the
 *    buyer is -- the rest of the world, or a country the seller has not
 *    registered in.
 *
 * Only that decision. Whether the number was checked, and how, is the
 * caller's: an unchecked number is not evidence of a business, and is
 * passed here as no business at all.
 *
 * @since 1.0.0
 */
final class Supply {

	/**
	 * VAT charged at the buyer's rate.
	 *
	 * @since 1.0.0
	 */
	public const string STANDARD = 'standard';

	/**
	 * No VAT charged; the buyer accounts for it.
	 *
	 * @since 1.0.0
	 */
	public const string REVERSE_CHARGE = 'reverse_charge';

	/**
	 * No VAT: not a country the seller charges it in.
	 *
	 * @since 1.0.0
	 */
	public const string OUTSIDE = 'outside';

	/**
	 * How a sale is taxed.
	 *
	 * @since 1.0.0
	 *
	 * @param string             $buyer    The buyer's country, two letters.
	 * @param string             $seller   The seller's, two letters.
	 * @param bool               $business Whether the buyer is a business
	 *                                     the seller has evidence of: a VAT
	 *                                     number that was checked and found.
	 * @param array<int, string> $charged  The countries the seller charges
	 *                                     tax in.
	 *
	 * @return string One of the constants.
	 */
	public static function treatment( string $buyer, string $seller, bool $business, array $charged ): string {
		$buyer   = strtoupper( trim( $buyer ) );
		$seller  = strtoupper( trim( $seller ) );
		$charged = array_map( static fn( $country ): string => strtoupper( trim( (string) $country ) ), $charged );

		if ( '' === $buyer || ! in_array( $buyer, $charged, true ) ) {
			return self::OUTSIDE;
		}

		// A business at home is charged like anybody else: reverse charge
		// is for a supply across a border, and a rule of EU and UK VAT.
		if ( $business && $buyer !== $seller && Rates::has( $buyer ) ) {
			return self::REVERSE_CHARGE;
		}

		return self::STANDARD;
	}
}
