<?php
/**
 * The returns: OSS, the EC Sales List, the UK's boxes 1 and 6, tax by rate.
 *
 * @package SugarCommerce\Tax
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Tests;

use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Tax\Returns;

/**
 * A shop in Ireland, the third quarter of 2026 (UTC), in euros unless it
 * says -- the rows a shop's tax rollup would hand over:
 *
 * - A, FR consumer: 100.00 + 20.00 at 20%.
 * - B, DE consumer: 50.00 + 9.50 at 19%; half refunded in August, 25.00
 *   and 4.75 -- a row of its own here, as the sale's and the refund's
 *   would be before they are summed.
 * - C, FR consumer, two rates: an e-book at 5.5% (10.00 + 0.55, no rate
 *   id: not one of the shop's) and a pack at 20% (30.00 + 6.00).
 * - D, a German business, reverse charged: 200.00, no VAT.
 * - E, NL consumer, taxed by somebody else's engine: 82.64 + 17.36, rate
 *   not recorded.
 * - F, FR consumer, a sale placed in June refunded in full on 20 July:
 *   50.00 and 10.00, a correction to Q2.
 * - G, GB consumer, pounds: 20.00 + 4.00; 10.00 and 2.00 refunded.
 */
final class ReturnsTest extends TestCase {

	private const string START = '2026-07-01 00:00:00';

	private const string END = '2026-10-01 00:00:00';

	/**
	 * The quarter's rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(): array {
		return [
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate_id' => 1, 'rate' => 20.0, 'orders' => 1, 'taxable' => 10000, 'tax' => 2000 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate_id' => 2, 'rate' => 19.0, 'orders' => 1, 'taxable' => 5000, 'tax' => 950 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate_id' => 2, 'rate' => 19.0, 'refunds' => 1, 'refunded_taxable' => 2500, 'refunded_tax' => 475 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate_id' => 0, 'rate' => 5.5, 'orders' => 1, 'taxable' => 1000, 'tax' => 55 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate_id' => 1, 'rate' => 20.0, 'orders' => 1, 'taxable' => 3000, 'tax' => 600 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate_id' => 2, 'rate' => 19.0, 'reverse_charge' => true, 'vat_number' => 'DE123456789', 'orders' => 1, 'taxable' => 20000 ],
			[ 'currency' => 'EUR', 'country' => 'NL', 'orders' => 1, 'taxable' => 8264, 'tax' => 1736 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate_id' => 1, 'rate' => 20.0, 'placed' => '2026-06-15 10:00:00', 'refunds' => 1, 'refunded_taxable' => 5000, 'refunded_tax' => 1000 ],
			[ 'currency' => 'GBP', 'country' => 'GB', 'rate_id' => 3, 'rate' => 20.0, 'orders' => 1, 'taxable' => 2000, 'tax' => 400, 'refunds' => 1, 'refunded_taxable' => 1000, 'refunded_tax' => 200 ],
		];
	}

	/**
	 * The figures of a return worth comparing, row by row.
	 *
	 * @param array<int, array<string, mixed>> $rows A return.
	 * @param array<int, string>               $keys The keys to keep.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function pick( array $rows, array $keys ): array {
		return array_map( static fn( array $row ): array => array_map( static fn( string $key ): mixed => $row[ $key ], $keys ), $rows );
	}

	/* =========================================================================
	 * OSS
	 * ========================================================================= */

	public function test_the_oss_return(): void {
		$this->assertSame(
			[
				[ 'supplies', 'Q3.2026', 'DE', 'standard', 19.0, 2500, 475, 'EUR', false ],
				[ 'supplies', 'Q3.2026', 'FR', 'standard', 20.0, 13000, 2600, 'EUR', false ],
				[ 'supplies', 'Q3.2026', 'FR', 'reduced', 5.5, 1000, 55, 'EUR', false ],
				[ 'supplies', 'Q3.2026', 'NL', 'standard', 21.0, 8264, 1736, 'EUR', true ],
				[ 'correction', 'Q2.2026', 'FR', '', 0.0, 0, -1000, 'EUR', false ],
			],
			self::pick( Returns::oss( self::rows(), 'IE', self::START, self::END ), [ 'section', 'period', 'country', 'rate_type', 'rate', 'taxable', 'vat', 'currency', 'derived' ] )
		);
	}

