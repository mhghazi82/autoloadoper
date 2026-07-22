(function ($) {
	'use strict';

	var scanning = false;
	var scanTimer = null;
	var scanRetries = 0;
	var MAX_SCAN_RETRIES = 8;
	var selected = {};
	var activePreset = 'autoload-on';

	var PRESETS = {
		'autoload-on': { autoload: 'on', owner: 'all', min: 0 },
		large: { autoload: 'on', owner: 'all', min: 51200 },
		orphans: { autoload: 'on', owner: 'unknown', min: 0 },
		inactive: { autoload: 'on', owner: 'inactive', min: 0 },
		core: { autoload: 'on', owner: 'core', min: 0 },
		all: { autoload: 'all', owner: 'all', min: 0 }
	};

	function post(action, data) {
		data = data || {};
		data.action = action;
		data.nonce = ALO.nonce;
		return $.ajax({
			url: ALO.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: data,
			timeout: 90000
		});
	}

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function badge(cls, text) {
		return '<span class="alo-badge alo-badge-' + escapeHtml(cls) + '">' + escapeHtml(text) + '</span>';
	}

	function stopScanTimers() {
		if (scanTimer) {
			clearTimeout(scanTimer);
			scanTimer = null;
		}
	}

	function selectedNames() {
		return Object.keys(selected).filter(function (k) {
			return !!selected[k];
		});
	}

	function updateBulkBar() {
		var names = selectedNames();
		var count = names.length;
		$('#alo-bulk-count').text(count);
		if (count > 0) {
			$('#alo-bulkbar').prop('hidden', false);
		} else {
			$('#alo-bulkbar').prop('hidden', true);
		}

		var $rows = $('#alo-tbody .alo-row-check');
		var total = $rows.length;
		var checked = $rows.filter(':checked').length;
		var $all = $('#alo-check-all');
		$all.prop('checked', total > 0 && checked === total);
		$all.prop('indeterminate', checked > 0 && checked < total);
	}

	function clearSelection() {
		selected = {};
		$('#alo-tbody .alo-row-check').prop('checked', false);
		$('#alo-check-all').prop('checked', false).prop('indeterminate', false);
		updateBulkBar();
	}

	function getFilterParams() {
		return {
			autoload: $('#alo-filter-autoload').val(),
			owner_filter: $('#alo-filter-owner').val(),
			min_bytes: $('#alo-filter-min').val() || 0,
			search: $('#alo-filter-search').val() || '',
			orderby: $('#alo-filter-orderby').val(),
			order: 'DESC',
			limit: 200,
			offset: 0
		};
	}

	function markActivePreset(name) {
		activePreset = name || '';
		$('.alo-preset').removeClass('is-active');
		if (name) {
			$('.alo-preset[data-preset="' + name + '"]').addClass('is-active');
		}
	}

	function syncActivePresetFromFilters() {
		var autoload = $('#alo-filter-autoload').val();
		var owner = $('#alo-filter-owner').val();
		var min = parseInt($('#alo-filter-min').val(), 10) || 0;
		var search = ($('#alo-filter-search').val() || '').trim();
		var match = '';

		if (!search) {
			$.each(PRESETS, function (key, cfg) {
				if (
					cfg.autoload === autoload &&
					cfg.owner === owner &&
					cfg.min === min
				) {
					match = key;
					return false;
				}
			});
		}

		markActivePreset(match);
	}

	function applyPreset(name) {
		var cfg = PRESETS[name];
		if (!cfg) {
			return;
		}
		$('#alo-filter-autoload').val(cfg.autoload);
		$('#alo-filter-owner').val(cfg.owner);
		$('#alo-filter-min').val(cfg.min);
		markActivePreset(name);
		loadList();
	}

	/**
	 * Ask consent for disabling. Returns { ok, confirmCritical }.
	 */
	function askDisableConsent(optionsMeta) {
		var hasCritical = optionsMeta.some(function (o) {
			return !!o.is_critical;
		});
		var hasCore = optionsMeta.some(function (o) {
			return !!o.is_core && !o.is_critical;
		});
		var names = optionsMeta.map(function (o) {
			return o.name;
		});

		if (hasCritical) {
			var criticalNames = optionsMeta
				.filter(function (o) {
					return o.is_critical;
				})
				.map(function (o) {
					return o.name;
				})
				.join('\n');

			var msg =
				ALO.i18n.criticalWarn +
				'\n\n' +
				criticalNames +
				'\n\n' +
				ALO.i18n.criticalConsentPrompt;

			if (!window.confirm(msg)) {
				return { ok: false, confirmCritical: false };
			}

			var typed = window.prompt(ALO.i18n.criticalTypePrompt, '');
			if (typed !== 'CONFIRM') {
				window.alert(ALO.i18n.criticalConsentFailed);
				return { ok: false, confirmCritical: false };
			}
			return { ok: true, confirmCritical: true };
		}

		if (hasCore) {
			if (!window.confirm(ALO.i18n.coreWarn + '\n\n' + names.join('\n'))) {
				return { ok: false, confirmCritical: false };
			}
			return { ok: true, confirmCritical: false };
		}

		if (!window.confirm(ALO.i18n.confirmOff + '\n\n' + names.join('\n'))) {
			return { ok: false, confirmCritical: false };
		}
		return { ok: true, confirmCritical: false };
	}

	function updateScanUi(state) {
		if (!state) {
			return;
		}
		var pct = typeof state.percent === 'number' ? state.percent : 0;
		$('#alo-scan-percent').text(pct + '%');
		$('#alo-scan-bar').css('width', pct + '%');
		$('.alo-progress').attr('aria-valuenow', pct);
		if (typeof state.map_count !== 'undefined') {
			$('#alo-stat-map-count').text(state.map_count || 0);
		}

		var meta = '';
		if (state.status === 'done') {
			meta = ALO.i18n.scanDone + ' — ' + (state.map_count || 0) + ' option';
			$('#alo-scan-start').text(ALO.i18n.scanStart);
			scanning = false;
			scanRetries = 0;
			stopScanTimers();
		} else if (state.status === 'error') {
			meta = state.message || ALO.i18n.error;
			$('#alo-scan-start').text(ALO.i18n.scanStart);
			scanning = false;
			scanRetries = 0;
			stopScanTimers();
		} else if (state.status === 'running') {
			meta = ALO.i18n.scanning + ' (' + (state.processed || 0) + '/' + (state.total || 0) + ')';
			$('#alo-scan-start').text(ALO.i18n.scanResume);
		} else {
			meta = ALO.i18n.readyScan;
			$('#alo-scan-start').text(ALO.i18n.scanStart);
		}
		if (state.stale) {
			meta += ' — ' + ALO.i18n.staleMap;
		}
		$('#alo-scan-meta').text(meta);
	}

	function renderRows(items) {
		var $tb = $('#alo-tbody');
		$tb.empty();
		selected = {};
		updateBulkBar();

		if (!items || !items.length) {
			$tb.append('<tr class="alo-empty-row"><td colspan="8">' + escapeHtml(ALO.i18n.noResults) + '</td></tr>');
			return;
		}

		items.forEach(function (row) {
			var own = row.ownership || {};
			var on = !!row.autoload_on;
			var isCore = !!row.is_core || own.owner_type === 'core';
			var isCritical = !!row.is_critical;
			var statusClass = own.status || 'not_found';
			if (isCore) {
				statusClass = 'core';
			}

			var method = own.method && own.method !== 'none' ? own.method : '';
			var ownerHtml =
				'<span class="alo-owner-name">' +
				escapeHtml(own.display_name || '—') +
				'</span>' +
				(method ? '<span class="alo-owner-meta">' + escapeHtml(method) + '</span>' : '');

			var toggleLabel = on ? ALO.i18n.toggleOff : ALO.i18n.toggleOn;
			var toggleClass = on ? 'alo-btn-toggle-off' : 'alo-btn-toggle-on';
			var toggleBtn =
				'<button type="button" class="alo-btn alo-btn-sm alo-toggle ' +
				toggleClass +
				'" data-option="' +
				escapeHtml(row.option_name) +
				'" data-enabled="' +
				(on ? '0' : '1') +
				'" data-core="' +
				(isCore ? '1' : '0') +
				'" data-critical="' +
				(isCritical ? '1' : '0') +
				'">' +
				escapeHtml(toggleLabel) +
				'</button>';

			var check =
				'<label class="alo-check">' +
				'<input type="checkbox" class="alo-row-check" value="' +
				escapeHtml(row.option_name) +
				'" data-core="' +
				(isCore ? '1' : '0') +
				'" data-critical="' +
				(isCritical ? '1' : '0') +
				'" ' +
				(on ? '' : 'disabled') +
				' />' +
				'<span class="alo-check-ui" aria-hidden="true"></span>' +
				'</label>';

			var trClass = isCritical ? 'alo-row-critical' : '';
			var criticalTag = isCritical
				? '<span class="alo-critical-tag">' + escapeHtml(ALO.i18n.critical) + '</span>'
				: '';

			var tr =
				'<tr class="' +
				trClass +
				'" data-option="' +
				escapeHtml(row.option_name) +
				'">' +
				'<td class="col-check">' +
				check +
				'</td>' +
				'<td class="alo-option-name">' +
				escapeHtml(row.option_name) +
				criticalTag +
				'</td>' +
				'<td class="alo-size-cell">' +
				escapeHtml(row.size_human) +
				'</td>' +
				'<td class="alo-autoload-cell">' +
				badge(on ? 'on' : 'off', on ? ALO.i18n.toggleOn : ALO.i18n.toggleOff) +
				'</td>' +
				'<td>' +
				ownerHtml +
				'</td>' +
				'<td>' +
				badge(statusClass, own.status_label || '—') +
				'</td>' +
				'<td>' +
				badge(own.confidence || 'none', own.confidence_label || '—') +
				'</td>' +
				'<td>' +
				toggleBtn +
				'</td>' +
				'</tr>';

			$tb.append(tr);
		});

		$('#alo-check-all').prop('checked', false).prop('indeterminate', false);
	}

	function loadList() {
		syncActivePresetFromFilters();

		$('#alo-tbody').html(
			'<tr class="alo-loading-row"><td colspan="8"><span class="alo-spinner"></span> ' +
				escapeHtml(ALO.i18n.loading) +
				'</td></tr>'
		);

		post('alo_list_options', getFilterParams())
			.done(function (res) {
				if (!res || !res.success) {
					var msg = res && res.data && res.data.message ? res.data.message : ALO.i18n.error;
					$('#alo-tbody').html('<tr class="alo-empty-row"><td colspan="8">' + escapeHtml(msg) + '</td></tr>');
					return;
				}
				var d = res.data || {};
				if (d.total_autoload_human) {
					$('#alo-stat-autoload-size').text(d.total_autoload_human);
				}
				if (typeof d.total !== 'undefined' && $('#alo-filter-autoload').val() === 'on') {
					$('#alo-stat-autoload-count').text(d.total);
				}
				renderRows(d.items || []);
			})
			.fail(function (xhr) {
				var msg = ALO.i18n.error;
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				$('#alo-tbody').html('<tr class="alo-empty-row"><td colspan="8">' + escapeHtml(msg) + '</td></tr>');
			});
	}

	function renderInsights(items) {
		var $grid = $('#alo-insights-grid');
		$grid.empty();

		if (!items || !items.length) {
			$grid.append(
				'<div class="alo-insight alo-insight-ok">' +
					'<p class="alo-insight-title">' +
					escapeHtml(ALO.i18n.noResults) +
					'</p>' +
					'</div>'
			);
			return;
		}

		items.forEach(function (item) {
			var level = item.level || 'info';
			var applyBtn = '';
			if (item.preset) {
				applyBtn =
					'<button type="button" class="alo-btn alo-btn-sm alo-btn-ghost alo-insight-apply" data-preset="' +
					escapeHtml(item.preset) +
					'">' +
					escapeHtml(ALO.i18n.applyTip) +
					'</button>';
			}

			$grid.append(
				'<div class="alo-insight alo-insight-' +
					escapeHtml(level) +
					'">' +
					'<p class="alo-insight-title">' +
					escapeHtml(item.title || '') +
					'</p>' +
					'<p class="alo-insight-body">' +
					escapeHtml(item.body || '') +
					'</p>' +
					applyBtn +
					'</div>'
			);
		});
	}

	function loadInsights() {
		$('#alo-insights-grid').html(
			'<div class="alo-insight alo-insight-loading"><span class="alo-spinner"></span> ' +
				escapeHtml(ALO.i18n.loading) +
				'</div>'
		);

		post('alo_insights')
			.done(function (res) {
				if (!res || !res.success) {
					$('#alo-insights-grid').html(
						'<div class="alo-insight alo-insight-warn">' +
							'<p class="alo-insight-body">' +
							escapeHtml(ALO.i18n.error) +
							'</p>' +
							'</div>'
					);
					return;
				}
				renderInsights((res.data && res.data.items) || []);
			})
			.fail(function () {
				$('#alo-insights-grid').html(
					'<div class="alo-insight alo-insight-warn">' +
						'<p class="alo-insight-body">' +
						escapeHtml(ALO.i18n.error) +
						'</p>' +
						'</div>'
				);
			});
	}

	function buildCsvContent(rows) {
		return rows
			.map(function (row) {
				return row
					.map(function (cell) {
						var s = String(cell == null ? '' : cell);
						if (/[",\n\r]/.test(s)) {
							return '"' + s.replace(/"/g, '""') + '"';
						}
						return s;
					})
					.join(',');
			})
			.join('\r\n');
	}

	function downloadCsv(rows, filename) {
		if (!rows || !rows.length) {
			window.alert(ALO.i18n.noResults);
			return;
		}
		var content = buildCsvContent(rows);
		var blob = new Blob(['\ufeff' + content], { type: 'text/csv;charset=utf-8;' });
		var url = URL.createObjectURL(blob);
		var link = document.createElement('a');
		link.href = url;
		link.download = filename || 'autoloadoper-export.csv';
		document.body.appendChild(link);
		link.click();
		document.body.removeChild(link);
		URL.revokeObjectURL(url);
	}

	function exportCsv() {
		var $btn = $('#alo-export-csv').prop('disabled', true).addClass('is-busy');
		var params = getFilterParams();
		params.limit = 500;
		params.offset = 0;

		post('alo_export_csv', params)
			.done(function (res) {
				$btn.prop('disabled', false).removeClass('is-busy');
				if (!res || !res.success) {
					var msg = res && res.data && res.data.message ? res.data.message : ALO.i18n.error;
					window.alert(msg);
					return;
				}
				var d = res.data || {};
				downloadCsv(d.rows || [], d.filename || 'autoloadoper-export.csv');
			})
			.fail(function (xhr) {
				$btn.prop('disabled', false).removeClass('is-busy');
				var msg = ALO.i18n.error;
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msg = xhr.responseJSON.data.message;
				}
				window.alert(msg);
			});
	}

	function renderHistory(items) {
		var $tb = $('#alo-history-tbody');
		$tb.empty();

		if (!items || !items.length) {
			$tb.append(
				'<tr class="alo-empty-row"><td colspan="7">' + escapeHtml(ALO.i18n.historyEmpty) + '</td></tr>'
			);
			return;
		}

		items.forEach(function (row) {
			var pills = '';
			if (row.is_critical) {
				pills += '<span class="alo-pill alo-pill-critical">' + escapeHtml(ALO.i18n.critical) + '</span>';
			} else if (row.is_core) {
				pills += '<span class="alo-pill alo-pill-core">Core</span>';
			}
			if (row.bulk) {
				pills += '<span class="alo-pill alo-pill-bulk">' + escapeHtml(ALO.i18n.bulk) + '</span>';
			}

			var actionCls = row.action === 'on' ? 'alo-action-on' : 'alo-action-off';
			var restoreBtn = row.can_restore
				? '<button type="button" class="alo-btn alo-btn-sm alo-btn-restore alo-history-restore" data-id="' +
				  escapeHtml(row.id) +
				  '" data-option="' +
				  escapeHtml(row.option_name) +
				  '">' +
				  escapeHtml(ALO.i18n.restore) +
				  '</button>'
				: '<span class="alo-muted-dash">—</span>';

			var deleteBtn =
				'<button type="button" class="alo-btn alo-btn-sm alo-btn-ghost alo-history-delete" data-id="' +
				escapeHtml(row.id) +
				'" data-option="' +
				escapeHtml(row.option_name) +
				'">' +
				escapeHtml(ALO.i18n.remove) +
				'</button>';

			var tr =
				'<tr>' +
				'<td>' +
				escapeHtml(row.time_human || '—') +
				'</td>' +
				'<td><span class="alo-option-name">' +
				escapeHtml(row.option_name) +
				'</span>' +
				(pills ? '<span class="alo-history-meta">' + pills + '</span>' : '') +
				'</td>' +
				'<td class="' +
				actionCls +
				'">' +
				escapeHtml(row.action_label || row.action) +
				'</td>' +
				'<td>' +
				escapeHtml(row.user_login || '—') +
				'</td>' +
				'<td class="alo-size-cell">' +
				escapeHtml(row.size_human || '—') +
				'</td>' +
				'<td>' +
				restoreBtn +
				'</td>' +
				'<td>' +
				deleteBtn +
				'</td>' +
				'</tr>';

			$tb.append(tr);
		});
	}

	function loadHistory() {
		$('#alo-history-tbody').html(
			'<tr class="alo-loading-row"><td colspan="7"><span class="alo-spinner"></span> ' +
				escapeHtml(ALO.i18n.loading) +
				'</td></tr>'
		);

		post('alo_history_list', { limit: 100 })
			.done(function (res) {
				if (!res || !res.success) {
					$('#alo-history-tbody').html(
						'<tr class="alo-empty-row"><td colspan="7">' + escapeHtml(ALO.i18n.error) + '</td></tr>'
					);
					return;
				}
				renderHistory((res.data && res.data.items) || []);
			})
			.fail(function () {
				$('#alo-history-tbody').html(
					'<tr class="alo-empty-row"><td colspan="7">' + escapeHtml(ALO.i18n.error) + '</td></tr>'
				);
			});
	}

	function scheduleScanChunk(delay) {
		stopScanTimers();
		scanTimer = setTimeout(runScanLoop, delay || 150);
	}

	function runScanLoop() {
		if (!scanning) {
			return;
		}

		post('alo_scan_chunk')
			.done(function (res) {
				if (!res || !res.success) {
					scanRetries += 1;
					if (scanRetries <= MAX_SCAN_RETRIES) {
						$('#alo-scan-meta').text(ALO.i18n.scanning + ' (retry ' + scanRetries + ')');
						scheduleScanChunk(600 * scanRetries);
						return;
					}
					scanning = false;
					$('#alo-scan-meta').text(ALO.i18n.error);
					return;
				}

				scanRetries = 0;
				var state = res.data || {};
				updateScanUi(state);

				if (state.status === 'error') {
					scanning = false;
					return;
				}

				if (state.busy) {
					scheduleScanChunk(700);
					return;
				}

				if (state.status === 'done') {
					scanning = false;
					loadList();
					loadInsights();
					return;
				}

				scheduleScanChunk(120);
			})
			.fail(function () {
				scanRetries += 1;
				if (scanning && scanRetries <= MAX_SCAN_RETRIES) {
					$('#alo-scan-meta').text(ALO.i18n.scanning + ' (retry ' + scanRetries + ')');
					scheduleScanChunk(700 * scanRetries);
					return;
				}
				scanning = false;
				$('#alo-scan-meta').text(ALO.i18n.error);
			});
	}

	function startScan(force) {
		if (scanning) {
			return;
		}
		scanning = true;
		scanRetries = 0;
		$('#alo-scan-meta').text(ALO.i18n.scanning);

		post('alo_scan_start', { force: force ? 1 : 0 })
			.done(function (res) {
				if (!res || !res.success) {
					scanning = false;
					var msg = res && res.data && res.data.message ? res.data.message : ALO.i18n.error;
					$('#alo-scan-meta').text(msg);
					return;
				}
				var state = res.data || {};
				updateScanUi(state);
				if (state.status === 'error') {
					scanning = false;
					return;
				}
				if (state.status === 'done') {
					scanning = false;
					loadList();
					loadInsights();
					return;
				}
				runScanLoop();
			})
			.fail(function () {
				scanning = false;
				$('#alo-scan-meta').text(ALO.i18n.error);
			});
	}

	function runBulkOff() {
		var names = selectedNames();
		if (!names.length) {
			return;
		}

		var meta = names.map(function (name) {
			var $input = $('#alo-tbody .alo-row-check')
				.filter(function () {
					return $(this).val() === name;
				})
				.first();
			return {
				name: name,
				is_core: String($input.data('core')) === '1',
				is_critical: String($input.data('critical')) === '1'
			};
		});

		var consent = askDisableConsent(meta);
		if (!consent.ok) {
			return;
		}

		var $btn = $('#alo-bulk-off').prop('disabled', true).addClass('is-busy');

		post('alo_bulk_autoload', {
			option_names: JSON.stringify(names),
			enabled: 0,
			confirm_critical: consent.confirmCritical ? 1 : 0
		})
			.done(function (res) {
				$btn.prop('disabled', false).removeClass('is-busy');
				if (!res || !res.success) {
					window.alert(ALO.i18n.error);
					return;
				}
				var d = res.data || {};
				var msg = d.message || ALO.i18n.bulkDone;
				if (d.needs_consent && d.needs_consent.length) {
					msg += '\n\n' + ALO.i18n.bulkNeedsConsent + '\n' + d.needs_consent.join('\n');
				}
				window.alert(msg);
				clearSelection();
				loadList();
				loadHistory();
				loadInsights();
			})
			.fail(function (xhr) {
				$btn.prop('disabled', false).removeClass('is-busy');
				var msgFail = ALO.i18n.error;
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msgFail = xhr.responseJSON.data.message;
				}
				window.alert(msgFail);
			});
	}

	function runHistoryDelete($btn, id, option) {
		if (!window.confirm(ALO.i18n.confirmHistoryDelete + '\n' + option)) {
			return;
		}

		$btn.addClass('is-busy');
		post('alo_history_delete', { history_id: id })
			.done(function (res) {
				$btn.removeClass('is-busy');
				if (!res || !res.success) {
					var msgFail = res && res.data && res.data.message ? res.data.message : ALO.i18n.error;
					window.alert(msgFail);
					return;
				}
				window.alert((res.data && res.data.message) || ALO.i18n.remove);
				loadHistory();
			})
			.fail(function (xhr) {
				$btn.removeClass('is-busy');
				var msgFail = ALO.i18n.error;
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msgFail = xhr.responseJSON.data.message;
				}
				window.alert(msgFail);
			});
	}

	function runHistoryClear() {
		if (!window.confirm(ALO.i18n.confirmHistoryClear)) {
			return;
		}

		var $btn = $('#alo-history-clear').prop('disabled', true).addClass('is-busy');
		post('alo_history_clear')
			.done(function (res) {
				$btn.prop('disabled', false).removeClass('is-busy');
				if (!res || !res.success) {
					window.alert(ALO.i18n.error);
					return;
				}
				window.alert((res.data && res.data.message) || ALO.i18n.remove);
				loadHistory();
			})
			.fail(function (xhr) {
				$btn.prop('disabled', false).removeClass('is-busy');
				var msgFail = ALO.i18n.error;
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msgFail = xhr.responseJSON.data.message;
				}
				window.alert(msgFail);
			});
	}

	function runHistoryPurge() {
		if (!window.confirm(ALO.i18n.confirmHistoryPurge)) {
			return;
		}

		var $btn = $('#alo-history-purge').prop('disabled', true).addClass('is-busy');
		post('alo_history_purge')
			.done(function (res) {
				$btn.prop('disabled', false).removeClass('is-busy');
				if (!res || !res.success) {
					window.alert(ALO.i18n.error);
					return;
				}
				window.alert((res.data && res.data.message) || ALO.i18n.remove);
				loadHistory();
			})
			.fail(function (xhr) {
				$btn.prop('disabled', false).removeClass('is-busy');
				var msgFail = ALO.i18n.error;
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					msgFail = xhr.responseJSON.data.message;
				}
				window.alert(msgFail);
			});
	}

	$(function () {
		if (typeof ALO === 'undefined') {
			return;
		}

		if (ALO.isRtl) {
			$('.alo-wrap').addClass('alo-rtl');
		}

		updateScanUi(ALO.scan || {});
		markActivePreset(activePreset);
		loadList();
		loadHistory();
		loadInsights();

		$('#alo-refresh').on('click', loadList);
		$('#alo-export-csv').on('click', exportCsv);
		$('#alo-insights-refresh').on('click', loadInsights);
		$('#alo-history-refresh').on('click', loadHistory);
		$('#alo-history-clear').on('click', runHistoryClear);
		$('#alo-history-purge').on('click', runHistoryPurge);

		$('.alo-preset').on('click', function () {
			var preset = $(this).data('preset');
			applyPreset(preset);
		});

		$(document).on('click', '.alo-insight-apply', function () {
			var preset = $(this).data('preset');
			if (preset) {
				applyPreset(preset);
			}
		});

		$('#alo-filter-search').on('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				loadList();
			}
		});

		$('#alo-scan-start').on('click', function () {
			startScan(false);
		});
		$('#alo-scan-restart').on('click', function () {
			if (scanning) {
				return;
			}
			startScan(true);
		});

		$('#alo-check-all').on('change', function () {
			var checked = $(this).is(':checked');
			$('#alo-tbody .alo-row-check:not(:disabled)').each(function () {
				$(this).prop('checked', checked);
				var name = $(this).val();
				if (checked) {
					selected[name] = true;
				} else {
					delete selected[name];
				}
			});
			updateBulkBar();
		});

		$(document).on('change', '.alo-row-check', function () {
			var name = $(this).val();
			if ($(this).is(':checked')) {
				selected[name] = true;
			} else {
				delete selected[name];
			}
			updateBulkBar();
		});

		$('#alo-bulk-clear').on('click', clearSelection);
		$('#alo-bulk-off').on('click', runBulkOff);

		$(document).on('click', '.alo-toggle', function () {
			var $btn = $(this);
			if ($btn.hasClass('is-busy')) {
				return;
			}

			var option = $btn.data('option');
			var enabled = String($btn.data('enabled')) === '1';
			var isCore = String($btn.data('core')) === '1';
			var isCritical = String($btn.data('critical')) === '1';
			var confirmCritical = false;

			if (!enabled) {
				var consent = askDisableConsent([{ name: option, is_core: isCore, is_critical: isCritical }]);
				if (!consent.ok) {
					return;
				}
				confirmCritical = consent.confirmCritical;
			} else {
				if (!window.confirm(ALO.i18n.confirmOn + '\n' + option)) {
					return;
				}
			}

			$btn.addClass('is-busy');

			post('alo_toggle_autoload', {
				option_name: option,
				enabled: enabled ? 1 : 0,
				confirm_critical: confirmCritical ? 1 : 0
			})
				.done(function (res) {
					$btn.removeClass('is-busy');
					if (!res || !res.success) {
						var msgFail = res && res.data && res.data.message ? res.data.message : ALO.i18n.error;
						if (res && res.data && res.data.needs_critical_consent) {
							msgFail = ALO.i18n.criticalConsentFailed;
						}
						window.alert(msgFail);
						return;
					}
					loadList();
					loadHistory();
					loadInsights();
				})
				.fail(function (xhr) {
					$btn.removeClass('is-busy');
					var msgFail = ALO.i18n.error;
					if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						msgFail = xhr.responseJSON.data.message;
					}
					window.alert(msgFail);
				});
		});

		$(document).on('click', '.alo-history-restore', function () {
			var $btn = $(this);
			if ($btn.hasClass('is-busy')) {
				return;
			}
			var id = $btn.data('id');
			var option = $btn.data('option');
			if (!window.confirm(ALO.i18n.confirmRestore + '\n' + option)) {
				return;
			}
			$btn.addClass('is-busy');
			post('alo_history_restore', { history_id: id })
				.done(function (res) {
					$btn.removeClass('is-busy');
					if (!res || !res.success) {
						var msgFail = res && res.data && res.data.message ? res.data.message : ALO.i18n.error;
						window.alert(msgFail);
						return;
					}
					window.alert((res.data && res.data.message) || ALO.i18n.restored);
					loadList();
					loadHistory();
					loadInsights();
				})
				.fail(function (xhr) {
					$btn.removeClass('is-busy');
					var msgFail = ALO.i18n.error;
					if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						msgFail = xhr.responseJSON.data.message;
					}
					window.alert(msgFail);
				});
		});

		$(document).on('click', '.alo-history-delete', function () {
			var $btn = $(this);
			if ($btn.hasClass('is-busy')) {
				return;
			}
			runHistoryDelete($btn, $btn.data('id'), $btn.data('option'));
		});
	});
})(jQuery);
