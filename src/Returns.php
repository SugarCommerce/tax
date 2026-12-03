<?php
/**
 * A period's tax, laid out as the returns a shop files ask for it.
 *
 * @package   SugarCommerce\Tax
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Tax;

use DateTimeZone;
use SugarCommerce\Tax\Traits\Returns\Periods;
use SugarCommerce\Tax\Traits\Returns\Rows;

/**
 * The figures behind the EU One Stop Shop return, the EC Sales List, the
 * UK VAT return's boxes 1 and 6, and tax by rate -- worked out from rows
 * the caller has already counted, so this knows nothing of orders, tables
 * or SQL.
 *
 * **A row** is one place, rate and currency's sales or refunds in the
 * period, summed. The caller counts a sale in the period its order was
 * placed and a refund in the period it was made, and keeps a refund of a
 * sale placed before the period apart, naming when that sale was:
 *
 *     [
 *         'currency'         => 'EUR',          // three letters
 *         'country'          => 'FR',           // the buyer's, two letters
 *         'state'            => '',             // their state or region, or ''
 *         'rate_id'          => 7,              // the caller's id for the rate; 0 for none
 *         'rate'             => 20.0,           // percent; 0 when it was not recorded
 *         'reverse_charge'   => false,          // reverse charged: no VAT, a VAT number
 *         'vat_number'       => '',             // the buyer's, as they typed it
 *         'placed'           => '',             // '' for this period's sales; the UTC
 *                                               // moment the sale was, for a refund of
 *                                               // an earlier period's
 *         'orders'           => 3,              // how many orders the sales were
 *         'taxable'          => 30000,          // sold, without its tax
 *         'tax'              => 6000,           // the tax on it
 *         'refunds'          => 1,              // how many refunds
 *         'refunded_taxable' => 10000,          // given back, without its tax
 *         'refunded_tax'     => 2000,           // the tax given back
 *     ]
 *
 * Every key may be left out (nought, '' or false). A row with `placed`
 * holds refunds alone: a sale is always in its own period.
 *
 * **Every currency is apart.** Each return is filed in one currency
 * (euro, pounds), and turning another into it is the shop's, at the rate
 * that return names: so each currency here is its own rows, to convert.
 *
 * **Corrections go to the period they belong to.** A refund of this
 * period's sale comes off this period's figures; a refund of an earlier
 * period's is a correction to that period, as each return asks it.
 *
 * Money is minor units, rates percent. Labels are codes (`supplies`,
 * `standard`), for the caller to word.
 *
 * @since 1.0.0
 */
final class Returns {

	use Periods;
	use Rows;

	/**
	 * A period's own sales, less its own refunds.
	 *
	 * @since 1.0.0
	 */
	public const string SUPPLIES = 'supplies';

	/**
	 * On the OSS return: a refund of a sale declared in an earlier period.
	 *
	 * @since 1.0.0
	 */
	public const string CORRECTION = 'correction';

	/**
	 * On the EC Sales List: a refund of a sale listed in an earlier period.
	 *
	 * @since 1.0.0
	 */
	public const string ADJUSTMENT = 'adjustment';

	/**
	 * The figures in a row that are summed.
	 *
	 * @since 1.0.0
	 */
	public const array SUMS = [ 'orders', 'taxable', 'tax', 'refunds', 'refunded_taxable', 'refunded_tax' ];

