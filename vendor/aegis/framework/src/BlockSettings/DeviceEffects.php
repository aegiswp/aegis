<?php
/**
 * Per-device Filter, Transform and Shadow values.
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
 * Renders `style.@mobile`, `style.@tablet` and `style.@landscape` filters, transforms and shadows.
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

		foreach ( self::DEVICES as $device ) {
			if ( ! empty( $style[ "@{$device}" ]['boxShadow'] ) ) {
				$values = self::merge( $style, 'boxShadow', $device );

				$classes[]                       = "has-device-shadow-{$device}";
				$vars[ "--box-shadow-{$device}" ] = self::box_shadow( $values );

				// A hover preset keeps its own rule.
				if ( empty( $block['attrs']['shadowPresetHover'] ) ) {
					$hover = array_merge( $values, array_filter( (array) ( $style['boxShadow']['hover'] ?? [] ), 'strlen' ) );

					$classes[]                             = "has-device-shadow-hover-{$device}";
					$vars[ "--box-shadow-hover-{$device}" ] = self::box_shadow( $hover );
				}
			}

			if ( ! empty( $style[ "@{$device}" ]['textShadow'] ) ) {
				$values = self::merge( $style, 'textShadow', $device );

				$classes[]                        = "has-device-text-shadow-{$device}";
				$vars[ "--text-shadow-{$device}" ] = implode(
					' ',
					[
						self::length( $values['x'] ?? '', '0px' ),
						self::length( $values['y'] ?? '', '0px' ),
						self::length( $values['blur'] ?? '', '0px' ),
						self::color( $values['color'] ?? '', 'transparent' ),
					]
				);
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

			// Doubled classes outrank the normal shadow rules, which also use `!important`.
			if ( $load_all || str_contains( $template_html, "has-device-shadow-{$device}" ) ) {
				$class  = ".has-device-shadow-{$device}.has-device-shadow-{$device}";
				$rules .= "{$class}:not(.wp-block-button),{$class}>.wp-block-button__link{box-shadow:var(--box-shadow-{$device})!important}";
			}

			if ( $load_all || str_contains( $template_html, "has-device-shadow-hover-{$device}" ) ) {
				$class  = ".has-device-shadow-hover-{$device}.has-device-shadow-hover-{$device}";
				$rules .= "{$class}:not(.wp-block-button):hover,{$class}>.wp-block-button__link:hover{box-shadow:var(--box-shadow-hover-{$device})!important}";
			}

			if ( $load_all || str_contains( $template_html, "has-device-text-shadow-{$device}" ) ) {
				$class  = ".has-device-text-shadow-{$device}.has-device-text-shadow-{$device}";
				$rules .= "{$class}{text-shadow:var(--text-shadow-{$device})!important}";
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
				// An empty `inset` is a choice (switched off), not a missing value.
				if ( ( '' !== $value || 'inset' === $key ) && null !== $value ) {
					$values[ $key ] = $value;
				}
			}
		}

		return $values;
	}

	/**
	 * Builds a `box-shadow` value, using the theme's custom shadow defaults for empty fields.
	 *
	 * @since 1.2.0
	 *
	 * @param array $values Shadow values.
	 *
	 * @return string
	 */
	private static function box_shadow( array $values ): string {
		$inset = 'inset' === ( $values['inset'] ?? '' ) ? 'inset ' : '';

		return $inset . implode(
			' ',
			[
				self::length( $values['x'] ?? '', '0px' ),
				self::length( $values['y'] ?? '', '4px' ),
				self::length( $values['blur'] ?? '', '16px' ),
				self::length( $values['spread'] ?? '', '0px' ),
				self::color( $values['color'] ?? '', 'var(--wp--preset--color--shadow)' ),
			]
		);
	}

	/**
	 * Returns a pixel length, or the fallback when the value is not a number.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed  $value    Number without a unit.
	 * @param string $fallback Fallback length.
	 *
	 * @return string
	 */
	private static function length( $value, string $fallback ): string {
		return is_numeric( $value ) ? $value . 'px' : $fallback;
	}

	/**
	 * Returns a safe colour, turning a theme palette colour into its CSS variable.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed  $value    Colour value.
	 * @param string $fallback Fallback colour.
	 *
	 * @return string
	 */
	private static function color( $value, string $fallback ): string {
		$value = is_string( $value ) ? $value : '';

		foreach ( wp_get_global_settings( [ 'color', 'palette', 'theme' ] ) as $color ) {
			if ( $color['color'] === $value ) {
				return "var(--wp--preset--color--{$color['slug']})";
			}
		}

		return preg_match( '/^(var\(--wp--preset--color--[a-z0-9-]+\)|#[0-9a-fA-F]{3,8}|rgba?\([0-9.,%\s\/]+\)|transparent)$/', $value ) ? $value : $fallback;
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
