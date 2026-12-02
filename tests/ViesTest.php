<?php
/**
 * Vies: one question, and every way the answer can come back.
 *
 * @package SugarCommerce\Tax
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Tax\Vies;

/**
 * Class ViesTest
 */
final class ViesTest extends TestCase {

	/**
	 * A sender that answers as given and remembers what it was asked.
	 *
	 * @param array{code: int, body: string}|null $answer What comes back.
	 * @param array<int, array<string, mixed>>    $asked  Filled with each request.
	 *
	 * @return callable
	 */
	private static function answering( ?array $answer, array &$asked ): callable {
		return static function ( string $url, string $json ) use ( $answer, &$asked ): ?array {
			$asked[] = [
				'url'  => $url,
				'body' => json_decode( $json, true ),
			];

			return $answer;
		};
	}

	public function test_a_registered_number(): void {
		$asked  = [];
		$answer = Vies::check(
			'DE123456789',
			self::answering(
				[
					'code' => 200,
					'body' => (string) json_encode(
						[
							'countryCode' => 'DE',
							'vatNumber'   => '123456789',
							'requestDate' => '2026-12-02T10:00:00.000Z',
							'valid'       => true,
							'name'        => 'Tonband GmbH',
							'address'     => 'Berlin',
						]
					),
				],
				$asked
			)
		);

		$this->assertTrue( $answer['valid'] );
		$this->assertSame( 'Tonband GmbH', $answer['name'] );
		$this->assertSame( '2026-12-02T10:00:00.000Z', $answer['checked'] );
		$this->assertSame( '', $answer['error'] );

		// The country and the number apart, to the one address.
		$this->assertSame( Vies::URL, $asked[0]['url'] );
		$this->assertSame(
			[
				'countryCode' => 'DE',
				'vatNumber'   => '123456789',
			],
			$asked[0]['body']
		);
	}

	public function test_a_number_that_is_not_registered(): void {
		$asked  = [];
		$answer = Vies::check(
			'FR12345678901',
			self::answering(
				[
					'code' => 200,
					'body' => '{"valid":false,"name":"---","address":"---"}',
				],
				$asked
			)
		);

		$this->assertFalse( $answer['valid'] );

		// What VIES says when it will not give a name is not one.
		$this->assertSame( '', $answer['name'] );
		$this->assertSame( '', $answer['address'] );
	}

	public function test_a_register_that_is_down_is_not_a_no(): void {
		$asked  = [];
		$answer = Vies::check(
			'IT12345678901',
			self::answering(
				[
					'code' => 500,
					'body' => '{"actionSucceed":false,"errorWrappers":[{"error":"MS_UNAVAILABLE","message":"Member state unavailable"}]}',
				],
				$asked
			)
		);

		$this->assertNull( $answer['valid'] );
		$this->assertSame( 'MS_UNAVAILABLE', $answer['error'] );
	}

	public function test_nothing_coming_back_is_not_a_no(): void {
		$asked  = [];
		$answer = Vies::check( 'NL123456789B01', self::answering( null, $asked ) );

		$this->assertNull( $answer['valid'] );
		$this->assertSame( 'unreachable', $answer['error'] );
	}

	public function test_an_answer_without_valid_is_not_a_yes(): void {
		$asked  = [];
		$answer = Vies::check(
			'NL123456789B01',
			self::answering(
				[
					'code' => 200,
					'body' => '{"valid":"true"}',
				],
				$asked
			)
		);

		$this->assertNull( $answer['valid'] );
		$this->assertSame( 'unexpected_answer', $answer['error'] );
	}

	public function test_greece_is_asked_as_el_and_northern_ireland_as_xi(): void {
		$answer = [
			'code' => 200,
			'body' => '{"valid":true}',
		];
		$asked  = [];

		Vies::check( 'EL123456789', self::answering( $answer, $asked ) );
		Vies::check( 'XI123456789', self::answering( $answer, $asked ) );

		$this->assertSame( 'EL', $asked[0]['body']['countryCode'] );
		$this->assertSame( 'XI', $asked[1]['body']['countryCode'] );
	}

	public function test_a_number_vies_does_not_hold_is_never_sent(): void {
		$asked = [];

		foreach ( [ 'GB123456789', 'US123456789', 'GR123456789', '' ] as $number ) {
			$answer = Vies::check(
				$number,
				self::answering(
					[
						'code' => 200,
						'body' => '{"valid":true}',
					],
					$asked
				)
			);

			$this->assertNull( $answer['valid'], $number );
			$this->assertSame( 'not_eu', $answer['error'], $number );
		}

		$this->assertSame( [], $asked );
	}
}