	/**
	 * The EU One Stop Shop VAT return for a period: the Union scheme's
	 * when the seller is established in a member state, the non-Union
	 * scheme's otherwise.
	 *
	 * Laid out as the Commission's "Guide to the VAT One Stop Shop" (Annex
	 * 3, the content of the return in Annex III of Implementing Regulation
	 * (EU) 2020/194) asks:
	 * https://vat-one-stop-shop.ec.europa.eu/document/download/55f4ec9d-83e6-4942-9e8d-11d44c243087_en?filename=OSS%20Guidelines_revised_1Jan2027_0.pdf
	 *
	 * - Part 2, supplies: for each Member State of consumption (box 4.1),
	 *   each rate charged there, whether it is the standard rate or a
	 *   reduced one (5.1, 6.1; a second standard rate in a period is a
	 *   second row), the taxable amount and the VAT (7.1/8.1, 9.1/10.1).
	 *   Sales to consumers only: a reverse-charged sale is the buyer's to
	 *   account for, and a sale that charged no VAT -- exempt or zero-rated
	 *   -- is not on the return (p. 43).
	 * - The seller's own member state is not a Member State of consumption
	 *   in the Union scheme: those sales are on its domestic return (p. 37).
	 *   In the non-Union scheme every member state is.
	 * - Part 3, corrections: a refund of a sale declared in an earlier
	 *   period is a correction to that period, made in a later return
	 *   (Q11, Q12, pp. 44-47): its tax period (22.1), the Member State
	 *   (23.1) and the change in VAT (24.1, negative), with no split by rate
	 *   and no taxable amount. Corrections are allowed within three years.
	 *   A refund of a sale of the same period comes off that period's
	 *   supplies.
	 * - Currency: the return is in euro (or the national currency a
	 *   non-euro member state of identification asks for), converted at the
	 *   European Central Bank's rate on the last day of the period (Art
	 *   369h(2), 366(2) of Directive 2006/112/EC). Each currency here is its
	 *   own rows, to convert.
	 *
	 * **A rate not recorded** -- a line taxed by somebody else's engine,
	 * which said how much but not at what -- is worked out from the tax
	 * over the taxable amount, and the row says so (`derived`). By default
	 * that is rounded to one decimal place, which reads 17.36 on 82.64 as
	 * 21%; pass `$derive` to do it another way, such as snapping to the
	 * nearest of the shop's own rates.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows   The period's rows (see the class).
	 * @param string                           $seller The seller's country, two letters.
	 * @param string                           $start  The period's first moment, UTC.
	 * @param string                           $end    The moment after it, UTC.
	 * @param DateTimeZone|null                $zone   The seller's own time, which
	 *                                                 the quarters are in; UTC when
	 *                                                 null.
	 * @param callable|null                    $derive `fn( int $taxable, int $tax,
	 *                                                 string $country ): float`, the
	 *                                                 rate in percent of a row whose
	 *                                                 rate was not recorded.
	 *
	 * @return array<int, array{section: string, period: string, country: string, rate_type: string, rate: float, taxable: int, vat: int, currency: string, derived: bool}>
	 *         The supplies -- by currency, country, then the highest rate
	 *         first -- then the corrections, by currency, the oldest
	 *         period first, and country. `period` is this one ("Q3.2026"), or for a
	 *         correction the one corrected. `rate_type` is `standard` or
	 *         `reduced` (Rates::type()), and a correction's '' with a rate
	 *         and a taxable amount of nought.
	 */
	public static function oss( array $rows, string $seller, string $start, string $end, ?DateTimeZone $zone = null, ?callable $derive = null ): array {
		$seller = strtoupper( trim( $seller ) );
		$union  = Rates::is_eu( $seller );
		$states = array_values( array_diff( Rates::eu(), $union ? [ $seller ] : [] ) );
		$period = self::period( $start, $end, $zone );
		$derive ??= static fn( int $taxable, int $tax ): float => round( $tax / $taxable * 100, 1 );

		$supplies    = [];
		$corrections = [];

		foreach ( $rows as $row ) {
			$row     = self::read( $row );
			$country = $row['country'];

			if ( $row['reverse_charge'] || ! in_array( $country, $states, true ) ) {
				continue;
			}

			// A refund of a sale declared in an earlier period corrects
			// that period's VAT.
			if ( '' !== $row['placed'] ) {
				$key = implode( '|', [ $row['currency'], self::quarter( $row['placed'], $zone ), $country ] );

				$corrections[ $key ] = ( $corrections[ $key ] ?? 0 ) - $row['refunded_tax'];

				continue;
			}

			$rate    = $row['rate'];
			$taxable = $row['taxable'] - $row['refunded_taxable'];
			$vat     = $row['tax'] - $row['refunded_tax'];
			$derived = false;

			// A line whose rate was not kept: the rate its tax was.
			if ( $rate <= 0 && 0 !== $vat && 0 !== $taxable ) {
				$rate    = self::rate( $derive( $taxable, $vat, $country ) );
				$derived = true;
			}

			// Zero-rated and exempt sales are not on the return.
			if ( $rate <= 0 ) {
				continue;
			}

			$key = implode( '|', [ $row['currency'], $country, self::rate_key( $rate ) ] );

			$supplies[ $key ] ??= [
				'section'   => self::SUPPLIES,
				'period'    => $period,
				'country'   => $country,
				'rate_type' => Rates::type( $country, $rate ),
				'rate'      => $rate,
				'taxable'   => 0,
				'vat'       => 0,
				'currency'  => $row['currency'],
				'derived'   => false,
			];

			$supplies[ $key ]['taxable'] += $taxable;
			$supplies[ $key ]['vat']     += $vat;
			$supplies[ $key ]['derived']  = $supplies[ $key ]['derived'] || $derived;
		}

		$found = array_values( array_filter( $supplies, static fn( array $row ): bool => 0 !== $row['taxable'] || 0 !== $row['vat'] ) );

		usort( $found, static fn( array $a, array $b ): int => [ $a['currency'], $a['country'], $b['rate'] ] <=> [ $b['currency'], $b['country'], $a['rate'] ] );

		$fixes = [];

		foreach ( $corrections as $key => $vat ) {
			if ( 0 === $vat ) {
				continue;
			}

			[ $currency, $quarter, $country ] = explode( '|', (string) $key );

			$fixes[] = [
				'section'   => self::CORRECTION,
				'period'    => $quarter,
				'country'   => $country,
				'rate_type' => '',
				'rate'      => 0.0,
				'taxable'   => 0,
				'vat'       => $vat,
				'currency'  => $currency,
				'derived'   => false,
			];
		}

		usort( $fixes, static fn( array $a, array $b ): int => [ $a['currency'], self::in_order( $a['period'] ), $a['country'] ] <=> [ $b['currency'], self::in_order( $b['period'] ), $b['country'] ] );

		return [ ...$found, ...$fixes ];
	}

