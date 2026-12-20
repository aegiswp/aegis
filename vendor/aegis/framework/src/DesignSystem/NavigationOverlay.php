<?php
/**
 * Navigation overlay block styles.
 *
 * Registers slide-in, fullscreen, and scroll styles for `core/navigation`.
 *
 * @package Aegis\Framework\DesignSystem
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace Aegis\Framework\DesignSystem;

use Aegis\Framework\InlineAssets\Styleable;
use Aegis\Framework\InlineAssets\Styles;
use function register_block_style;
use function __;

/**
 * Registers navigation overlay block styles and stylesheet.
 */
class NavigationOverlay implements Styleable {

	/**
	 * Load overlay CSS when a navigation block is present.
	 *
	 * @param Styles $styles Styles service.
	 */
	public function styles( Styles $styles ): void {
		$styles->add_file( 'block-styles/navigation-overlay.css', array( 'wp-block-navigation' ) );
		$styles->add_file(
			'block-styles/navigation-overlay-variants.css',
			array(
				'is-style-slide-in',
				'is-style-fullscreen',
				'is-style-scroll',
			)
		);
	}

	/**
	 * Register WordPress block style variations for navigation overlay.
	 *
	 * @hook init
	 *
	 * @return void
	 */
	public function register_block_styles(): void {
		register_block_style(
			'core/navigation',
			array(
				'name'         => 'slide-in',
				'label'        => __( 'Slide-in Drawer', 'aegis' ),
			)
		);

		register_block_style(
			'core/navigation',
			array(
				'name'         => 'slide-in-left',
				'label'        => __( 'Slide-in Left', 'aegis' ),
			)
		);

		register_block_style(
			'core/navigation',
			array(
				'name'         => 'fullscreen',
				'label'        => __( 'Fullscreen Overlay', 'aegis' ),
			)
		);

		register_block_style(
			'core/navigation',
			array(
				'name'         => 'scroll',
				'label'        => __( 'Scroll Overlay', 'aegis' ),
			)
		);
	}
}
