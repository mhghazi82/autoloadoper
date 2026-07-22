<?php
/**
 * Admin page view.
 *
 * @package AutoLoadoper
 *
 * @var array $stats
 * @var array $scan
 */

defined( 'ABSPATH' ) || exit;

$total_human = size_format( isset( $stats['total_autoload_bytes'] ) ? (int) $stats['total_autoload_bytes'] : 0, 2 );
$scan_status = isset( $scan['status'] ) ? $scan['status'] : 'idle';
$scan_pct    = isset( $scan['percent'] ) ? (int) $scan['percent'] : 0;
$map_count   = isset( $scan['map_count'] ) ? (int) $scan['map_count'] : 0;
$dir         = is_rtl() ? 'rtl' : 'ltr';
?>
<div class="wrap alo-wrap <?php echo is_rtl() ? 'alo-rtl' : 'alo-ltr'; ?>" dir="<?php echo esc_attr( $dir ); ?>">
	<header class="alo-hero">
		<div class="alo-hero-brand">
			<span class="alo-mark" aria-hidden="true">
				<svg viewBox="0 0 40 40" width="40" height="40" fill="none" xmlns="http://www.w3.org/2000/svg">
					<rect width="40" height="40" rx="10" fill="currentColor" opacity="0.12"/>
					<path d="M10 22.5c0-5.5 4.5-10 10-10s10 4.5 10 10" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
					<path d="M14 22.5c0-3.3 2.7-6 6-6s6 2.7 6 6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
					<circle cx="20" cy="26" r="2.2" fill="currentColor"/>
				</svg>
			</span>
			<div class="alo-hero-text">
				<div class="alo-hero-top">
					<h1 class="alo-title">AutoLoadoper</h1>
					<span class="alo-chip">v<?php echo esc_html( ALO_VERSION ); ?></span>
				</div>
				<p class="alo-lead">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: wp_options code tag */
							__( 'Smart management of autoloaded %s options with plugin ownership detection', 'autoloadoper' ),
							'<code>wp_options</code>'
						),
						array( 'code' => array() )
					);
					?>
				</p>
			</div>
		</div>
		<div class="alo-author-block">
			<a class="alo-author" href="https://webiloper.ir" target="_blank" rel="noopener noreferrer">
				<span class="alo-author-label"><?php esc_html_e( 'Built by', 'autoloadoper' ); ?></span>
				<strong>Webiloper.ir</strong>
			</a>
			<a class="alo-telegram" href="https://t.me/webiloper" target="_blank" rel="noopener noreferrer">@webiloper</a>
		</div>
	</header>

	<section class="alo-stats">
		<article class="alo-stat">
			<div class="alo-stat-icon alo-stat-icon-size" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h10M4 17h7" stroke-linecap="round"/><rect x="14" y="14" width="6" height="6" rx="1.5"/></svg>
			</div>
			<div>
				<div class="alo-stat-label"><?php esc_html_e( 'Autoload size', 'autoloadoper' ); ?></div>
				<div class="alo-stat-value" id="alo-stat-autoload-size"><?php echo esc_html( $total_human ); ?></div>
			</div>
		</article>
		<article class="alo-stat">
			<div class="alo-stat-icon alo-stat-icon-count" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="8" cy="8" r="3"/><circle cx="16" cy="8" r="3"/><circle cx="12" cy="16" r="3"/></svg>
			</div>
			<div>
				<div class="alo-stat-label"><?php esc_html_e( 'Autoload count', 'autoloadoper' ); ?></div>
				<div class="alo-stat-value" id="alo-stat-autoload-count"><?php echo esc_html( (string) (int) $stats['total'] ); ?></div>
			</div>
		</article>
		<article class="alo-stat">
			<div class="alo-stat-icon alo-stat-icon-map" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 5H5v4M15 5h4v4M9 19H5v-4M15 19h4v-4" stroke-linecap="round"/><path d="M9 9l6 6M15 9l-6 6" stroke-linecap="round"/></svg>
			</div>
			<div>
				<div class="alo-stat-label"><?php esc_html_e( 'Mapped options', 'autoloadoper' ); ?></div>
				<div class="alo-stat-value" id="alo-stat-map-count"><?php echo esc_html( (string) $map_count ); ?></div>
			</div>
		</article>
	</section>

	<section class="alo-insights" id="alo-insights">
		<div class="alo-insights-head">
			<h2 class="alo-section-title"><?php esc_html_e( 'Smart tips', 'autoloadoper' ); ?></h2>
			<button type="button" class="alo-btn alo-btn-ghost alo-btn-sm" id="alo-insights-refresh"><?php esc_html_e( 'Refresh tips', 'autoloadoper' ); ?></button>
		</div>
		<div class="alo-insights-grid" id="alo-insights-grid">
			<div class="alo-insight alo-insight-loading"><?php esc_html_e( 'Loading insights…', 'autoloadoper' ); ?></div>
		</div>
	</section>

	<section class="alo-scan-panel">
		<div class="alo-scan-main">
			<div class="alo-scan-head">
				<h2 class="alo-section-title"><?php esc_html_e( 'Code ownership scan', 'autoloadoper' ); ?></h2>
				<span class="alo-scan-pct" id="alo-scan-percent"><?php echo esc_html( $scan_pct . '%' ); ?></span>
			</div>
			<div class="alo-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $scan_pct ); ?>">
				<span id="alo-scan-bar" style="width:<?php echo esc_attr( (string) $scan_pct ); ?>%"></span>
			</div>
			<p class="alo-scan-meta" id="alo-scan-meta">
				<?php
				if ( 'done' === $scan_status ) {
					esc_html_e( 'Scan complete. Re-scan after installing or removing plugins.', 'autoloadoper' );
				} elseif ( 'running' === $scan_status ) {
					esc_html_e( 'Scan incomplete — continue to finish ownership mapping.', 'autoloadoper' );
				} else {
					esc_html_e( 'Run a code scan for more accurate plugin ownership detection.', 'autoloadoper' );
				}
				?>
			</p>
		</div>
		<div class="alo-scan-actions">
			<button type="button" class="alo-btn alo-btn-primary" id="alo-scan-start">
				<?php echo 'running' === $scan_status ? esc_html__( 'Continue scan', 'autoloadoper' ) : esc_html__( 'Start scan', 'autoloadoper' ); ?>
			</button>
			<button type="button" class="alo-btn alo-btn-ghost" id="alo-scan-restart"><?php esc_html_e( 'Rescan', 'autoloadoper' ); ?></button>
		</div>
	</section>

	<section class="alo-panel">
		<div class="alo-toolbar">
			<div class="alo-presets" role="group" aria-label="<?php esc_attr_e( 'Quick filters', 'autoloadoper' ); ?>">
				<button type="button" class="alo-preset is-active" data-preset="autoload-on"><?php esc_html_e( 'Autoload on', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-preset" data-preset="large"><?php esc_html_e( 'Large (50KB+)', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-preset" data-preset="orphans"><?php esc_html_e( 'Orphans', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-preset" data-preset="inactive"><?php esc_html_e( 'Inactive plugins', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-preset" data-preset="core"><?php esc_html_e( 'Core', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-preset" data-preset="all"><?php esc_html_e( 'All options', 'autoloadoper' ); ?></button>
			</div>

			<div class="alo-filters">
				<label class="alo-field">
					<span><?php esc_html_e( 'Autoload', 'autoloadoper' ); ?></span>
					<select id="alo-filter-autoload">
						<option value="on" selected><?php esc_html_e( 'On only', 'autoloadoper' ); ?></option>
						<option value="off"><?php esc_html_e( 'Off only', 'autoloadoper' ); ?></option>
						<option value="all"><?php esc_html_e( 'All', 'autoloadoper' ); ?></option>
					</select>
				</label>
				<label class="alo-field">
					<span><?php esc_html_e( 'Ownership', 'autoloadoper' ); ?></span>
					<select id="alo-filter-owner">
						<option value="all" selected><?php esc_html_e( 'All', 'autoloadoper' ); ?></option>
						<option value="active"><?php esc_html_e( 'Active plugin', 'autoloadoper' ); ?></option>
						<option value="inactive"><?php esc_html_e( 'Inactive plugin', 'autoloadoper' ); ?></option>
						<option value="unknown"><?php esc_html_e( 'Not found / orphan', 'autoloadoper' ); ?></option>
						<option value="core"><?php esc_html_e( 'WordPress core', 'autoloadoper' ); ?></option>
					</select>
				</label>
				<label class="alo-field">
					<span><?php esc_html_e( 'Min size', 'autoloadoper' ); ?></span>
					<input type="number" id="alo-filter-min" min="0" step="1" value="0" placeholder="<?php esc_attr_e( 'bytes', 'autoloadoper' ); ?>" />
				</label>
				<label class="alo-field alo-field-grow">
					<span><?php esc_html_e( 'Search', 'autoloadoper' ); ?></span>
					<input type="search" id="alo-filter-search" placeholder="<?php esc_attr_e( 'Option name…', 'autoloadoper' ); ?>" />
				</label>
				<label class="alo-field">
					<span><?php esc_html_e( 'Sort by', 'autoloadoper' ); ?></span>
					<select id="alo-filter-orderby">
						<option value="size" selected><?php esc_html_e( 'Size', 'autoloadoper' ); ?></option>
						<option value="name"><?php esc_html_e( 'Name', 'autoloadoper' ); ?></option>
						<option value="autoload"><?php esc_html_e( 'Autoload', 'autoloadoper' ); ?></option>
					</select>
				</label>
				<div class="alo-field alo-field-action">
					<span>&nbsp;</span>
					<div class="alo-toolbar-actions">
						<button type="button" class="alo-btn alo-btn-primary" id="alo-refresh"><?php esc_html_e( 'Apply', 'autoloadoper' ); ?></button>
						<button type="button" class="alo-btn alo-btn-ghost" id="alo-export-csv"><?php esc_html_e( 'Export CSV', 'autoloadoper' ); ?></button>
					</div>
				</div>
			</div>
		</div>

		<div class="alo-bulkbar" id="alo-bulkbar" hidden>
			<div class="alo-bulkbar-info">
				<strong id="alo-bulk-count">0</strong>
				<span><?php esc_html_e( 'selected', 'autoloadoper' ); ?></span>
			</div>
			<div class="alo-bulkbar-actions">
				<button type="button" class="alo-btn alo-btn-danger" id="alo-bulk-off"><?php esc_html_e( 'Disable selected', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-btn alo-btn-ghost" id="alo-bulk-clear"><?php esc_html_e( 'Clear selection', 'autoloadoper' ); ?></button>
			</div>
		</div>

		<div class="alo-table-wrap">
			<table class="alo-table" id="alo-table">
				<thead>
					<tr>
						<th class="col-check">
							<label class="alo-check">
								<input type="checkbox" id="alo-check-all" />
								<span class="alo-check-ui" aria-hidden="true"></span>
							</label>
						</th>
						<th class="col-name"><?php esc_html_e( 'Option name', 'autoloadoper' ); ?></th>
						<th class="col-size"><?php esc_html_e( 'Size', 'autoloadoper' ); ?></th>
						<th class="col-autoload"><?php esc_html_e( 'Autoload', 'autoloadoper' ); ?></th>
						<th class="col-owner"><?php esc_html_e( 'Owner', 'autoloadoper' ); ?></th>
						<th class="col-status"><?php esc_html_e( 'Status', 'autoloadoper' ); ?></th>
						<th class="col-conf"><?php esc_html_e( 'Confidence', 'autoloadoper' ); ?></th>
						<th class="col-action"><?php esc_html_e( 'Actions', 'autoloadoper' ); ?></th>
					</tr>
				</thead>
				<tbody id="alo-tbody">
					<tr class="alo-loading-row"><td colspan="8"><span class="alo-spinner"></span> <?php esc_html_e( 'Loading…', 'autoloadoper' ); ?></td></tr>
				</tbody>
			</table>
		</div>
	</section>

	<section class="alo-panel alo-history-panel">
		<div class="alo-history-head">
			<div>
				<h2 class="alo-section-title"><?php esc_html_e( 'Change history', 'autoloadoper' ); ?></h2>
				<p class="alo-history-lead"><?php esc_html_e( 'Every enable/disable is logged with date and user. Restore or soft-delete entries here.', 'autoloadoper' ); ?></p>
			</div>
			<div class="alo-history-actions">
				<button type="button" class="alo-btn alo-btn-ghost" id="alo-history-refresh"><?php esc_html_e( 'Refresh', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-btn alo-btn-ghost" id="alo-history-clear"><?php esc_html_e( 'Clear history', 'autoloadoper' ); ?></button>
				<button type="button" class="alo-btn alo-btn-ghost" id="alo-history-purge"><?php esc_html_e( 'Purge deleted', 'autoloadoper' ); ?></button>
			</div>
		</div>
		<div class="alo-table-wrap alo-history-wrap">
			<table class="alo-table alo-history-table" id="alo-history-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'autoloadoper' ); ?></th>
						<th><?php esc_html_e( 'Option', 'autoloadoper' ); ?></th>
						<th><?php esc_html_e( 'Action', 'autoloadoper' ); ?></th>
						<th><?php esc_html_e( 'User', 'autoloadoper' ); ?></th>
						<th><?php esc_html_e( 'Size', 'autoloadoper' ); ?></th>
						<th><?php esc_html_e( 'Restore', 'autoloadoper' ); ?></th>
						<th><?php esc_html_e( 'Remove', 'autoloadoper' ); ?></th>
					</tr>
				</thead>
				<tbody id="alo-history-tbody">
					<tr class="alo-loading-row"><td colspan="7"><span class="alo-spinner"></span> <?php esc_html_e( 'Loading…', 'autoloadoper' ); ?></td></tr>
				</tbody>
			</table>
		</div>
	</section>

	<footer class="alo-footnote">
		<span class="alo-footnote-dot" aria-hidden="true"></span>
		<?php esc_html_e( 'Ownership detection is best-effort, not 100% guaranteed. Critical core options require typing CONFIRM. Compatible with single-site and Multisite (per-site options table).', 'autoloadoper' ); ?>
	</footer>
</div>
