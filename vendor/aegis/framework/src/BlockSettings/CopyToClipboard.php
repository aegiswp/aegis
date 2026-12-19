<?php
/**
 * Copy To Clipboard Block Setting
 *
 * Provides support for copying code blocks to the clipboard within the Aegis Framework.
 *
 * Responsibilities:
 * - Handles the rendering of code blocks with clipboard functionality
 *
 * @package    Aegis\Framework\BlockSettings
 * @since      1.0.0
 * @author     Atmostfear Entertainment
 * @link       https://github.com/aegiswp/theme
 */

declare( strict_types=1 );

namespace Aegis\Framework\BlockSettings;

use Aegis\Framework\InlineAssets\Scriptable;
use Aegis\Framework\InlineAssets\Scripts;
use Aegis\Dom\DOM;
use Aegis\Framework\Interfaces\Renderable;
use DOMDocument;
use DOMElement;
use DOMNode;
use WP_Block;
use function esc_html__;
use function esc_textarea;
use function sanitize_text_field;
use function esc_url;
use function __;
use function in_array;
use function array_slice;
use function is_numeric;
use function is_string;
use function iterator_to_array;
use function array_pop;
use function end;
use function apply_filters;
use function array_filter;
use function array_unique;
use function count;
use function ctype_digit;
use function esc_attr;
use function esc_attr__;
use function esc_html;
use function max;
use function min;
use function str_replace;
use function explode;
use function implode;
use function is_admin;
use function preg_match;
use function strtolower;
use function trim;
use function wp_strip_all_tags;


/**
 * Handles the "Copy to Clipboard" block setting for the core/code block.
 *
 * This class enhances the code block by adding a "Copy to Clipboard" button,
 * which is then made functional by an associated JavaScript file. It also handles
 * a setting for showing line numbers.
 *
 * @package Aegis\Framework\BlockSettings
 * @since   1.0.0
 */
class CopyToClipboard implements Renderable, Scriptable {

