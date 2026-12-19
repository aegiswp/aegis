<?php
/**
 * Per-device Filter and Transform values.
 *
 * @package Aegis\Framework
 * @since   1.2.0
 */

declare( strict_types=1 );

namespace Aegis\Framework\BlockSettings;

use Aegis\Dom\CSS;
use Aegis\Dom\DOM;
use Aegis\Framework\InlineAssets\Styles;
use Aegis\Framework\InlineAssets\Styleable;
use Aegis\Framework\Interfaces\Renderable;
use WP_Block;

/**
 * Renders `style.@mobile`, `style.@tablet` and `style.@landscape` filters and transforms.
 *
 * WordPress keeps unknown properties under these state keys but outputs nothing for them.
 *
 * @since 1.2.0
 */
class DeviceEffects implements Renderable, Styleable {

	/**
	 * Devices in the order their CSS has to be printed.
	 *
	 * @since 1.2.0
	 */
	private const DEVICES = [ 'mobile', 'tablet', 'landscape' ];

	/**
	 * Adds a class and a CSS variable per device that has its own value.
	 *
	 * @since 1.2.0
	 *
	 * @hook  render_block
	 *
	 * @param string   $block_content Block HTML.
	 * @param array    $block         Parsed block.
	 * @param WP_Block $instance      Block instance.
	 *
	 * @return string
	 */
	public function render( string $block_content, array $block, WP_Block $instance ): string {
		// A filter or transform on the nav would trap its fixed overlay menu.
		if ( 'core/navigation' === ( $block['blockName'] ?? '' ) ) {
			return $block_content;
		}

		$style   = $block['attrs']['style'] ?? [];
		$classes = [];
		$vars    = [];

		foreach ( self::DEVICES as $device ) {
			if ( ! empty( $style[ "@{$device}" ]['filter'] ) ) {
				$values = self::merge( $style, 'filter', $device );
				$css    = self::functions( $values, ( new CssFilter() )->settings );

				$backdrop = ! empty( $values['backdrop'] );

				if ( $css ) {
					$classes[] = "has-device-filter-{$device}";
					// Both are set so that neither is inherited from a parent block.
					$vars[ "--filter-{$device}" ]   = $backdrop ? 'initial' : $css;
					$vars[ "--backdrop-{$device}" ] = $backdrop ? $css : 'initial';
				}
			}

			if ( ! empty( $style[ "@{$device}" ]['transform'] ) ) {
				$css = self::functions( self::merge( $style, 'transform', $device ), Transform::UNITS );

				if ( $css ) {
					$classes[]                       = "has-device-transform-{$device}";
					$classes[]                       = 'has-transform';
					$vars[ "--transform-{$device}" ] = $css;

					// `.has-transform` would otherwise pick up a parent's variables.
					if ( empty( $style['transform'] ) ) {
						$vars['--transform'] = 'initial';
					}

					if ( empty( $style['transformHover'] ) ) {
						$vars['--transform-hover'] = 'initial';
					}
				}
			}
		}

		if ( ! $classes ) {
			return $block_content;
		}

		$dom   = DOM::create( $block_content );
		$first = DOM::get_element( '*', $dom );

		if ( ! $first ) {
			return $block_content;
		}

		DOM::add_classes( $first, array_unique( array_merge( DOM::get_classes( $first ), $classes ) ) );
		DOM::add_styles( $first, array_merge( CSS::string_to_array( $first->getAttribute( 'style' ) ), $vars ) );

		return $dom->saveHTML();
	}

	/**
	 * Registers the device rules.
	 *
	 * @since 1.2.0
	 *
	 * @param Styles $styles Styles service.
	 *
	 * @return void
	 */
	public function styles( Styles $styles ): void {
		$styles->add_callback( [ $this, 'get_styles' ] );
	}

	/**
	 * Returns the rules for the devices the page uses.
	 *
	 * @since 1.2.0
	 *
	 * @param string $template_html Rendered page markup.
	 * @param bool   $load_all      Whether to return every rule.
	 *
	 * @return string
	 */
	public function get_styles( string $template_html, bool $load_all ): string {
		$queries = Responsive::media_queries();
		$css     = '';

		foreach ( self::DEVICES as $device ) {
			$rules = '';

			if ( $load_all || str_contains( $template_html, "has-device-filter-{$device}" ) ) {
				// `!important` is needed to beat the inline `filter` saved in the block.
				$rules .= ".has-device-filter-{$device}{filter:var(--filter-{$device},none)!important;"
					. "-webkit-backdrop-filter:var(--backdrop-{$device},none)!important;"
					. "backdrop-filter:var(--backdrop-{$device},none)!important}";
			}

			if ( $load_all || str_contains( $template_html, "has-device-transform-{$device}" ) ) {
				$rules .= ".has-transform.has-device-transform-{$device}{transform:var(--transform-{$device})}"
					. "@media(prefers-reduced-motion:no-preference){.has-transform.has-device-transform-{$device}:hover{transform:var(--transform-hover,var(--transform-{$device}))}}";
			}

			if ( $rules ) {
				$css .= "{$queries[ $device ]}{{$rules}}";
			}
		}

		return $css;
	}

	/**
	 * Builds a device value on top of the values it falls back to.
	 *
	 * @since 1.2.0
	 *
	 * @param array  $style    Block style attribute.
	 * @param string $property `filter` or `transform`.
	 * @param string $device   Device name.
	 *
	 * @return array
	 */
	private static function merge( array $style, string $property, string $device ): array {
		$layers = [ $style[ $property ] ?? [], $style['@mobile'][ $property ] ?? [] ];

		if ( 'mobile' !== $device ) {
			$layers[] = $style[ "@{$device}" ][ $property ] ?? [];
		}

		$values = [];

		foreach ( $layers as $layer ) {
			foreach ( is_array( $layer ) ? $layer : [] as $key => $value ) {
				if ( '' !== $value && null !== $value ) {
					$values[ $key ] = $value;
				}
			}
		}

		return $values;
	}

	/**
	 * Turns values into a CSS function list, ignoring unknown names and non-numbers.
	 *
	 * @since 1.2.0
	 *
	 * @param array $values Values by camel-case function name.
	 * @param array $units  Unit, or settings with a `unit` key, by function name.
	 *
	 * @return string
	 */
	private static function functions( array $values, array $units ): string {
		$css = [];

		// Function order changes a transform, so follow the fixed order the editor uses.
		foreach ( array_keys( $units ) as $key ) {
			$value = $values[ $key ] ?? '';

			// Translate comes from a unit control, so its value already ends in a unit.
			$valid = str_starts_with( (string) $key, 'translate' )
				? preg_match( '/^-?(\d+|\d*\.\d+)(px|em|rem|%|vw|vh)?$/', (string) $value )
				: is_numeric( $value );

			if ( ! $valid ) {
				continue;
			}

			$unit  = is_array( $units[ $key ] ) ? $units[ $key ]['unit'] : $units[ $key ];
			$name  = 'hueRotate' === $key ? 'hue-rotate' : $key;
			$css[] = "{$name}({$value}{$unit})";
		}

		return implode( ' ', $css );
	}
}
