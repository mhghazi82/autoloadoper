<?php
/**
 * Activate / deactivate hooks.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
class Installer {

	/**
	 * On activate.
	 */
	public static function activate() {
		add_option( 'alo_ownership_map', array(), '', 'no' );
		add_option( 'alo_scan_state', array(), '', 'no' );
		add_option( 'alo_scan_version', ALO_VERSION, '', 'no' );
		add_option( 'alo_change_history', array(), '', 'no' );

		if ( ! wp_next_scheduled( 'alo_cleanup_scan_lock' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'alo_cleanup_scan_lock' );
		}
	}

	/**
	 * On deactivate.
	 */
	public static function deactivate() {
		$timestamp = wp_next_scheduled( 'alo_cleanup_scan_lock' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'alo_cleanup_scan_lock' );
		}
		delete_transient( 'alo_scan_lock' );
	}
}
