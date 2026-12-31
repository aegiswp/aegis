<?php
/**
 * do_action() stub for the theme tests only. Add-ons reuse bootstrap.php and record actions with their own stub.
 *
 * @package Aegis
 */

declare( strict_types=1 );

use AegisTests\Framework\Wp;

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $tag, ...$args ) { // phpcs:ignore
		if ( isset( Wp::$action_callbacks[ $tag ] ) ) {
			( Wp::$action_callbacks[ $tag ] )( ...$args );
		}
	}
}
