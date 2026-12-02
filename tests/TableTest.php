<?php
/**
 * A shop's own rates: checking them, finding the right one, charging it.
 *
 * @package SugarCommerce\Tax
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Tax\Rates;
use SugarCommerce\Tax\Supply;
use SugarCommerce\Tax\Table;
use SugarCommerce\Tax\Totals;

/**
 * Class TableTest
 */
final class TableTest extends TestCase {

	/**
	 * Countries a caller might know.
	 *
	 * @var array<string, string>
	 */
	private const array COUNTRIES = [
		'AU' => 'Australia',
		'CA' => 'Canada',
		'DE' => 'Germany',
		'FR' => 'France',
		'GB' => 'United Kingdom',
		'IT' => 'Italy',
		'NO' => 'Norway',
		'US' => 'United States',
		'UM' => 'United States Minor Outlying Islands',
	];

	/**
	 * Their regions, as a caller's list has them.
	 *
	 * @param string $country Two letters.
	 *
	 * @return array<int|string, string>
	 */
	private static function regions( string $country ): array {
		return match ( $country ) {
			'US'    => [
				'CA' => 'California',
				'NY' => 'New York',
				'TX' => 'Texas',
			],
			'CA'    => [
				'ON' => 'Ontario',
				'QC' => 'Quebec',
			],
			'AU'    => [ 'NSW' => 'New South Wales' ],
			'UM'    => [ 81 => 'Baker Island' ],
			default => [],
		};
	}

	/**
	 * A row, as typed.
	 *
	 * @param string     $country The country.
	 * @param string     $state   The state, or ''.
	 * @param string     $rate    The rate.
	 * @param string     $label   The label.
	 * @param int|string $id      The caller's id.
	 *
	 * @return array<string, int|string>
	 */
	private static function row( string $country, string $state = '', string $rate = '', string $label = '', int|string $id = '' ): array {
		return [
			'id'      => $id,
			'country' => $country,
			'state'   => $state,
			'rate'    => $rate,
			'label'   => $label,
		];
	}

	/**
	 * Check rows against the countries and regions above.
	 *
	 * @param array<int, mixed> $rows Rows.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, problems: array<int, array<string, mixed>>}
	 */
	private static function check( array $rows ): array {
		return Table::check( $rows, self::COUNTRIES, static fn( string $country ): array => self::regions( $country ) );
	}

	/**
	 * A table a shop selling in the US, Canada, Australia and Europe might keep.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function table(): array {
		return self::check(
			[
				self::row( 'US', 'CA', '7.25', 'Sales tax', 1 ),
				self::row( 'US', 'NY', '8.875', 'Sales tax', 2 ),
				self::row( 'CA', '', '5', 'GST', 3 ),
				self::row( 'CA', 'ON', '13', 'HST', 4 ),
				self::row( 'AU', '', '10', 'GST', 5 ),
				self::row( 'DE', '', '7', '', 6 ),
				self::row( 'FR', '', '20', 'VAT', 7 ),
				self::row( 'GB', '', '20', 'VAT', 8 ),
			]
		)['rows'];
	}

	/* =========================================================================
	 * Checking a table
	 * ========================================================================= */

	public function test_rows_are_tidied_as_they_are_checked(): void {
		$checked = self::check(
			[
				self::row( ' us ', 'ca', '7,25 %', "  Sales\t tax ", '12' ),
				self::row( 'um', '81', '0' ),
			]
		);

		$this->assertSame( [], $checked['problems'] );
		$this->assertSame(
			[
				[
					'id'      => 12,
					'country' => 'US',
					'state'   => 'CA',
					'rate'    => 7.25,
					'label'   => 'Sales tax',
				],
				[
					'id'      => '',
					'country' => 'UM',
					'state'   => '81',
					'rate'    => 0.0,
					'label'   => '',
				],
			],
			$checked['rows']
		);
	}

	public function test_a_row_without_a_state_or_label_is_a_whole_country(): void {
		$rows = Table::check(
			[
				[
					'country' => 'IE',
					'rate'    => '25',
				],
			],
			[ 'IE' ],
			static fn(): array => []
		)['rows'];

		$this->assertSame( '', $rows[0]['state'] );
		$this->assertSame( '', $rows[0]['label'] );
		$this->assertSame( 25.0, $rows[0]['rate'] );
	}