	/**
	 * Renders the code block with a "Copy to Clipboard" button.
	 *
	 * This method is hooked into the `render_block_core/code` filter. It injects
	 * the necessary HTML for the copy button, including a hidden textarea that
	 * holds the raw code content for easy copying.
	 *
	 * @since 1.0.0
	 *
	 * @param  string   $block_content The original block content.
	 * @param  array    $block         The full block object.
	 * @param  WP_Block $instance      The block instance.
	 *
	 * @hook   render_block_core/code
	 *
	 * @return string The modified block content with the copy button HTML.
	 */
	public function render( string $block_content, array $block, WP_Block $instance ): string {
		// This functionality is for the front-end only.
		if ( is_admin() ) {
			return $block_content;
		}

		// Site-wide defaults come from Aegis Dash (Blocks → Code); a block's own setting always wins.
		$attrs        = $block['attrs'] ?? [];
		$pro          = (bool) apply_filters( 'aegis_code_block_pro_available', false );
		$copy         = (bool) ( $attrs['copyToClipboard'] ?? $this->site_default( 'copy_button', false ) );
		$line_numbers = (bool) ( $attrs['showLineNumbers'] ?? $this->site_default( 'line_numbers', false ) );
		$wrap         = $this->flag( $attrs, 'wrapLines', 'wrap_lines', true );
		$download     = $this->flag( $attrs, 'downloadButton', 'download', $pro );
		$collapse     = $this->flag( $attrs, 'collapseLong', 'collapse', $pro );
		$label_on     = $this->flag( $attrs, 'languageLabel', 'language_label', true );
		$highlight_on = $this->flag( $attrs, 'syntaxHighlight', 'syntax_highlight', true );
		$file_on      = (bool) $this->site_default( 'filename', false );
		$lines_on     = (bool) $this->site_default( 'highlight_lines', false );
		$position_on  = (bool) $this->site_default( 'copy_position', false );
		$class_name   = (string) ( $attrs['className'] ?? '' );

		$file_attr   = $pro ? $this->text( $attrs, 'fileName' ) : '';
		$lines_attr  = $pro ? $this->text( $attrs, 'highlightLines' ) : '';
		$blur_attr   = $pro ? $this->text( $attrs, 'blurLines' ) : '';
		$footer_text = $pro ? $this->text( $attrs, 'footerText' ) : '';
		$footer_link = $pro ? esc_url( $this->text( $attrs, 'footerLink' ), [ 'http', 'https' ] ) : '';
		$header_type = $pro ? $this->text( $attrs, 'headerStyle' ) : '';
		$header_text = $pro ? $this->text( $attrs, 'headerText' ) : '';
		$max_height  = $pro ? $this->number( $attrs, 'maxHeight', 80, 2000 ) : 0;
		$hover       = $pro && ! empty( $attrs['highlightHover'] );
		$reveal      = $pro && ! empty( $attrs['blurReveal'] );
		$start       = $this->number( $attrs, 'startingLine', 1, 99999 );
		$tab_size    = $this->number( $attrs, 'tabSize', 1, 8 );
		$no_padding  = ! empty( $attrs['disablePadding'] );
		$position    = in_array( $attrs['copyPosition'] ?? '', [ 'left', 'bottom' ], true ) && $pro ? (string) $attrs['copyPosition'] : '';

		$dom     = DOM::create( $block_content );
		$element = DOM::get_element( 'pre', $dom ) ?? DOM::get_element( 'code', $dom );
		$code_el = DOM::get_element( 'code', $dom );

		if ( ! $element || ! $code_el ) {
			return $block_content;
		}

		// The language: the block's own field, else a `language-xxx` class.
		$language = strtolower( preg_replace( '/[^A-Za-z0-9+#-]/', '', $this->text( $attrs, 'codeLanguage' ) ) ?? '' );
		$language = $language !== '' ? $language : $this->language_of( $block, $block_content );
		$tokens   = null;

		// Highlight plain code only: a block with bold, links or other inline formatting keeps it.
		if ( $highlight_on && $language !== '' && ! $this->has_element_children( $code_el ) ) {
			$tokens = CodeHighlighter::tokenize( (string) $code_el->textContent, $language );
		}

		$needs_lines = $line_numbers || $lines_attr !== '' || $blur_attr !== '';
		$text_lines  = explode( "\n", str_replace( "\r\n", "\n", trim( (string) $code_el->textContent, "\n" ) ) );
		$filename    = $file_attr;
		$marked      = $lines_attr !== '' ? $this->line_set( $lines_attr ) : [];
		$blurred     = $blur_attr !== '' ? $this->line_set( $blur_attr ) : [];
		$skip        = 0;

		// A first-line comment can name the file ("// file: functions.php") and mark lines to highlight
		// ("// highlight: 3,7-9"); both are removed from what is shown.
		if ( $file_on && $filename === '' && $text_lines !== [] && preg_match( '/^(?:\/\/|#|\/\*|<!--)\s*file(?:name)?\s*:\s*(.+?)\s*(?:\*\/|-->)?\s*$/i', $text_lines[0], $matches ) ) {
			$filename = trim( $matches[1] );
			$skip++;
		}

		if ( $lines_on && $marked === [] && isset( $text_lines[ $skip ] ) && preg_match( '/^(?:\/\/|#|\/\*|<!--)\s*(?:highlight|lines)\s*:\s*([0-9,\s-]+?)\s*(?:\*\/|-->)?\s*$/i', $text_lines[ $skip ], $matches ) ) {
			$marked = $this->line_set( $matches[1] );
			$skip++;
		}

		$content     = implode( "\n", array_slice( $text_lines, $skip ) );
		$line_count  = count( $text_lines ) - $skip;
		$limit       = $this->number( $attrs, 'collapseLines', 3, 500 );
		$limit       = $limit > 0 ? $limit : max( 3, (int) apply_filters( 'aegis_code_block_collapse_lines', 20 ) );
		$collapsible = $collapse && $line_count > $limit;
		$lang_label  = ( $label_on || $download ) ? $language : '';
		$lang_name   = $language !== '' ? CodeHighlighter::label( $language ) : '';

		$no_header   = $header_type === 'none';
		$header_types = [ 'plain', 'dots', 'pill' ];
		$header_type  = in_array( $header_type, $header_types, true ) ? $header_type : '';
		$bar_text     = $header_text !== '' ? $header_text : $filename;
		$has_bar      = ! $no_header && ( $bar_text !== '' || $header_type !== '' );

		// A header with no text of its own shows the language, so the label is never lost to the bar.
		if ( $has_bar && $bar_text === '' && $label_on && $lang_name !== '' ) {
			$bar_text = $lang_name;
		}

		$copy_text   = $this->text( $attrs, 'copyLabel' );
		$copied_text = $this->text( $attrs, 'copiedLabel' );

		if ( ! $copy && ! $line_numbers && ! $wrap && ! $download && ! $collapsible && $skip === 0 && $tokens === null
			&& $lang_label === '' && ! $has_bar && $marked === [] && $blurred === [] && $footer_text === '' && $max_height === 0
			&& $tab_size === 0 && ! $no_padding && $start <= 1 ) {
			return $block_content;
		}

		// 1. Code: colour tokens, then one span per line when lines need to be addressed.
		if ( $tokens !== null ) {
			while ( $code_el->firstChild ) {
				$code_el->removeChild( $code_el->firstChild );
			}

			$code_el->appendChild( $dom->createTextNode( "\n" === ( $text_lines[0] ?? '' ) ? '' : '' ) );

			foreach ( $tokens as [ $type, $piece ] ) {
				if ( $type === '' ) {
					$code_el->appendChild( $dom->createTextNode( $piece ) );
					continue;
				}

				$span = $dom->createElement( 'span' );
				$span->setAttribute( 'class', 'aegis-tok-' . $type );
				$span->appendChild( $dom->createTextNode( $piece ) );
				$code_el->appendChild( $span );
			}
		}

		if ( $needs_lines || $skip > 0 ) {
			$lines = $this->split_lines( $code_el, $dom );

			// Drop the directive lines (the first lines are plain text in their own spans).
			$lines = array_slice( $lines, $skip );

			while ( $code_el->firstChild ) {
				$code_el->removeChild( $code_el->firstChild );
			}

			foreach ( $lines as $index => $line_el ) {
				$number = $index + 1;
				$class  = 'code-line';
				$class .= isset( $marked[ $number ] ) ? ' is-highlighted' : '';
				$class .= isset( $blurred[ $number ] ) ? ' is-blurred' : '';
				$line_el->setAttribute( 'class', $class );
				$code_el->appendChild( $line_el );
			}
		}

		// 2. Block classes and inline style.
		$classes = explode( ' ', $element->getAttribute( 'class' ) );
		$styles  = [];

		if ( $line_numbers ) {
			$classes[] = 'show-line-numbers';

			if ( $start > 1 ) {
				$styles[] = '--aegis-code-start:' . ( $start - 1 );
			}
		}

		$classes[] = $wrap ? 'wrap-lines' : 'nowrap-lines';

		if ( $tokens !== null ) {
			$classes[] = 'is-highlighted-code';
		}

		if ( $lang_label !== '' && $label_on ) {
			$classes[] = 'has-language-label';
			$element->setAttribute( 'data-language', $lang_name );
		}

		if ( $position !== '' || ( $position_on && preg_match( '/\bcopy-(left|bottom)\b/', $class_name ) ) ) {
			$classes[] = 'has-copy-position';

			if ( $position !== '' ) {
				$classes[] = 'copy-' . $position;
			}
		}

		if ( $hover ) {
			$classes[] = 'highlight-hover';
		}

		if ( $reveal ) {
			$classes[] = 'blur-reveal';
		}

		if ( $no_padding ) {
			$classes[] = 'padding-disabled';
		}

		if ( $tab_size > 0 ) {
			$styles[] = 'tab-size:' . $tab_size;
		}

		if ( $max_height > 0 ) {
			$classes[] = 'has-max-height';
			$styles[]  = 'max-height:' . $max_height . 'px';
		}

		// 3. Bars and buttons, inserted at the top of the block.
		$label  = $copy_text !== '' ? esc_html( $copy_text ) : esc_html__( 'Copy to clipboard', 'aegis' );
		$copied = $copied_text !== '' ? esc_html( $copied_text ) : esc_html__( 'Copied!', 'aegis' );
		$svg    = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" stroke="currentcolor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" width="24" height="24" fill="none" aria-hidden="true">
  <path d="M12.9975 10.7499L11.7475 10.7499C10.6429 10.7499 9.74747 11.6453 9.74747 12.7499L9.74747 21.2499C9.74747 22.3544 10.6429 23.2499 11.7475 23.2499L20.2475 23.2499C21.352 23.2499 22.2475 22.3544 22.2475 21.2499L22.2475 12.7499C22.2475 11.6453 21.352 10.7499 20.2475 10.7499L18.9975 10.7499Z"></path>
  <path d="M17.9975 12.2499L13.9975 12.2499C13.4452 12.2499 12.9975 11.8022 12.9975 11.2499L12.9975 9.74988C12.9975 9.19759 13.4452 8.74988 13.9975 8.74988L17.9975 8.74988C18.5498 8.74988 18.9975 9.19759 18.9975 9.74988L18.9975 11.2499C18.9975 11.8022 18.5498 12.2499 17.9975 12.2499Z"></path>
  <path d="M13.7475 16.2499L18.2475 16.2499"></path>
  <path d="M13.7475 19.2499L18.2475 19.2499"></path>
</svg>
SVG;
		// The decoded code is text again, so escape it before it goes back into markup.
		$escaped = esc_textarea( $content );

		if ( $has_bar ) {
			$classes[] = 'has-filename';
			$bar       = $dom->createElement( 'div' );
			$bar->setAttribute( 'class', 'code-filename' . ( $header_type !== '' ? ' is-' . $header_type : '' ) );

			if ( $header_type === 'dots' ) {
				$dots = $dom->createElement( 'span' );
				$dots->setAttribute( 'class', 'code-dots' );
				$dots->setAttribute( 'aria-hidden', 'true' );

				for ( $i = 0; $i < 3; $i++ ) {
					$dots->appendChild( $dom->createElement( 'i' ) );
				}

				$bar->appendChild( $dots );
			}

			if ( $bar_text !== '' ) {
				$name = $dom->createElement( 'span' );
				$name->setAttribute( 'class', 'code-filename-text' );
				$name->appendChild( $dom->createTextNode( $bar_text ) );
				$bar->appendChild( $name );

				if ( $label_on && $lang_name !== '' && $bar_text !== $lang_name ) {
					$tag = $dom->createElement( 'span' );
					$tag->setAttribute( 'class', 'code-language' );
					$tag->appendChild( $dom->createTextNode( $lang_name ) );
					$bar->appendChild( $tag );
				}
			}

			$element->insertBefore( $bar, $element->firstChild );
		}

		if ( $download ) {
			$name = $filename !== '' ? $filename : 'code.' . ( $language !== '' ? $language : 'txt' );
			$name = trim( (string) preg_replace( '/[^A-Za-z0-9._-]+/', '-', $name ), '-' );
			$tool = DOM::create(
				"<div class='code-download'><button type='button' class='code-download-button' data-filename='" . esc_attr( $name ) . "' title='" . esc_attr__( 'Download', 'aegis' ) . "' aria-label='" . esc_attr__( 'Download code', 'aegis' ) . "'><svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32' stroke='currentcolor' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round' width='24' height='24' fill='none' aria-hidden='true'><path d='M16 9v10M12 16l4 4 4-4M10 23h12'></path></svg></button><textarea hidden aria-label='" . esc_attr__( 'Code to copy', 'aegis' ) . "'>$escaped</textarea></div>"
			);
			$div  = DOM::get_element( 'div', $tool );

			if ( $div ) {
				$element->insertBefore( $element->ownerDocument->importNode( $div, true ), $element->firstChild );
			}
		}

		// Inject the copy button HTML into the code block element.
		if ( $copy ) {
			$copy_dom = DOM::create( "<div class='copy-to-clipboard'><span >$copied</span><button type='button' class='click-to-copy-button' title='" . esc_attr( wp_strip_all_tags( $label ) ) . "' aria-label='" . esc_attr( wp_strip_all_tags( $label ) ) . "'>$svg</button><textarea hidden aria-label='" . esc_attr__( 'Code to copy', 'aegis' ) . "'>$escaped</textarea></div>" );
			$div      = DOM::get_element( 'div', $copy_dom );

			if ( $div ) {
				$element->insertBefore( $element->ownerDocument->importNode( $div, true ), $element->firstChild );
			}
		}

		// 4. Footer: text with an optional link, at the bottom of the block.
		if ( $footer_text !== '' ) {
			$classes[] = 'has-footer';
			$footer    = $dom->createElement( 'div' );
			$footer->setAttribute( 'class', 'code-footer' );

			if ( $footer_link !== '' ) {
				$anchor = $dom->createElement( 'a' );
				$anchor->setAttribute( 'href', $footer_link );
				$anchor->appendChild( $dom->createTextNode( $footer_text ) );

				if ( ! empty( $attrs['footerLinkNewTab'] ) ) {
					$anchor->setAttribute( 'target', '_blank' );
					$anchor->appendChild( $dom->createTextNode( ' ' . __( '(opens in a new tab)', 'aegis' ) ) );
				}

				$anchor->setAttribute( 'rel', 'noopener noreferrer' );
				$footer->appendChild( $anchor );
			} else {
				$footer->appendChild( $dom->createTextNode( $footer_text ) );
			}

			$element->appendChild( $footer );
		}

		$toggle = '';

		if ( $collapsible ) {
			$classes[] = 'is-collapsible';
			$classes[] = 'is-collapsed';
			$styles[]  = '--aegis-code-lines:' . $limit;
			$more      = $this->text( $attrs, 'showMoreLabel' );
			$less      = $this->text( $attrs, 'showLessLabel' );
			$more      = $more !== '' ? $more : __( 'Show more', 'aegis' );
			$less      = $less !== '' ? $less : __( 'Show less', 'aegis' );
			$toggle    = '<button type="button" class="code-toggle" aria-expanded="false" data-more="' . esc_attr( $more ) . '" data-less="' . esc_attr( $less ) . '">' . esc_html( $more ) . '</button>';
		}

		if ( $styles !== [] ) {
			$existing = trim( $element->getAttribute( 'style' ), '; ' );
			$element->setAttribute( 'style', ( $existing !== '' ? $existing . ';' : '' ) . implode( ';', $styles ) );
		}

		$element->setAttribute( 'class', trim( implode( ' ', array_unique( array_filter( $classes ) ) ) ) );

		return $dom->saveHTML() . $toggle;
	}

