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
* A table of the shop's own rates -- a country, or a state within one, a rate
  and what the tax is called -- checked, and looked up in one order: the
  buyer's state, their country, the built-in VAT rate, nothing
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
in another EU country or the UK than yours: no VAT, and the invoice says so) or
`Supply::OUTSIDE` (a country you do not charge VAT in). Pass `$is_business`
true only for a number you have evidence for -- one VIES confirmed. A number
nobody checked is not evidence, and the buyer pays VAT.

## Your own rates

A shop that charges more than EU and UK VAT -- a US state's sales tax,
Australia's GST, Canada's GST and HST -- keeps a table of its own, and a row
for a country in Rates is that country's rate instead.

```php
use SugarCommerce\Tax\Table;

$checked = Table::check( $rows_as_typed, $country_codes, fn( string $country ): array => $regions_of[ $country ] ?? [] );

$checked['rows'];       // [ [ 'country' => 'US', 'state' => 'CA', 'rate' => 7.25, 'label' => 'Sales tax' ], … ]
$checked['problems'];   // [ [ 'row' => 2, 'field' => 'state', 'code' => Table::UNKNOWN_STATE ], … ]

Table::lookup( $checked['rows'], 'US', 'CA', Rates::all() );
// [ 'rate' => 7.25, 'label' => 'Sales tax', 'country' => 'US', 'state' => 'CA', 'from' => 'state', 'vat' => false ]

Table::charge( $checked['rows'], 'DE', '', Rates::all(), 'GB', true );
// [ 'treatment' => 'reverse_charge', 'rate' => 0.0, … ]

Table::needs_state( $checked['rows'], 'US' );   // true: ask which state
```

**Checking**: a country the caller knows, no state or one of that country's
(matched in any case, kept as the caller's list has it), a rate from 0 to 100
to no more than four places (what Totals honours: New York City's 8.875% is
three), a label of 40 characters at most, and one row per country and state.
Blank rows are dropped without a word; every other problem is a code by row
and field (`no_country`, `unknown_country`, `unknown_state`, `no_rate`,
`bad_rate`, `rate_too_fine`, `label_too_long`, `duplicate`) for the caller to
word. Countries and regions are the caller's to supply -- sugarcommerce/geo's
`Regions::for()` is the obvious one -- so this package needs neither.

**Looking up**: the row for the buyer's state, then the row for their whole
country, then the standard rate in `$vat` (the countries whose VAT you charge,
country => percent), then nothing. A buyer in Texas, in a shop with a row for
California alone, pays nothing.

**Charging**: `charge()` is `lookup()` and then `Supply::treatment()`.
The reverse charge is a rule of EU and UK VAT, so only a business in the EU or
the UK is ever reverse charged -- whether its rate came from a row or the
built-in table -- and a business in California pays sales tax.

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
