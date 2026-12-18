<?php
/**
 * Color utility helpers.
 *
 * @package Aegis\Utilities
 */

declare( strict_types=1 );

namespace Aegis\Utilities;

/**
 * Color utility class for handling color-related operations.
 *
 * This class provides methods for working with color palettes, shade scales,
 * and system colors.
 *
 * @since 1.0.0
 */
class Color {

	const SYSTEM_COLORS = [
		'current',
		'currentcolor',
		'currentColor',
		'inherit',
		'initial',
		'transparent',
		'unset',
	];

	/**
	 * Returns an array of standard CSS system color keywords.
	 *
	 * These are colors that have a special meaning in CSS and are not part of
	 * a theme's color palette.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] A list of system color keywords.
	 */
	public static function get_system_colors(): array {
		return self::SYSTEM_COLORS;
	}

	/**
	 * Extracts a flat key-value array of colors from a WordPress palette array.
	 *
	 * Converts `[ [ 'slug' => 'primary', 'color' => '#000' ] ]` to
	 * `[ 'primary' => '#000' ]`.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $colors The color palette array from theme.json.
	 * @param string $type   The property to extract ('color' or 'gradient').
	 *
	 * @return array A flat associative array of [slug] => [value].
	 */
	public static function get_color_values( array $colors, string $type = 'color' ): array {
		$color_values = [];

		foreach ( $colors as $color ) {
			$color = (array) $color;

			// Skip entries missing a slug or value.
			if ( ! isset( $color['slug'], $color[ $type ] ) ) {
				continue;
			}

			$color_values[ $color['slug'] ] = $color[ $type ];
		}

		return $color_values;
	}

}
