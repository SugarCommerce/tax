<?php
/**
 * Asking the EU's VIES service whether a VAT number exists.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

/**
 * One question to VIES: is this number registered?
 *
 * VIES is the European Commission's front to every member state's VAT
 * register, and its answer is the evidence a seller keeps for not charging
 * VAT to a business in another member state. Asking it sends the number
 * -- a business's, but sometimes a sole trader's, which is a person's -- to
 * the Commission and on to the member state, so nothing here asks unless it
 * is called: the caller decides whether its users have agreed to that.
 *
 * It is the REST API's `POST /check-vat-number` with the country code and
 * the number, and reads `valid`, `name`, `address` and `requestDate` from
 * the answer. A member state's register is down often enough to plan for:
 * an answer that is not a yes or a no is `valid` null, never false, so a
 * buyer is not told their number is wrong because a server in another
 * country was busy.
 *
 * Only EU numbers, and Northern Ireland's (XI). Great Britain's are HMRC's,
 * whose API needs an application registered with it.
 *
 * @since 1.0.0
 */
final class Vies {

	/**
	 * Where the question is sent.
	 *
	 * @since 1.0.0
	 */
	public const string URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

	/**
	 * Ask whether a number is registered.
	 *
	 * @since 1.0.0
	 *
	 * @param string        $vat_number A number with its prefix, as VatNumber::parse()
	 *                                  gives it in `vat_number`: DE123456789, EL…
	 * @param callable|null $send       fn( string $url, string $json ): ?array{code: int, body: string}
	 *                                  -- the request, for a caller with its own HTTP
	 *                                  client or a test; WordPress's when null.
	 *
	 * @return array{valid: bool|null, name: string, address: string, checked: string, error: string}
	 *         `valid` null when VIES could not say; `error` then says why.
	 */
	public static function check( string $vat_number, ?callable $send = null ): array {
		$answer = [
			'valid'   => null,
			'name'    => '',
			'address' => '',
			'checked' => '',
			'error'   => '',
		];

		$clean  = strtoupper( (string) preg_replace( '/[^A-Za-z0-9+*]/', '', $vat_number ) );
		$prefix = substr( $clean, 0, 2 );

		// EU numbers and XI; GB is not VIES's to answer.
		if ( 'XI' !== $prefix && ! Rates::is_eu( VatNumber::country( $prefix ) ) ) {
			$answer['error'] = 'not_eu';

			return $answer;
		}

		$send   ??= self::wordpress( ... );
		$body     = json_encode(
			[
				'countryCode' => $prefix,
				'vatNumber'   => substr( $clean, 2 ),
			]
		);
		$response = $send( self::URL, (string) $body );

		if ( ! is_array( $response ) ) {
			$answer['error'] = 'unreachable';

			return $answer;
		}

		$data = json_decode( (string) ( $response['body'] ?? '' ), true );

		if ( 200 !== (int) ( $response['code'] ?? 0 ) || ! is_array( $data ) || ! is_bool( $data['valid'] ?? null ) ) {
			$errors          = is_array( $data ) ? (array) ( $data['errorWrappers'] ?? [] ) : [];
			$first           = is_array( $errors[0] ?? null ) ? $errors[0] : [];
			$answer['error'] = '' !== (string) ( $first['error'] ?? '' ) ? (string) $first['error'] : 'unexpected_answer';

			return $answer;
		}

		return [
			'valid'   => $data['valid'],
			'name'    => self::text( $data['name'] ?? '' ),
			'address' => self::text( $data['address'] ?? '' ),
			'checked' => (string) ( $data['requestDate'] ?? '' ),
			'error'   => '',
		];
	}

	/**
	 * What VIES writes for a name or address it will not give: three dashes.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value As VIES gave it.
	 *
	 * @return string
	 */
	private static function text( mixed $value ): string {
		$value = trim( is_string( $value ) ? $value : '' );

		return '---' === $value ? '' : $value;
	}

	/**
	 * The request, through WordPress's HTTP API.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url  Where.
	 * @param string $json The body.
	 *
	 * @return array{code: int, body: string}|null Null when nothing came back.
	 */
	private static function wordpress( string $url, string $json ): ?array {
		if ( ! function_exists( 'wp_remote_post' ) ) {
			return null;
		}

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 8,
				'headers' => [
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				],
				'body'    => $json,
			]
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		return [
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => (string) wp_remote_retrieve_body( $response ),
		];
	}
}