	public function test_blank_rows_are_left_out_without_a_word(): void {
		$checked = self::check( [ [], self::row( '', ' ' ), [ 'id' => 9 ], 'nonsense' ] );

		$this->assertSame( [], $checked['rows'] );
		$this->assertSame( [], $checked['problems'] );
	}

	/**
	 * A row, and the one thing wrong with it.
	 *
	 * @return array<string, array{array<string, int|string>, string, string}>
	 */
	public static function wrong_rows(): array {
		return [
			'no country'                 => [ self::row( '', '', '5' ), 'country', Table::NO_COUNTRY ],
			'not a country'              => [ self::row( 'ZZ', '', '5' ), 'country', Table::UNKNOWN_COUNTRY ],
			'three letters'              => [ self::row( 'USA', '', '5' ), 'country', Table::UNKNOWN_COUNTRY ],
			'not one of its states'      => [ self::row( 'US', 'ON', '5' ), 'state', Table::UNKNOWN_STATE ],
			'a state of a stateless one' => [ self::row( 'DE', 'BY', '5' ), 'state', Table::UNKNOWN_STATE ],
			'no rate'                    => [ self::row( 'AU', '', '', 'GST' ), 'rate', Table::NO_RATE ],
			'over 100'                   => [ self::row( 'AU', '', '100.01' ), 'rate', Table::BAD_RATE ],
			'below nought'               => [ self::row( 'AU', '', '-1' ), 'rate', Table::BAD_RATE ],
			'not a number'               => [ self::row( 'AU', '', 'ten' ), 'rate', Table::BAD_RATE ],
			'two points'                 => [ self::row( 'AU', '', '1.2.3' ), 'rate', Table::BAD_RATE ],
			'finer than four places'     => [ self::row( 'AU', '', '8.87501' ), 'rate', Table::RATE_TOO_FINE ],
			'a label too long'           => [ self::row( 'AU', '', '10', str_repeat( 'x', 41 ) ), 'label', Table::LABEL_TOO_LONG ],
		];
	}

	/**
	 * @param array<string, int|string> $row   The row.
	 * @param string                    $field Which field is wrong.
	 * @param string                    $code  And why.
	 */
	#[DataProvider( 'wrong_rows' )]
	public function test_a_wrong_row_is_said_and_left_out( array $row, string $field, string $code ): void {
		$checked = self::check( [ self::row( 'GB', '', '20' ), $row ] );

		$this->assertSame(
			[
				[
					'row'   => 1,
					'field' => $field,
					'code'  => $code,
				],
			],
			$checked['problems']
		);
		$this->assertCount( 1, $checked['rows'], 'Only the good row is kept.' );
	}

	public function test_the_edges_of_a_rate_pass(): void {
		$checked = self::check(
			[
				self::row( 'AU', '', '0' ),
				self::row( 'CA', '', '100' ),
				self::row( 'US', '', '8.8750' ),
				self::row( 'NO', '', '25.0000000' ),
				self::row( 'FR', '', '5.5', str_repeat( 'é', 40 ) ),
			]
		);

		$this->assertSame( [], $checked['problems'] );
		$this->assertSame( [ 0.0, 100.0, 8.875, 25.0, 5.5 ], array_column( $checked['rows'], 'rate' ) );
	}

	public function test_a_second_row_for_the_same_place_is_refused(): void {
		$checked = self::check(
			[
				self::row( 'US', 'CA', '7.25' ),
				self::row( 'us', 'ca', '8' ),
				self::row( 'AU', '', '10' ),
				self::row( 'AU', '', '11' ),
				self::row( 'AU', 'NSW', '10' ),
			]
		);

		$this->assertSame(
			[
				[
					'row'   => 1,
					'field' => 'state',
					'code'  => Table::DUPLICATE,
				],
				[
					'row'   => 3,
					'field' => 'country',
					'code'  => Table::DUPLICATE,
				],
			],
			$checked['problems']
		);
		$this->assertSame( [ 7.25, 10.0, 10.0 ], array_column( $checked['rows'], 'rate' ) );
	}

