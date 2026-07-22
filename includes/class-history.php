<?php
/**
 * Change history for autoload toggles.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Stores disable/enable history so admins can review and restore.
 */
class History {

	const OPTION_KEY  = 'alo_change_history';
	const MAX_ENTRIES = 500;

	/**
	 * Critical core options that need explicit admin consent to disable.
	 *
	 * @return string[]
	 */
	public static function critical_options() {
		return array(
			'siteurl',
			'home',
			'active_plugins',
			'cron',
			'template',
			'stylesheet',
			'rewrite_rules',
			'WPLANG',
			'db_version',
			'wp_user_roles',
		);
	}

	/**
	 * @param string $option_name Option name.
	 * @return bool
	 */
	public static function is_critical( $option_name ) {
		return in_array( (string) $option_name, self::critical_options(), true );
	}

	/**
	 * Append a history entry.
	 *
	 * @param array $entry Entry data.
	 * @return array Saved entry (with id).
	 */
	public static function add( array $entry ) {
		$user = wp_get_current_user();

		$row = array(
			'id'                => uniqid( 'alo_', true ),
			'option_name'       => isset( $entry['option_name'] ) ? (string) $entry['option_name'] : '',
			'action'            => isset( $entry['action'] ) ? (string) $entry['action'] : '',
			'previous_autoload' => isset( $entry['previous_autoload'] ) ? (string) $entry['previous_autoload'] : '',
			'new_autoload'      => isset( $entry['new_autoload'] ) ? (string) $entry['new_autoload'] : '',
			'user_id'           => $user && $user->ID ? (int) $user->ID : 0,
			'user_login'        => $user && $user->user_login ? (string) $user->user_login : '',
			'is_core'           => ! empty( $entry['is_core'] ),
			'is_critical'       => ! empty( $entry['is_critical'] ),
			'bulk'              => ! empty( $entry['bulk'] ),
			'size_bytes'        => isset( $entry['size_bytes'] ) ? (int) $entry['size_bytes'] : 0,
			'time'              => time(),
			'deleted'           => false,
			'deleted_at'        => 0,
		);

		$history = self::all_raw();
		array_unshift( $history, $row );
		if ( count( $history ) > self::MAX_ENTRIES ) {
			$history = array_slice( $history, 0, self::MAX_ENTRIES );
		}

		update_option( self::OPTION_KEY, $history, false );
		return $row;
	}

	/**
	 * All rows including soft-deleted.
	 *
	 * @return array
	 */
	public static function all_raw() {
		$history = get_option( self::OPTION_KEY, array() );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * Active (non-deleted) history.
	 *
	 * @return array
	 */
	public static function all() {
		return array_values(
			array_filter(
				self::all_raw(),
				static function ( $row ) {
					return empty( $row['deleted'] );
				}
			)
		);
	}

	/**
	 * Get one entry by id (including soft-deleted).
	 *
	 * @param string $id Entry id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$id = (string) $id;
		foreach ( self::all_raw() as $row ) {
			if ( isset( $row['id'] ) && (string) $row['id'] === $id ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Soft-delete one entry.
	 *
	 * @param string $id Entry id.
	 * @return bool
	 */
	public static function soft_delete( $id ) {
		$id      = (string) $id;
		$history = self::all_raw();
		$changed = false;

		foreach ( $history as &$row ) {
			if ( isset( $row['id'] ) && (string) $row['id'] === $id ) {
				$row['deleted']    = true;
				$row['deleted_at'] = time();
				$changed           = true;
				break;
			}
		}
		unset( $row );

		if ( $changed ) {
			update_option( self::OPTION_KEY, $history, false );
		}
		return $changed;
	}

	/**
	 * Permanently remove soft-deleted rows.
	 *
	 * @return int Removed count.
	 */
	public static function purge_deleted() {
		$before  = self::all_raw();
		$history = array_values(
			array_filter(
				$before,
				static function ( $row ) {
					return empty( $row['deleted'] );
				}
			)
		);
		update_option( self::OPTION_KEY, $history, false );
		return count( $before ) - count( $history );
	}

	/**
	 * Soft-delete all active history rows.
	 *
	 * @return int Count marked.
	 */
	public static function soft_clear_all() {
		$history = self::all_raw();
		$count   = 0;
		$now     = time();

		foreach ( $history as &$row ) {
			if ( empty( $row['deleted'] ) ) {
				$row['deleted']    = true;
				$row['deleted_at'] = $now;
				$count++;
			}
		}
		unset( $row );

		update_option( self::OPTION_KEY, $history, false );
		return $count;
	}

	/**
	 * Public list for UI.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function list_for_ui( $limit = 100 ) {
		$limit = max( 1, min( 300, (int) $limit ) );
		$out   = array();

		foreach ( array_slice( self::all(), 0, $limit ) as $row ) {
			$action = isset( $row['action'] ) ? $row['action'] : '';
			$time   = isset( $row['time'] ) ? (int) $row['time'] : 0;

			$out[] = array(
				'id'                => isset( $row['id'] ) ? $row['id'] : '',
				'option_name'       => isset( $row['option_name'] ) ? $row['option_name'] : '',
				'action'            => $action,
				'action_label'      => ( 'on' === $action )
					? __( 'Enabled', 'autoloadoper' )
					: __( 'Disabled', 'autoloadoper' ),
				'previous_autoload' => isset( $row['previous_autoload'] ) ? $row['previous_autoload'] : '',
				'new_autoload'      => isset( $row['new_autoload'] ) ? $row['new_autoload'] : '',
				'user_login'        => isset( $row['user_login'] ) ? $row['user_login'] : '',
				'is_core'           => ! empty( $row['is_core'] ),
				'is_critical'       => ! empty( $row['is_critical'] ),
				'bulk'              => ! empty( $row['bulk'] ),
				'size_bytes'        => isset( $row['size_bytes'] ) ? (int) $row['size_bytes'] : 0,
				'size_human'        => size_format( isset( $row['size_bytes'] ) ? (int) $row['size_bytes'] : 0, 2 ),
				'time'              => $time,
				'time_human'        => $time ? wp_date( 'Y/m/d H:i', $time ) : '—',
				'can_restore'       => ( 'off' === $action ),
			);
		}

		return $out;
	}
}
