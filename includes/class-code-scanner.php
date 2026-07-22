<?php
/**
 * Chunked PHP code scanner for option names.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Scans plugin PHP files for option API string literals.
 *
 * Design goals:
 * - Never fatal / never leave the admin with a hard AJAX error when avoidable.
 * - Do NOT build a giant file queue up-front (that times out on large local sites).
 * - Walk plugin-by-plugin, a few files per AJAX request.
 * - Persist partial map on disk; keep only tiny progress meta in wp_options.
 */
class Code_Scanner {

	const STATE_OPTION    = 'alo_scan_state';
	const MAP_OPTION      = 'alo_ownership_map';
	const LOCK_TRANSIENT  = 'alo_scan_lock';
	const FILES_PER_CHUNK = 6;
	const MAX_FILE_BYTES  = 524288; // 512KB per file read.
	const MAX_DEPTH       = 10;

	/**
	 * Start a new scan (or resume if unfinished).
	 *
	 * @param bool $force Restart from scratch.
	 * @return array Scan state (public-safe).
	 */
	public function start( $force = false ) {
		try {
			if ( $this->is_locked() ) {
				$state         = $this->get_state();
				$state['busy'] = true;
				return $this->public_state( $state );
			}

			$state = $this->get_state();
			if (
				! $force
				&& ! empty( $state['status'] )
				&& 'running' === $state['status']
				&& ! empty( $state['targets'] )
				&& is_array( $state['targets'] )
			) {
				return $this->public_state( $state );
			}

			$this->ensure_storage();
			if ( ! $this->storage_dir() ) {
				return $this->fail_state( __( 'Could not create scan storage directory.', 'autoloadoper' ) );
			}

			$targets = $this->collect_targets();
			$total   = count( $targets );

			$this->write_json( $this->map_path(), array() );

			$state = array(
				'status'       => 'running',
				'started_at'   => time(),
				'updated_at'   => time(),
				'targets'      => $targets,
				'total'        => max( 1, $total ), // avoid div/0 in UI; real work tracked by processed.
				'target_index' => 0,
				'file_offset'  => 0,
				'processed'    => 0,
				'map_count'    => 0,
				'errors'       => array(),
				'stale'        => false,
				'chunk_size'   => self::FILES_PER_CHUNK,
				'targets_count'=> $total,
			);

			// If nothing to scan, finish immediately with empty map.
			if ( 0 === $total ) {
				$state['status']      = 'done';
				$state['finished_at'] = time();
				$state['percent_hint']= 100;
				update_option( self::MAP_OPTION, array(), false );
			}

			$this->save_state( $state );
			if ( 'done' !== $state['status'] ) {
				update_option( self::MAP_OPTION, array(), false );
			}

			return $this->public_state( $state );
		} catch ( \Throwable $e ) {
			return $this->fail_state( $e->getMessage() );
		}
	}

