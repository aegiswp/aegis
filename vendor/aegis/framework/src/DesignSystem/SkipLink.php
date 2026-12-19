<?php
/**
 * Search Modal Assets
 *
 * Loads the script and styles of the header search modal. WordPress prints the
 * skip link itself.
 *
 * @package    Aegis\Framework\DesignSystem
 * @since      1.0.0
 * @author     Atmostfear Entertainment
 * @link       https://github.com/aegiswp/theme
 */

declare( strict_types=1 );

namespace Aegis\Framework\DesignSystem;

use Aegis\Framework\InlineAssets\Scriptable;
use Aegis\Framework\InlineAssets\Scripts;
use Aegis\Framework\InlineAssets\Styleable;
use Aegis\Framework\InlineAssets\Styles;

/**
 * Registers the search modal assets.
 *
 * @package Aegis\Framework\DesignSystem
 * @since   1.0.0
 */
class SkipLink implements Scriptable, Styleable {

	/**
	 * Register the search modal accessibility script.
	 *
	 * @since 1.0.0
	 *
	 * @param Scripts $scripts The Scripts service instance.
	 */
	public function scripts( Scripts $scripts ): void {
		$scripts->add_file( 'search-modal.js', [ 'search-modal' ] );
	}

	/**
	 * Register search modal overlay styles.
	 *
	 * @since 1.0.0
	 *
	 * @param Styles $styles The Styles service instance.
	 */
	public function styles( Styles $styles ): void {
		$styles->add_file( 'core-blocks/search-modal.css', [ 'search-modal' ] );
	}
}
