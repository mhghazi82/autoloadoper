<?php
/**
 * Main plugin bootstrap.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin singleton.
 */
class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Init hooks.
	 */
	public function init() {
		if ( is_admin() ) {
			Admin\Admin::instance()->init();
			Admin\Ajax::instance()->init();
		}

		add_action( 'alo_cleanup_scan_lock', array( $this, 'cleanup_scan_lock' ) );
		add_action( 'activated_plugin', array( $this, 'invalidate_scan_cache' ) );
		add_action( 'deactivated_plugin', array( $this, 'invalidate_scan_cache' ) );
		add_action( 'deleted_plugin', array( $this, 'invalidate_scan_cache' ) );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 10, 2 );
	}

	/**
	 * Clear stale scan lock.
	 */
	public function cleanup_scan_lock() {
		delete_transient( 'alo_scan_lock' );
	}

	/**
	 * Mark ownership map as stale when plugins change.
	 */
	public function invalidate_scan_cache() {
		$state = get_option( 'alo_scan_state', array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$state['stale']     = true;
		$state['stale_at']  = time();
		update_option( 'alo_scan_state', $state, false );
	}

	/**
	 * Invalidate after plugin updates/installs.
	 *
	 * @param mixed $upgrader Upgrader.
	 * @param array $options  Options.
	 */
	public function on_upgrader_complete( $upgrader, $options ) {
		if ( empty( $options['type'] ) || 'plugin' !== $options['type'] ) {
			return;
		}
		$this->invalidate_scan_cache();
	}
}
