<?php
/**
 * Image Block
 *
 * Provides support for rendering image blocks within the Aegis Framework.
 *
 * Responsibilities:
 * - Handles the logic for displaying and styling image block content
 *
 * @package    Aegis\Framework\CoreBlocks
 * @since      1.0.0
 * @author     Atmostfear Entertainment
 * @link       https://github.com/aegiswp/theme
 */

declare( strict_types=1 );

namespace Aegis\Framework\CoreBlocks;

use Aegis\Dom\CSS;
use Aegis\Dom\DOM;
use Aegis\Framework\BlockSettings\Image as ImageSettings;
use Aegis\Framework\BlockSettings\Responsive;
use Aegis\Framework\InlineAssets\Styleable;
use Aegis\Framework\InlineAssets\Styles;
use Aegis\Framework\Interfaces\Renderable;
use DOMElement;
use WP_Block;
use WP_HTML_Tag_Processor;
use function dirname;
use function esc_url;
use function in_array;
use function is_admin;
use function is_feed;
use function sprintf;
use function str_contains;
use function wp_basename;
use function wp_doing_ajax;
use function wp_get_attachment_metadata;
use function wp_get_attachment_url;

/**
 * Handles the rendering of the core/image and core/post-featured-image blocks.
 *
 * This class serves as a centralized renderer for multiple image-related blocks.
 * It is responsible for applying responsive visibility classes and custom styles
 * like margin and border-radius.
 *
 * @package Aegis\Framework\CoreBlocks
 * @since   1.0.0
 */
class Image implements Renderable, Styleable {

	/**
	 * The Responsive settings handler.
	 *
	 * @var Responsive
	 */
	private Responsive $responsive;

	/**
	 * Image block constructor.
	 *
	 * Injects the required responsive settings handler.
	 *
	 * @since 1.0.0
	 *
	 * @param Responsive $responsive The responsive settings handler.
	 */
	public function __construct( Responsive $responsive ) {
		$this->responsive = $responsive;
	}

	/**
	 * Renders core image blocks with custom enhancements.
	 *
	 * This method is hooked into the generic `render_block` filter and acts on
	 * `core/image` and `core/post-featured-image` only. `aegis/image-compare`
	 * is a Pro block with its own render.php; aspect-ratio classes for that
	 * block come from BlockSettings\Image::render_image_compare.
	 *
	 * @since 1.0.0
	 *
	 * @param  string   $block_content The original block content.
	 * @param  array    $block         The full block object.
	 * @param  WP_Block $instance      The block instance.
	 *
	 * @hook   render_block 12
	 *
	 * @return string The modified block content.
	 */
	public function render( string $block_content, array $block, WP_Block $instance ): string {
		$name = $block['blockName'] ?? '';

		// This renderer targets core image blocks. aegis/image-compare is a
		// Pro block with its own render.php and theme Image settings filter.
		if ( ! in_array( $name, [ 'core/image', 'core/post-featured-image' ], true ) ) {
			return $block_content;
		}

		$attrs         = $block['attrs'] ?? [];
		$id            = $attrs['id'] ?? '';
		$style         = $attrs['style'] ?? [];
		$margin        = $style['spacing']['margin'] ?? '';
		$border_radius = $style['border']['radius'] ?? '';

		// Raster images apply size/object-fit to the `<img>`. Inlined SVGs
		// replace that node, so the same Image settings go on the figure.
		if ( in_array( $name, [ 'core/image', 'core/post-featured-image' ], true ) ) {
			if ( $style['svgString'] ?? '' ) {
				$block_content = $this->responsive->add_responsive_classes(
					$block_content,
					$block,
					ImageSettings::SETTINGS
				);
				$block_content = $this->responsive->add_responsive_styles(
					$block_content,
					$block,
					ImageSettings::SETTINGS
				);
			} else {
				$block_content = $this->responsive->add_responsive_classes(
					$block_content,
					$block,
					ImageSettings::SETTINGS,
					(bool) $id
				);
			}
		}

		$dom    = DOM::create( $block_content );
		$figure = DOM::get_element( 'figure', $dom );

		// Apply margin and border-radius to the <figure> element.
		if ( $figure ) {
			$styles = CSS::string_to_array( $figure->getAttribute( 'style' ) );
			$width  = $attrs['width'] ?? null;
			$height = $attrs['height'] ?? null;

			if ( $margin ) {
				$styles = CSS::add_shorthand_property( $styles, 'margin', $style['spacing']['margin'] ?? [] );
			}
			if ( $border_radius ) {
				$styles = CSS::add_shorthand_property( $styles, 'border-radius', $style['border']['radius'] ?? [] );
			}

			// Keep resized width on the figure. After replace/upload, Core often moves
			// width to the img only; circular aspect-ratio rules then expand the figure
			// to the full column and leave a tall empty gap under a small avatar.
			if ( $width && empty( $styles['width'] ) ) {
				$styles['width'] = $width;
			}

			if ( $this->is_fully_rounded_radius( $border_radius ) ) {
				$styles['overflow'] = 'hidden';
				if ( empty( $styles['aspect-ratio'] ) ) {
					$aspect = $attrs['aspectRatio'] ?? null;
					$styles['aspect-ratio'] = ( $aspect && 'auto' !== $aspect ) ? $aspect : '1';
				}
			}

			$figure->setAttribute( 'style', CSS::array_to_string( $styles ) );
		}

		return $dom->saveHTML();
	}

