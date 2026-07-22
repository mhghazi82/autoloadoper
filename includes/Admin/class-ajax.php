<?php
/**
 * Admin AJAX endpoints.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper\Admin;

defined( 'ABSPATH' ) || exit;

use AutoLoadoper\Code_Scanner;
use AutoLoadoper\History;
use AutoLoadoper\Insights;
use AutoLoadoper\Options_Repository;
use AutoLoadoper\Ownership_Detector;

/**
 * AJAX handlers — always return JSON, never fatal to the browser.
 */
class Ajax {

	/**
	 * @var Ajax|null
	 */
	private static $instance = null;

	/**
	 * @return Ajax
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register actions.
	 */
	public function init() {
		$actions = array(
			'alo_list_options'      => 'handle_list_options',
			'alo_toggle_autoload'   => 'handle_toggle_autoload',
			'alo_bulk_autoload'     => 'handle_bulk_autoload',
			'alo_history_list'      => 'handle_history_list',
			'alo_history_restore'   => 'handle_history_restore',
			'alo_history_delete'    => 'handle_history_delete',
			'alo_history_clear'     => 'handle_history_clear',
			'alo_history_purge'     => 'handle_history_purge',
			'alo_insights'          => 'handle_insights',
			'alo_export_csv'        => 'handle_export_csv',
			'alo_scan_start'        => 'handle_scan_start',
			'alo_scan_chunk'        => 'handle_scan_chunk',
			'alo_scan_status'       => 'handle_scan_status',
		);

		foreach ( $actions as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( $this, $method ) );
		}

