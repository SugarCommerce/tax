<?php
/**
 * Totals: a discount and the tax, spread over the lines.
 *
 * @package SugarCommerce\Tax
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Tax\Totals;

/**
 * Class TotalsTest
 */
final class TotalsTest extends TestCase {

	/**
	 * Every column of a result adds up: lines to the order, and each line
	 * to its own total.
	 *
	 * @param array<string, mixed> $totals    A result.
	 * @param bool                 $inclusive Whether tax was inside the amounts.
	 *
	 * @return void
	 */
	private function assertAddsUp( array $totals, bool $inclusive ): void {
		foreach ( [ 'amount_subtotal', 'amount_discount', 'amount_tax', 'amount_total' ] as $column ) {
			$this->assertSame( $totals[ $column ], array_sum( array_column( $totals['lines'], $column ) ), $column );
		}

		foreach ( $totals['lines'] as $line ) {
			$this->assertSame( $line['amount_subtotal'] - $line['amount_discount'] + ( $inclusive ? 0 : $line['amount_tax'] ), $line['amount_total'] );
		}

		$this->assertSame( $totals['amount_tax'], array_sum( array_column( $totals['rates'], 'tax' ) ) );
	}

	public function test_no_discount_and_no_tax_is_the_list_price(): void {
		$totals = Totals::calculate( [ 'a' => [ 'amount' => 5000 ] ] );

		$this->assertSame( 5000, $totals['amount_subtotal'] );
		$this->assertSame( 0, $totals['amount_discount'] );
		$this->assertSame( 0, $totals['amount_tax'] );
		$this->assertSame( 5000, $totals['amount_total'] );
	}