	/**
	 * The EC Sales List (recapitulative statement) for a period: the
	 * reverse-charged supplies of services to businesses in other member
	 * states, by the customer's VAT number.
	 *
	 * Directive 2006/112/EC, Articles 262(1)(c) and 264(1): the customer's
	 * VAT identification number in the other member state, and for each
	 * customer the total value of the supplies of services, for the period
	 * the VAT became chargeable; adjustments (Article 90) are declared too.
	 * Member states differ, and this is laid out so either way can be
	 * filled in: Ireland takes services monthly or quarterly, flagged "S",
	 * rounded to the euro, a credit note netted in the period it is issued;
	 * Germany (§18a UStG) takes them quarterly and has the original period
	 * amended; France's DES is monthly. Since 2021 a business in Great
	 * Britain files none for services. So a refund of a sale of this period
	 * comes off its value here, and one of an earlier period is a row of
	 * its own naming that period (`adjustment`).
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows   The period's rows (see the class).
	 * @param string                           $seller The seller's country, two letters.
	 * @param string                           $start  The period's first moment, UTC.
	 * @param string                           $end    The moment after it, UTC.
	 * @param DateTimeZone|null                $zone   The seller's own time; UTC when
	 *                                                 null.
	 *
	 * @return array<int, array{section: string, period: string, country: string, prefix: string, number: string, vat_number: string, value: int, orders: int, currency: string}>
	 *         By currency, the supplies before the adjustments, then the
	 *         oldest period first, country and number. One customer is one
	 *         row however their number was typed ("EL 123 456 789" and
	 *         "123456789" from Greece are the same). `prefix` and `number` are the VAT
	 *         number split, as most forms ask (VatNumber::parse(); a number
	 *         that does not parse is kept as it came, under its country's
	 *         prefix); `value` is without VAT.
	 */
	public static function ec_sales_list( array $rows, string $seller, string $start, string $end, ?DateTimeZone $zone = null ): array {
		$seller = strtoupper( trim( $seller ) );
		$period = self::period( $start, $end, $zone );
		$found  = [];

		foreach ( $rows as $row ) {
			$row     = self::read( $row );
			$country = $row['country'];

			if ( ! $row['reverse_charge'] || ! Rates::is_eu( $country ) || $country === $seller ) {
				continue;
			}

			$earlier = '' !== $row['placed'];
			$section = $earlier ? self::ADJUSTMENT : self::SUPPLIES;
			$quarter = $earlier ? self::quarter( $row['placed'], $zone ) : $period;
			$number  = $row['vat_number'];
			$parsed  = VatNumber::parse( $number, $country );

			// One customer is one row, however their number was typed.
			$key = implode( '|', [ $row['currency'], $section, $quarter, $country, null !== $parsed ? $parsed['vat_number'] : $number ] );

			$found[ $key ] ??= [
				'section'    => $section,
				'period'     => $quarter,
				'country'    => $country,
				'prefix'     => null !== $parsed ? $parsed['prefix'] : VatNumber::prefix( $country ),
				'number'     => null !== $parsed ? $parsed['number'] : $number,
				'vat_number' => null !== $parsed ? $parsed['vat_number'] : $number,
				'value'      => 0,
				'orders'     => 0,
				'currency'   => $row['currency'],
			];

			// An earlier period's row is refunds alone.
			$found[ $key ]['value']  += $earlier ? - $row['refunded_taxable'] : $row['taxable'] - $row['refunded_taxable'];
			$found[ $key ]['orders'] += $row['orders'];
		}

		$list = array_values( array_filter( $found, static fn( array $row ): bool => 0 !== $row['value'] || $row['orders'] > 0 ) );

		usort( $list, static fn( array $a, array $b ): int => [ $a['currency'], self::ADJUSTMENT === $a['section'], self::in_order( $a['period'] ), $a['country'], $a['number'] ] <=> [ $b['currency'], self::ADJUSTMENT === $b['section'], self::in_order( $b['period'] ), $b['country'], $b['number'] ] );

		return $list;
	}