		add_action( 'admin_init', array( $this, 'register_fatal_guard' ) );
	}

	/**
	 * Convert fatal errors during AutoLoadoper AJAX into JSON.
	 */
	public function register_fatal_guard() {
		if ( ! wp_doing_ajax() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( 0 !== strpos( $action, 'alo_' ) ) {
			return;
		}

		register_shutdown_function(
			static function () {
				$err = error_get_last();
				if ( ! $err ) {
					return;
				}
				$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );
				if ( ! in_array( $err['type'], $fatal_types, true ) ) {
					return;
				}
				if ( headers_sent() ) {
					return;
				}
				status_header( 200 );
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				echo wp_json_encode(
					array(
						'success' => false,
						'data'    => array(
							'message' => 'Scan interrupted. Retrying is safe.',
							'detail'  => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? $err['message'] : '',
						),
					)
				);
			}
		);
	}

	/**
	 * Capability + nonce (soft fail → JSON).
	 *
	 * @return bool
	 */
	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Unauthorized.', 'autoloadoper' ) ),
				403
			);
			return false;
		}

		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'alo_admin' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Session expired. Please refresh the page.', 'autoloadoper' ) ),
				403
			);
			return false;
		}

		return true;
	}

	/**
	 * Run handler safely.
	 *
	 * @param callable $callback Callback.
	 */
	private function safe( $callback ) {
		if ( ! $this->guard() ) {
			return;
		}

		try {
			call_user_func( $callback );
		} catch ( \Throwable $e ) {
			wp_send_json_error(
				array(
					'message' => __( 'Internal error. Details may appear when WP_DEBUG is on.', 'autoloadoper' ),
					'detail'  => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? $e->getMessage() : '',
				),
				500
			);
		}
	}

	/**
	 * List options with ownership.
	 */
	public function handle_list_options() {
		$this->safe(
			function () {
				$args = array(
					'autoload'  => isset( $_POST['autoload'] ) ? sanitize_key( wp_unslash( $_POST['autoload'] ) ) : 'on',
					'search'    => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
					'min_bytes' => isset( $_POST['min_bytes'] ) ? absint( $_POST['min_bytes'] ) : 0,
					'orderby'   => isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'size',
					'order'     => isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : 'DESC',
					'limit'     => isset( $_POST['limit'] ) ? min( 500, absint( $_POST['limit'] ) ) : 100,
					'offset'    => isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0,
				);

				if ( ! in_array( $args['autoload'], array( 'all', 'on', 'off' ), true ) ) {
					$args['autoload'] = 'on';
				}
				if ( ! in_array( $args['orderby'], array( 'name', 'size', 'autoload' ), true ) ) {
					$args['orderby'] = 'size';
				}

				$repo   = new Options_Repository();
				$result = $repo->query( $args );

				$detector = new Ownership_Detector();
				$items    = $detector->enrich_many( $result['items'] );

				foreach ( $items as &$item ) {
					$name               = isset( $item['option_name'] ) ? $item['option_name'] : '';
					$item['is_critical'] = History::is_critical( $name );
					$item['is_core']     = ! empty( $item['ownership']['owner_type'] ) && 'core' === $item['ownership']['owner_type'];
				}
				unset( $item );

				$owner_filter = isset( $_POST['owner_filter'] ) ? sanitize_key( wp_unslash( $_POST['owner_filter'] ) ) : 'all';
				if ( 'all' !== $owner_filter ) {
					$items = array_values(
						array_filter(
							$items,
							function ( $row ) use ( $owner_filter ) {
								$status = isset( $row['ownership']['status'] ) ? $row['ownership']['status'] : '';
								$type   = isset( $row['ownership']['owner_type'] ) ? $row['ownership']['owner_type'] : '';
								switch ( $owner_filter ) {
									case 'unknown':
										return 'unknown' === $type || in_array( $status, array( 'not_found', 'missing' ), true );
									case 'inactive':
										return 'inactive' === $status;
									case 'active':
										return 'active' === $status;
									case 'core':
										return 'core' === $type;
									default:
										return true;
								}
							}
						)
					);
				}

				wp_send_json_success(
					array(
						'items'                => $items,
						'total'                => $result['total'],
						'total_autoload_bytes' => $result['total_autoload_bytes'],
						'total_autoload_human' => size_format( (int) $result['total_autoload_bytes'], 2 ),
						'returned'             => count( $items ),
					)
				);
			}
		);
	}

	/**
	 * Toggle autoload.
	 */
	public function handle_toggle_autoload() {
		$this->safe(
			function () {
				$raw         = isset( $_POST['option_name'] ) ? wp_unslash( $_POST['option_name'] ) : '';
				$option_name = Options_Repository::sanitize_option_name( $raw );
				$enabled     = isset( $_POST['enabled'] ) ? (bool) absint( $_POST['enabled'] ) : false;
				$confirm     = ! empty( $_POST['confirm_critical'] );

				$repo   = new Options_Repository();
				$result = $repo->set_autoload(
					$option_name,
					$enabled,
					array( 'confirm_critical' => $confirm )
				);

				if ( empty( $result['success'] ) ) {
					wp_send_json_error( $result );
				}

				wp_send_json_success(
					array(
						'message'     => $result['message'],
						'autoload'    => $result['autoload'],
						'autoload_on' => Options_Repository::is_autoload_on( $result['autoload'] ),
						'option_name' => $option_name,
						'is_critical' => ! empty( $result['is_critical'] ),
						'is_core'     => ! empty( $result['is_core'] ),
					)
				);
			}
		);
	}

	/**
	 * Bulk enable/disable autoload.
	 */
	public function handle_bulk_autoload() {
		$this->safe(
			function () {
				$raw_names = isset( $_POST['option_names'] ) ? wp_unslash( $_POST['option_names'] ) : array();
				if ( is_string( $raw_names ) ) {
					$decoded = json_decode( $raw_names, true );
					$raw_names = is_array( $decoded ) ? $decoded : preg_split( '/[\s,]+/', $raw_names );
				}
				if ( ! is_array( $raw_names ) ) {
					$raw_names = array();
				}

				$enabled = isset( $_POST['enabled'] ) ? (bool) absint( $_POST['enabled'] ) : false;
				$confirm = ! empty( $_POST['confirm_critical'] );

				$repo   = new Options_Repository();
				$result = $repo->set_autoload_bulk(
					$raw_names,
					$enabled,
					array( 'confirm_critical' => $confirm )
				);

				wp_send_json_success( $result );
			}
		);
	}

	/**
	 * History list.
	 */
	public function handle_history_list() {
		$this->safe(
			function () {
				$limit = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 100;
				wp_send_json_success(
					array(
						'items' => History::list_for_ui( $limit ),
					)
				);
			}
		);
	}

	/**
	 * Restore (re-enable) from history entry.
	 */
	public function handle_history_restore() {
		$this->safe(
			function () {
				$id    = isset( $_POST['history_id'] ) ? sanitize_text_field( wp_unslash( $_POST['history_id'] ) ) : '';
				$entry = History::get( $id );

				if ( ! $entry || empty( $entry['option_name'] ) ) {
					wp_send_json_error( array( 'message' => __( 'History entry not found.', 'autoloadoper' ) ) );
				}

				$repo   = new Options_Repository();
				$result = $repo->set_autoload(
					$entry['option_name'],
					true,
					array(
						'confirm_critical' => true,
						'bulk'             => false,
					)
				);

				if ( empty( $result['success'] ) ) {
					wp_send_json_error( $result );
				}

				wp_send_json_success(
					array(
						'message'     => __( 'Autoload re-enabled from history.', 'autoloadoper' ),
						'option_name' => $entry['option_name'],
						'autoload'    => $result['autoload'],
					)
				);
			}
		);
	}

	/**
	 * Soft-delete one history row.
	 */
	public function handle_history_delete() {
		$this->safe(
			function () {
				$id = isset( $_POST['history_id'] ) ? sanitize_text_field( wp_unslash( $_POST['history_id'] ) ) : '';
				if ( ! History::soft_delete( $id ) ) {
					wp_send_json_error( array( 'message' => __( 'History entry not found.', 'autoloadoper' ) ) );
				}
				wp_send_json_success( array( 'message' => __( 'History entry deleted.', 'autoloadoper' ) ) );
			}
		);
	}

	/**
	 * Soft-clear all history.
	 */
	public function handle_history_clear() {
		$this->safe(
			function () {
				$count = History::soft_clear_all();
				wp_send_json_success(
					array(
						'message' => sprintf(
							/* translators: %d: count */
							__( '%d history entries cleared.', 'autoloadoper' ),
							$count
						),
						'count'   => $count,
					)
				);
			}
		);
	}

	/**
	 * Purge soft-deleted history permanently.
	 */
	public function handle_history_purge() {
		$this->safe(
			function () {
				$count = History::purge_deleted();
				wp_send_json_success(
					array(
						'message' => sprintf(
							/* translators: %d: count */
							__( '%d deleted entries purged permanently.', 'autoloadoper' ),
							$count
						),
						'count'   => $count,
					)
				);
			}
		);
	}

	/**
	 * Smart insights.
	 */
	public function handle_insights() {
		$this->safe(
			function () {
				wp_send_json_success( array( 'items' => Insights::get() ) );
			}
		);
	}

	/**
	 * Export current filtered list as CSV rows (client builds file).
	 */
	public function handle_export_csv() {
		$this->safe(
			function () {
				$args = array(
					'autoload'  => isset( $_POST['autoload'] ) ? sanitize_key( wp_unslash( $_POST['autoload'] ) ) : 'on',
					'search'    => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
					'min_bytes' => isset( $_POST['min_bytes'] ) ? absint( $_POST['min_bytes'] ) : 0,
					'orderby'   => isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'size',
					'order'     => 'DESC',
					'limit'     => 500,
					'offset'    => 0,
				);
				if ( ! in_array( $args['autoload'], array( 'all', 'on', 'off' ), true ) ) {
					$args['autoload'] = 'on';
				}

				$repo     = new Options_Repository();
				$result   = $repo->query( $args );
				$detector = new Ownership_Detector();
				$items    = $detector->enrich_many( $result['items'] );

				$owner_filter = isset( $_POST['owner_filter'] ) ? sanitize_key( wp_unslash( $_POST['owner_filter'] ) ) : 'all';
				if ( 'all' !== $owner_filter ) {
					$items = array_values(
						array_filter(
							$items,
							function ( $row ) use ( $owner_filter ) {
								$status = isset( $row['ownership']['status'] ) ? $row['ownership']['status'] : '';
								$type   = isset( $row['ownership']['owner_type'] ) ? $row['ownership']['owner_type'] : '';
								switch ( $owner_filter ) {
									case 'unknown':
										return 'unknown' === $type || in_array( $status, array( 'not_found', 'missing' ), true );
									case 'inactive':
										return 'inactive' === $status;
									case 'active':
										return 'active' === $status;
									case 'core':
										return 'core' === $type;
									default:
										return true;
								}
							}
						)
					);
				}

				$rows   = array();
				$rows[] = array( 'option_name', 'size_bytes', 'autoload', 'owner', 'status', 'confidence', 'method' );
				foreach ( $items as $item ) {
					$own    = isset( $item['ownership'] ) ? $item['ownership'] : array();
					$rows[] = array(
						isset( $item['option_name'] ) ? $item['option_name'] : '',
						isset( $item['size_bytes'] ) ? (string) (int) $item['size_bytes'] : '0',
						! empty( $item['autoload_on'] ) ? 'on' : 'off',
						isset( $own['display_name'] ) ? $own['display_name'] : '',
						isset( $own['status'] ) ? $own['status'] : '',
						isset( $own['confidence'] ) ? $own['confidence'] : '',
						isset( $own['method'] ) ? $own['method'] : '',
					);
				}

				wp_send_json_success(
					array(
						'filename' => 'autoloadoper-export-' . gmdate( 'Ymd-His' ) . '.csv',
						'rows'     => $rows,
					)
				);
			}
		);
	}

	/**
	 * Start code scan.
	 */
	public function handle_scan_start() {
		$this->safe(
			function () {
				$force   = ! empty( $_POST['force'] );
				$scanner = new Code_Scanner();
				$state   = $scanner->start( (bool) $force );
				wp_send_json_success( $state );
			}
		);
	}

	/**
	 * Process one scan chunk.
	 */
	public function handle_scan_chunk() {
		$this->safe(
			function () {
				$scanner = new Code_Scanner();
				$result  = $scanner->process_chunk();
				wp_send_json_success( $result );
			}
		);
	}

	/**
	 * Scan status only.
	 */
	public function handle_scan_status() {
		$this->safe(
			function () {
				$scanner = new Code_Scanner();
				wp_send_json_success( $scanner->public_state() );
			}
		);
	}
}
