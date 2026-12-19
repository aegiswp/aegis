<?php
/**
 * Group Block
 *
 * Provides support for rendering group blocks within the Aegis Framework.
 *
 * Responsibilities:
 * - Handles the logic for displaying and styling group block content
 *
 * @package    Aegis\Framework\CoreBlocks
 * @since      1.0.0
 * @author     Atmostfear Entertainment
 * @link       https://github.com/aegiswp/theme
 */

declare( strict_types=1 );

namespace Aegis\Framework\CoreBlocks;

use Aegis\Dom\CSS;
use Aegis\Framework\Interfaces\Renderable;
use WP_Block;
use WP_HTML_Tag_Processor;
use function array_diff;
use function explode;
use function implode;
use function in_array;


/**
 * Handles the rendering of the core/group block.
 *
 * This class enhances the default group block by applying `minHeight`, custom
 * spacing, and adding special accessibility and styling logic when the block's
 * HTML tag is set to `<main>`.
 *
 * @package Aegis\Framework\CoreBlocks
 * @since   1.0.0
 */
class Group implements Renderable {

	/**
	 * Renders the group block with custom enhancements.
	 *
	 * This method is hooked into the `render_block_core/group` filter. It applies
	 * `minHeight`, margin, and padding from block attributes. It also adds a `role`
	 * attribute and reorders classes if the group block is using the `<main>` tag.
	 *
	 * @since 1.0.0
	 *
	 * @param  string   $block_content The original block content.
	 * @param  array    $block         The full block object.
	 * @param  WP_Block $instance      The block instance.
	 *
	 * @hook   render_block_core/group
	 *
	 * @return string The modified block content.
	 */
	public function render( string $block_content, array $block, WP_Block $instance ): string {
		// Edit only the wrapper tag. Re-serializing the inner content through DOMDocument breaks some HTML, such as comment lists.
		$processor = new WP_HTML_Tag_Processor( $block_content );

		if ( ! $processor->next_tag() ) {
			return $block_content;
		}

		$attrs = $block['attrs'] ?? [];
		$style = (string) $processor->get_attribute( 'style' );

		// Apply minHeight from block attributes as an inline style.
		if ( $min_height = $attrs['minHeight'] ?? null ) {
			$style .= ';min-height:' . $min_height;
		}

		$margin  = $attrs['style']['spacing']['margin'] ?? [];
		$padding = $attrs['style']['spacing']['padding'] ?? [];

		$div_styles = CSS::string_to_array( $style );
		$div_styles = CSS::add_shorthand_property( $div_styles, 'margin', $margin );
		$div_styles = CSS::add_shorthand_property( $div_styles, 'padding', $padding );

		if ( $div_styles ) {
			$processor->set_attribute( 'style', CSS::array_to_string( $div_styles ) );
		}

		// Special handling when the group block's tag is set to <main>.
		if ( 'main' === ( $attrs['tagName'] ?? 'div' ) ) {
			// Add role="main" for better accessibility.
			$processor->set_attribute( 'role', 'main' );

			$classes = explode( ' ', (string) $processor->get_attribute( 'class' ) );

			// If the `site-main` class exists, ensure it is the first class in the list.
			// This can be important for CSS specificity.
			if ( in_array( 'site-main', $classes, true ) ) {
				$processor->set_attribute( 'class', implode( ' ', [ 'site-main', ...array_diff( $classes, [ 'site-main' ] ) ] ) );
			}
		}

		return $processor->get_updated_html();
	}
}