	public function test_the_sellers_own_state_is_on_it_only_outside_the_union_scheme(): void {
		$rows   = [ [ 'currency' => 'EUR', 'country' => 'IE', 'rate' => 23.0, 'orders' => 1, 'taxable' => 10000, 'tax' => 2300 ] ];
		$states = static fn( string $seller ): array => array_column( Returns::oss( $rows, $seller, self::START, self::END ), 'country' );

		$this->assertSame( [], $states( 'IE' ) );
		$this->assertSame( [], $states( 'ie' ) );
		$this->assertSame( [ 'IE' ], $states( 'GB' ) );
		$this->assertSame( [ 'IE' ], $states( 'US' ) );
		$this->assertSame( [ 'IE' ], $states( 'FR' ) );
	}

	public function test_britain_the_reverse_charge_and_zero_rated_sales_are_not_on_it(): void {
		$rows = [
			[ 'currency' => 'GBP', 'country' => 'GB', 'rate' => 20.0, 'taxable' => 2000, 'tax' => 400 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate' => 19.0, 'reverse_charge' => true, 'taxable' => 20000 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate' => 19.0, 'reverse_charge' => true, 'placed' => '2026-05-01 00:00:00', 'refunded_taxable' => 5000 ],
			[ 'currency' => 'EUR', 'country' => 'PL', 'rate' => 0.0, 'taxable' => 1000, 'tax' => 0 ],
			[ 'currency' => 'EUR', 'country' => 'NO', 'rate' => 25.0, 'taxable' => 1000, 'tax' => 250 ],
		];

		$this->assertSame( [], Returns::oss( $rows, 'IE', self::START, self::END ) );
	}

	public function test_a_refund_of_this_periods_sale_comes_off_it_and_one_that_nets_it_out_drops_it(): void {
		$rows = [
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'taxable' => 1000, 'tax' => 200 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'refunded_taxable' => 1000, 'refunded_tax' => 200 ],
			[ 'currency' => 'EUR', 'country' => 'IT', 'rate' => 22.0, 'taxable' => 1000, 'tax' => 220, 'refunded_taxable' => 500, 'refunded_tax' => 110 ],
		];

