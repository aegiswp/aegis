<?php
/**
 * Maps legacy core/image icon block attributes to core/icon.
 *
 * @package Aegis\Framework\Icons
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace Aegis\Framework\Icons;

use Aegis\Icons\Icon;
use Aegis\Icons\IconSets;
use Aegis\Icons\IconSupport;
use function array_filter;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function preg_replace_callback;
use function str_contains;
use function strlen;
use function strtolower;
use function substr;
use function trim;
use function usort;

/**
 * Single source of truth for icon block migration (render filters + editor transform rules).
 */
class IconMigrationMapper {

	/**
	 * Whether legacy image block attrs represent an icon variation.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	public static function is_legacy_image_icon( array $attrs ): bool {
		$class_name = (string) ( $attrs['className'] ?? '' );

		if ( str_contains( $class_name, 'is-style-icon' ) ) {
			return true;
		}

		if ( ! empty( $attrs['iconSvgString'] ) ) {
			return true;
		}

		return ! empty( $attrs['iconSet'] ) && ! empty( $attrs['iconName'] );
	}

	/**
	 * Maps legacy core/image icon attributes to core/icon attributes.
	 *
	 * @param array<string, mixed> $attrs Legacy attributes.
	 *
	 * @return array<string, mixed>
	 */
	public static function map_image_icon_to_core_icon( array $attrs ): array {
		[ $set, $name ] = self::resolve_set_and_name( $attrs );
		$icon           = $name !== '' ? Icon::to_registry_id( $set, $name ) : '';

		$mapped = [];

		if ( $icon !== '' ) {
			$mapped['icon'] = $icon;
		}

		if ( ! empty( $attrs['gradient'] ) ) {
			$mapped['gradient'] = $attrs['gradient'];
		}

		if ( ! empty( $attrs['url'] ) ) {
			$mapped['url'] = $attrs['url'];
		}

		if ( ! empty( $attrs['linkTarget'] ) ) {
			$mapped['linkTarget'] = $attrs['linkTarget'];
		}

		if ( ! empty( $attrs['rel'] ) ) {
			$mapped['rel'] = $attrs['rel'];
		}

		if ( ! empty( $attrs['textColor'] ) ) {
			$mapped['textColor'] = $attrs['textColor'];
		}

		if ( ! empty( $attrs['backgroundColor'] ) ) {
			$mapped['backgroundColor'] = $attrs['backgroundColor'];
		}

		$aria = $attrs['alt'] ?? $attrs['title'] ?? '';
		if ( $aria ) {
			$mapped['ariaLabel'] = (string) $aria;
		}

		if ( ! empty( $attrs['animation'] ) ) {
			$mapped['animation'] = $attrs['animation'];
		}

		if ( ! empty( $attrs['iconSvgString'] ) ) {
			$mapped['iconSvgString'] = (string) $attrs['iconSvgString'];
		}

		$style = is_array( $attrs['style'] ?? null ) ? $attrs['style'] : [];

		if ( ! empty( $attrs['iconSize'] ) ) {
			$style['dimensions']            = is_array( $style['dimensions'] ?? null ) ? $style['dimensions'] : [];
			$style['dimensions']['width']   = (string) $attrs['iconSize'];
		}

		if ( ! empty( $style ) ) {
			$mapped['style'] = $style;
		}

		$class_name = self::strip_icon_variation_classes( (string) ( $attrs['className'] ?? '' ) );
		if ( ! empty( $attrs['animation'] ) ) {
			$class_name = trim( $class_name . ' has-animation' );
		}
		if ( $class_name ) {
			$mapped['className'] = $class_name;
		}

		if ( ! empty( $attrs['align'] ) ) {
			$mapped['align'] = $attrs['align'];
		}

		return $mapped;
	}

	/**
	 * Rewrites `wordpress/{core-slug}` ids to `core/{slug}` so WP 7.1 can resolve them.
	 */
	public static function normalize_icon_ids_in_content( string $content ): string {
		if ( ! str_contains( $content, '"icon":"wordpress/' ) && ! str_contains( $content, '"icon": "wordpress/' ) ) {
			return $content;
		}

		$updated = preg_replace_callback(
			'/"icon"\s*:\s*"wordpress\/([a-z0-9_-]*)"/',
			static function ( array $matches ): string {
				$name = $matches[1];

				if ( $name === '' ) {
					return $matches[0];
				}

				return '"icon":"' . Icon::to_registry_id( IconSets::WORDPRESS, $name ) . '"';
			},
			$content
		);

		return is_string( $updated ) ? $updated : $content;
	}

	/**
	 * Export mapping rules for the block editor (JSON-friendly).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_rules_for_editor(): array {
		return [
			'coreManifestSlugs' => array_keys( IconSupport::core_slugs() ),
		];
	}

	private static function strip_icon_variation_classes( string $class_name ): string {
		$parts = array_filter(
			explode( ' ', $class_name ),
			static fn( string $class ): bool => ! in_array(
				$class,
				[ 'is-style-icon', 'all-icons' ],
				true
			)
		);

		return implode( ' ', $parts );
	}

	/**
	 * @return array{0: string, 1: string}
	 */
	private static function resolve_set_and_name( array $attrs ): array {
		$set  = strtolower( trim( (string) ( $attrs['iconSet'] ?? '' ) ) );
		$name = strtolower( trim( (string) ( $attrs['iconName'] ?? '' ) ) );
		$svg  = (string) ( $attrs['iconSvgString'] ?? '' );

		if ( $svg !== '' && ( $set === '' || $name === '' ) ) {
			$inferred = self::infer_from_svg( $svg );

			if ( $inferred !== null ) {
				$set  = $set !== '' ? $set : $inferred['set'];
				$name = $name !== '' ? $name : $inferred['name'];
			}
		}

		if ( $set === '' ) {
			$set = IconSets::WORDPRESS;
		}

		return [ $set, $name ];
	}

	/**
	 * @return array{set: string, name: string}|null
	 */
	private static function infer_from_svg( string $svg ): ?array {
		if ( preg_match( '/data-icon=["\']([a-z0-9_-]+)["\']/i', $svg, $matches ) !== 1 ) {
			if ( preg_match( '/<title[^>]*>\s*([^<]+?)\s*(?:Icon)?\s*<\/title>/i', $svg, $title_match ) === 1 ) {
				$slug = strtolower( trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', (string) $title_match[1] ), '-' ) );
				$slug = preg_replace( '/-icon$/', '', $slug ) ?? $slug;

				return $slug !== '' ? [ 'set' => IconSets::WORDPRESS, 'name' => $slug ] : null;
			}

			return null;
		}

		$data_icon = strtolower( $matches[1] );
		$sets      = array_keys( Icon::get_icon_sets() );

		usort(
			$sets,
			static fn( string $left, string $right ): int => strlen( (string) $right ) <=> strlen( (string) $left )
		);

		foreach ( $sets as $set ) {
			$set    = strtolower( (string) $set );
			$prefix = $set . '-';

			if ( $set !== '' && str_starts_with( $data_icon, $prefix ) ) {
				$name = substr( $data_icon, strlen( $prefix ) );

				if ( $name !== '' ) {
					return [ 'set' => $set, 'name' => $name ];
				}
			}
		}

		if ( str_contains( $data_icon, '-' ) ) {
			$parts = explode( '-', $data_icon, 2 );

			return [ 'set' => $parts[0], 'name' => $parts[1] ];
		}

		return [ 'set' => IconSets::WORDPRESS, 'name' => $data_icon ];
	}
}
