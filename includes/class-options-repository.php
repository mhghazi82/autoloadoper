<?php
/**
 * Options repository (read / toggle).
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Database access for wp_options.
 */
class Options_Repository {

	/**
	 * Sanitize an option name for lookup/update.
	 *
	 * @param mixed $name Raw name.
	 * @return string
	 */
	public static function sanitize_option_name( $name ) {
		$name = is_string( $name ) ? $name : '';
		$name = trim( $name );
		// Keep characters valid in WP option names; do not use sanitize_text_field (encodes entities).
		$name = preg_replace( '/[^A-Za-z0-9_\-:.\{\}\/]/', '', $name );
		if ( ! is_string( $name ) ) {
			return '';
		}
		return substr( $name, 0, 191 );
	}

	/**
	 * Autoload values considered "on".
	 *
	 * @return string[]
	 */
	public static function autoload_on_values() {
		return array( 'yes', 'on', 'auto', 'auto-on' );
	}

	/**
	 * Whether an autoload flag is enabled.
	 *
	 * @param string $autoload Autoload column value.
	 * @return bool
	 */
	public static function is_autoload_on( $autoload ) {
		return in_array( strtolower( (string) $autoload ), self::autoload_on_values(), true );
	}

	/**
	 * Fetch options with size, optionally filtered.
	 *
	 * @param array $args {
	 *     @type string $autoload   all|on|off
	 *     @type string $search     Search in option_name.
	 *     @type int    $min_bytes  Minimum size.
	 *     @type string $orderby    name|size|autoload
	 *     @type string $order      ASC|DESC
	 *     @type int    $limit      Max rows (0 = all).
	 *     @type int    $offset     Offset.
	 * }
	 * @return array{items: array, total: int, total_autoload_bytes: int}
	 */
	public function query( array $args = array() ) {
		try {
			return $this->query_internal( $args );
		} catch ( \Throwable $e ) {
			return array(
				'items'                => array(),
				'total'                => 0,
				'total_autoload_bytes' => 0,
			);
		}
	}

