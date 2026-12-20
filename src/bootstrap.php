<?php
/**
 * Theme Bootstrap
 *
 * Initializes theme-owned services. Framework engine services register via
 * Aegis::register() in functions.php.
 *
 * @package Aegis
 * @since   1.0.0
 */

declare( strict_types=1 );

if ( ! function_exists( 'add_action' ) ) {
	return;
}

use Aegis\Admin\CompanionNotice;
use Aegis\Admin\GitHubUpdater;
use Aegis\NavigationFallback;
use Aegis\PatternDependencies;

( new CompanionNotice() )->init();
// The WordPress.org package ships without the updater.
if ( class_exists( GitHubUpdater::class ) ) {
	( new GitHubUpdater() )->init();
}

NavigationFallback::init();
PatternDependencies::init();

/**
 * Ensure payment-icon layout CSS reaches the Site Editor canvas.
 */
function aegis_add_editor_style(): void {
	add_editor_style( 'style.css' );
}
add_action( 'after_setup_theme', 'aegis_add_editor_style' );

/**
 * Declare HTML5 markup for navigation widgets, so they print as landmarks.
 *
 * @since 1.2.0
 *
 * @return void
 */
function aegis_add_html5_support(): void {
	add_theme_support( 'html5', array( 'navigation-widgets' ) );
}
add_action( 'after_setup_theme', 'aegis_add_html5_support' );

/**
 * Preload the two fonts every page uses, so text does not shift when they replace the fallback.
 *
 * @since 1.2.0
 *
 * @return void
 */
function aegis_preload_fonts(): void {
	foreach ( array( 'lexend', 'lexend-deca' ) as $font ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( get_theme_file_uri( "assets/fonts/{$font}.woff2" ) )
		);
	}
}
add_action( 'wp_head', 'aegis_preload_fonts', 1 );
