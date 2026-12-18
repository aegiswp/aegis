<?php
/**
 * Companion Plugin Installer
 *
 * Installs Aegis Dash from its latest GitHub release. WordPress.org does not
 * allow this in a theme, so the WordPress.org package leaves this file out.
 *
 * @package Aegis
 * @since   1.2.0
 */

declare( strict_types=1 );

namespace Aegis\Admin;

use function __;
use function add_action;
use function add_query_arg;
use function check_admin_referer;
use function current_user_can;
use function esc_html__;
use function esc_html_e;
use function esc_url;
use function is_wp_error;
use function self_admin_url;
use function wp_die;
use function wp_nonce_url;

/**
 * Handles the one-click GitHub install offered by the companion notice.
 *
 * @since 1.2.0
 */
class CompanionGitHubInstaller {

	/**
	 * GitHub releases page, offered as the manual download fallback.
	 *
	 * @var string
	 */
	public const RELEASES_URL = 'https://github.com/aegiswp/aegis-dash/releases';

	/**
	 * Package URL of the latest release asset; GitHub redirects it to the newest tag.
	 *
	 * @var string
	 */
	public const PACKAGE_URL = 'https://github.com/aegiswp/aegis-dash/releases/latest/download/aegis-dash.zip';

	/**
	 * Custom update.php action that installs the plugin from {@see self::PACKAGE_URL}.
	 *
	 * @var string
	 */
	public const INSTALL_ACTION = 'aegis-install-companion';

	/**
	 * Hooks the install action.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'update-custom_' . self::INSTALL_ACTION, array( $this, 'install' ) );
	}

	/**
	 * Nonce-protected URL that runs the install.
	 *
	 * @since 1.2.0
	 *
	 * @return string Empty string when the current user cannot install plugins.
	 */
	public function get_install_url(): string {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return '';
		}

		$url = add_query_arg(
			array(
				'action'                     => self::INSTALL_ACTION,
				CompanionNotice::WELCOME_ARG => '1',
			),
			self_admin_url( 'update.php' )
		);

		return wp_nonce_url( $url, 'install-plugin_' . Companion::PLUGIN_SLUG );
	}

	/**
	 * Install the companion plugin from the latest GitHub release zip.
	 *
	 * Runs on wp-admin/update.php?action=aegis-install-companion, mirroring core's
	 * install-plugin screen. On failure, links to the releases page for a manual
	 * download and upload.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function install(): void {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to install plugins on this site.', 'aegis' ) );
		}

		check_admin_referer( 'install-plugin_' . Companion::PLUGIN_SLUG );

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Globals read by admin-header.php.
		global $title, $parent_file, $submenu_file;
		$title        = __( 'Install Aegis Dash', 'aegis' );
		$parent_file  = 'plugins.php';
		$submenu_file = 'plugin-install.php';
		// phpcs:enable

		require_once ABSPATH . 'wp-admin/admin-header.php';

		$upgrader = new \Plugin_Upgrader(
			new \Plugin_Installer_Skin(
				array(
					'type'  => 'web',
					'title' => $title,
					'url'   => $this->get_install_url(),
				)
			)
		);

		$result = $upgrader->install( self::PACKAGE_URL );

		if ( ! $result || is_wp_error( $result ) ) {
			?>
			<div class="wrap">
				<p>
					<?php esc_html_e( 'Aegis Dash could not be installed automatically. Download aegis-dash.zip from the latest release and upload it under Plugins → Add New Plugin → Upload Plugin.', 'aegis' ); ?>
				</p>
				<p>
					<a href="<?php echo esc_url( self::RELEASES_URL ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Download from GitHub', 'aegis' ); ?>
					</a>
				</p>
			</div>
			<?php
		}

		require_once ABSPATH . 'wp-admin/admin-footer.php';
	}
}
