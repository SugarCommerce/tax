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
  and sourced, as rows to import -- never a rate charged by default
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
  buyer's state, their country, nothing
* VIES asked only when you call it, and a register that is down never read as
  "not registered"
* A period's tax laid out as the returns ask for it -- the EU One Stop Shop
  return, the EC Sales List, the UK's boxes 1 and 6, tax by rate -- from rows
  you counted, each refund put in the period it belongs to

## Installation

```bash
composer require sugarcommerce/tax
```

## Quick start

```php
use SugarCommerce\Tax\Table;
use SugarCommerce\Tax\Totals;

// The shop's own rates, from wherever it keeps them.
$rows = [
	[ 'id' => 7, 'country' => 'FR', 'state' => '', 'rate' => 20.0, 'label' => 'VAT' ],
];

$charge = Table::charge( $rows, 'FR', '', 'IE', false );
// [ 'treatment' => 'standard', 'id' => 7, 'rate' => 20.0, 'label' => 'VAT', … ]

$totals = Totals::calculate(
	[
		'ebook'  => [ 'amount' => 1200, 'rate' => $charge['rate'] ],
		'course' => [ 'amount' => 4800, 'rate' => $charge['rate'] ],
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

## EU and UK rates, to import

```php
Rates::rows();             // [ [ 'country' => 'AT', 'state' => '', 'rate' => 20.0, 'label' => 'VAT' ], … 'GB' ]
Rates::standard( 'FI' );   // 25.5
Rates::standard( 'US' );   // null -- not in the table
Rates::eu();               // the 27 member states
Rates::is_eu( 'GB' );      // false
Rates::has( 'GB' );        // true: a country whose VAT rules these are
Rates::type( 'FR', 5.5 );  // 'reduced' -- 'standard' at 20; '' outside the table
Rates::AS_OF;              // '2026-12-03'
Rates::SOURCES;            // where each was checked
```

Standard rates only, and **never a default**: nothing here charges a rate
from this list. A shop imports it once as rows of its own, and its owner
checks them -- rates change (Estonia, Finland, Romania and Slovakia all did in
2024-25), and a rate somebody else typed is not one to charge without looking.
Each was checked on `AS_OF` against the European Commission's "VAT rules and
rates" table on Your Europe (the member states' own figures, from the Taxes
in Europe Database) and HMRC's "VAT rates" on GOV.UK -- `SOURCES` has the
links. Reduced rates -- e-books and e-newspapers in most member states --
depend on what is sold, and are for whoever knows the product.

Which countries are in it does not date, and is what the reverse charge is
decided by (Supply).

`type()` is the "rate type" an EU One Stop Shop return asks beside each rate
(the Commission's Guide to the VAT One Stop Shop, Annex 3: boxes 5.1 standard
and 6.1 reduced): a rate below the country's standard rate here is reduced.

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

Every rate a shop charges is a row of its own: EU VAT imported from Rates
and corrected, a US state's sales tax, Australia's GST, Canada's GST and HST.
Each row has the caller's `id` (a database row's), carried through to what
`lookup()` and `charge()` return, so an order can say which rate it was
charged.

```php
use SugarCommerce\Tax\Table;

$checked = Table::check( $rows_as_typed, $country_codes, fn( string $country ): array => $regions_of[ $country ] ?? [] );

$checked['rows'];       // [ [ 'country' => 'US', 'state' => 'CA', 'rate' => 7.25, 'label' => 'Sales tax' ], … ]
$checked['problems'];   // [ [ 'row' => 2, 'field' => 'state', 'code' => Table::UNKNOWN_STATE ], … ]

Table::lookup( $checked['rows'], 'US', 'CA' );
// [ 'id' => 12, 'rate' => 7.25, 'label' => 'Sales tax', 'country' => 'US', 'state' => 'CA', 'from' => 'state', 'vat' => false ]

Table::charge( $checked['rows'], 'DE', '', 'GB', true );
// [ 'treatment' => 'reverse_charge', 'id' => 14, 'rate' => 0.0, … ]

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
country, then nothing. A buyer in Texas, in a shop with a row for California
alone, pays nothing; so does a buyer in Italy, in a shop with no row for
Italy.

**Charging**: `charge()` is `lookup()` and then `Supply::treatment()`.
The reverse charge is a rule of EU and UK VAT, so only a business in the EU or
the UK is ever reverse charged, and a business in California pays sales tax.
The row that would have applied is still named (`id`).

## Returns

