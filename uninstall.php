<?php
/**
 * Uninstall cleanup.
 *
 * @package AutoLoadoper
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'alo_ownership_map' );
delete_option( 'alo_scan_state' );
delete_option( 'alo_scan_version' );
delete_option( 'alo_change_history' );
delete_transient( 'alo_scan_lock' );

$upload = wp_upload_dir();
if ( empty( $upload['error'] ) ) {
	$dir = trailingslashit( $upload['basedir'] ) . 'autoloadoper';
	if ( is_dir( $dir ) ) {
		foreach ( array( 'scan-queue.json', 'scan-map.json', 'index.php', '.htaccess' ) as $file ) {
			$path = $dir . '/' . $file;
			if ( file_exists( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
