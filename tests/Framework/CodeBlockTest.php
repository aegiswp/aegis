<?php
/**
 * The free Code block renderer and the points an add-on extends it through.
 */

declare( strict_types=1 );

namespace AegisTests\Framework {

	use Aegis\Framework\BlockSettings\CopyToClipboard;
	use DOMDocument;
	use DOMElement;
	use PHPUnit\Framework\TestCase;

	require_once __DIR__ . '/action-stub.php';

	final class CodeBlockTest extends TestCase {

		private const BLOCK = '<pre class="wp-block-code"><code>one' . "\n" . 'two</code></pre>';

		protected function setUp(): void {
			Wp::reset();
		}

		private function render( array $attrs, string $html = self::BLOCK ): string {
			return ( new CopyToClipboard() )->render( $html, [ 'attrs' => $attrs ], $this->createStub( \WP_Block::class ) );
		}

		public function test_leaves_a_plain_block_untouched(): void {
			self::assertSame( self::BLOCK, $this->render( [] ) );
		}

		public function test_attributes_of_add_on_features_change_nothing_on_their_own(): void {
			$attrs = [
				'fileName'       => 'a.php',
				'highlightLines' => '1',
				'blurLines'      => '2',
				'footerText'     => 'Footer',
				'headerStyle'    => 'dots',
				'maxHeight'      => 200,
				'downloadButton' => true,
				'collapseLong'   => true,
				'copyPosition'   => 'left',
			];

			self::assertSame( self::BLOCK, $this->render( $attrs ) );
		}

		public function test_free_features_render(): void {
			$html = $this->render(
				[
					'copyToClipboard' => true,
					'showLineNumbers' => true,
					'startingLine'    => 5,
					'tabSize'         => 2,
				]
			);

			self::assertStringContainsString( 'class="wp-block-code show-line-numbers nowrap-lines"', $html );
			self::assertStringContainsString( '--aegis-code-start:4;tab-size:2', $html );
			self::assertStringContainsString( 'click-to-copy-button', $html );
			self::assertSame( 2, substr_count( $html, 'class="code-line"' ) );
		}

		public function test_plan_drops_lines_and_marks_the_rest(): void {
			Wp::$filter_results['aegis_code_block_plan'] = [
				'skip'         => 1,
				'line_classes' => [ 1 => 'is-highlighted' ],
			];

			$html = $this->render( [ 'copyToClipboard' => true ] );

			self::assertStringContainsString( '<span class="code-line is-highlighted">two</span>', $html );
			self::assertSame( 1, substr_count( $html, 'class="code-line' ) );
		}

		public function test_add_on_can_extend_the_built_block(): void {
			Wp::$filter_results['aegis_code_block_plan']     = [ 'render' => true ];
			Wp::$action_callbacks['aegis_code_block_element'] = static function ( DOMElement $element, DOMDocument $dom, array $context ): void {
				$element->setAttribute( 'class', $element->getAttribute( 'class' ) . ' extra' );
				$button = $dom->createElement( 'button', (string) $context['line_count'] );
				$dom->appendChild( $button );
			};

			$html = $this->render( [] );

			self::assertStringContainsString( 'nowrap-lines extra', $html );
			self::assertMatchesRegularExpression( '#</pre>\s*<button>2</button>#', $html );
		}
	}
}

namespace {

	if ( ! class_exists( 'WP_Block' ) ) {
		class WP_Block {} // phpcs:ignore
	}

	if ( ! function_exists( 'is_admin' ) ) {
		function is_admin() { // phpcs:ignore
			return false;
		}
	}

	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $text ) { // phpcs:ignore
			return trim( strip_tags( (string) $text ) );
		}
	}

	if ( ! function_exists( 'esc_attr' ) ) {
		function esc_attr( $text ) { // phpcs:ignore
			return htmlspecialchars( (string) $text, ENT_QUOTES );
		}
	}

	if ( ! function_exists( 'esc_attr__' ) ) {
		function esc_attr__( $text, $domain = 'default' ) { // phpcs:ignore
			return esc_attr( $text );
		}
	}

	if ( ! function_exists( 'esc_textarea' ) ) {
		function esc_textarea( $text ) { // phpcs:ignore
			return htmlspecialchars( (string) $text, ENT_QUOTES );
		}
	}

	if ( ! function_exists( 'wp_strip_all_tags' ) ) {
		function wp_strip_all_tags( $text ) { // phpcs:ignore
			return trim( strip_tags( (string) $text ) );
		}
	}
}
