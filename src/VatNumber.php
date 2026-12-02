<?php
/**
 * VAT numbers: their shape, and the country they belong to.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

/**
 * Whether what somebody typed in a VAT number box could be one.
 *
 * People type them every way there is: with spaces, dots and dashes, with
 * the country's prefix and without, in lower case. parse() takes any of
 * those and gives back one form, or null when it cannot be a number of that
 * country's -- a check that costs nothing and sends nothing anywhere. It
 * says the number is well formed, not that it exists or belongs to whoever
 * typed it: that is a question for the tax authority (Vies), and asking it
 * sends the number to a third party.
 *
 * Greece's numbers start EL, not GR; the UK's GB, and Northern Ireland's
 * XI, which is the UK for a digital sale. The patterns follow the
 * European Commission's published formats.
 *
 * @since 1.0.0
 */
final class VatNumber {

	/**
	 * Each country's prefix and the pattern of what follows it.
	 *
	 * @since 1.0.0
	 */
	private const array FORMATS = [
		'AT' => [ 'AT', 'U\d{8}' ],
		'BE' => [ 'BE', '[01]\d{9}' ],
		'BG' => [ 'BG', '\d{9,10}' ],
		'CY' => [ 'CY', '\d{8}[A-Z]' ],
		'CZ' => [ 'CZ', '\d{8,10}' ],
		'DE' => [ 'DE', '\d{9}' ],
		'DK' => [ 'DK', '\d{8}' ],
		'EE' => [ 'EE', '\d{9}' ],
		'ES' => [ 'ES', '[A-Z0-9]\d{7}[A-Z0-9]' ],
		'FI' => [ 'FI', '\d{8}' ],
		'FR' => [ 'FR', '[A-HJ-NP-Z0-9]{2}\d{9}' ],
		'GR' => [ 'EL', '\d{9}' ],
		'HR' => [ 'HR', '\d{11}' ],
		'HU' => [ 'HU', '\d{8}' ],
		'IE' => [ 'IE', '\d{7}[A-W][A-I]?|\d[A-Z+*]\d{5}[A-W]' ],
		'IT' => [ 'IT', '\d{11}' ],
		'LT' => [ 'LT', '\d{9}|\d{12}' ],
		'LU' => [ 'LU', '\d{8}' ],
		'LV' => [ 'LV', '\d{11}' ],
		'MT' => [ 'MT', '\d{8}' ],
		'NL' => [ 'NL', '\d{9}B\d{2}' ],
		'PL' => [ 'PL', '\d{10}' ],
		'PT' => [ 'PT', '\d{9}' ],
		'RO' => [ 'RO', '[1-9]\d{1,9}' ],
		'SE' => [ 'SE', '\d{10}01' ],
		'SI' => [ 'SI', '\d{8}' ],
		'SK' => [ 'SK', '\d{10}' ],
		'GB' => [ 'GB', '\d{9}|\d{12}|GD[0-4]\d{2}|HA[5-9]\d{2}' ],
	];

	/**
	 * A typed number, cleaned and checked against its country's pattern.
	 *
	 * The country is the one the number's prefix names; one with no prefix
	 * is read as the given country's. A prefix naming another country than
	 * the one given is not a mistake to correct but a number to refuse: a
	 * German number from a buyer who says they are in France is not
	 * evidence of anything.
	 *
	 * @since 1.0.0
	 *
	 * @param string $number  As typed.
	 * @param string $country The buyer's country, two letters, or '' to go by
	 *                        the prefix alone.
	 *
	 * @return array{country: string, prefix: string, number: string, vat_number: string}|null
	 *         `number` without its prefix, `vat_number` with it, as VIES and
	 *         an invoice write it; null when it cannot be one.
	 */
	public static function parse( string $number, string $country = '' ): ?array {
		$clean   = strtoupper( (string) preg_replace( '/[\s.\-\/]+/', '', $number ) );
		$country = strtoupper( trim( $country ) );

		if ( '' === $clean ) {
			return null;
		}

		$named = self::country( substr( $clean, 0, 2 ) );

		if ( '' !== $named ) {
			$clean = substr( $clean, 2 );

			if ( '' !== $country && $named !== $country ) {
				return null;
			}

			$country = $named;
		}

		if ( ! isset( self::FORMATS[ $country ] ) ) {
			return null;
		}

		[ $prefix, $pattern ] = self::FORMATS[ $country ];

		if ( 1 !== preg_match( '/^(?:' . $pattern . ')$/', $clean ) ) {
			return null;
		}

		return [
			'country'    => $country,
			'prefix'     => $prefix,
			'number'     => $clean,
			'vat_number' => $prefix . $clean,
		];
	}

	/**
	 * Whether a typed number could be one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $number  As typed.
	 * @param string $country The buyer's country, or ''.
	 *
	 * @return bool
	 */
	public static function is_well_formed( string $number, string $country = '' ): bool {
		return null !== self::parse( $number, $country );
	}

	/**
	 * The prefix a country's numbers start with.
	 *
	 * @since 1.0.0
	 *
	 * @param string $country Two letters.
	 *
	 * @return string EL for Greece; '' for a country without VAT numbers here.
	 */
	public static function prefix( string $country ): string {
		return self::FORMATS[ strtoupper( trim( $country ) ) ][0] ?? '';
	}

	/**
	 * The country a prefix names.
	 *
	 * @since 1.0.0
	 *
	 * @param string $prefix Two letters: EL, GB, XI, DE…
	 *
	 * @return string GR for EL, GB for XI; '' for no country's.
	 */
	public static function country( string $prefix ): string {
		$prefix = strtoupper( $prefix );

		if ( 'XI' === $prefix ) {
			return 'GB';
		}

		foreach ( self::FORMATS as $country => $format ) {
			if ( $format[0] === $prefix ) {
				return $country;
			}
		}

		return '';
	}
}
