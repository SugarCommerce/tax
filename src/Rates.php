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
 * The standard VAT rate in each EU member state and the UK.
 *
 * A digital sale to a consumer is taxed where the buyer is, at that
 * country's standard rate: an ebook bought from Dublin by somebody in
 * Lyon is French VAT at 20%, not Irish at 23%. That is the rule this table
 * exists for, so it holds standard rates and nothing else. Reduced rates
 * (e-books and e-newspapers in most member states) depend on what is being
 * sold, change more often, and are left to whoever knows the product: a
 * caller with a better rate for a line uses it.
 *
 * Rates change -- Estonia, Finland, Romania and Slovakia all raised theirs
 * between 2024 and 2025 -- so the table says when it was right (AS_OF),
 * and a plugin lets a shop owner correct one without waiting for a
 * release. The country codes are ISO 3166 (Greece is GR, not the EL its
 * VAT numbers start with; see VatNumber).
 *
 * @since 1.0.0
 */
final class Rates {

	/**
	 * The day the table was last checked against the European Commission's
	 * and HMRC's published rates.
	 *
	 * @since 1.0.0
	 */
	public const string AS_OF = '2026-01-01';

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
	 * Whether a country is in the table.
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
