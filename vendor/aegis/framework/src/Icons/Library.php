<?php
/**
 * Registers Aegis icon sets with the WordPress Icon library.
 *
 * @package Aegis\Framework\Icons
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace Aegis\Framework\Icons;

use Aegis\Icons\Icon;
use Aegis\Icons\IconSets;
use Aegis\Icons\IconSupport;
use Aegis\Utilities\Str;
use WP_Icon_Collections_Registry;
use WP_Icons_Registry;
use function add_filter;
use function apply_filters;
use function basename;
use function defined;
use function explode;
use function filemtime;
use function function_exists;
use function get_option;
use function glob;
use function is_array;
use function is_file;
use function is_string;
use function rest_get_url_prefix;
use function str_contains;
use function wp_doing_ajax;
use function wp_doing_cron;
use function preg_match;
use function sprintf;
use function strtolower;
use function update_option;
use function __;

/**
 * Registers custom Aegis icon collections on WP_Icons_Registry.
 */
class Library {

	/**
	 * Registers Aegis icon collections and icons with WordPress.
	 *
	 * On an ordinary page view the icons are not registered up front. Each one is
	 * registered when an icon block that uses it renders, as registering about
	 * 300 icons on every request is slow and a page uses a few at most.
	 *
	 * @since 1.0.0
	 *
	 * @hook init 11
	 *
	 * @return void
	 */
	public function register(): void {
		$sets = $this->usable_sets();

		if ( $sets === null ) {
			return;
		}

		if ( $this->defer_registration() ) {
			add_filter( 'pre_render_block', [ $this, 'register_used_icon' ], 1, 2 );

			return;
		}

		$cache       = get_option( self::FILES_OPTION, [] );
		$cache       = is_array( $cache ) ? $cache : [];
		$cache_dirty = false;

		foreach ( $sets as $set => $dir ) {
			$files = $this->get_svg_files( $dir, $cache, $cache_dirty );

			if ( $files === [] ) {
				continue;
			}

			$icons = [];

			foreach ( $files as $file ) {
				$name = strtolower( basename( (string) $file, '.svg' ) );

				if ( $this->is_registrable( $set, $name ) ) {
					$icons[ $name ] = (string) $file;
				}
			}

			if ( $icons === [] ) {
				continue;
			}

			$this->register_collection( $set );

			foreach ( $icons as $name => $file ) {
				$this->register_icon( $set, $name, $file );
			}
		}

		if ( $cache_dirty ) {
			update_option( self::FILES_OPTION, $cache, false );
		}
	}

	/**
	 * Registers the icon of an icon block just before the block renders.
	 *
	 * @since 1.2.0
	 *
	 * @hook pre_render_block 1
	 *
	 * @param string|null $pre_render   Short-circuit value, passed through.
	 * @param array       $parsed_block The block about to render.
	 *
	 * @return string|null The unchanged short-circuit value.
	 */
	public function register_used_icon( $pre_render, array $parsed_block ) {
		if ( ( $parsed_block['blockName'] ?? '' ) !== 'core/icon' ) {
			return $pre_render;
		}

		$qualified = $parsed_block['attrs']['icon'] ?? '';

		if ( ! is_string( $qualified ) || ! str_contains( $qualified, '/' ) ) {
			return $pre_render;
		}

		[ $set, $name ] = explode( '/', $qualified, 2 );

		$sets = $this->usable_sets();
		$dir  = $sets[ strtolower( $set ) ] ?? null;
		$file = $dir === null ? '' : $dir . '/' . $name . '.svg';

		if ( $dir !== null && $this->is_registrable( strtolower( $set ), $name ) && is_file( $file ) ) {
			$this->register_collection( strtolower( $set ) );
			$this->register_icon( strtolower( $set ), $name, $file );
		}

		return $pre_render;
	}

	/**
	 * The icon sets that can be registered, keyed by lowercase slug, or null when icons are off.
	 *
	 * @return array<string, string>|null Icon directories by set slug.
	 */
	private function usable_sets(): ?array {
		if ( ! IconSupport::core_registry() ) {
			return null;
		}

		if ( ! function_exists( 'wp_register_icon_collection' ) || ! function_exists( 'wp_register_icon' ) ) {
			return null;
		}

		if ( ! IconFeatures::block_enabled() ) {
			return null;
		}

		$all = Icon::get_icon_sets();

		if ( ! is_array( $all ) ) {
			return null;
		}

		$sets = [];

		foreach ( $all as $set => $dir ) {
			$set = strtolower( (string) $set );

			if ( $set !== '' && is_string( $dir ) && $dir !== '' && preg_match( self::NAME_PATTERN, $set ) ) {
				$sets[ $set ] = $dir;
			}
		}

		return $sets;
	}

