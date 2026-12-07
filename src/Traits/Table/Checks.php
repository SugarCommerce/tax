<?php
/**
 * Checking a table of rates as an owner typed it.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Traits\Table;

/**
 * Tidying rows and saying what is wrong with them.
 *
 * Part of Table: only the class uses it.
 *
 * @since 1.0.0
 */
trait Checks {

	/**
	 * One row as it was typed, tidied: the country in capitals, the state
	 * trimmed, the rate as a number in a string ("7,25 %" is "7.25"), the
	 * label trimmed, and its id -- the caller's, a database row's -- kept
	 * as it came: a whole number as an int, anything else as a string, and
	 * nought or '' for a row not saved yet.
	 *
	 * Nothing is checked here and nothing is dropped, so a row that is
	 * wrong is still there for check() to say what is wrong with it.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $row `id`, `country`, `state`, `rate`, `label`; any missing.
	 *
	 * @return array{id: int|string, country: string, state: string, rate: string, label: string}
	 */
	public static function tidy( mixed $row ): array {
		$row  = is_array( $row ) ? $row : [];
		$rate = is_scalar( $row['rate'] ?? null ) ? (string) $row['rate'] : '';

		$id   = is_scalar( $row['id'] ?? null ) ? trim( (string) $row['id'] ) : '';

		return [
			'id'      => ctype_digit( $id ) ? (int) $id : $id,
			'country' => strtoupper( trim( is_scalar( $row['country'] ?? null ) ? (string) $row['country'] : '' ) ),
			'state'   => trim( is_scalar( $row['state'] ?? null ) ? (string) $row['state'] : '' ),
			'rate'    => str_replace( [ ',', '%', ' ' ], [ '.', '', '' ], trim( $rate ) ),
			'label'   => trim( (string) preg_replace( '/\s+/u', ' ', is_scalar( $row['label'] ?? null ) ? (string) $row['label'] : '' ) ),
		];
	}

	/**
	 * Whether a tidied row is blank: an "Add a rate" pressed and left. Its
	 * id alone does not count.
	 *
	 * @since 1.0.0
	 *
	 * @param array{id: int|string, country: string, state: string, rate: string, label: string} $row From tidy().
	 *
	 * @return bool
	 */
	public static function is_blank( array $row ): bool {
		return '' === $row['country'] && '' === $row['state'] && '' === $row['rate'] && '' === $row['label'];
	}

	/**
	 * Check a table, and keep the rows that pass.
	 *
	 * Blank rows are left out without a word. Every other row is tidied and
	 * put to the rules: a country the caller knows; no state, or one of
	 * that country's (matched whatever case it was typed in, and kept as
	 * the caller's list has it); a rate from 0 to 100 to no more than
	 * DECIMALS places; a label no longer than LABEL_LENGTH; and no second
	 * row for a country and state already given. A row that fails is left
	 * out of `rows`, and each thing wrong with it is in `problems`.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int|string, mixed>       $rows      As saved or submitted.
	 * @param array<int|string, string>      $countries The country codes there
	 *                                                  are: a list, or code => name.
	 * @param callable(string): array<int|string, string> $regions A country's
	 *                                                  states or regions, code => name;
	 *                                                  empty for a country with none.
	 *
	 * @return array{
	 *     rows: array<int, array{id: int|string, country: string, state: string, rate: float, label: string}>,
	 *     problems: array<int, array{row: int, field: string, code: string}>
	 * } `row` counts from 0 over the rows given, blank ones included, so
	 *   it is the row the owner sees.
	 */
	public static function check( array $rows, array $countries, callable $regions ): array {
		$known    = array_flip( array_map( 'strtoupper', array_is_list( $countries ) ? $countries : array_map( 'strval', array_keys( $countries ) ) ) );
		$clean    = [];
		$problems = [];
		$seen     = [];

		foreach ( array_values( $rows ) as $index => $raw ) {
			$row = self::tidy( $raw );

			if ( self::is_blank( $row ) ) {
				continue;
			}

			$wrong = [];

			if ( '' === $row['country'] ) {
				$wrong['country'] = self::NO_COUNTRY;
			} elseif ( ! isset( $known[ $row['country'] ] ) ) {
				$wrong['country'] = self::UNKNOWN_COUNTRY;
			}

			if ( '' !== $row['state'] && ! isset( $wrong['country'] ) ) {
				$state = self::region( (array) $regions( $row['country'] ), $row['state'] );

				if ( null === $state ) {
					$wrong['state'] = self::UNKNOWN_STATE;
				} else {
					$row['state'] = $state;
				}
			}

			$rate = self::rate( $row['rate'] );

			if ( is_string( $rate ) ) {
				$wrong['rate'] = $rate;
			}

			if ( mb_strlen( $row['label'] ) > self::LABEL_LENGTH ) {
				$wrong['label'] = self::LABEL_TOO_LONG;
			}

			$key = $row['country'] . '|' . strtoupper( $row['state'] );

			if ( [] === $wrong && isset( $seen[ $key ] ) ) {
				$wrong[ '' !== $row['state'] ? 'state' : 'country' ] = self::DUPLICATE;
			}

			foreach ( $wrong as $field => $code ) {
				$problems[] = [
					'row'   => $index,
					'field' => $field,
					'code'  => $code,
				];
			}

			if ( [] !== $wrong ) {
				continue;
			}

			$seen[ $key ] = true;
			$clean[]      = [
				'id'      => $row['id'],
				'country' => $row['country'],
				'state'   => $row['state'],
				'rate'    => (float) $rate,
				'label'   => $row['label'],
			];
		}

		return [
			'rows'     => $clean,
			'problems' => $problems,
		];
	}

	/**
	 * A state as its country's list has it, matched whatever the case.
	 *
	 * @param array<int|string, string> $regions Code => name.
	 * @param string                    $state   As typed.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	private static function region( array $regions, string $state ): ?string {
		foreach ( array_keys( $regions ) as $code ) {
			// Cast: PHP has already made a numeric code an integer key.
			if ( 0 === strcasecmp( (string) $code, $state ) ) {
				return (string) $code;
			}
		}

		return null;
	}

	/**
	 * A tidied rate as a number, or what is wrong with it.
	 *
	 * @param string $rate From tidy().
	 *
	 * @return float|string The rate, or a problem code.
	 * @since 1.0.0
	 */
	private static function rate( string $rate ): float|string {
		if ( '' === $rate ) {
			return self::NO_RATE;
		}

		if ( 1 !== preg_match( '/^\d+(?:\.\d+)?$/', $rate ) || (float) $rate > 100 ) {
			return self::BAD_RATE;
		}

		$places = str_contains( $rate, '.' ) ? strlen( rtrim( substr( $rate, (int) strpos( $rate, '.' ) + 1 ), '0' ) ) : 0;

		return $places > self::DECIMALS ? self::RATE_TOO_FINE : (float) $rate;
	}
}