	/**
	 * The UK VAT return's boxes 1 and 6 for a period, in pounds.
	 *
	 * HMRC's VAT Notice 700/12, "How to fill in and submit your VAT
	 * Return", sections 3.2 and 3.7:
	 * https://www.gov.uk/guidance/how-to-fill-in-and-submit-your-vat-return-vat-notice-70012
	 *
	 * - Box 1 is "the VAT due on all goods and services you supplied in the
	 *   period", having deducted "any VAT on credit notes issued by you":
	 *   the VAT charged on the period's sales to buyers in the UK, less the
	 *   VAT the period's refunds gave back, whenever the sale was (VAT
	 *   Notice 700, 18.2.6: a decrease in price is adjusted in the period
	 *   the refund is paid). So, unlike the OSS return, an earlier sale's
	 *   refund is not a correction to its own period.
	 * - Box 6 is "the total value of all your business sales and other
	 *   specific outputs but leave out any VAT" -- exports, reverse-charge
	 *   transactions and supplies outside the scope of UK VAT included,
	 *   such as digital services to consumers in the EU, which are taxed
	 *   there (VAT Notice 741A). That is every sale, taxed or not, which
	 *   rows of tax do not hold: the caller passes it, by currency.
	 *
	 * Only in pounds: another currency is a row of its own, to be turned
	 * into pounds at the rate the business uses (VAT Notice 700, 7.6).
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows  The period's rows (see the class).
	 * @param array<string, int>               $sales Currency => every sale of the
	 *                                                period without its tax, less
	 *                                                the period's refunds without
	 *                                                theirs.
	 *
	 * @return array<int, array{box: string, amount: int, currency: string, included: bool}>
	 *         Box 1 in pounds, then any other currency in it; then box 6
	 *         the same. `included` is true for the box's own figure in
	 *         pounds -- there even when nought -- and false for a currency
	 *         left out of it (only when not nought).
	 */
	public static function uk_vat( array $rows, array $sales ): array {
		$vat = [];

		foreach ( $rows as $row ) {
			$row = self::read( $row );

			if ( 'GB' !== $row['country'] || $row['reverse_charge'] ) {
				continue;
			}

			$vat[ $row['currency'] ] = ( $vat[ $row['currency'] ] ?? 0 ) + $row['tax'] - $row['refunded_tax'];
		}

		$out = [];

		foreach ( [
			'1' => $vat,
			'6' => $sales,
		] as $box => $amounts ) {
			$amounts = array_change_key_case( $amounts, CASE_UPPER ) + [ 'GBP' => 0 ];

			ksort( $amounts );

			$out[] = [
				'box'      => (string) $box,
				'amount'   => (int) $amounts['GBP'],
				'currency' => 'GBP',
				'included' => true,
			];

			foreach ( $amounts as $currency => $amount ) {
				if ( 'GBP' !== $currency && 0 !== (int) $amount ) {
					$out[] = [
						'box'      => (string) $box,
						'amount'   => (int) $amount,
						'currency' => (string) $currency,
						'included' => false,
					];
				}
			}
		}

		return $out;
	}

	/**
	 * Tax by place and rate for a period, every currency apart: the rows
	 * summed by currency, country, state, rate and whether they were
	 * reverse charged, earlier periods' refunds with this one's.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows The period's rows (see the class).
	 *
	 * @return array<int, array{currency: string, country: string, state: string, rate_id: int|string, rate: float, reverse_charge: bool, orders: int, taxable: int, tax: int, refunds: int, refunded_taxable: int, refunded_tax: int}>
	 *         By currency, the reverse charge last, country, state, then
	 *         the highest rate first.
	 */
	public static function by_rate( array $rows ): array {
		$found = [];

		foreach ( $rows as $row ) {
			$row = self::read( $row );
			$key = implode( '|', [ $row['currency'], $row['country'], $row['state'], $row['rate_id'], self::rate_key( $row['rate'] ), (int) $row['reverse_charge'] ] );

			$found[ $key ] ??= [
				'currency'       => $row['currency'],
				'country'        => $row['country'],
				'state'          => $row['state'],
				'rate_id'        => $row['rate_id'],
				'rate'           => $row['rate'],
				'reverse_charge' => $row['reverse_charge'],
			] + array_fill_keys( self::SUMS, 0 );

			foreach ( self::SUMS as $sum ) {
				$found[ $key ][ $sum ] += $row[ $sum ];
			}
		}

		$list = array_values( $found );

		usort( $list, static fn( array $a, array $b ): int => [ $a['currency'], $a['reverse_charge'], $a['country'], $a['state'], $b['rate'] ] <=> [ $b['currency'], $b['reverse_charge'], $b['country'], $b['state'], $a['rate'] ] );

		return $list;
	}
}