	/**
	 * Whether a border-radius value describes a full circle/ellipse.
	 *
	 * @param mixed $radius Border radius attribute (string or corner map).
	 */
	private function is_fully_rounded_radius( $radius ): bool {
		if ( is_string( $radius ) ) {
			$value = trim( $radius );

			return '50%' === $value || '100%' === $value || '9999px' === $value || '99px' === $value;
		}

		if ( ! is_array( $radius ) ) {
			return false;
		}

		$corners = [
			$radius['topLeft'] ?? null,
			$radius['topRight'] ?? null,
			$radius['bottomLeft'] ?? null,
			$radius['bottomRight'] ?? null,
		];

		if ( in_array( null, $corners, true ) || in_array( '', $corners, true ) ) {
			return false;
		}

		foreach ( $corners as $corner ) {
			$value = is_string( $corner ) ? trim( $corner ) : '';
			if ( ! in_array( $value, [ '50%', '100%', '9999px', '99px' ], true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Wrap the lightbox image and trigger so Core positions the button on the image.
	 *
	 * Aegis centers images in a full-width figure. Core's trigger math treats leftover
	 * figure space as left-aligned, which puts the expand control in the wrong place.
	 *
	 * @param string $block_content Block HTML.
	 * @param array  $block         Block data.
	 *
	 * @hook render_block_core/image 17
	 *
	 * @return string
	 */
	public function wrap_lightbox_trigger( string $block_content, array $block ): string {
		if ( ! str_contains( $block_content, 'lightbox-trigger' ) || str_contains( $block_content, 'aegis-lightbox-media' ) ) {
			return $block_content;
		}

		$dom    = DOM::create( $block_content );
		$figure = DOM::get_element( 'figure', $dom );

		if ( ! $figure ) {
			return $block_content;
		}

		$img    = DOM::get_element( 'img', $figure );
		$button = $this->lightbox_trigger_button( $figure );

		if ( ! $img || ! $button || ! $figure->ownerDocument ) {
			return $block_content;
		}

		$wrap = DOM::create_element( 'span', $figure->ownerDocument );

		if ( ! $wrap || ! $img->parentNode ) {
			return $block_content;
		}

		$wrap->setAttribute( 'class', 'aegis-lightbox-media' );
		$img->parentNode->insertBefore( $wrap, $img );
		$wrap->appendChild( $img );
		$wrap->appendChild( $button );

		return $dom->saveHTML();
	}

	/**
	 * Gives reduced-motion visitors a still picture in place of an animated GIF.
	 *
	 * @since 1.2.0
	 *
	 * @param string $html          Image HTML.
	 * @param int    $attachment_id Attachment ID.
	 *
	 * @hook wp_get_attachment_image
	 *
	 * @return string
	 */
	public function still_attachment_image( string $html, int $attachment_id ): string {
		return $this->add_still_source( $html, $attachment_id );
	}

	/**
	 * Does the same for images saved in post content.
	 *
	 * @since 1.2.0
	 *
	 * @param string $html          Image HTML.
	 * @param string $context       Filter context.
	 * @param int    $attachment_id Attachment ID, or 0 when unknown.
	 *
	 * @hook wp_content_img_tag
	 *
	 * @return string
	 */
	public function still_content_image( string $html, string $context, int $attachment_id ): string {
		return $this->add_still_source( $html, $attachment_id );
	}

	/**
	 * Keeps the picture wrapper out of the layout.
	 *
	 * @since 1.2.0
	 *
	 * @param Styles $styles Inlinable service.
	 *
	 * @return void
	 */
	public function styles( Styles $styles ): void {
		// The poster keeps the original ratio, so a cropped size has to crop it too.
		$styles->add_string( 'picture.aegis-still{display:contents}@media (prefers-reduced-motion:reduce){picture.aegis-still>img{object-fit:cover}}' );
	}

	/**
	 * Wraps an image in a picture element that offers the poster WordPress saves beside an animated GIF.
	 *
	 * Only GIFs uploaded through the browser have a poster; every other image is returned unchanged.
	 *
	 * @since 1.2.0
	 *
	 * @param string $html          Image HTML.
	 * @param int    $attachment_id Attachment ID.
	 *
	 * @return string
	 */
	private function add_still_source( string $html, int $attachment_id ): string {
		if ( ! $attachment_id || str_contains( $html, '<picture' ) || is_feed() || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $html;
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		$url  = empty( $meta['animated_video_poster'] ) ? '' : (string) wp_get_attachment_url( $attachment_id );
		$img  = new WP_HTML_Tag_Processor( $html );

		if ( '' === $url || ! $img->next_tag( 'img' ) ) {
			return $html;
		}

		// Without its own dimensions the source would take the poster's ratio and resize the box.
		$size = '';
		foreach ( array( 'width', 'height' ) as $name ) {
			$value = (int) $img->get_attribute( $name );
			$size .= $value ? sprintf( ' %s="%d"', $name, $value ) : '';
		}

		return sprintf(
			'<picture class="aegis-still"><source media="(prefers-reduced-motion: reduce)" srcset="%s"%s>%s</picture>',
			esc_url( dirname( $url ) . '/' . wp_basename( $meta['animated_video_poster'] ) ),
			$size,
			$html
		);
	}

	private function lightbox_trigger_button( DOMElement $figure ): ?DOMElement {
		foreach ( $figure->getElementsByTagName( 'button' ) as $candidate ) {
			if ( ! $candidate instanceof DOMElement ) {
				continue;
			}

			if ( str_contains( $candidate->getAttribute( 'class' ), 'lightbox-trigger' ) ) {
				return $candidate;
			}
		}

		return null;
	}
}