	public function test_a_row_counts_from_nought_with_the_blank_ones(): void {
		$checked = self::check( [ [], self::row( 'ZZ', '', 'x' ) ] );

		$this->assertSame( [ 1, 1 ], array_column( $checked['problems'], 'row' ) );
		$this->assertSame( [ 'country', 'rate' ], array_column( $checked['problems'], 'field' ) );
	}

	public function test_a_list_of_countries_does_as_well_as_a_map(): void {
		$none = static fn(): array => [];

		$this->assertCount( 1, Table::check( [ self::row( 'de', '', '7' ) ], [ 'DE', 'FR' ], $none )['rows'] );
		$this->assertCount( 0, Table::check( [ self::row( 'GB', '', '7' ) ], [ 'DE', 'FR' ], $none )['rows'] );
	}

	/* =========================================================================
	 * Which rate
	 * ========================================================================= */

	/**
	 * Buyer, state, and what they pay: rate, where from, label, row.
	 *
	 * @return array<string, array{string, string, float|null, string, string, int}>
	 */
	public static function lookups(): array {
		return [
			'a state with its own row'            => [ 'US', 'CA', 7.25, Table::FROM_STATE, 'Sales tax', 1 ],
			'three decimals'                      => [ 'US', 'ny', 8.875, Table::FROM_STATE, 'Sales tax', 2 ],
			'a state without, and no country row' => [ 'US', 'TX', null, '', '', 0 ],
			'no state given, and no country row'  => [ 'US', '', null, '', '', 0 ],
			'the state beats the country'         => [ 'CA', 'ON', 13.0, Table::FROM_STATE, 'HST', 4 ],
			'the country, for another state'      => [ 'CA', 'QC', 5.0, Table::FROM_COUNTRY, 'GST', 3 ],
			'the country, with no state'          => [ 'CA', '', 5.0, Table::FROM_COUNTRY, 'GST', 3 ],
			'a country row'                       => [ 'AU', '', 10.0, Table::FROM_COUNTRY, 'GST', 5 ],
			'an EU country at the shop’s rate'    => [ 'DE', '', 7.0, Table::FROM_COUNTRY, '', 6 ],
			'lower case'                          => [ 'fr', '', 20.0, Table::FROM_COUNTRY, 'VAT', 7 ],
			'an EU country with no row: nothing'  => [ 'IT', '', null, '', '', 0 ],
			'nowhere at all'                      => [ 'NO', '', null, '', '', 0 ],
			'no country'                          => [ '', 'CA', null, '', '', 0 ],
		];
	}

	/**
	 * @param string     $country The buyer's.
	 * @param string     $state   Theirs.
	 * @param float|null $rate    What they pay.
	 * @param string     $from    Where it came from.
	 * @param string     $label   What it is called.
	 * @param int        $id      The row's id.
	 */
	#[DataProvider( 'lookups' )]
	public function test_the_rate_is_looked_up_in_order( string $country, string $state, ?float $rate, string $from, string $label, int $id ): void {
		$found = Table::lookup( self::table(), $country, $state );

		$this->assertSame( $rate, $found['rate'] ?? null );
		$this->assertSame( $from, $found['from'] ?? '' );
		$this->assertSame( $label, $found['label'] ?? '' );
		$this->assertSame( $id, $found['id'] ?? 0 );
	}

	public function test_the_built_in_rates_are_never_a_default(): void {
		$this->assertNull( Table::lookup( [], 'FR' ) );
		$this->assertSame( Supply::OUTSIDE, Table::charge( [], 'GB', '', 'GB', false )['treatment'] );
	}

	public function test_what_a_lookup_says_about_the_place(): void {
		$this->assertSame(
			[
				'id'      => 1,
				'rate'    => 7.25,
				'label'   => 'Sales tax',
				'country' => 'US',
				'state'   => 'CA',
				'from'    => Table::FROM_STATE,
				'vat'     => false,
			],
			Table::lookup( self::table(), 'us', 'ca' )
		);

		// The state is the row's: a country's rate is nobody's state.
		$this->assertSame( '', Table::lookup( self::table(), 'CA', 'QC' )['state'] );
		$this->assertTrue( Table::lookup( self::table(), 'DE' )['vat'] );
		$this->assertTrue( Table::lookup( self::table(), 'GB' )['vat'] );
	}