		$this->assertSame(
			[ [ 'IT', 500, 110 ] ],
			self::pick( Returns::oss( $rows, 'IE', self::START, self::END ), [ 'country', 'taxable', 'vat' ] )
		);
	}

	public function test_corrections_go_to_the_quarter_each_sale_was_in_oldest_first(): void {
		$rows = [
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'placed' => '2026-06-30 10:00:00', 'refunded_taxable' => 500, 'refunded_tax' => 100 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 5.5, 'placed' => '2026-04-02 10:00:00', 'refunded_taxable' => 1000, 'refunded_tax' => 55 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'placed' => '2025-12-31 10:00:00', 'refunded_taxable' => 1000, 'refunded_tax' => 200 ],
			[ 'currency' => 'EUR', 'country' => 'BE', 'rate' => 21.0, 'placed' => '2026-01-10 10:00:00', 'refunded_taxable' => 1000, 'refunded_tax' => 210 ],
			[ 'currency' => 'EUR', 'country' => 'AT', 'rate' => 0.0, 'placed' => '2026-01-10 10:00:00', 'refunded_taxable' => 1000 ],
		];

		$this->assertSame(
			[
				[ 'Q4.2025', 'FR', -200 ],
				[ 'Q1.2026', 'BE', -210 ],
				[ 'Q2.2026', 'FR', -155 ],
			],
			self::pick( Returns::oss( $rows, 'IE', self::START, self::END ), [ 'period', 'country', 'vat' ] )
		);
	}

	public function test_every_currency_is_apart(): void {
		$rows = [
			[ 'currency' => 'USD', 'country' => 'FR', 'rate' => 20.0, 'taxable' => 1000, 'tax' => 200 ],
			[ 'currency' => 'eur', 'country' => 'fr', 'rate' => 20.0, 'taxable' => 3000, 'tax' => 600 ],
			[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'taxable' => 2000, 'tax' => 400 ],
		];

		$this->assertSame(
			[ [ 'EUR', 'FR', 5000, 1000 ], [ 'USD', 'FR', 1000, 200 ] ],
			self::pick( Returns::oss( $rows, 'IE', self::START, self::END ), [ 'currency', 'country', 'taxable', 'vat' ] )
		);
	}

	public function test_a_rate_not_recorded_is_worked_out_and_can_be_worked_out_another_way(): void {
		// 3.33 of tax on 16.67: 19.976...%, which one place reads as 20.0.
		$rows = [
			[ 'currency' => 'EUR', 'country' => 'DE', 'taxable' => 1667, 'tax' => 333 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate' => 19.0, 'taxable' => 1000, 'tax' => 190 ],
		];

		$this->assertSame(
			[ [ 20.0, 'standard', 1667, true ], [ 19.0, 'standard', 1000, false ] ],
			self::pick( Returns::oss( $rows, 'IE', self::START, self::END ), [ 'rate', 'rate_type', 'taxable', 'derived' ] )
		);

		// The shop's own rates know Germany is 19% and 7%: snap to the nearest.
		$seen   = [];
		$snap   = static function ( int $taxable, int $tax, string $country ) use ( &$seen ): float {
			$seen[] = [ $taxable, $tax, $country ];
			$exact  = $tax / $taxable * 100;

			return abs( $exact - 19.0 ) < abs( $exact - 7.0 ) ? 19.0 : 7.0;
		};
		$merged = Returns::oss( $rows, 'IE', self::START, self::END, null, $snap );

		$this->assertSame( [ [ 1667, 333, 'DE' ] ], $seen );
		$this->assertSame( [ [ 19.0, 2667, 523, true ] ], self::pick( $merged, [ 'rate', 'taxable', 'vat', 'derived' ] ) );
	}

	public function test_a_rate_worked_out_as_nought_is_left_off(): void {
		$rows = [ [ 'currency' => 'EUR', 'country' => 'DE', 'taxable' => 100000, 'tax' => 1 ] ];

		$this->assertSame( [], Returns::oss( $rows, 'IE', self::START, self::END ) );
	}

	/* =========================================================================
	 * EC Sales List
	 * ========================================================================= */

	public function test_the_ec_sales_list(): void {
		$this->assertSame(
			[ [ 'supplies', 'Q3.2026', 'DE', 'DE', '123456789', 'DE123456789', 20000, 1, 'EUR' ] ],
			array_map( 'array_values', Returns::ec_sales_list( self::rows(), 'IE', self::START, self::END ) )
		);
	}

	public function test_a_refund_next_quarter_is_an_adjustment_to_the_quarter_of_the_sale(): void {
		$rows = [
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate' => 19.0, 'reverse_charge' => true, 'vat_number' => 'DE123456789', 'placed' => '2026-09-01 10:00:00', 'refunds' => 1, 'refunded_taxable' => 5000 ],
			[ 'currency' => 'EUR', 'country' => 'DE', 'rate' => 19.0, 'reverse_charge' => true, 'vat_number' => 'DE123456789', 'orders' => 1, 'taxable' => 3000, 'refunds' => 1, 'refunded_taxable' => 1000 ],
		];

		$this->assertSame(
			[ [ 'supplies', 'Q4.2026', 2000, 1 ], [ 'adjustment', 'Q3.2026', -5000, 0 ] ],
			self::pick( Returns::ec_sales_list( $rows, 'IE', '2026-10-01 00:00:00', '2027-01-01 00:00:00' ), [ 'section', 'period', 'value', 'orders' ] )
		);
	}

	public function test_each_customer_is_one_row_by_their_vat_number_however_it_was_typed(): void {
		$row  = [ 'currency' => 'EUR', 'reverse_charge' => true, 'orders' => 1, 'taxable' => 1000 ];
		$rows = [
			[ 'country' => 'GR', 'vat_number' => '123456789' ] + $row,
			[ 'country' => 'GR', 'vat_number' => 'EL 123 456 789' ] + $row,
			[ 'country' => 'FR', 'vat_number' => 'nonsense' ] + $row,
			[ 'country' => 'IE', 'vat_number' => 'IE1234567T' ] + $row,
			[ 'country' => 'GB', 'vat_number' => 'GB123456789' ] + $row,
			[ 'country' => 'NL', 'vat_number' => 'NL123456789B01', 'reverse_charge' => false ] + $row,
		];

		$this->assertSame(
			[
				[ 'FR', 'FR', 'nonsense', 'nonsense', 1000, 1 ],
				[ 'GR', 'EL', '123456789', 'EL123456789', 2000, 2 ],
			],
			self::pick( Returns::ec_sales_list( $rows, 'IE', self::START, self::END ), [ 'country', 'prefix', 'number', 'vat_number', 'value', 'orders' ] )
		);
	}

	/* =========================================================================
	 * UK VAT
	 * ========================================================================= */

	public function test_the_uk_vat_boxes(): void {
		$this->assertSame(
			[
				[ '1', 200, 'GBP', true ],
				[ '6', 4000, 'GBP', true ],
				[ '6', 39764, 'EUR', false ],
			],
			array_map(
				'array_values',
				Returns::uk_vat(
					self::rows(),
					[
						'GBP' => 4000,
						'EUR' => 39764,
					]
				)
			)
		);
	}

	public function test_box_1_counts_every_refund_in_its_own_period_and_other_currencies_apart(): void {
		$rows = [
			[ 'currency' => 'GBP', 'country' => 'GB', 'rate' => 20.0, 'taxable' => 5000, 'tax' => 1000 ],
			[ 'currency' => 'GBP', 'country' => 'GB', 'rate' => 20.0, 'placed' => '2026-02-01 10:00:00', 'refunded_taxable' => 1000, 'refunded_tax' => 200 ],
			[ 'currency' => 'GBP', 'country' => 'GB', 'rate' => 20.0, 'reverse_charge' => true, 'taxable' => 9000 ],
			[ 'currency' => 'EUR', 'country' => 'GB', 'rate' => 20.0, 'taxable' => 1000, 'tax' => 200 ],
			[ 'currency' => 'USD', 'country' => 'GB', 'rate' => 20.0, 'taxable' => 1000, 'tax' => 200, 'refunded_taxable' => 1000, 'refunded_tax' => 200 ],
			[ 'currency' => 'GBP', 'country' => 'FR', 'rate' => 20.0, 'taxable' => 1000, 'tax' => 200 ],
		];

		$this->assertSame(
			[
				[ '1', 800, 'GBP', true ],
				[ '1', 200, 'EUR', false ],
				[ '6', 0, 'GBP', true ],
			],
			array_map( 'array_values', Returns::uk_vat( $rows, [] ) )
		);
	}

	/* =========================================================================
	 * Tax by rate
	 * ========================================================================= */

	public function test_tax_by_rate(): void {
		$found = Returns::by_rate( self::rows() );

		$this->assertSame(
			[
				[ 'EUR', 'DE', 2, 19.0, false, 1, 5000, 950, 1, 2500, 475 ],
				[ 'EUR', 'FR', 1, 20.0, false, 2, 13000, 2600, 1, 5000, 1000 ],
				[ 'EUR', 'FR', 0, 5.5, false, 1, 1000, 55, 0, 0, 0 ],
				[ 'EUR', 'NL', 0, 0.0, false, 1, 8264, 1736, 0, 0, 0 ],
				[ 'EUR', 'DE', 2, 19.0, true, 1, 20000, 0, 0, 0, 0 ],
				[ 'GBP', 'GB', 3, 20.0, false, 1, 2000, 400, 1, 1000, 200 ],
			],
			self::pick( $found, [ 'currency', 'country', 'rate_id', 'rate', 'reverse_charge', 'orders', 'taxable', 'tax', 'refunds', 'refunded_taxable', 'refunded_tax' ] )
		);
	}

	public function test_tax_by_rate_keeps_states_and_ids_apart(): void {
		$rows = [
			[ 'currency' => 'USD', 'country' => 'US', 'state' => 'NY', 'rate_id' => '9', 'rate' => 8.875, 'taxable' => 1000, 'tax' => 89 ],
			[ 'currency' => 'USD', 'country' => 'US', 'state' => 'CA', 'rate_id' => 8, 'rate' => 7.25, 'taxable' => 1000, 'tax' => 73 ],
			[ 'currency' => 'USD', 'country' => 'US', 'state' => 'NY', 'rate_id' => 9, 'rate' => 8.875, 'taxable' => 2000, 'tax' => 178 ],
		];

		$this->assertSame(
			[ [ 'CA', 8, 7.25, 1000 ], [ 'NY', 9, 8.875, 3000 ] ],
			self::pick( Returns::by_rate( $rows ), [ 'state', 'rate_id', 'rate', 'taxable' ] )
		);
	}

	/* =========================================================================
	 * Periods
	 * ========================================================================= */

	/**
	 * Periods, in UTC and in Dublin (summer time in July, not in January).
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function periods(): array {
		return [
			'a quarter'                 => [ '2026-07-01 00:00:00', '2026-10-01 00:00:00', 'UTC', 'Q3.2026' ],
			'the fourth'                => [ '2026-10-01 00:00:00', '2027-01-01 00:00:00', 'UTC', 'Q4.2026' ],
			'a month'                   => [ '2026-07-01 00:00:00', '2026-08-01 00:00:00', 'UTC', '2026-07-01 – 2026-07-31' ],
			'a quarter, a day short'    => [ '2026-07-01 00:00:00', '2026-09-30 00:00:00', 'UTC', '2026-07-01 – 2026-09-29' ],
			'not from a quarter start'  => [ '2026-08-01 00:00:00', '2026-11-01 00:00:00', 'UTC', '2026-08-01 – 2026-10-31' ],
			'Dublin quarter in UTC'     => [ '2026-06-30 23:00:00', '2026-09-30 23:00:00', 'Europe/Dublin', 'Q3.2026' ],
			'Dublin, read as UTC'       => [ '2026-06-30 23:00:00', '2026-09-30 23:00:00', 'UTC', '2026-06-30 – 2026-09-30' ],
			'Dublin, across the clocks' => [ '2026-09-30 23:00:00', '2027-01-01 00:00:00', 'Europe/Dublin', 'Q4.2026' ],
			'empty'                     => [ '2026-07-01 00:00:00', '2026-07-01 00:00:00', 'UTC', '2026-07-01 – 2026-07-01' ],
		];
	}

	#[DataProvider( 'periods' )]
	public function test_a_period_as_a_return_names_it( string $start, string $end, string $zone, string $expected ): void {
		$this->assertSame( $expected, Returns::period( $start, $end, new DateTimeZone( $zone ) ) );
	}

	public function test_the_quarter_a_moment_is_in_is_the_sellers(): void {
		$this->assertSame( 'Q3.2026', Returns::quarter( '2026-09-30 23:30:00' ) );
		$this->assertSame( 'Q4.2026', Returns::quarter( '2026-09-30 23:30:00', new DateTimeZone( 'Europe/Dublin' ) ) );
		$this->assertSame( 'Q4.2025', Returns::quarter( '2026-01-01 02:00:00', new DateTimeZone( 'America/New_York' ) ) );
		$this->assertSame( 'Q1.2026', Returns::quarter( '2026-03-31 23:59:59' ) );
		$this->assertSame( 'Q2.2026', Returns::quarter( '2026-04-01 00:00:00' ) );
	}

	public function test_a_correction_is_in_the_sellers_quarter(): void {
		$rows = [ [ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'placed' => '2026-06-30 23:30:00', 'refunded_tax' => 100 ] ];
		$zone = new DateTimeZone( 'Europe/Dublin' );

		$this->assertSame( 'Q2.2026', Returns::oss( $rows, 'IE', self::START, self::END )[0]['period'] );
		$this->assertSame( 'Q3.2026', Returns::oss( $rows, 'IE', '2026-09-30 23:00:00', '2026-12-31 23:00:00', $zone )[0]['period'] );
	}

	public function test_a_moment_that_cannot_be_read_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		Returns::quarter( '' );
	}

	public function test_a_malformed_moment_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		Returns::period( 'not a date', self::END );
	}
}
