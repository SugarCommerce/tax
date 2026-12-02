<?php
/**
 * VAT rates, country by country.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

/**
 * The standard VAT rate in each EU member state and the UK: a list to
 * import from, and the list of whose VAT rules these are.
 *
 * **Not a default.** Nothing in this package charges a rate from here:
 * Table looks only at the rows a shop keeps. A shop that sells into Europe
 * imports these once (rows()) as rows of its own, which its owner then
 * checks, corrects and keeps -- rates change (Estonia, Finland, Romania
 * and Slovakia all raised theirs in 2024-25), and a rate somebody else
 * typed is not one a business should charge without looking at it.
 *
 * **Where they come from**: checked on AS_OF against SOURCES -- the
 * European Commission's "VAT rules and rates" table on Your Europe, whose
 * figures are the member states' own (the Taxes in Europe Database), and
 * HMRC's "VAT rates" on GOV.UK.
 *
 * **Who is in it** (has(), eu(), is_eu()) is a different matter, and does
 * not date: a business in one of these countries, with a VAT number the
 * seller checked, is reverse charged (Supply).
 *
 * The country codes are ISO 3166 (Greece is GR, not the EL its VAT numbers
 * start with; see VatNumber).
 *
 * @since 1.0.0
 */
final class Rates {

	/**
	 * The day the table was last checked against SOURCES.
	 *
	 * @since 1.0.0
	 */
	public const string AS_OF = '2026-12-03';

	/**
	 * Where each rate was checked: the Commission's table for the EU (last
	 * checked by the Commission on 13 July 2026) and HMRC's for the UK.
	 *
	 * @since 1.0.0
	 */
	public const array SOURCES = [
		'EU' => 'https://europa.eu/youreurope/business/taxation/vat/vat-rules-rates/index_en.htm',
		'GB' => 'https://www.gov.uk/vat-rates',
	];

	/**
	 * Standard rates, percent: country => rate.
	 *
	 * @since 1.0.0
	 */
	private const array STANDARD = [
		'AT' => 20.0,
		'BE' => 21.0,
		'BG' => 20.0,
		'CY' => 19.0,
		'CZ' => 21.0,
		'DE' => 19.0,
		'DK' => 25.0,
		'EE' => 24.0,
		'ES' => 21.0,
		'FI' => 25.5,
		'FR' => 20.0,
		'GR' => 24.0,
		'HR' => 25.0,
		'HU' => 27.0,
		'IE' => 23.0,
		'IT' => 22.0,
		'LT' => 21.0,
		'LU' => 17.0,
		'LV' => 21.0,
		'MT' => 18.0,
		'NL' => 21.0,
		'PL' => 23.0,
		'PT' => 23.0,
		'RO' => 21.0,
		'SE' => 25.0,
		'SI' => 22.0,
		'SK' => 23.0,
		'GB' => 20.0,
	];

	/**
	 * A country's standard rate.
	 *
	 * @since 1.0.0
	 *
	 * @param string $country Two letters, either case.
	 *
	 * @return float|null Percent, or null for a country not in the table --
	 *                    which is not the same as a rate of nought.
	 */
	public static function standard( string $country ): ?float {
		return self::STANDARD[ strtoupper( trim( $country ) ) ] ?? null;
	}

	/**
	 * Whether a rate charged in a country is its standard rate or a reduced
	 * one: the "rate type" an EU One Stop Shop return asks for beside each
	 * rate (the Commission's Guide to the VAT One Stop Shop, Annex 3, boxes
	 * 5.1 and 6.1).
	 *
	 * Measured against the standard rate in this table, which is dated
	 * (self::AS_OF): a rate that changed since is read as reduced when it
	 * is lower, and as standard when it is the same or higher.
	 *
	 * @since 1.0.0
	 *
	 * @param string $country Two letters, either case.
	 * @param float  $rate    The rate charged, in percent.
	 *
	 * @return string `standard`, `reduced`, or '' for a country not in the
	 *                table or a rate of nought.
	 */
	public static function type( string $country, float $rate ): string {
		$standard = self::standard( $country );

		if ( null === $standard || $rate <= 0 ) {
			return '';
		}

		return $rate < $standard - 0.00001 ? 'reduced' : 'standard';
	}

	/**
	 * Every country in the table, with its rate.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, float> Country => percent, EU-27 then GB.
	 */
	public static function all(): array {
		return self::STANDARD;
	}

	/**
	 * The table as rows to import: each country, its whole, its rate, and
	 * the name of the tax -- "VAT", in English, for the caller to put in
	 * its own words.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{country: string, state: string, rate: float, label: string}>
	 *         EU-27 then GB.
	 */
	public static function rows(): array {
		$rows = [];

		foreach ( self::STANDARD as $country => $rate ) {
			$rows[] = [
				'country' => $country,
				'state'   => '',
				'rate'    => $rate,
				'label'   => 'VAT',
			];
		}

		return $rows;
	}

	/**
	 * Whether a country is in the table: an EU member state or the UK.
	 *
	 * @since 1.0.0
	 *
	 * @param string $country Two letters.
	 *
	 * @return bool
	 */
	public static function has( string $country ): bool {
		return null !== self::standard( $country );
	}

	/**
	 * The EU's member states: every country in the table but the UK.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string>
	 */
	public static function eu(): array {
		return array_values( array_diff( array_keys( self::STANDARD ), [ 'GB' ] ) );
	}

	/**
	 * Whether a country is an EU member state.
	 *
	 * @since 1.0.0
	 *
	 * @param string $country Two letters.
	 *
	 * @return bool
	 */
	public static function is_eu( string $country ): bool {
		return in_array( strtoupper( trim( $country ) ), self::eu(), true );
	}
}
