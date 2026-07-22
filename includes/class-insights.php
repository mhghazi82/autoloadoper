<?php
/**
 * Smart insights for oversized / orphaned autoload options.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Builds actionable tips for the admin UI.
 */
class Insights {

	const LARGE_BYTES = 51200; // 50 KB

	/**
	 * Build insight cards.
	 *
	 * @return array<int, array>
	 */
	public static function get() {
		$repo      = new Options_Repository();
		$detector  = new Ownership_Detector();
		$result    = $repo->query(
			array(
				'autoload' => 'on',
				'orderby'  => 'size',
				'order'    => 'DESC',
				'limit'    => 80,
			)
		);
		$items     = $detector->enrich_many( $result['items'] );
		$tips      = array();
		$large     = array();
		$orphans   = array();
		$inactive  = array();
		$total_on  = (int) $result['total'];
		$total_kb  = (int) round( ( (int) $result['total_autoload_bytes'] ) / 1024 );

		foreach ( $items as $item ) {
			$name   = isset( $item['option_name'] ) ? $item['option_name'] : '';
			$size   = isset( $item['size_bytes'] ) ? (int) $item['size_bytes'] : 0;
			$own    = isset( $item['ownership'] ) ? $item['ownership'] : array();
			$status = isset( $own['status'] ) ? $own['status'] : '';
			$type   = isset( $own['owner_type'] ) ? $own['owner_type'] : '';

			if ( History::is_critical( $name ) ) {
				continue;
			}

			if ( $size >= self::LARGE_BYTES ) {
				$large[] = $item;
			}
			if ( 'unknown' === $type || in_array( $status, array( 'not_found', 'missing' ), true ) ) {
				$orphans[] = $item;
			}
			if ( 'inactive' === $status ) {
				$inactive[] = $item;
			}
		}

		if ( $total_kb >= 800 ) {
			$tips[] = array(
				'level'   => 'warn',
				'title'   => __( 'High autoload footprint', 'autoloadoper' ),
				'body'    => sprintf(
					/* translators: 1: total KB, 2: option count */
					__( 'About %1$s KB across %2$d autoloaded options load on every request. Review large non-critical rows first.', 'autoloadoper' ),
					number_format_i18n( $total_kb ),
					$total_on
				),
				'preset'  => 'large',
			);
		}

		if ( count( $large ) > 0 ) {
			$top = $large[0];
			$tips[] = array(
				'level'   => 'info',
				'title'   => __( 'Large non-critical options', 'autoloadoper' ),
				'body'    => sprintf(
					/* translators: 1: option name, 2: human size, 3: count */
					__( 'Largest candidate: %1$s (%2$s). %3$d oversized non-critical option(s) found.', 'autoloadoper' ),
					isset( $top['option_name'] ) ? $top['option_name'] : '',
					isset( $top['size_human'] ) ? $top['size_human'] : '',
					count( $large )
				),
				'preset'  => 'large',
			);
		}

		if ( count( $orphans ) > 0 ) {
			$tips[] = array(
				'level'   => 'warn',
				'title'   => __( 'Possible orphaned options', 'autoloadoper' ),
				'body'    => sprintf(
					/* translators: %d: count */
					__( '%d autoloaded option(s) look orphaned (plugin not found). Safe candidates for disable after a backup.', 'autoloadoper' ),
					count( $orphans )
				),
				'preset'  => 'orphans',
			);
		}

		if ( count( $inactive ) > 0 ) {
			$tips[] = array(
				'level'   => 'info',
				'title'   => __( 'Inactive plugin leftovers', 'autoloadoper' ),
				'body'    => sprintf(
					/* translators: %d: count */
					__( '%d autoloaded option(s) map to inactive plugins. Consider turning autoload off if unused.', 'autoloadoper' ),
					count( $inactive )
				),
				'preset'  => 'inactive',
			);
		}

		if ( empty( $tips ) ) {
			$tips[] = array(
				'level'  => 'ok',
				'title'  => __( 'Looking healthy', 'autoloadoper' ),
				'body'   => __( 'No oversized non-critical or orphaned autoload hotspots stood out in the top results.', 'autoloadoper' ),
				'preset' => '',
			);
		}

		return array_slice( $tips, 0, 4 );
	}
}
