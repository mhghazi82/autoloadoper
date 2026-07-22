<?php
/**
 * Admin menu & assets.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper\Admin;

defined( 'ABSPATH' ) || exit;

use AutoLoadoper\Code_Scanner;
use AutoLoadoper\Options_Repository;

/**
 * Admin UI.
 */
class Admin {

	/**
	 * @var Admin|null
	 */
	private static $instance = null;

	/**
	 * @return Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Tools submenu.
	 */
	public function register_menu() {
		add_management_page(
			'AutoLoadoper',
			'AutoLoadoper',
			'manage_options',
			'autoloadoper',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Assets.
	 *
	 * @param string $hook Hook.
	 */
	public function enqueue( $hook ) {
		if ( 'tools_page_autoloadoper' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'autoloadoper-admin',
			ALO_URL . 'assets/admin/css/admin.css',
			array(),
			ALO_VERSION
		);

		wp_enqueue_script(
			'autoloadoper-admin',
			ALO_URL . 'assets/admin/js/admin.js',
			array( 'jquery' ),
			ALO_VERSION,
			true
		);

		$scanner = new Code_Scanner();

		wp_localize_script(
			'autoloadoper-admin',
			'ALO',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'alo_admin' ),
				'isRtl'   => is_rtl(),
				'scan'    => $scanner->public_state(),
				'i18n'    => array(
					'scanning'              => __( 'Scanning…', 'autoloadoper' ),
					'scanDone'              => __( 'Scan complete', 'autoloadoper' ),
					'scanStart'             => __( 'Start scan', 'autoloadoper' ),
					'scanResume'            => __( 'Continue scan', 'autoloadoper' ),
					'toggleOn'              => __( 'On', 'autoloadoper' ),
					'toggleOff'             => __( 'Off', 'autoloadoper' ),
					'confirmOff'            => __( 'Disable autoload for the selected item(s)?', 'autoloadoper' ),
					'confirmOn'             => __( 'Enable autoload for this option?', 'autoloadoper' ),
					'confirmRestore'        => __( 'Re-enable this option from history?', 'autoloadoper' ),
					'confirmHistoryDelete'  => __( 'Soft-delete this history entry?', 'autoloadoper' ),
					'confirmHistoryClear'   => __( 'Soft-delete all history entries?', 'autoloadoper' ),
					'confirmHistoryPurge'   => __( 'Permanently purge soft-deleted history?', 'autoloadoper' ),
					'restored'              => __( 'Re-enabled successfully.', 'autoloadoper' ),
					'restore'               => __( 'Re-enable', 'autoloadoper' ),
					'remove'                => __( 'Delete', 'autoloadoper' ),
					'error'                 => __( 'Something went wrong. Please try again.', 'autoloadoper' ),
					'loading'               => __( 'Loading…', 'autoloadoper' ),
					'noResults'             => __( 'No results found.', 'autoloadoper' ),
					'historyEmpty'          => __( 'No changes recorded yet.', 'autoloadoper' ),
					'coreWarn'              => __( 'Warning: this option belongs to WordPress core. Disabling may affect the site.', 'autoloadoper' ),
					'criticalWarn'          => __( 'Critical warning: this is a vital core option (e.g. siteurl / home / active_plugins). Disabling it can break the site.', 'autoloadoper' ),
					'criticalConsentPrompt' => __( 'If you understand the risk and consent, press OK, then type CONFIRM.', 'autoloadoper' ),
					'criticalTypePrompt'    => __( 'Type exactly: CONFIRM', 'autoloadoper' ),
					'criticalConsentFailed' => __( 'Consent not confirmed. No changes were made.', 'autoloadoper' ),
					'critical'              => __( 'Critical', 'autoloadoper' ),
					'bulk'                  => __( 'Bulk', 'autoloadoper' ),
					'bulkDone'              => __( 'Bulk operation finished.', 'autoloadoper' ),
					'bulkNeedsConsent'      => __( 'These critical items were skipped without CONFIRM:', 'autoloadoper' ),
					'exportDone'            => __( 'CSV export ready.', 'autoloadoper' ),
					'readyScan'             => __( 'Ready to scan', 'autoloadoper' ),
					'staleMap'              => __( 'Ownership map is stale; re-scan recommended.', 'autoloadoper' ),
					'applyTip'              => __( 'Apply filter', 'autoloadoper' ),
				),
			)
		);
	}

	/**
	 * Render page shell; data loaded via AJAX.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'autoloadoper' ) );
		}

		$repo    = new Options_Repository();
		$stats   = $repo->query(
			array(
				'autoload' => 'on',
				'limit'    => 1,
				'orderby'  => 'size',
			)
		);
		$scanner = new Code_Scanner();
		$scan    = $scanner->public_state();

		include ALO_PATH . 'includes/Admin/views/page.php';
	}
}
