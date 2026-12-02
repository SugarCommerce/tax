# Tax

Charge EU and UK VAT on digital sales from WordPress: the rate in the buyer's
country, the tax added to a price or found inside one, a discount and the tax
spread over the lines without losing a penny, and a VAT number checked for
its shape -- and, when you choose to, with the EU's VIES service.

## What it does

A digital sale to a consumer in Europe is taxed where the buyer is: an ebook
sold from Dublin to somebody in Lyon carries French VAT at 20%, not Irish at
23%. A business with a VAT number in another country pays none, and accounts
for it itself (the reverse charge). And every figure on the invoice has to
add up -- each line's tax to the order's, each rate's net and tax to what was
charged -- in whole pence and cents.

This is that arithmetic and those tables, and nothing else. It does not know
what a cart or an order is, where the buyer's country came from, or whether
your shop is registered anywhere: you tell it. Everything is minor units, as
in sugarcommerce/money, whose rounding it uses.

## Features

* The standard VAT rate in each of the EU's 27 member states and the UK, dated
* Tax added to prices that exclude it, or found inside prices that include it,
  in integers and rounded half up
* A percentage or fixed discount worked out once on the order and spread over
  the lines it applies to, by what each costs
* Tax worked out once per rate and spread the same way, so the order's tax is
  exactly the rate of its total, the way a VAT invoice states it
* A VAT number read however it was typed, checked against its country's
  format, and tied to the buyer's country (Greece's EL, Northern Ireland's XI)
* Standard rate, reverse charge or outside the scope: one decision, one call
* VIES asked only when you call it, and a register that is down never read as
  "not registered"

## Installation

```bash
composer require sugarcommerce/tax
```

## Quick start

```php
use SugarCommerce\Tax\Rates;
use SugarCommerce\Tax\Supply;
use SugarCommerce\Tax\Totals;
use SugarCommerce\Tax\VatNumber;

$treatment = Supply::treatment( 'FR', 'IE', false, array_keys( Rates::all() ) );   // 'standard'
$rate      = Supply::STANDARD === $treatment ? Rates::standard( 'FR' ) : 0;       // 20.0

$totals = Totals::calculate(
	[
		'ebook'  => [ 'amount' => 1200, 'rate' => $rate ],
		'course' => [ 'amount' => 4800, 'rate' => $rate ],
	],
	[ 'percent' => 10 ],
	true // the prices include VAT
);

$totals['amount_subtotal'];   // 6000 -- the prices as listed
$totals['amount_discount'];   // 600
$totals['amount_tax'];        // 900 -- inside the 5400 charged
$totals['amount_total'];      // 5400
$totals['lines']['ebook'];    // its own four figures, which add up to the order's
$totals['rates']['20'];       // [ 'rate' => 20.0, 'net' => 4500, 'tax' => 900 ]
```

## Rates

```php
Rates::standard( 'FI' );   // 25.5
Rates::standard( 'US' );   // null -- not in the table, which is not a rate of nought
Rates::all();              // [ 'AT' => 20.0, … 'GB' => 20.0 ]
Rates::eu();               // the 27 member states
Rates::is_eu( 'GB' );      // false
Rates::AS_OF;              // '2026-01-01'
```

Standard rates only. A digital sale is taxed at the buyer's country's
standard rate unless the product has a reduced one there -- e-books and
e-newspapers in most member states -- and which products those are is for
whoever knows the product. Rates change (Estonia, Finland, Romania and
Slovakia all did in 2024-25), so the table is dated, and a plugin should let
its owner correct a rate rather than wait for a release.

## Working out an order

`Totals::calculate( $lines, $discount, $inclusive )`. Each line, by a key of
yours, has an `amount` (unit price × quantity, minor units, as listed), a
`rate` (percent; 0 when it is not taxed) and whether it is `discountable`
(true). The discount is `[ 'percent' => 10 ]`, `[ 'amount' => 500 ]` or `[]`.

* **The discount** is worked out once: a percentage of what it applies to, or
  a fixed amount no larger than that. Then it is shared over those lines by
  what each costs. 10% off three lines of 3.33 is 1.00, not 0.99.
* **The tax** is worked out once per rate, on what that rate's lines come to
  after their discount, and shared the same way.
* **Prices that include tax**: a line's subtotal is its price, its total is
  that less the discount, and the tax is inside both -- 20% inside 12.00 is
  2.00. **Prices that exclude it**: the total is the subtotal, less the
  discount, plus the tax.

`amount_subtotal` is always what the prices add up to as listed, which is
what Stripe means by it as well, so orders worked out here and orders Stripe
worked out sum the same way.

```php
Totals::added( 1000, 20.0 );      // 200
Totals::included( 1000, 20.0 );   // 167
Totals::discounts( [ 'a' => 1000, 'b' => 3000 ], [ 'amount' => 400 ] );   // [ 'a' => 100, 'b' => 300 ]
```

A negative amount, a rate or percentage outside 0-100, or an amount too large
to work out exactly throws `InvalidArgumentException`.

## VAT numbers

```php
VatNumber::parse( 'de 123.456.789' );        // [ 'country' => 'DE', 'prefix' => 'DE', 'number' => '123456789', 'vat_number' => 'DE123456789' ]
VatNumber::parse( '123456789', 'GR' );       // … 'vat_number' => 'EL123456789'
VatNumber::parse( 'DE123456789', 'FR' );     // null -- a German number from a buyer in France
VatNumber::is_well_formed( 'NL123456789B01' );   // true
VatNumber::prefix( 'GR' );                   // 'EL'
VatNumber::country( 'XI' );                  // 'GB'
```

Well formed is not registered. That is a question for the tax authority.

## Reverse charge

```php
Supply::treatment( $buyer_country, $seller_country, $is_business, $countries_you_charge_in );
```

`Supply::STANDARD` (the buyer's rate), `Supply::REVERSE_CHARGE` (a business
in another country than yours: no VAT, and the invoice says so) or
`Supply::OUTSIDE` (a country you do not charge VAT in). Pass `$is_business`
true only for a number you have evidence for -- one VIES confirmed. A number
nobody checked is not evidence, and the buyer pays VAT.

## VIES

```php
use SugarCommerce\Tax\Vies;

$answer = Vies::check( 'DE123456789' );
// [ 'valid' => true|false|null, 'name' => …, 'address' => …, 'checked' => …, 'error' => … ]
```

`POST https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number`.
Asking sends the number to the European Commission and the member state, so
nothing calls it for you: ask only where your users have agreed to it.
`valid` is null when VIES could not say -- a member state's register is down,
the request timed out -- and `error` says why (`MS_UNAVAILABLE`,
`unreachable`); a buyer is never told their number is wrong because a server
was busy. EU numbers and XI only: Great Britain's belong to HMRC, whose API
needs an application registered with it. Pass a second argument, `fn( $url,
$json ): ?array{code, body}`, to send the request your own way.

## Requirements

* PHP 8.3+
* sugarcommerce/money
* WordPress, for `Vies::check()` without a sender of your own