	/**
	 * Whether icons are registered one at a time, as blocks use them.
	 *
	 * @return bool True on an ordinary page view.
	 */
	private function defer_registration(): bool {
		$page_view = function_exists( 'is_admin' )
			&& ! is_admin()
			&& ! wp_doing_ajax()
			&& ! wp_doing_cron()
			&& ! defined( 'WP_CLI' )
			&& ! $this->is_rest_request();

		/**
		 * Filters whether Aegis icons are registered only when an icon block uses them.
		 *
		 * @since 1.2.0
		 *
		 * @param bool $defer True on an ordinary page view, false in the editor, admin, AJAX, REST and CLI.
		 */
		return (bool) apply_filters( 'aegis_defer_icon_registration', $page_view );
	}

	/**
	 * Whether this request is for the REST API.
	 *
	 * The REST_REQUEST constant is defined after init, so the address is checked.
	 *
	 * @return bool
	 */
	private function is_rest_request(): bool {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		return isset( $_GET['rest_route'] ) || str_contains( $uri, '/' . rest_get_url_prefix() . '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether an icon name may be registered in a set.
	 *
	 * @param string $set  Lowercase set slug.
	 * @param string $name Icon name.
	 *
	 * @return bool
	 */
	private function is_registrable( string $set, string $name ): bool {
		if ( $name === '' || ! preg_match( self::NAME_PATTERN, $name ) ) {
			return false;
		}

		return ! ( IconSets::is_wordpress( $set ) && IconSupport::is_core_icon( $name ) );
	}

	/**
	 * Registers an icon set as a collection, once.
	 *
	 * @param string $set Lowercase set slug.
	 *
	 * @return void
	 */
	private function register_collection( string $set ): void {
		if ( WP_Icon_Collections_Registry::get_instance()->is_registered( $set ) ) {
			return;
		}

		wp_register_icon_collection(
			$set,
			[
				'label'       => IconSets::label( $set ),
				'description' => sprintf(
					/* translators: %s: icon set label */
					__( 'Aegis %s icons.', 'aegis' ),
					IconSets::label( $set )
				),
			]
		);
	}

	/**
	 * Registers one icon, once.
	 *
	 * @param string $set  Lowercase set slug.
	 * @param string $name Icon name.
	 * @param string $file Absolute path of the SVG file.
	 *
	 * @return void
	 */
	private function register_icon( string $set, string $name, string $file ): void {
		$qualified = $set . '/' . $name;

		if ( WP_Icons_Registry::get_instance()->is_registered( $qualified ) ) {
			return;
		}

		wp_register_icon(
			$qualified,
			[
				'label'     => Str::title_case( $name ),
				'file_path' => $file,
			]
		);
	}

	/**
	 * Pattern for a set slug or an icon name.
	 */
	private const NAME_PATTERN = '/^[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?$/';

	/**
	 * Option caching each icon directory's SVG file names.
	 */
	private const FILES_OPTION = 'aegis_icon_files';

	/**
	 * SVG files in an icon directory.
	 *
	 * Listing thousands of icons on every request is slow on some hosts
	 * (open_basedir checks each match), so names are cached per directory
	 * and re-read when the directory's mtime changes, which adding,
	 * removing or renaming an icon does.
	 *
	 * @param string $dir   Icon directory.
	 * @param array  $cache Cached listings keyed by directory, updated in place.
	 * @param bool   $dirty Set to true when the cache changes.
	 *
	 * @return string[] Absolute file paths.
	 */
	private function get_svg_files( string $dir, array &$cache, bool &$dirty ): array {
		$mtime = @filemtime( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( $mtime === false ) {
			return [];
		}

		$entry = $cache[ $dir ] ?? null;

		if ( ! is_array( $entry ) || ( $entry['mtime'] ?? null ) !== $mtime || ! is_array( $entry['names'] ?? null ) ) {
			$files = glob( $dir . '/*.svg' );
			$names = [];

			foreach ( is_array( $files ) ? $files : [] as $file ) {
				$names[] = basename( (string) $file );
			}

			$entry         = [
				'mtime' => $mtime,
				'names' => $names,
			];
			$cache[ $dir ] = $entry;
			$dirty         = true;
		}

		$files = [];

		foreach ( $entry['names'] as $name ) {
			$files[] = $dir . '/' . $name;
		}

		return $files;
	}
}