	public function test_which_countries_need_a_state(): void {
		$this->assertSame( [ 'US', 'CA', 'AU', 'DE', 'FR', 'GB' ], Table::countries( self::table() ) );
		$this->assertSame(
			[
				'US' => [ 'CA', 'NY' ],
				'CA' => [ 'ON' ],
			],
			Table::states( self::table() )
		);
		$this->assertTrue( Table::needs_state( self::table(), 'us' ) );
		$this->assertTrue( Table::needs_state( self::table(), 'CA' ) );
		$this->assertFalse( Table::needs_state( self::table(), 'AU' ) );
		$this->assertFalse( Table::needs_state( self::table(), 'FR' ) );
	}

	/* =========================================================================
	 * How it is charged
	 * ========================================================================= */

	/**
	 * Buyer, state, business, and the treatment and rate.
	 *
	 * @return array<string, array{string, string, bool, string, float}>
	 */
	public static function charges(): array {
		return [
			'a consumer in California'                 => [ 'US', 'CA', false, Supply::STANDARD, 7.25 ],
			'a business in California pays sales tax'  => [ 'US', 'CA', true, Supply::STANDARD, 7.25 ],
			'a business in Australia pays GST'         => [ 'AU', '', true, Supply::STANDARD, 10.0 ],
			'a business in Germany is reverse charged' => [ 'DE', '', true, Supply::REVERSE_CHARGE, 0.0 ],
			'a business in France'                     => [ 'FR', '', true, Supply::REVERSE_CHARGE, 0.0 ],
			'a consumer in France'                     => [ 'FR', '', false, Supply::STANDARD, 20.0 ],
			'a business at home'                       => [ 'GB', '', true, Supply::STANDARD, 20.0 ],
			'a business in Italy, with no row'         => [ 'IT', '', true, Supply::OUTSIDE, 0.0 ],
			'Texas, with no row'                       => [ 'US', 'TX', false, Supply::OUTSIDE, 0.0 ],
			'a business in Texas'                      => [ 'US', 'TX', true, Supply::OUTSIDE, 0.0 ],
			'Norway'                                   => [ 'NO', '', true, Supply::OUTSIDE, 0.0 ],
		];
	}

	/**
	 * @param string $country   The buyer's.
	 * @param string $state     Theirs.
	 * @param bool   $business  Whether they are a business the shop checked.
	 * @param string $treatment How it is taxed.
	 * @param float  $rate      At what.
	 */
	#[DataProvider( 'charges' )]
	public function test_how_a_sale_is_charged( string $country, string $state, bool $business, string $treatment, float $rate ): void {
		$charge = Table::charge( self::table(), $country, $state, 'GB', $business );

		$this->assertSame( $treatment, $charge['treatment'] );
		$this->assertSame( $rate, $charge['rate'] );
	}

	public function test_a_charge_says_its_row_label_and_state(): void {
		$this->assertSame(
			[
				'treatment' => Supply::STANDARD,
				'id'        => 4,
				'rate'      => 13.0,
				'label'     => 'HST',
				'state'     => 'ON',
				'from'      => Table::FROM_STATE,
				'vat'       => false,
			],
			Table::charge( self::table(), 'CA', 'ON', 'US', false )
		);

		$outside = Table::charge( self::table(), 'US', 'TX', 'US', false );

		$this->assertSame( '', $outside['from'] );
		$this->assertSame( '', $outside['id'] );

		// Reverse charged, the row that would have applied is still named.
		$this->assertSame( 6, Table::charge( self::table(), 'DE', '', 'GB', true )['id'] );
	}