```php
use SugarCommerce\Tax\Returns;

// What your orders hold for the period, counted by you: one row per
// currency, place and rate, every key optional.
$rows = [
	[ 'currency' => 'EUR', 'country' => 'FR', 'rate_id' => 7, 'rate' => 20.0, 'orders' => 2, 'taxable' => 13000, 'tax' => 2600 ],
	[ 'currency' => 'EUR', 'country' => 'NL', 'rate' => 0.0, 'orders' => 1, 'taxable' => 8264, 'tax' => 1736 ],   // rate not recorded
	[ 'currency' => 'EUR', 'country' => 'DE', 'reverse_charge' => true, 'vat_number' => 'DE123456789', 'orders' => 1, 'taxable' => 20000 ],
	[ 'currency' => 'EUR', 'country' => 'FR', 'rate' => 20.0, 'placed' => '2026-06-15 10:00:00', 'refunds' => 1, 'refunded_taxable' => 5000, 'refunded_tax' => 1000 ],
];

// The third quarter in Dublin, as UTC moments.
$start = '2026-06-30 23:00:00';
$end   = '2026-09-30 23:00:00';
$zone  = new DateTimeZone( 'Europe/Dublin' );

Returns::oss( $rows, 'IE', $start, $end, $zone );
// [ [ 'section' => 'supplies', 'period' => 'Q3.2026', 'country' => 'FR', 'rate_type' => 'standard', 'rate' => 20.0, 'taxable' => 13000, 'vat' => 2600, 'currency' => 'EUR', 'derived' => false ],
//   [ … 'NL', 'standard', 21.0, 8264, 1736, 'EUR', 'derived' => true ],
//   [ 'section' => 'correction', 'period' => 'Q2.2026', 'country' => 'FR', 'vat' => -1000, … ] ]

Returns::ec_sales_list( $rows, 'IE', $start, $end, $zone );   // [ [ 'section' => 'supplies', … 'prefix' => 'DE', 'number' => '123456789', 'value' => 20000, 'orders' => 1 ] ]
Returns::uk_vat( $rows, [ 'GBP' => 4000, 'EUR' => 39764 ] );  // box 1 and box 6, pounds first; other currencies apart
Returns::by_rate( $rows );                                    // summed by currency, country, state, rate and reverse charge
Returns::period( $start, $end, $zone );                       // 'Q3.2026'; a month is '2026-07-01 – 2026-07-31'
Returns::quarter( '2026-09-30 23:30:00', $zone );              // 'Q4.2026': the seller's quarter
```

**A row** is one currency, country (and `state`), rate and treatment's
sales and refunds in the period, summed: `orders`, `taxable`, `tax`,
`refunds`, `refunded_taxable`, `refunded_tax` in minor units, `rate` in
percent (0 when not recorded), the caller's `rate_id`, `reverse_charge`,
the buyer's `vat_number`. Count a sale in the period its order was placed
and a refund in the period it was made; a refund of a sale placed before the
period goes in a row of its own with `placed`, that sale's UTC moment.

* **OSS** (the Commission's Guide, Annex 3): each Member State of
  consumption and rate, standard or reduced, taxable amount and VAT. The
  seller's own state is left off under the Union scheme (a seller in the EU),
  and so are reverse-charged and zero-rated sales and Britain. A refund of
  an earlier period's sale is a correction to that period's quarter, VAT
  only.
* **EC Sales List**: reverse-charged sales to businesses in other member
  states, one row per customer's VAT number however it was typed; a refund
  of an earlier period's sale an `adjustment` naming that period.
* **UK boxes 1 and 6** (VAT Notice 700/12): box 1 is the VAT on sales to the
  UK less every refund made in the period, whenever its sale was; box 6 is
  every sale without its VAT, taxed or not, which tax rows cannot know -- so
  you pass it, by currency.
* **Every currency is apart**, to convert at the rate each return names.
* **A rate not recorded** (somebody else's tax engine) is the tax over the
  taxable amount to one place, and the row says `derived`. Pass a sixth
  argument to `oss()`, `fn( int $taxable, int $tax, string $country ): float`,
  to work it out your way -- snapping to your own rates, say.
* **Quarters are the seller's**: pass the shop's `DateTimeZone` (UTC when
  none); moments come in as UTC.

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

* PHP 8.3 or later
* WordPress 7.2 or later, for `Vies::check()` without a sender of your own
* sugarcommerce/money

## License

GPL-2.0-or-later
