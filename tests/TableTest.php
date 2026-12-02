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
	 * A table a US, Canadian, Australian and German shop might keep.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function table(): array {
		return self::check(
			[
				[
					'country' => 'US',
					'state' => 'CA',
					'rate' => '7.25',
					'label' => 'Sales tax',
				],
				[
					'country' => 'US',
					'state' => 'NY',
					'rate' => '8.875',
					'label' => 'Sales tax',
				],
				[
					'country' => 'CA',
					'state' => '',
					'rate' => '5',
					'label' => 'GST',
				],
				[
					'country' => 'CA',
					'state' => 'ON',
					'rate' => '13',
					'label' => 'HST',
				],
				[
					'country' => 'AU',
					'state' => '',
					'rate' => '10',
					'label' => 'GST',
				],
				[
					'country' => 'DE',
					'state' => '',
					'rate' => '7',
					'label' => '',
				],
			]
		)['rows'];
	}

	/* =========================================================================
	 * Checking a table
	 * ========================================================================= */

	public function test_rows_are_tidied_as_they_are_checked(): void {
		$checked = self::check(
			[
				[
					'country' => ' us ',
					'state' => 'ca',
					'rate' => '7,25 %',
					'label' => "  Sales\t tax ",
				],
				[
					'country' => 'um',
					'state' => '81',
					'rate' => '0',
					'label' => '',
				],
			]
		);

		$this->assertSame( [], $checked['problems'] );
		$this->assertSame(
			[
				[
					'country' => 'US',
					'state' => 'CA',
					'rate' => 7.25,
					'label' => 'Sales tax',
				],
				[
					'country' => 'UM',
					'state' => '81',
					'rate' => 0.0,
					'label' => '',
				],
			],
			$checked['rows']
		);
	}

	public function test_old_rows_without_a_state_or_label_still_count(): void {
		// What the Tax tab saved before it had either: a country and a rate.
		$this->assertSame(
			[
				[
					'country' => 'IE',
					'state' => '',
					'rate' => 25.0,
					'label' => '',
				],
			],
			Table::check( [
				[
					'country' => 'IE',
					'rate' => '25',
				],
			], [ 'IE' ], static fn(): array => [] )['rows']
		);
	}

	public function test_blank_rows_are_left_out_without_a_word(): void {
		$checked = self::check( [
			[],
			[
				'country' => '',
				'state' => ' ',
				'rate' => '',
				'label' => '',
			],
			'nonsense',
		] );

		$this->assertSame( [], $checked['rows'] );
		$this->assertSame( [], $checked['problems'] );
	}

	/**
	 * A row, and the one thing wrong with it.
	 *
	 * @return array<string, array{array<string, string>, string, string}>
	 */
	public static function wrong_rows(): array {
		return [
			'no country'                => [
				[
					'country' => '',
					'rate' => '5',
				],
				'country',
				Table::NO_COUNTRY,
			],
			'not a country'             => [
				[
					'country' => 'ZZ',
					'rate' => '5',
				],
				'country',
				Table::UNKNOWN_COUNTRY,
			],
			'three letters'             => [
				[
					'country' => 'USA',
					'rate' => '5',
				],
				'country',
				Table::UNKNOWN_COUNTRY,
			],
			'not one of its states'     => [
				[
					'country' => 'US',
					'state' => 'ON',
					'rate' => '5',
				],
				'state',
				Table::UNKNOWN_STATE,
			],
			'a state of a stateless one' => [
				[
					'country' => 'DE',
					'state' => 'BY',
					'rate' => '5',
				],
				'state',
				Table::UNKNOWN_STATE,
			],
			'no rate'                   => [
				[
					'country' => 'AU',
					'label' => 'GST',
				],
				'rate',
				Table::NO_RATE,
			],
			'over 100'                  => [
				[
					'country' => 'AU',
					'rate' => '100.01',
				],
				'rate',
				Table::BAD_RATE,
			],
			'below nought'              => [
				[
					'country' => 'AU',
					'rate' => '-1',
				],
				'rate',
				Table::BAD_RATE,
			],
			'not a number'              => [
				[
					'country' => 'AU',
					'rate' => 'ten',
				],
				'rate',
				Table::BAD_RATE,
			],
			'two points'                => [
				[
					'country' => 'AU',
					'rate' => '1.2.3',
				],
				'rate',
				Table::BAD_RATE,
			],
			'finer than four places'    => [
				[
					'country' => 'AU',
					'rate' => '8.87501',
				],
				'rate',
				Table::RATE_TOO_FINE,
			],
			'a label too long'          => [
				[
					'country' => 'AU',
					'rate' => '10',
					'label' => str_repeat( 'x', 41 ),
				],
				'label',
				Table::LABEL_TOO_LONG,
			],
		];
	}

	/**
	 * @param array<string, string> $row   The row.
	 * @param string                $field Which field is wrong.
	 * @param string                $code  And why.
	 */
	#[DataProvider( 'wrong_rows' )]
	public function test_a_wrong_row_is_said_and_left_out( array $row, string $field, string $code ): void {
		$checked = self::check( [
			[
				'country' => 'GB',
				'rate' => '20',
			],
			$row,
		] );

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
				[
					'country' => 'AU',
					'rate' => '0',
				],
				[
					'country' => 'CA',
					'rate' => '100',
				],
				[
					'country' => 'US',
					'rate' => '8.8750',
				],
				[
					'country' => 'NO',
					'rate' => '25.0000000',
				],
				[
					'country' => 'FR',
					'rate' => '5.5',
					'label' => str_repeat( 'é', 40 ),
				],
			]
		);

		$this->assertSame( [], $checked['problems'] );
		$this->assertSame( [ 0.0, 100.0, 8.875, 25.0, 5.5 ], array_column( $checked['rows'], 'rate' ) );
	}

	public function test_a_second_row_for_the_same_place_is_refused(): void {
		$checked = self::check(
			[
				[
					'country' => 'US',
					'state' => 'CA',
					'rate' => '7.25',
				],
				[
					'country' => 'us',
					'state' => 'ca',
					'rate' => '8',
				],
				[
					'country' => 'AU',
					'rate' => '10',
				],
				[
					'country' => 'AU',
					'state' => '',
					'rate' => '11',
				],
				[
					'country' => 'AU',
					'state' => 'NSW',
					'rate' => '10',
				],
			]
		);

		$this->assertSame(
			[
				[
					'row' => 1,
					'field' => 'state',
					'code' => Table::DUPLICATE,
				],
				[
					'row' => 3,
					'field' => 'country',
					'code' => Table::DUPLICATE,
				],
			],
			$checked['problems']
		);
		$this->assertSame( [ 7.25, 10.0, 10.0 ], array_column( $checked['rows'], 'rate' ) );
	}

	public function test_a_row_counts_from_nought_with_the_blank_ones(): void {
		$checked = self::check( [
			[],
			[
				'country' => 'ZZ',
				'rate' => 'x',
			],
		] );

		$this->assertSame( [ 1, 1 ], array_column( $checked['problems'], 'row' ) );
		$this->assertSame( [ 'country', 'rate' ], array_column( $checked['problems'], 'field' ) );
	}

	public function test_a_list_of_countries_does_as_well_as_a_map(): void {
		$this->assertCount( 1, Table::check( [
			[
				'country' => 'de',
				'rate' => '7',
			],
		], [ 'DE', 'FR' ], static fn(): array => [] )['rows'] );
		$this->assertCount( 0, Table::check( [
			[
				'country' => 'GB',
				'rate' => '7',
			],
		], [ 'DE', 'FR' ], static fn(): array => [] )['rows'] );
	}

	/* =========================================================================
	 * Which rate
	 * ========================================================================= */

	/**
	 * Buyer, state, VAT the shop charges, and what they pay.
	 *
	 * @return array<string, array{string, string, array<string, float>, float|null, string, string}>
	 */
	public static function lookups(): array {
		$eu_uk = Rates::all();

		return [
			'a state with its own row'            => [ 'US', 'CA', $eu_uk, 7.25, Table::FROM_STATE, 'Sales tax' ],
			'three decimals'                      => [ 'US', 'ny', $eu_uk, 8.875, Table::FROM_STATE, 'Sales tax' ],
			'a state without, and no country row' => [ 'US', 'TX', $eu_uk, null, '', '' ],
			'no state given, and no country row'  => [ 'US', '', $eu_uk, null, '', '' ],
			'the state beats the country'         => [ 'CA', 'ON', $eu_uk, 13.0, Table::FROM_STATE, 'HST' ],
			'the country, for another state'      => [ 'CA', 'QC', $eu_uk, 5.0, Table::FROM_COUNTRY, 'GST' ],
			'the country, with no state'          => [ 'CA', '', $eu_uk, 5.0, Table::FROM_COUNTRY, 'GST' ],
			'a country row'                       => [ 'AU', '', [], 10.0, Table::FROM_COUNTRY, 'GST' ],
			'a row beats the built-in VAT'        => [ 'DE', '', $eu_uk, 7.0, Table::FROM_COUNTRY, '' ],
			'a row counts with no VAT charged'    => [ 'DE', '', [], 7.0, Table::FROM_COUNTRY, '' ],
			'the built-in VAT'                    => [ 'FR', '', $eu_uk, 20.0, Table::FROM_VAT, '' ],
			'VAT the shop does not charge'        => [ 'FR', '', [ 'GB' => 20.0 ], null, '', '' ],
			'lower case'                          => [ 'fr', '', $eu_uk, 20.0, Table::FROM_VAT, '' ],
			'nowhere at all'                      => [ 'NO', '', $eu_uk, null, '', '' ],
			'no country'                          => [ '', 'CA', $eu_uk, null, '', '' ],
		];
	}

	/**
	 * @param string               $country  The buyer's.
	 * @param string               $state    Theirs.
	 * @param array<string, float> $vat      VAT the shop charges.
	 * @param float|null           $rate     What they pay.
	 * @param string               $from     Where it came from.
	 * @param string               $label    What it is called.
	 */
	#[DataProvider( 'lookups' )]
	public function test_the_rate_is_looked_up_in_order( string $country, string $state, array $vat, ?float $rate, string $from, string $label ): void {
		$found = Table::lookup( self::table(), $country, $state, $vat );

		$this->assertSame( $rate, $found['rate'] ?? null );
		$this->assertSame( $from, $found['from'] ?? '' );
		$this->assertSame( $label, $found['label'] ?? '' );
	}

	public function test_what_a_lookup_says_about_the_place(): void {
		$this->assertSame(
			[
				'rate'    => 7.25,
				'label'   => 'Sales tax',
				'country' => 'US',
				'state'   => 'CA',
				'from'    => Table::FROM_STATE,
				'vat'     => false,
			],
			Table::lookup( self::table(), 'us', 'ca', [] )
		);

		// The state is the row's: a country's rate is nobody's state.
		$this->assertSame( '', Table::lookup( self::table(), 'CA', 'QC', [] )['state'] );
		$this->assertTrue( Table::lookup( self::table(), 'DE', '', [] )['vat'] );
		$this->assertTrue( Table::lookup( [], 'GB', '', [ 'gb' => 20 ] )['vat'] );
	}

	public function test_which_countries_need_a_state(): void {
		$this->assertSame( [ 'US', 'CA', 'AU', 'DE' ], Table::countries( self::table() ) );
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
			'a business in Germany, on a row, is reverse charged' => [ 'DE', '', true, Supply::REVERSE_CHARGE, 0.0 ],
			'a business in France, built in'           => [ 'FR', '', true, Supply::REVERSE_CHARGE, 0.0 ],
			'a consumer in France'                     => [ 'FR', '', false, Supply::STANDARD, 20.0 ],
			'a business at home'                       => [ 'GB', '', true, Supply::STANDARD, 20.0 ],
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
		$charge = Table::charge( self::table(), $country, $state, Rates::all(), 'GB', $business );

		$this->assertSame( $treatment, $charge['treatment'] );
		$this->assertSame( $rate, $charge['rate'] );
	}

	public function test_a_charge_says_its_label_and_state(): void {
		$this->assertSame(
			[
				'treatment' => Supply::STANDARD,
				'rate'      => 13.0,
				'label'     => 'HST',
				'state'     => 'ON',
				'from'      => Table::FROM_STATE,
				'vat'       => false,
			],
			Table::charge( self::table(), 'CA', 'ON', [], 'US', false )
		);

		$this->assertSame( '', Table::charge( self::table(), 'US', 'TX', [], 'US', false )['from'] );
	}

	public function test_a_business_outside_europe_is_never_reverse_charged(): void {
		// Norway charged through the built-in list, as an add-on would.
		$this->assertSame( Supply::STANDARD, Supply::treatment( 'NO', 'GB', true, [ 'NO' ] ) );
		$this->assertSame( Supply::STANDARD, Supply::treatment( 'US', 'GB', true, [ 'US' ] ) );
		$this->assertSame( Supply::REVERSE_CHARGE, Supply::treatment( 'DE', 'US', true, [ 'DE' ] ) );
	}

	/* =========================================================================
	 * Rounding, at rates the built-in table never had
	 * ========================================================================= */

	/**
	 * Amount, rate, inclusive, and the tax.
	 *
	 * @return array<string, array{int, float, bool, int}>
	 */
	public static function roundings(): array {
		return [
			'7.25% on 10.00 is 0.725, up'           => [ 1000, 7.25, false, 73 ],
			'7.25% on 9.99 is 0.7243, down'         => [ 999, 7.25, false, 72 ],
			'8.875% on 10.00 is 0.8875, up'         => [ 1000, 8.875, false, 89 ],
			'8.875% on 4.00 is exactly 0.355, up'   => [ 400, 8.875, false, 36 ],
			'13% on 19.99 is 2.5987'                => [ 1999, 13.0, false, 260 ],
			'GST inside 11.00 is 1.00'              => [ 1100, 10.0, true, 100 ],
			'GST inside 9.99 is 0.9082'             => [ 999, 10.0, true, 91 ],
			'14.975% (Quebec) inside 11.50'         => [ 1150, 14.975, true, 150 ],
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

		$order = Totals::calculate( [
			'a' => [
				'amount' => $amount,
				'rate' => $rate,
			],
		], [], $inclusive );

		$this->assertSame( $tax, $order['amount_tax'] );
		$this->assertSame( $inclusive ? $amount : $amount + $tax, $order['amount_total'] );
	}
}