	public function test_a_business_outside_europe_is_never_reverse_charged(): void {
		$this->assertSame( Supply::STANDARD, Supply::treatment( 'NO', 'GB', true, [ 'NO' ] ) );
		$this->assertSame( Supply::STANDARD, Supply::treatment( 'US', 'GB', true, [ 'US' ] ) );
		$this->assertSame( Supply::REVERSE_CHARGE, Supply::treatment( 'DE', 'US', true, [ 'DE' ] ) );
	}

	/* =========================================================================
	 * The EU and UK rates, as something to import
	 * ========================================================================= */

	public function test_the_eu_and_uk_rates_import_as_whole_country_rows(): void {
		$rows = Rates::rows();

		$this->assertCount( 28, $rows );
		$this->assertSame( [ 'AT', '', 20.0, 'VAT' ], array_values( $rows[0] ) );
		$this->assertSame( [ 'GB', '', 20.0, 'VAT' ], array_values( $rows[27] ) );

		// They pass the table's own rules, and look up as rows like any other.
		$checked = Table::check( $rows, array_keys( Rates::all() ), static fn(): array => [] );

		$this->assertSame( [], $checked['problems'] );
		$this->assertSame( 25.5, Table::lookup( $checked['rows'], 'FI' )['rate'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', Rates::AS_OF );
		$this->assertSame( [ 'EU', 'GB' ], array_keys( Rates::SOURCES ) );
	}

	/* =========================================================================
	 * Rounding, at rates the EU never had
	 * ========================================================================= */

	/**
	 * Amount, rate, inclusive, and the tax.
	 *
	 * @return array<string, array{int, float, bool, int}>
	 */
	public static function roundings(): array {
		return [
			'7.25% on 10.00 is 0.725, up'         => [ 1000, 7.25, false, 73 ],
			'7.25% on 9.99 is 0.7243, down'       => [ 999, 7.25, false, 72 ],
			'8.875% on 10.00 is 0.8875, up'       => [ 1000, 8.875, false, 89 ],
			'8.875% on 4.00 is exactly 0.355, up' => [ 400, 8.875, false, 36 ],
			'13% on 19.99 is 2.5987'              => [ 1999, 13.0, false, 260 ],
			'GST inside 11.00 is 1.00'            => [ 1100, 10.0, true, 100 ],
			'GST inside 9.99 is 0.9082'           => [ 999, 10.0, true, 91 ],
			'14.975% (Quebec) inside 11.50'       => [ 1150, 14.975, true, 150 ],
		];
	}

	/**
	 * @param int   $amount    Minor units.
	 * @param float $rate      Percent.
	 * @param bool  $inclusive Whether the amount has the tax in it.
	 * @param int   $tax       The tax.
	 */
	#[DataProvider( 'roundings' )]
	public function test_a_rows_rate_rounds_half_up( int $amount, float $rate, bool $inclusive, int $tax ): void {
		$this->assertSame( $tax, $inclusive ? Totals::included( $amount, $rate ) : Totals::added( $amount, $rate ) );

		$order = Totals::calculate(
			[
				'a' => [
					'amount' => $amount,
					'rate'   => $rate,
				],
			],
			[],
			$inclusive
		);

		$this->assertSame( $tax, $order['amount_tax'] );
		$this->assertSame( $inclusive ? $amount : $amount + $tax, $order['amount_total'] );
	}

	/**
	 * A rate is the standard one, or a reduced one, against the country's
	 * standard rate; nothing for a country outside the table or no rate.
	 */
	public function test_a_rate_is_standard_or_reduced(): void {
		$this->assertSame( 'standard', Rates::type( 'FR', 20.0 ) );
		$this->assertSame( 'standard', Rates::type( 'fr', 20.0 ) );
		$this->assertSame( 'reduced', Rates::type( 'FR', 5.5 ) );
		$this->assertSame( 'reduced', Rates::type( 'FR', 19.99 ) );
		$this->assertSame( 'standard', Rates::type( 'DE', 19.0 ) );
		$this->assertSame( 'reduced', Rates::type( 'DE', 7.0 ) );
		$this->assertSame( 'standard', Rates::type( 'GB', 20.0 ) );
		$this->assertSame( '', Rates::type( 'US', 7.25 ) );
		$this->assertSame( '', Rates::type( 'FR', 0.0 ) );
	}
}
