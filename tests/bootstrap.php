<?php
/**
 * PHPUnit bootstrap.
 *
 * The library is arithmetic and tables, and runs without WordPress: Vies
 * is handed its request in each test.
 *
 * @package SugarCommerce\Tax
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
