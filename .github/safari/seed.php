<?php
/**
 * Creates the pages the Safari check opens. Run with `wp eval-file`.
 *
 * @package Aegis
 */

$aegis_dash  = WP_PLUGIN_DIR . '/aegis-dash/patterns/modal/';
$aegis_theme = get_template_directory() . '/patterns/';

$aegis_render = static function ( string $file ): string {
	ob_start();
	include $file;

	return (string) ob_get_clean();
};

$aegis_content = '<!-- wp:heading --><h2 class="wp-block-heading">A longer heading that has to wrap on a phone screen</h2><!-- /wp:heading -->'
	. '<!-- wp:paragraph --><p>Text with <a href="#one">a link</a> and a-very-long-unbroken-word-that-must-not-push-the-page-sideways-on-a-narrow-screen.</p><!-- /wp:paragraph -->'
	. '<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>One</td><td>Two</td><td>Three</td><td>Four</td></tr></tbody></table></figure><!-- /wp:table -->'
	. '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>A quote.</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote --></div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column"><!-- wp:details --><details class="wp-block-details"><summary>Details</summary><!-- wp:paragraph --><p>Hidden text.</p><!-- /wp:paragraph --></details><!-- /wp:details --></div><!-- /wp:column --></div><!-- /wp:columns -->'
	. '<!-- wp:search {"label":"Search","buttonText":"Search"} /-->';

$aegis_pages = [
	'content' => $aegis_content,
	'modal'   => $aegis_render( $aegis_dash . 'modal-contact.php' ) . $aegis_render( $aegis_dash . 'modal-video.php' ),
	'cookie'  => $aegis_render( $aegis_dash . 'modal-cookie-consent.php' ),
	'toggle'  => $aegis_render( $aegis_theme . 'utility/dark-mode-toggle.php' ),
];

// The cookie banner opens on a timer, which Dash leaves switched off.
$aegis_options                     = (array) get_option( 'aegis_blocks', [] );
$aegis_options['modal_time_delay'] = true;
update_option( 'aegis_blocks', $aegis_options );

foreach ( $aegis_pages as $aegis_slug => $aegis_blocks ) {
	wp_insert_post(
		[
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => $aegis_slug,
			'post_title'   => ucfirst( $aegis_slug ),
			'post_content' => wp_slash( $aegis_blocks ),
		]
	);
}