	/**
	 * Internal query implementation.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	private function query_internal( array $args ) {
		global $wpdb;

		$defaults = array(
			'autoload'  => 'all',
			'search'    => '',
			'min_bytes' => 0,
			'orderby'   => 'size',
			'order'     => 'DESC',
			'limit'     => 0,
			'offset'    => 0,
		);
		$args     = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( 'on' === $args['autoload'] ) {
			$placeholders = implode( ',', array_fill( 0, count( self::autoload_on_values() ), '%s' ) );
			$where[]      = "autoload IN ($placeholders)";
			$params       = array_merge( $params, self::autoload_on_values() );
		} elseif ( 'off' === $args['autoload'] ) {
			$placeholders = implode( ',', array_fill( 0, count( self::autoload_on_values() ), '%s' ) );
			$where[]      = "autoload NOT IN ($placeholders)";
			$params       = array_merge( $params, self::autoload_on_values() );
		}

		$search = trim( (string) $args['search'] );
		if ( '' !== $search ) {
			$where[]  = 'option_name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$min_bytes = max( 0, (int) $args['min_bytes'] );
		if ( $min_bytes > 0 ) {
			$where[]  = 'LENGTH(option_value) >= %d';
			$params[] = $min_bytes;
		}

		$where_sql = implode( ' AND ', $where );

		$orderby_map = array(
			'name'     => 'option_name',
			'size'     => 'size_bytes',
			'autoload' => 'autoload',
		);
		$orderby     = isset( $orderby_map[ $args['orderby'] ] ) ? $orderby_map[ $args['orderby'] ] : 'size_bytes';
		$order       = ( 'ASC' === strtoupper( $args['order'] ) ) ? 'ASC' : 'DESC';

		$count_sql = "SELECT COUNT(*) FROM {$wpdb->options} WHERE {$where_sql}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$sum_sql = "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE autoload IN (" .
			implode( ',', array_fill( 0, count( self::autoload_on_values() ), '%s' ) ) . ')';
		$total_autoload_bytes = (int) $wpdb->get_var(
			$wpdb->prepare( $sum_sql, self::autoload_on_values() )
		);

		$sql = "SELECT option_id, option_name, autoload, LENGTH(option_value) AS size_bytes
			FROM {$wpdb->options}
			WHERE {$where_sql}
			ORDER BY {$orderby} {$order}";

		$limit  = (int) $args['limit'];
		$offset = max( 0, (int) $args['offset'] );
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = $limit;
			$params[] = $offset;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}

		$items = array();
		foreach ( $rows as $row ) {
			$autoload = isset( $row['autoload'] ) ? (string) $row['autoload'] : 'no';
			$items[]  = array(
				'option_id'   => (int) $row['option_id'],
				'option_name' => (string) $row['option_name'],
				'autoload'    => $autoload,
				'autoload_on' => self::is_autoload_on( $autoload ),
				'size_bytes'  => (int) $row['size_bytes'],
				'size_human'  => size_format( (int) $row['size_bytes'], 2 ),
			);
		}

		return array(
			'items'                => $items,
			'total'                => $total,
			'total_autoload_bytes' => $total_autoload_bytes,
		);
	}

	/**
	 * Set autoload for an option safely.
	 *
	 * @param string $option_name      Option name.
	 * @param bool   $enabled          Enable autoload.
	 * @param array  $context {
	 *     @type bool $confirm_critical Explicit consent for critical core options.
	 *     @type bool $bulk             Part of a bulk operation.
	 *     @type bool $skip_history     Skip history logging.
	 * }
	 * @return array{success:bool, message:string, autoload:string, needs_critical_consent?:bool, is_critical?:bool, is_core?:bool}
	 */
	public function set_autoload( $option_name, $enabled, array $context = array() ) {
		global $wpdb;

		$option_name = self::sanitize_option_name( $option_name );
		if ( '' === $option_name ) {
			return array(
				'success'  => false,
				'message'  => __( 'Invalid option name.', 'autoloadoper' ),
				'autoload' => '',
			);
		}

		$confirm_critical = ! empty( $context['confirm_critical'] );
		$bulk             = ! empty( $context['bulk'] );
		$skip_history     = ! empty( $context['skip_history'] );
		$is_core          = Core_Options::is_core( $option_name );
		$is_critical      = History::is_critical( $option_name );

		// Critical options require explicit admin consent when disabling.
		if ( $is_critical && ! $enabled && ! $confirm_critical ) {
			return array(
				'success'                => false,
				'message'                => __( 'This is a critical core option. Explicit admin consent is required to disable autoload.', 'autoloadoper' ),
				'autoload'               => '',
				'needs_critical_consent' => true,
				'is_critical'            => true,
				'is_core'                => true,
			);
		}

		$previous = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_name
			)
		);
		if ( null === $previous ) {
			return array(
				'success'  => false,
				'message'  => __( 'Option not found.', 'autoloadoper' ),
				'autoload' => '',
			);
		}

		$size_bytes = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT LENGTH(option_value) FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_name
			)
		);

		$new_value = $enabled ? 'yes' : 'no';

		// Already in desired state.
		if ( self::is_autoload_on( (string) $previous ) === (bool) $enabled ) {
			return array(
				'success'     => true,
				'message'     => __( 'Autoload was already in this state.', 'autoloadoper' ),
				'autoload'    => (string) $previous,
				'unchanged'   => true,
				'is_critical' => $is_critical,
				'is_core'     => $is_core,
			);
		}

		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( $option_name, $new_value );
		} else {
			$updated = $wpdb->update(
				$wpdb->options,
				array( 'autoload' => $new_value ),
				array( 'option_name' => $option_name ),
				array( '%s' ),
				array( '%s' )
			);
			if ( false === $updated ) {
				return array(
					'success'  => false,
					'message'  => __( 'Database error while updating.', 'autoloadoper' ),
					'autoload' => '',
				);
			}
		}

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $option_name, 'options' );

		$current = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_name
			)
		);

		$is_on = self::is_autoload_on( (string) $current );
		if ( (bool) $enabled !== $is_on ) {
			return array(
				'success'  => false,
				'message'  => __( 'Failed to update autoload.', 'autoloadoper' ),
				'autoload' => (string) $current,
			);
		}

		if ( ! $skip_history ) {
			History::add(
				array(
					'option_name'       => $option_name,
					'action'            => $enabled ? 'on' : 'off',
					'previous_autoload' => (string) $previous,
					'new_autoload'      => (string) $current,
					'is_core'           => $is_core,
					'is_critical'       => $is_critical,
					'bulk'              => $bulk,
					'size_bytes'        => $size_bytes,
				)
			);
		}

		$message = $enabled
			? __( 'Autoload enabled.', 'autoloadoper' )
			: __( 'Autoload disabled.', 'autoloadoper' );

		if ( $is_critical && ! $enabled ) {
			$message = __( 'Critical option autoload disabled with admin consent.', 'autoloadoper' );
		}

		return array(
			'success'     => true,
			'message'     => $message,
			'autoload'    => (string) $current,
			'is_critical' => $is_critical,
			'is_core'     => $is_core,
		);
	}

	/**
	 * Bulk set autoload.
	 *
	 * @param string[] $names   Option names.
	 * @param bool     $enabled Enable.
	 * @param array    $context Context (confirm_critical, etc).
	 * @return array
	 */
	public function set_autoload_bulk( array $names, $enabled, array $context = array() ) {
		$context['bulk'] = true;
		$ok              = array();
		$failed          = array();
		$needs_consent   = array();

		$names = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'sanitize_option_name' ), $names ) ) ) );
		$names = array_slice( $names, 0, 100 );

		foreach ( $names as $name ) {
			$result = $this->set_autoload( $name, $enabled, $context );
			if ( ! empty( $result['success'] ) ) {
				$ok[] = $name;
				continue;
			}
			if ( ! empty( $result['needs_critical_consent'] ) ) {
				$needs_consent[] = $name;
			}
			$failed[] = array(
				'option_name' => $name,
				'message'     => isset( $result['message'] ) ? $result['message'] : '',
			);
		}

		return array(
			'success'       => count( $failed ) === 0,
			'ok'            => $ok,
			'failed'        => $failed,
			'needs_consent' => $needs_consent,
			'ok_count'      => count( $ok ),
			'fail_count'    => count( $failed ),
			'message'       => sprintf(
				/* translators: 1: success count, 2: fail count */
				__( '%1$d succeeded, %2$d failed.', 'autoloadoper' ),
				count( $ok ),
				count( $failed )
			),
		);
	}
}