	/**
	 * Whether a node has element children (inline formatting).
	 *
	 * @param DOMNode $node Node.
	 */
	private function has_element_children( DOMNode $node ): bool {
		foreach ( $node->childNodes as $child ) {
			if ( $child->nodeType === XML_ELEMENT_NODE ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Splits a node's children into one `<span>` per line, keeping inline formatting
	 * (a bold or linked run that spans a line break is closed and reopened on the next line).
	 *
	 * @param DOMElement  $source Element whose children are split.
	 * @param DOMDocument $dom    Document.
	 *
	 * @return array<int, DOMElement>
	 */
	private function split_lines( DOMElement $source, DOMDocument $dom ): array {
		$lines     = [];
		$chain     = [];
		$ancestors = [];

		$start = static function () use ( &$lines, &$chain, &$ancestors, $dom ): void {
			$span    = $dom->createElement( 'span' );
			$lines[] = $span;
			$chain   = [ $span ];

			foreach ( $ancestors as $ancestor ) {
				$clone = $ancestor->cloneNode( false );
				end( $chain )->appendChild( $clone );
				$chain[] = $clone;
			}
		};

		$walk = static function ( DOMNode $node ) use ( &$walk, &$chain, &$ancestors, $start, $dom ): void {
			foreach ( iterator_to_array( $node->childNodes ) as $child ) {
				if ( $child->nodeType === XML_TEXT_NODE ) {
					foreach ( explode( "\n", str_replace( "\r\n", "\n", (string) $child->nodeValue ) ) as $i => $part ) {
						if ( $i > 0 ) {
							$start();
						}

						if ( $part !== '' ) {
							end( $chain )->appendChild( $dom->createTextNode( $part ) );
						}
					}
				} elseif ( $child->nodeType === XML_ELEMENT_NODE && strtolower( $child->nodeName ) === 'br' ) {
					$start();
				} elseif ( $child->nodeType === XML_ELEMENT_NODE ) {
					$clone = $child->cloneNode( false );
					end( $chain )->appendChild( $clone );
					$chain[]     = $clone;
					$ancestors[] = $child;
					$walk( $child );
					array_pop( $chain );
					array_pop( $ancestors );
				}
			}
		};

		$start();
		$walk( $source );

		// A trailing newline in the source makes an empty last line that should not be numbered.
		$last = end( $lines );

		if ( count( $lines ) > 1 && $last instanceof DOMElement && $last->textContent === '' && ! $last->hasChildNodes() ) {
			array_pop( $lines );
		}

		return $lines;
	}

	/**
	 * A sanitised text attribute.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @param string               $name  Attribute name.
	 */
	private function text( array $attrs, string $name ): string {
		return isset( $attrs[ $name ] ) && is_string( $attrs[ $name ] ) ? trim( sanitize_text_field( $attrs[ $name ] ) ) : '';
	}

	/**
	 * A numeric attribute clamped to a range; 0 when unset.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @param string               $name  Attribute name.
	 * @param int                  $min   Minimum.
	 * @param int                  $max   Maximum.
	 */
	private function number( array $attrs, string $name, int $min, int $max ): int {
		if ( ! isset( $attrs[ $name ] ) || ! is_numeric( $attrs[ $name ] ) ) {
			return 0;
		}

		return max( $min, min( $max, (int) $attrs[ $name ] ) );
	}

	/**
	 * A site-wide Code block default. Aegis Dash supplies these from Blocks → Code.
	 *
	 * @param string $key      Setting key, such as copy_button or line_numbers.
	 * @param bool   $fallback Value when no plugin answers.
	 */
	private function site_default( string $key, bool $fallback ): bool {
		/**
		 * Filters a site-wide Code block default.
		 *
		 * @param bool   $value Default value.
		 * @param string $key   Setting key.
		 */
		return (bool) apply_filters( 'aegis_code_block_default', $fallback, $key );
	}

	/**
	 * A feature switch: the block's own setting if it has one, else the site default.
	 * Pro features ignore a block's own setting unless Pro is available.
	 *
	 * @param array<string, mixed> $attrs   Block attributes.
	 * @param string               $attr    Attribute name.
	 * @param string               $key     Site default key.
	 * @param bool                 $allowed Whether a block-level value may apply.
	 */
	private function flag( array $attrs, string $attr, string $key, bool $allowed ): bool {
		if ( isset( $attrs[ $attr ] ) && $allowed ) {
			return (bool) $attrs[ $attr ];
		}

		return $this->site_default( $key, false );
	}

	/**
	 * Line numbers named by a list such as "3,7-9", as a set.
	 *
	 * @param string $list Comma-separated numbers and ranges.
	 *
	 * @return array<int, true>
	 */
	private function line_set( string $list ): array {
		$set = [];

		foreach ( explode( ',', $list ) as $part ) {
			$part = trim( $part );

			if ( preg_match( '/^(\d{1,4})\s*-\s*(\d{1,4})$/', $part, $m ) ) {
				$from = min( (int) $m[1], (int) $m[2] );
				$to   = min( max( (int) $m[1], (int) $m[2] ), $from + 500 );

				for ( $n = $from; $n <= $to; $n++ ) {
					$set[ $n ] = true;
				}
			} elseif ( ctype_digit( $part ) ) {
				$set[ (int) $part ] = true;
			}
		}

		return $set;
	}

	/**
	 * The language named by a `language-xxx` class on the block, its `<pre>`, or its `<code>`.
	 *
	 * @param array<string, mixed> $block         Block.
	 * @param string               $block_content Rendered block.
	 */
	private function language_of( array $block, string $block_content ): string {
		$haystack = (string) ( $block['attrs']['className'] ?? '' ) . ' ' . $block_content;

		if ( preg_match( '/\blanguage-([a-z0-9+#-]{1,20})\b/i', $haystack, $matches ) ) {
			return strtolower( $matches[1] );
		}

		return '';
	}

	/**
	 * Conditionally enqueues the JavaScript for the copy-to-clipboard functionality.
	 *
	 * This script is only loaded if a block with the `copy-to-clipboard` class
	 * exists on the page.
	 *
	 * @since 1.0.0
	 *
	 * @param Scripts $scripts The Scripts service instance.
	 */
	public function scripts( Scripts $scripts ): void {
		$scripts->add_file( 'copy-to-clipboard.js', [ 'copy-to-clipboard' ] );
		$scripts->add_file( 'code-block-extras.js', [ 'code-download', 'code-toggle' ] );
	}
}
