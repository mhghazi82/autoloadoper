<?php
/**
 * Multi-layer ownership resolver.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves which plugin (or core) owns an option.
 */
class Ownership_Detector {

	/**
	 * Plugins indexed by folder slug (lowercase).
	 *
	 * @var array<string, array>|null
	 */
	private $plugins_by_slug = null;

	/**
	 * Active plugin files.
	 *
	 * @var string[]|null
	 */
	private $active = null;

	/**
	 * Code scan map.
	 *
	 * @var array<string, array>|null
	 */
	private $code_map = null;

	/**
	 * Prefix index: normalized prefix => plugin meta.
	 *
	 * @var array<string, array>|null
	 */
	private $prefix_index = null;

	/**
	 * Resolve ownership for one option.
	 *
	 * @param string $option_name Option name.
	 * @return array
	 */
	public function resolve( $option_name ) {
		$option_name = (string) $option_name;

		if ( Core_Options::is_core( $option_name ) ) {
			return $this->result(
				array(
					'owner_type'  => 'core',
					'plugin_file' => '',
					'plugin_slug' => 'wordpress',
					'plugin_name' => 'WordPress Core',
					'status'      => 'core',
					'confidence'  => 'high',
					'method'      => 'core_list',
				)
			);
		}

		// Skip our own storage noise labeling — still attribute to AutoLoadoper.
		if ( 0 === strpos( $option_name, 'alo_' ) ) {
			return $this->result(
				array(
					'owner_type'  => 'plugin',
					'plugin_file' => ALO_BASENAME,
					'plugin_slug' => 'autoloadoper',
					'plugin_name' => 'AutoLoadoper',
					'status'      => 'active',
					'confidence'  => 'high',
					'method'      => 'self',
				)
			);
		}

		$code_map = $this->get_code_map();
		if ( isset( $code_map[ $option_name ] ) ) {
			$hit    = $code_map[ $option_name ];
			$status = $this->plugin_status( isset( $hit['plugin_file'] ) ? $hit['plugin_file'] : '' );
			return $this->result(
				array(
					'owner_type'  => 'plugin',
					'plugin_file' => isset( $hit['plugin_file'] ) ? $hit['plugin_file'] : '',
					'plugin_slug' => isset( $hit['plugin_slug'] ) ? $hit['plugin_slug'] : '',
					'plugin_name' => isset( $hit['plugin_name'] ) ? $hit['plugin_name'] : '',
					'status'      => $status,
					'confidence'  => 'high',
					'method'      => 'code_scan',
				)
			);
		}

		$known = Known_Map::match( $option_name, $this->get_plugins_by_slug() );
		if ( $known ) {
			if ( ! empty( $known['plugin_file'] ) ) {
				$known['status'] = $this->plugin_status( $known['plugin_file'] );
			}
			return $this->result( $known );
		}

		$prefix = $this->match_prefix( $option_name );
		if ( $prefix ) {
			return $this->result( $prefix );
		}

		return $this->result(
			array(
				'owner_type'  => 'unknown',
				'plugin_file' => '',
				'plugin_slug' => '',
				'plugin_name' => '',
				'status'      => 'not_found',
				'confidence'  => 'none',
				'method'      => 'none',
			)
		);
	}