	public function test_tax_added_to_prices_that_exclude_it(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount' => 1000,
					'rate'   => 20,
				],
				'b' => [
					'amount' => 2500,
					'rate'   => 20,
				],
			]
		);

		$this->assertSame( 3500, $totals['amount_subtotal'] );
		$this->assertSame( 700, $totals['amount_tax'] );
		$this->assertSame( 4200, $totals['amount_total'] );
		$this->assertSame( 200, $totals['lines']['a']['amount_tax'] );
		$this->assertSame( 500, $totals['lines']['b']['amount_tax'] );
		$this->assertAddsUp( $totals, false );
	}

	public function test_tax_found_inside_prices_that_include_it(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount' => 1200,
					'rate'   => 20,
				],
			],
			[],
			true
		);

		// 20% VAT inside 12.00 is 2.00, not 2.40; and the buyer pays 12.00.
		$this->assertSame( 1200, $totals['amount_subtotal'] );
		$this->assertSame( 200, $totals['amount_tax'] );
		$this->assertSame( 1200, $totals['amount_total'] );
		$this->assertSame( 1000, $totals['rates']['20']['net'] );
		$this->assertAddsUp( $totals, true );
	}

	/**
	 * Inclusive tax, rounded half up, in integers.
	 *
	 * @return array<string, array{int, float, int}>
	 */
	public static function inside(): array {
		return [
			'10.00 at 20%'        => [ 1000, 20.0, 167 ],
			'12.00 at 20%'        => [ 1200, 20.0, 200 ],
			'1.00 at 25.5%'       => [ 100, 25.5, 20 ],
			'exactly'             => [ 121, 21.0, 21 ],
			'below the half'      => [ 8, 20.0, 1 ],
			'a tie rounds up'     => [ 9, 20.0, 2 ],
			'nothing'             => [ 0, 20.0, 0 ],
			'no rate'             => [ 1000, 0.0, 0 ],
		];
	}

	#[DataProvider( 'inside' )]
	public function test_included_tax_is_rounded_half_up( int $gross, float $rate, int $expected ): void {
		$this->assertSame( $expected, Totals::included( $gross, $rate ) );
	}

	public function test_a_percentage_discount_is_worked_out_once_and_spread(): void {
		$totals = Totals::calculate(
			[
				'a' => [ 'amount' => 333 ],
				'b' => [ 'amount' => 333 ],
				'c' => [ 'amount' => 334 ],
			],
			[ 'percent' => 10 ]
		);

		// 10% of 10.00 is 1.00 -- not 0.33 + 0.33 + 0.33.
		$this->assertSame( 100, $totals['amount_discount'] );
		$this->assertSame( 900, $totals['amount_total'] );
		$this->assertAddsUp( $totals, false );

		// Rounded half up, as Money rounds: 10% of 9.95 is 1.00, not 0.99.
		$this->assertSame( 100, Totals::calculate( [ 'a' => [ 'amount' => 995 ] ], [ 'percent' => 10 ] )['amount_discount'] );
	}

	public function test_a_fixed_discount_never_takes_off_more_than_there_is(): void {
		$totals = Totals::calculate( [ 'a' => [ 'amount' => 600 ] ], [ 'amount' => 1000 ] );

		$this->assertSame( 600, $totals['amount_discount'] );
		$this->assertSame( 0, $totals['amount_total'] );
	}

	public function test_a_discount_is_shared_by_what_each_line_costs(): void {
		$totals = Totals::calculate(
			[
				'a' => [ 'amount' => 1000 ],
				'b' => [ 'amount' => 3000 ],
			],
			[ 'amount' => 400 ]
		);

		$this->assertSame( 100, $totals['lines']['a']['amount_discount'] );
		$this->assertSame( 300, $totals['lines']['b']['amount_discount'] );
	}

	public function test_a_line_the_discount_is_not_for_keeps_its_price(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount'       => 1000,
					'discountable' => false,
				],
				'b' => [ 'amount' => 3000 ],
			],
			[ 'percent' => 50 ]
		);

		$this->assertSame( 0, $totals['lines']['a']['amount_discount'] );
		$this->assertSame( 1500, $totals['lines']['b']['amount_discount'] );
		$this->assertSame( 1500, $totals['amount_discount'] );
	}

	public function test_a_fixed_discount_is_capped_by_what_it_applies_to_not_the_basket(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount'       => 5000,
					'discountable' => false,
				],
				'b' => [ 'amount' => 300 ],
			],
			[ 'amount' => 500 ]
		);

		$this->assertSame( 300, $totals['amount_discount'] );
		$this->assertSame( 5000, $totals['amount_total'] );
	}

	public function test_tax_is_on_what_is_left_after_the_discount(): void {
		$exclusive = Totals::calculate(
			[
				'a' => [
					'amount' => 5000,
					'rate'   => 20,
				],
			],
			[ 'percent' => 20 ]
		);

		$this->assertSame( 1000, $exclusive['amount_discount'] );
		$this->assertSame( 800, $exclusive['amount_tax'] );
		$this->assertSame( 4800, $exclusive['amount_total'] );

		$inclusive = Totals::calculate(
			[
				'a' => [
					'amount' => 5000,
					'rate'   => 20,
				],
			],
			[ 'percent' => 20 ],
			true
		);

		$this->assertSame( 5000, $inclusive['amount_subtotal'] );
		$this->assertSame( 1000, $inclusive['amount_discount'] );
		$this->assertSame( 667, $inclusive['amount_tax'] );
		$this->assertSame( 4000, $inclusive['amount_total'] );
		$this->assertAddsUp( $inclusive, true );
	}

	public function test_each_rate_is_taxed_once_and_shared_without_losing_a_penny(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount' => 333,
					'rate'   => 21,
				],
				'b' => [
					'amount' => 333,
					'rate'   => 21,
				],
				'c' => [
					'amount' => 333,
					'rate'   => 21,
				],
				'd' => [
					'amount' => 999,
					'rate'   => 0,
				],
			]
		);

		// 21% of 9.99 is 2.0979: 2.10 for the rate, shared 70 + 70 + 70.
		$this->assertSame( 210, $totals['rates']['21']['tax'] );
		$this->assertSame( 999, $totals['rates']['21']['net'] );
		$this->assertSame( 210, $totals['amount_tax'] );
		$this->assertSame( 0, $totals['lines']['d']['amount_tax'] );
		$this->assertSame( [ 70, 70, 70 ], [ $totals['lines']['a']['amount_tax'], $totals['lines']['b']['amount_tax'], $totals['lines']['c']['amount_tax'] ] );
		$this->assertAddsUp( $totals, false );
	}

	public function test_tax_is_rounded_once_per_rate_not_once_per_line(): void {
		$lines = [];

		foreach ( [ 'a', 'b', 'c' ] as $key ) {
			$lines[ $key ] = [
				'amount' => 7,
				'rate'   => 10,
			];
		}

		// 10% of 0.07 is 0.007, which rounds to 0.01 three times over; 10%
		// of 0.21 is 0.021, which is 0.02.
		$this->assertSame( 2, Totals::calculate( $lines )['amount_tax'] );
		$this->assertSame( 2, Totals::calculate( $lines, [], true )['amount_tax'] );
	}

	public function test_a_rate_with_decimals(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount' => 1000,
					'rate'   => 25.5,
				],
			]
		);

		$this->assertSame( 255, $totals['amount_tax'] );
		$this->assertArrayHasKey( '25.5', $totals['rates'] );
	}

	public function test_lines_keep_their_keys_and_order(): void {
		$totals = Totals::calculate(
			[
				7     => [ 'amount' => 100 ],
				'fee' => [ 'amount' => 50 ],
			]
		);

		$this->assertSame( [ 7, 'fee' ], array_keys( $totals['lines'] ) );
	}

	public function test_a_free_basket_is_not_an_error(): void {
		$totals = Totals::calculate(
			[
				'a' => [
					'amount' => 0,
					'rate'   => 20,
				],
			],
			[ 'percent' => 50 ]
		);

		$this->assertSame( 0, $totals['amount_total'] );
	}

	/**
	 * What is refused.
	 *
	 * @return array<string, array{0: array, 1?: array}>
	 */
	public static function refused(): array {
		return [
			'a negative amount'   => [ [ 'a' => [ 'amount' => -1 ] ] ],
			'a float amount'      => [ [ 'a' => [ 'amount' => 10.5 ] ] ],
			'a rate over 100'     => [
				[
					'a' => [
						'amount' => 1,
						'rate'   => 101,
					],
				],
			],
			'a negative rate'     => [
				[
					'a' => [
						'amount' => 1,
						'rate'   => -1,
					],
				],
			],
			'a percent over 100'  => [ [ 'a' => [ 'amount' => 1 ] ], [ 'percent' => 120 ] ],
			'a negative discount' => [ [ 'a' => [ 'amount' => 1 ] ], [ 'amount' => -5 ] ],
		];
	}

	#[DataProvider( 'refused' )]
	public function test_what_cannot_be_worked_out_is_refused( array $lines, array $discount = [] ): void {
		$this->expectException( InvalidArgumentException::class );

		Totals::calculate( $lines, $discount );
	}

	public function test_an_amount_too_large_to_work_out_exactly_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		Totals::included( PHP_INT_MAX, 20.0 );
	}
}