	/**
	 * Process next chunk of files.
	 *
	 * @return array
	 */
	public function process_chunk() {
		try {
			if ( $this->is_locked() ) {
				$state         = $this->get_state();
				$state['busy'] = true;
				return $this->public_state( $state );
			}

			$this->lock();

			@set_time_limit( 45 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky,WordPress.PHP.NoSilencedErrors.Discouraged

			$state = $this->get_state();
			if ( empty( $state['status'] ) || 'running' !== $state['status'] || empty( $state['targets'] ) ) {
				$this->unlock();
				return $this->start( true );
			}

			$targets = $state['targets'];
			if ( ! is_array( $targets ) ) {
				$targets = array();
			}

			$target_index = isset( $state['target_index'] ) ? (int) $state['target_index'] : 0;
			$file_offset  = isset( $state['file_offset'] ) ? (int) $state['file_offset'] : 0;
			$processed    = isset( $state['processed'] ) ? (int) $state['processed'] : 0;
			$errors       = isset( $state['errors'] ) && is_array( $state['errors'] ) ? $state['errors'] : array();
			$map          = $this->read_json( $this->map_path(), array() );
			if ( ! is_array( $map ) ) {
				$map = array();
			}

			$memory_limit = $this->memory_limit_bytes();
			$chunk_size   = self::FILES_PER_CHUNK;
			if ( $memory_limit > 0 && memory_get_usage( true ) > (int) ( $memory_limit * 0.65 ) ) {
				$chunk_size = 2;
			}

			$scanned_this_chunk = 0;
			$targets_count      = count( $targets );
			$cached_index       = -1;
			$cached_files       = array();

			while ( $scanned_this_chunk < $chunk_size && $target_index < $targets_count ) {
				$target = $targets[ $target_index ];

				if ( $cached_index !== $target_index ) {
					$cached_files = $this->get_cached_files_for_target( $target_index, $target );
					$cached_index = $target_index;
				}

				// Advance past empty / unreadable targets.
				if ( empty( $cached_files ) ) {
					$this->delete_file( $this->files_cache_path( $target_index ) );
					$target_index++;
					$file_offset  = 0;
					$cached_index = -1;
					continue;
				}

				if ( $file_offset >= count( $cached_files ) ) {
					$this->delete_file( $this->files_cache_path( $target_index ) );
					$target_index++;
					$file_offset  = 0;
					$cached_index = -1;
					continue;
				}

				$path = $cached_files[ $file_offset ];
				$file_offset++;
				$processed++;
				$scanned_this_chunk++;

				if ( ! is_string( $path ) || '' === $path || ! $this->is_safe_readable_file( $path ) ) {
					continue;
				}

				try {
					$found = $this->extract_options_from_file( $path );
					foreach ( $found as $option_name ) {
						if ( ! is_string( $option_name ) || '' === $option_name ) {
							continue;
						}
						if ( ! isset( $map[ $option_name ] ) ) {
							$map[ $option_name ] = array(
								'plugin_file' => isset( $target['plugin_file'] ) ? $target['plugin_file'] : '',
								'plugin_slug' => isset( $target['plugin_slug'] ) ? $target['plugin_slug'] : '',
								'plugin_name' => isset( $target['plugin_name'] ) ? $target['plugin_name'] : '',
								'method'      => 'code_scan',
								'confidence'  => 'high',
								'owner_type'  => 'plugin',
							);
						}
					}
				} catch ( \Throwable $e ) {
					$errors[] = basename( $path ) . ': ' . $e->getMessage();
					if ( count( $errors ) > 30 ) {
						$errors = array_slice( $errors, -30 );
					}
				}

				if ( $memory_limit > 0 && memory_get_usage( true ) > (int) ( $memory_limit * 0.82 ) ) {
					break;
				}
			}

			// Persist map frequently but safely.
			if ( ! $this->write_json( $this->map_path(), $map ) ) {
				// Fallback if disk write fails (permissions, etc.).
				update_option( self::MAP_OPTION, $map, false );
			}

			$state['target_index'] = $target_index;
			$state['file_offset']  = $file_offset;
			$state['processed']    = $processed;
			$state['errors']       = $errors;
			$state['updated_at']   = time();
			$state['chunk_size']   = $chunk_size;
			$state['map_count']    = count( $map );
			$state['targets_count']= $targets_count;

			// Estimate total files roughly for progress (targets * avg). Prefer processed vs heuristic.
			$approx_total = max( (int) $state['total'], $processed + max( 1, ( $targets_count - $target_index ) * 8 ) );
			$state['total'] = $approx_total;

			$done = ( $target_index >= $targets_count );

			if ( $done ) {
				$state['status']      = 'done';
				$state['finished_at'] = time();
				$state['stale']       = false;
				$state['total']       = max( $processed, 1 );
				$state['processed']   = $processed;
				// Final map to DB (may be large — catch failures).
				try {
					update_option( self::MAP_OPTION, $map, false );
				} catch ( \Throwable $e ) {
					// Keep file map as source of truth.
					$errors[]         = 'map_save: ' . $e->getMessage();
					$state['errors']  = $errors;
				}
				// Drop heavy targets list from option.
				$state['targets'] = array();
				$this->clear_files_cache();
			}

			$this->save_state( $state );
			$this->unlock();

			return $this->public_state( $state );
		} catch ( \Throwable $e ) {
			$this->unlock();
			return $this->fail_state( $e->getMessage() );
		}
	}

	/**
	 * Get stored code-scan map.
	 *
	 * @return array<string, array>
	 */
	public function get_map() {
		try {
			$state = $this->get_state();

			if ( ! empty( $state['status'] ) && in_array( $state['status'], array( 'running', 'done' ), true ) ) {
				$file_map = $this->read_json( $this->map_path(), array() );
				if ( is_array( $file_map ) && ! empty( $file_map ) ) {
					return $file_map;
				}
			}

			$map = get_option( self::MAP_OPTION, array() );
			return is_array( $map ) ? $map : array();
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Public progress payload.
	 *
	 * @param array|null $state Internal state.
	 * @return array
	 */
	public function public_state( $state = null ) {
		if ( null === $state ) {
			$state = $this->get_state();
		}
		if ( ! is_array( $state ) ) {
			$state = array();
		}

		$total     = isset( $state['total'] ) ? max( 1, (int) $state['total'] ) : 1;
		$processed = isset( $state['processed'] ) ? (int) $state['processed'] : 0;
		$status    = isset( $state['status'] ) ? (string) $state['status'] : 'idle';

		if ( 'done' === $status ) {
			$percent = 100;
		} elseif ( 'error' === $status ) {
			$percent = 0;
		} else {
			$targets_count = isset( $state['targets_count'] ) ? (int) $state['targets_count'] : 0;
			$target_index  = isset( $state['target_index'] ) ? (int) $state['target_index'] : 0;
			if ( $targets_count > 0 ) {
				$percent = (int) min( 99, floor( ( $target_index / $targets_count ) * 100 ) );
			} else {
				$percent = (int) min( 99, floor( ( $processed / $total ) * 100 ) );
			}
		}

		return array(
			'status'      => $status,
			'total'       => $total,
			'processed'   => $processed,
			'percent'     => $percent,
			'map_count'   => isset( $state['map_count'] ) ? (int) $state['map_count'] : 0,
			'errors'      => isset( $state['errors'] ) ? array_slice( (array) $state['errors'], -5 ) : array(),
			'stale'       => ! empty( $state['stale'] ),
			'busy'        => ! empty( $state['busy'] ),
			'updated_at'  => isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0,
			'finished_at' => isset( $state['finished_at'] ) ? (int) $state['finished_at'] : 0,
			'message'     => isset( $state['message'] ) ? (string) $state['message'] : '',
		);
	}

	/**
	 * Collect lightweight scan targets (plugins + mu-plugins), not every file.
	 *
	 * @return array<int, array>
	 */
	private function collect_targets() {
		$targets = array();

		try {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$all = get_plugins();
			if ( ! is_array( $all ) ) {
				$all = array();
			}

			foreach ( $all as $plugin_file => $data ) {
				$slug = dirname( $plugin_file );
				if ( '.' === $slug ) {
					$path = WP_PLUGIN_DIR . '/' . $plugin_file;
					$targets[] = array(
						'type'        => 'file',
						'path'        => $path,
						'plugin_file' => $plugin_file,
						'plugin_slug' => pathinfo( $plugin_file, PATHINFO_FILENAME ),
						'plugin_name' => isset( $data['Name'] ) ? $data['Name'] : $plugin_file,
					);
					continue;
				}

				$dir = WP_PLUGIN_DIR . '/' . $slug;
				if ( ! is_dir( $dir ) ) {
					continue;
				}

				$targets[] = array(
					'type'        => 'dir',
					'path'        => $dir,
					'plugin_file' => $plugin_file,
					'plugin_slug' => $slug,
					'plugin_name' => isset( $data['Name'] ) ? $data['Name'] : $slug,
				);
			}
		} catch ( \Throwable $e ) {
			// Continue with whatever we have.
		}

		try {
			if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
				$targets[] = array(
					'type'        => 'dir',
					'path'        => WPMU_PLUGIN_DIR,
					'plugin_file' => 'mu-plugins/',
					'plugin_slug' => 'mu-plugins',
					'plugin_name' => 'Must-Use Plugins',
				);
			}
		} catch ( \Throwable $e ) {
			// ignore.
		}

		return $targets;
	}

	/**
	 * List PHP files for one target (bounded, safe).
	 *
	 * @param array $target Target.
	 * @return string[]
	 */
	private function list_php_files_for_target( $target ) {
		if ( ! is_array( $target ) || empty( $target['path'] ) ) {
			return array();
		}

		$path = $target['path'];
		$type = isset( $target['type'] ) ? $target['type'] : 'dir';

		if ( 'file' === $type ) {
			return $this->is_safe_readable_file( $path ) ? array( $path ) : array();
		}

		if ( ! is_dir( $path ) ) {
			return array();
		}

		$files = array();
		$max   = (int) apply_filters( 'alo_scan_max_files_per_plugin', 400 );

		try {
			$flags = \FilesystemIterator::SKIP_DOTS;
			// Avoid following symlinks (infinite loops / escaping).
			if ( defined( 'FilesystemIterator::FOLLOW_SYMLINKS' ) ) {
				// intentionally not set.
			}

			$dir_iterator = new \RecursiveDirectoryIterator( $path, $flags );
			$iterator     = new \RecursiveIteratorIterator( $dir_iterator, \RecursiveIteratorIterator::LEAVES_ONLY );
			$iterator->setMaxDepth( self::MAX_DEPTH );

			foreach ( $iterator as $fileinfo ) {
				try {
					if ( ! $fileinfo instanceof \SplFileInfo || ! $fileinfo->isFile() ) {
						continue;
					}
					$ext = strtolower( $fileinfo->getExtension() );
					if ( 'php' !== $ext ) {
						continue;
					}
					$full = $fileinfo->getPathname();
					$norm = str_replace( '\\', '/', $full );
					if ( preg_match( '#/(vendor|node_modules|tests?|docs?|languages|assets)/#i', $norm ) ) {
						continue;
					}
					if ( ! $this->is_safe_readable_file( $full ) ) {
						continue;
					}
					$files[] = $full;
					if ( count( $files ) >= $max ) {
						break;
					}
				} catch ( \Throwable $e ) {
					continue;
				}
			}
		} catch ( \Throwable $e ) {
			// Return whatever we collected before the filesystem error.
			return $files;
		}

		return $files;
	}

	/**
	 * Disk-cached PHP file list for a target (avoids re-walking dirs each chunk).
	 *
	 * @param int   $index  Target index.
	 * @param array $target Target meta.
	 * @return string[]
	 */
	private function get_cached_files_for_target( $index, $target ) {
		$path = $this->files_cache_path( $index );
		if ( $path && @file_exists( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$files = $this->read_json( $path, null );
			if ( is_array( $files ) ) {
				return $files;
			}
		}
		$files = $this->list_php_files_for_target( $target );
		if ( $path ) {
			$this->write_json( $path, $files );
		}
		return $files;
	}

	/**
	 * @param int $index Target index.
	 * @return string
	 */
	private function files_cache_path( $index ) {
		$dir = $this->storage_dir();
		return $dir ? trailingslashit( $dir ) . 'files-' . (int) $index . '.json' : '';
	}

	/**
	 * Remove per-target file cache JSON files.
	 */
	private function clear_files_cache() {
		$dir = $this->storage_dir();
		if ( ! $dir || ! is_dir( $dir ) ) {
			return;
		}
		$files = glob( trailingslashit( $dir ) . 'files-*.json' );
		if ( ! is_array( $files ) ) {
			return;
		}
		foreach ( $files as $file ) {
			$this->delete_file( $file );
		}
	}

	/**
	 * @param string $path Path.
	 * @return bool
	 */
	private function is_safe_readable_file( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}
		// Suppress open_basedir / permission warnings.
		$exists = @is_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $exists ) {
			return false;
		}
		$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $size || $size <= 0 ) {
			return false;
		}
		return (bool) @is_readable( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Extract option name string literals from a PHP file.
	 *
	 * @param string $path File path.
	 * @return string[]
	 */
	private function extract_options_from_file( $path ) {
		$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $size || $size <= 0 ) {
			return array();
		}

		$max = self::MAX_FILE_BYTES;
		$fh  = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return array();
		}

		$read    = (int) min( $size, $max );
		$content = (string) @fread( $fh, $read ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fread
		@fclose( $fh ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( '' === $content ) {
			return array();
		}

		// Skip obvious minified / binary-ish blobs.
		if ( substr_count( $content, "\0" ) > 0 ) {
			return array();
		}

		$found = array();

		$pattern = '/\b(?:get|update|add|delete)_(?:site_)?option\s*\(\s*[\'"]([a-zA-Z0-9_\-:.\/]{2,191})[\'"]/';
		if ( @preg_match_all( $pattern, $content, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			foreach ( $m[1] as $name ) {
				$found[ $name ] = true;
			}
		}

		$pattern2 = '/\bregister_setting\s*\(\s*[\'"][^\'"]+[\'"]\s*,\s*[\'"]([a-zA-Z0-9_\-:]{2,191})[\'"]/';
		if ( @preg_match_all( $pattern2, $content, $m2 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			foreach ( $m2[1] as $name ) {
				$found[ $name ] = true;
			}
		}

		unset( $content, $m, $m2 );
		return array_keys( $found );
	}

	/**
	 * @param string $message Message.
	 * @return array
	 */
	private function fail_state( $message ) {
		$state = array(
			'status'     => 'error',
			'message'    => is_string( $message ) ? $message : 'scan_error',
			'errors'     => array( is_string( $message ) ? $message : 'scan_error' ),
			'processed'  => 0,
			'total'      => 1,
			'map_count'  => 0,
			'stale'      => false,
			'updated_at' => time(),
		);
		try {
			$this->save_state( $state );
		} catch ( \Throwable $e ) {
			// ignore.
		}
		return $this->public_state( $state );
	}

	/**
	 * @return array
	 */
	private function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * @param array $state State.
	 */
	private function save_state( array $state ) {
		// Never autoload scan meta.
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Ensure a writable storage directory exists (uploads, then fallback).
	 *
	 * @return string|false Absolute dir path.
	 */
	private function ensure_storage() {
		$candidates = array();

		$upload = wp_upload_dir( null, false );
		if ( empty( $upload['error'] ) && ! empty( $upload['basedir'] ) ) {
			$candidates[] = trailingslashit( $upload['basedir'] ) . 'autoloadoper';
		}

		$candidates[] = trailingslashit( WP_CONTENT_DIR ) . 'uploads/autoloadoper';
		$candidates[] = trailingslashit( ALO_PATH ) . 'storage';

		foreach ( $candidates as $dir ) {
			if ( ! is_dir( $dir ) ) {
				@wp_mkdir_p( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
				continue;
			}
			$this->protect_dir( $dir );
			// Remember chosen dir for this request.
			$this->storage_override = $dir;
			return $dir;
		}

		return false;
	}

	/**
	 * @var string|null
	 */
	private $storage_override = null;

	/**
	 * @param string $dir Dir.
	 */
	private function protect_dir( $dir ) {
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$ht = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $ht ) ) {
			@file_put_contents( $ht, "Deny from all\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * @return string
	 */
	private function storage_dir() {
		if ( $this->storage_override && is_dir( $this->storage_override ) ) {
			return $this->storage_override;
		}
		$dir = $this->ensure_storage();
		return $dir ? $dir : '';
	}

	/**
	 * @return string
	 */
	private function map_path() {
		$dir = $this->storage_dir();
		return $dir ? trailingslashit( $dir ) . 'scan-map.json' : '';
	}

	/**
	 * @param string $path Path.
	 * @param mixed  $data Data.
	 * @return bool
	 */
	private function write_json( $path, $data ) {
		if ( ! $path ) {
			return false;
		}
		$flags = 0;
		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}
		$json = wp_json_encode( $data, $flags );
		if ( false === $json || null === $json ) {
			return false;
		}
		$result = @file_put_contents( $path, $json, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return false !== $result;
	}

	/**
	 * @param string $path    Path.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	private function read_json( $path, $default = array() ) {
		if ( ! $path || ! @file_exists( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $default;
		}
		$raw = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw || '' === $raw ) {
			return $default;
		}
		$data = json_decode( $raw, true );
		return ( null === $data && JSON_ERROR_NONE !== json_last_error() ) ? $default : $data;
	}

	/**
	 * @return bool
	 */
	private function is_locked() {
		return (bool) get_transient( self::LOCK_TRANSIENT );
	}

	/**
	 * Acquire short lock.
	 */
	private function lock() {
		set_transient( self::LOCK_TRANSIENT, 1, 20 );
	}

	/**
	 * Release lock.
	 */
	private function unlock() {
		delete_transient( self::LOCK_TRANSIENT );
	}

	/**
	 * Memory limit in bytes (0 if unknown/unlimited).
	 *
	 * @return int
	 */
	private function memory_limit_bytes() {
		$limit = ini_get( 'memory_limit' );
		if ( ! $limit || '-1' === $limit ) {
			return 0;
		}
		$limit = trim( $limit );
		$unit  = strtolower( substr( $limit, -1 ) );
		$num   = (float) $limit;
		switch ( $unit ) {
			case 'g':
				$num *= 1024;
				// no break.
			case 'm':
				$num *= 1024;
				// no break.
			case 'k':
				$num *= 1024;
		}
		return (int) $num;
	}
}