	/**
	 * Enrich a list of option rows.
	 *
	 * @param array $items Option rows.
	 * @return array
	 */
	public function enrich_many( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			$name = isset( $item['option_name'] ) ? $item['option_name'] : '';
			$item['ownership'] = $this->resolve( $name );
			$out[]             = $item;
		}
		return $out;
	}

	/**
	 * Normalize result + Persian labels.
	 *
	 * @param array $data Raw.
	 * @return array
	 */
	private function result( array $data ) {
		$status = isset( $data['status'] ) ? $data['status'] : 'not_found';
		$labels = array(
			'core'      => __( 'WordPress Core', 'autoloadoper' ),
			'active'    => __( 'Active', 'autoloadoper' ),
			'inactive'  => __( 'Inactive', 'autoloadoper' ),
			'missing'   => __( 'Plugin not found', 'autoloadoper' ),
			'not_found' => __( 'Plugin not found', 'autoloadoper' ),
		);

		$confidence = isset( $data['confidence'] ) ? $data['confidence'] : 'none';
		$conf_labels = array(
			'high'   => __( 'High', 'autoloadoper' ),
			'medium' => __( 'Medium', 'autoloadoper' ),
			'low'    => __( 'Low', 'autoloadoper' ),
			'none'   => '—',
		);

		$data['status_label']     = isset( $labels[ $status ] ) ? $labels[ $status ] : $labels['not_found'];
		$data['confidence_label'] = isset( $conf_labels[ $confidence ] ) ? $conf_labels[ $confidence ] : '—';
		$data['display_name']     = $this->display_name( $data );

		return $data;
	}

	/**
	 * Human-readable owner line.
	 *
	 * @param array $data Ownership.
	 * @return string
	 */
	private function display_name( array $data ) {
		$type = isset( $data['owner_type'] ) ? $data['owner_type'] : 'unknown';
		if ( 'core' === $type ) {
			return 'WordPress Core';
		}
		$name = isset( $data['plugin_name'] ) ? trim( (string) $data['plugin_name'] ) : '';
		if ( '' !== $name ) {
			return $name;
		}
		$slug = isset( $data['plugin_slug'] ) ? trim( (string) $data['plugin_slug'] ) : '';
		if ( '' !== $slug ) {
			return $slug;
		}
		return __( 'Unknown', 'autoloadoper' );
	}

	/**
	 * Prefix matching against installed plugins.
	 *
	 * @param string $option_name Option.
	 * @return array|null
	 */
	private function match_prefix( $option_name ) {
		$index = $this->get_prefix_index();
		$best  = null;
		$best_len = 0;
		$lower = strtolower( $option_name );

		foreach ( $index as $prefix => $plugin ) {
			$len = strlen( $prefix );
			if ( $len < 3 || $len <= $best_len ) {
				continue;
			}
			if ( 0 === strpos( $lower, $prefix ) ) {
				// Require boundary: prefix alone or followed by _ - .
				$next = substr( $lower, $len, 1 );
				if ( '' === $next || in_array( $next, array( '_', '-', ':' ), true ) || $len === strlen( $lower ) ) {
					$best_len = $len;
					$best     = $plugin;
				}
			}
		}

		if ( ! $best ) {
			return null;
		}

		return array(
			'owner_type'  => 'plugin',
			'plugin_file' => $best['file'],
			'plugin_slug' => $best['slug'],
			'plugin_name' => $best['name'],
			'status'      => $best['status'],
			'confidence'  => $best_len >= 6 ? 'medium' : 'low',
			'method'      => 'prefix',
		);
	}

	/**
	 * Build prefix candidates from installed plugins.
	 *
	 * @return array<string, array>
	 */
	private function get_prefix_index() {
		if ( null !== $this->prefix_index ) {
			return $this->prefix_index;
		}

		$index = array();
		foreach ( $this->get_plugins_by_slug() as $slug => $plugin ) {
			$candidates = array(
				$slug,
				str_replace( '-', '_', $slug ),
				str_replace( '_', '-', $slug ),
			);

			// From plugin header Name: "WooCommerce" -> woocommerce
			$name_slug = sanitize_title( $plugin['name'] );
			if ( $name_slug ) {
				$candidates[] = $name_slug;
				$candidates[] = str_replace( '-', '_', $name_slug );
			}

			// Text domain if available.
			if ( ! empty( $plugin['textdomain'] ) ) {
				$td             = strtolower( $plugin['textdomain'] );
				$candidates[]   = $td;
				$candidates[]   = str_replace( '-', '_', $td );
			}

			foreach ( $candidates as $cand ) {
				$cand = strtolower( trim( (string) $cand ) );
				if ( strlen( $cand ) < 3 ) {
					continue;
				}
				// Prefer active plugin if collision.
				if ( isset( $index[ $cand ] ) && 'active' === $index[ $cand ]['status'] ) {
					continue;
				}
				$index[ $cand ] = $plugin;
			}
		}

		$this->prefix_index = $index;
		return $this->prefix_index;
	}

	/**
	 * Plugins keyed by directory slug.
	 *
	 * @return array<string, array>
	 */
	private function get_plugins_by_slug() {
		if ( null !== $this->plugins_by_slug ) {
			return $this->plugins_by_slug;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all    = get_plugins();
		$active = $this->get_active();
		$out    = array();

		foreach ( $all as $file => $data ) {
			$slug = dirname( $file );
			if ( '.' === $slug ) {
				$slug = pathinfo( $file, PATHINFO_FILENAME );
			}
			$key = strtolower( $slug );
			$meta = array(
				'file'       => $file,
				'slug'       => $slug,
				'name'       => isset( $data['Name'] ) ? $data['Name'] : $slug,
				'textdomain' => isset( $data['TextDomain'] ) ? $data['TextDomain'] : '',
				'status'     => in_array( $file, $active, true ) ? 'active' : 'inactive',
			);
			// Prefer active if duplicate keys.
			if ( ! isset( $out[ $key ] ) || 'active' === $meta['status'] ) {
				$out[ $key ] = $meta;
			}
		}

		$this->plugins_by_slug = $out;
		return $this->plugins_by_slug;
	}

	/**
	 * @return string[]
	 */
	private function get_active() {
		if ( null !== $this->active ) {
			return $this->active;
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			$active  = array_unique( array_merge( $active, array_keys( $network ) ) );
		}
		$this->active = $active;
		return $this->active;
	}

	/**
	 * @param string $plugin_file Plugin basename.
	 * @return string active|inactive|missing
	 */
	private function plugin_status( $plugin_file ) {
		$plugin_file = (string) $plugin_file;
		if ( '' === $plugin_file ) {
			return 'missing';
		}
		if ( 0 === strpos( $plugin_file, 'mu-plugins/' ) ) {
			return 'active';
		}
		if ( in_array( $plugin_file, $this->get_active(), true ) ) {
			return 'active';
		}
		$path = WP_PLUGIN_DIR . '/' . $plugin_file;
		if ( file_exists( $path ) ) {
			return 'inactive';
		}
		// Folder still there?
		$dir = dirname( $plugin_file );
		if ( '.' !== $dir && is_dir( WP_PLUGIN_DIR . '/' . $dir ) ) {
			return 'inactive';
		}
		return 'missing';
	}

	/**
	 * @return array<string, array>
	 */
	private function get_code_map() {
		if ( null !== $this->code_map ) {
			return $this->code_map;
		}
		$scanner        = new Code_Scanner();
		$this->code_map = $scanner->get_map();
		return $this->code_map;
	}
}
