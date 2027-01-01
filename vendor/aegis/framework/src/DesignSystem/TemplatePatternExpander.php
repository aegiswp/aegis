<?php
/**
 * Expands wp:pattern references in file templates for the front end and view requests.
 *
 * Editor requests are left to WordPress, which resolves the patterns itself. The
 * Site Editor previews need that resolved markup to draw anything.
 *
 * @package Aegis\Framework\DesignSystem
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace Aegis\Framework\DesignSystem;

use Aegis\Utilities\Pattern;
use WP_Block_Patterns_Registry;
use WP_Block_Template;
use WP_REST_Request;
use WP_REST_Response;
use function did_action;
use function preg_match;

/**
 * Resolves wp:pattern placeholders in template content to registered pattern markup.
 */
final class TemplatePatternExpander {

	private const MAX_DEPTH = 6;

	/**
	 * Whether the current REST request uses the edit context.
	 *
	 * @var bool
	 */
	private bool $is_rest_edit_context = false;

	/**
	 * Remember whether the dispatched REST request uses the edit context.
	 *
	 * @param mixed           $result  Response to serve.
	 * @param mixed           $server  Server instance.
	 * @param WP_REST_Request $request Request used.
	 *
	 * @hook rest_pre_dispatch
	 *
	 * @return mixed
	 */
	public function capture_rest_edit_context( $result, $server, WP_REST_Request $request ) {
		$this->is_rest_edit_context = $request->get_param( 'context' ) === 'edit';

		return $result;
	}

	/**
	 * Reset the edit-context flag after a REST request is dispatched.
	 *
	 * @param mixed $response Response.
	 *
	 * @hook rest_post_dispatch
	 *
	 * @return mixed
	 */
	public function reset_rest_edit_context( $response ) {
		$this->is_rest_edit_context = false;

		return $response;
	}

	/**
	 * Expand wp:pattern placeholders in file templates for view context.
	 *
	 * @param WP_Block_Template|null $template      Template object.
	 * @param string                 $id            Template ID.
	 * @param string                 $template_type Template type.
	 *
	 * @hook get_block_file_template 20
	 *
	 * @return WP_Block_Template|null
	 */
	public function expand_file_template( $template, string $id, string $template_type ) {
		if ( ! $template instanceof WP_Block_Template || empty( $template->content ) ) {
			return $template;
		}

		if ( ! in_array( $template_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
			return $template;
		}

		if ( ! did_action( 'init' ) || $this->is_rest_edit_context ) {
			return $template;
		}

		$original = (string) $template->content;
		$expanded = self::expand_pattern_content( $original );

		if ( $expanded !== $original ) {
			$template->content = $expanded;
		}

		return $template;
	}

	/**
	 * Expand patterns in view-context template REST responses.
	 *
	 * @param WP_REST_Response|\WP_Error $response Response.
	 * @param array                      $handler  Route handler.
	 * @param WP_REST_Request            $request  Current request.
	 *
	 * @hook rest_request_after_callbacks 99
	 *
	 * @return mixed
	 */
	public function handle_rest_after_callbacks( $response, array $handler, WP_REST_Request $request ) {
		if ( ! $response instanceof WP_REST_Response || $request->get_method() !== 'GET' ) {
			return $response;
		}

		if ( ! did_action( 'init' ) ) {
			return $response;
		}

		if ( $request->get_param( 'context' ) === 'view' ) {
			return $this->expand_pattern_templates_in_response( $response );
		}

		return $response;
	}

	/**
	 * Expand wp:pattern placeholders in a view-context template response.
	 *
	 * @param WP_REST_Response $response Response.
	 */
	private function expand_pattern_templates_in_response( WP_REST_Response $response ): WP_REST_Response {
		$data = $response->get_data();
		if ( ! is_array( $data ) || empty( $data['content']['raw'] ) ) {
			return $response;
		}

		$original = (string) $data['content']['raw'];
		$expanded = self::expand_pattern_content( $original );

		if ( $expanded === $original ) {
			return $response;
		}

		$data['content']['raw']      = $expanded;
		$data['content']['block']    = $expanded;
		$data['content']['rendered'] = '';
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Recursively replace wp:pattern placeholders with registered pattern markup.
	 *
	 * @param string   $content   Block markup.
	 * @param int      $depth     Current recursion depth.
	 * @param int|null $max_depth Maximum recursion depth.
	 */
	public static function expand_pattern_content( string $content, int $depth = 0, ?int $max_depth = null ): string {
		$limit = $max_depth ?? self::MAX_DEPTH;

		if ( $depth >= $limit || ! preg_match( '/<!-- wp:pattern /', $content ) ) {
			return $content;
		}

		$registry = WP_Block_Patterns_Registry::get_instance();

		return Pattern::replace_references(
			$content,
			static function ( string $slug, bool $has_extra_attrs, string $match ) use ( $registry, $depth, $limit ): string {
				// Only slug-only references expand. `preview` and other attributes are
				// read by nothing in Aegis; blocks that carry them are left as placeholders.
				if ( $has_extra_attrs ) {
					return $match;
				}

				$pattern = $registry->get_registered( $slug );
				if ( ! $pattern || empty( $pattern['content'] ) ) {
					return $match;
				}

				return self::expand_pattern_content( (string) $pattern['content'], $depth + 1, $limit );
			}
		);
	}
}
