<?php
/**
 * Rates, VAT numbers and how a sale is taxed.
 *
 * @package SugarCommerce\Tax
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Tax\Rates;
use SugarCommerce\Tax\Supply;
use SugarCommerce\Tax\VatNumber;

/**
 * Class RulesTest
 */
final class RulesTest extends TestCase {

	/* =========================================================================
	 * Rates
	 * ========================================================================= */

	public function test_the_table_is_the_eu_27_and_the_uk(): void {
		$this->assertCount( 28, Rates::all() );
		$this->assertCount( 27, Rates::eu() );
		$this->assertNotContains( 'GB', Rates::eu() );
		$this->assertTrue( Rates::is_eu( 'fr' ) );
		$this->assertFalse( Rates::is_eu( 'GB' ) );
		$this->assertFalse( Rates::is_eu( 'NO' ) );
	}

	/**
	 * Some rates worth pinning: the ones that changed lately and the odd ones.
	 *
	 * @return array<string, array{string, float|null}>
	 */
	public static function rates(): array {
		return [
			'UK'               => [ 'GB', 20.0 ],
			'Germany'          => [ 'DE', 19.0 ],
			'Hungary'          => [ 'HU', 27.0 ],
			'Luxembourg'       => [ 'LU', 17.0 ],
			'Finland, 2024'    => [ 'FI', 25.5 ],
			'Estonia, 2025'    => [ 'EE', 24.0 ],
			'Slovakia, 2025'   => [ 'SK', 23.0 ],
			'Romania, 2025'    => [ 'RO', 21.0 ],
			'Greece, ISO code' => [ 'GR', 24.0 ],
			'lower case'       => [ 'ie', 23.0 ],
			'not in the table' => [ 'US', null ],
			'EL is not a country' => [ 'EL', null ],
		];
	}

	#[DataProvider( 'rates' )]
	public function test_a_countrys_standard_rate( string $country, ?float $rate ): void {
		$this->assertSame( $rate, Rates::standard( $country ) );
		$this->assertSame( null !== $rate, Rates::has( $country ) );
	}

	/* =========================================================================
	 * VAT numbers
	 * ========================================================================= */

	/**
	 * Numbers as people type them, and what each is read as.
	 *
	 * @return array<string, array{string, string, string|null}>
	 */
	public static function numbers(): array {
		return [
			'German, with its prefix'       => [ 'DE123456789', '', 'DE123456789' ],
			'German, without, from DE'      => [ '123456789', 'DE', 'DE123456789' ],
			'spaces, dots and lower case'   => [ 'de 123.456.789', 'DE', 'DE123456789' ],
			'Greek is EL'                   => [ 'EL123456789', 'GR', 'EL123456789' ],
			'Greek without, from GR'        => [ '123456789', 'GR', 'EL123456789' ],
			'Dutch'                         => [ 'NL123456789B01', '', 'NL123456789B01' ],
			'Austrian'                      => [ 'ATU12345678', '', 'ATU12345678' ],
			'Irish, old style'              => [ 'IE1A23456B', '', 'IE1A23456B' ],
			'Irish, new style'              => [ 'IE1234567WA', '', 'IE1234567WA' ],
			'French with letters'           => [ 'FRAB123456789', '', 'FRAB123456789' ],
			'UK'                            => [ 'GB 123 4567 89', 'GB', 'GB123456789' ],
			'Northern Ireland is the UK'    => [ 'XI123456789', 'GB', 'GB123456789' ],
			'Swedish ends 01'               => [ 'SE123456789001', '', 'SE123456789001' ],
			'too short'                     => [ 'DE12345678', '', null ],
			'Dutch without its B'           => [ 'NL12345678901', '', null ],
			'Swedish not ending 01'         => [ 'SE123456789012', '', null ],
			'another country than claimed'  => [ 'DE123456789', 'FR', null ],
			'no prefix and no country'      => [ '123456789', '', null ],
			'a country without numbers'     => [ '123456789', 'US', null ],
			'nothing'                       => [ '   ', 'DE', null ],
			'GR is not a prefix'            => [ 'GR123456789', '', null ],
		];
	}

	#[DataProvider( 'numbers' )]
	public function test_a_number_is_read_or_refused( string $typed, string $country, ?string $expected ): void {
		$parsed = VatNumber::parse( $typed, $country );

		$this->assertSame( $expected, $parsed['vat_number'] ?? null );
		$this->assertSame( null !== $expected, VatNumber::is_well_formed( $typed, $country ) );
	}

	public function test_a_parsed_number_says_its_country_and_prefix(): void {
		$this->assertSame(
			[
				'country'    => 'GR',
				'prefix'     => 'EL',
				'number'     => '123456789',
				'vat_number' => 'EL123456789',
			],
			VatNumber::parse( 'el-123456789' )
		);
	}

	public function test_prefixes_and_countries(): void {
		$this->assertSame( 'EL', VatNumber::prefix( 'GR' ) );
		$this->assertSame( 'DE', VatNumber::prefix( 'de' ) );
		$this->assertSame( '', VatNumber::prefix( 'US' ) );
		$this->assertSame( 'GR', VatNumber::country( 'EL' ) );
		$this->assertSame( 'GB', VatNumber::country( 'XI' ) );
		$this->assertSame( '', VatNumber::country( 'GR' ) );
	}

	public function test_every_country_in_the_table_has_a_number_format(): void {
		foreach ( array_keys( Rates::all() ) as $country ) {
			$this->assertNotSame( '', VatNumber::prefix( $country ), $country );
		}
	}

	/* =========================================================================
	 * How a sale is taxed
	 * ========================================================================= */

	/**
	 * Buyer, seller, business, and the answer.
	 *
	 * @return array<string, array{string, string, bool, string}>
	 */
	public static function treatments(): array {
		return [
			'a consumer abroad pays their own VAT'  => [ 'FR', 'IE', false, Supply::STANDARD ],
			'a consumer at home'                    => [ 'IE', 'IE', false, Supply::STANDARD ],
			'a business abroad is reverse charged'  => [ 'FR', 'IE', true, Supply::REVERSE_CHARGE ],
			'a business at home pays VAT'           => [ 'IE', 'IE', true, Supply::STANDARD ],
			'a UK business, from the EU'            => [ 'GB', 'DE', true, Supply::REVERSE_CHARGE ],
			'the rest of the world'                 => [ 'US', 'IE', false, Supply::OUTSIDE ],
			'a business in the rest of the world'   => [ 'US', 'IE', true, Supply::OUTSIDE ],
			'no country is not somewhere to tax'    => [ '', 'IE', false, Supply::OUTSIDE ],
			'lower case'                            => [ 'fr', 'ie', true, Supply::REVERSE_CHARGE ],
		];
	}

	#[DataProvider( 'treatments' )]
	public function test_how_a_sale_is_taxed( string $buyer, string $seller, bool $business, string $expected ): void {
		$this->assertSame( $expected, Supply::treatment( $buyer, $seller, $business, array_keys( Rates::all() ) ) );
	}

	public function test_a_country_the_seller_does_not_charge_in_is_outside(): void {
		// A UK seller registered for UK VAT alone.
		$this->assertSame( Supply::OUTSIDE, Supply::treatment( 'FR', 'GB', false, [ 'GB' ] ) );
		$this->assertSame( Supply::STANDARD, Supply::treatment( 'GB', 'GB', false, [ 'gb' ] ) );
	}
}
