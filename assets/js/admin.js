/**
 * WebMNS Inventory Bridge - Admin SPA & AJAX Logic
 */
(function ($) {
	'use strict';

	function showToast(message, isError) {
		var $toast = $('<div class="wcssp-toast"></div>').text(message);
		if (isError) {
			$toast.css('background', '#dc2626');
		}
		$('#wcssp-toast-container').append($toast);
		setTimeout(function () {
			$toast.fadeOut(300, function () {
				$(this).remove();
			});
		}, 3500);
	}

	// SPA Tab Switching
	$('.wcssp-tab-btn').on('click', function () {
		var target = $(this).data('tab');
		$('.wcssp-tab-btn').removeClass('active');
		$(this).addClass('active');
		$('.wcssp-tab-panel').removeClass('active');
		$('#' + target).addClass('active');
	});


	// Save Settings
	$('#wcssp-settings-form').on('submit', function (e) {
		e.preventDefault();
		var $btn = $('#wcssp-btn-save');
		var origText = $btn.text();
		$btn.prop('disabled', true).text(wcsspAdmin.i18n.saving);

		$.post(wcsspAdmin.ajaxUrl, $(this).serialize() + '&action=wcssp_save_settings&nonce=' + encodeURIComponent(wcsspAdmin.nonce), function (res) {
			$btn.prop('disabled', false).text(origText);
			if (res && res.success) {
				showToast(res.data.message, false);
				var hasUrl = ($('#wcssp_sheet_url').val() || '').trim() !== '';
				$('.wcssp-kpi-card').first().find('.wcssp-kpi-value').text(hasUrl ? wcsspAdmin.i18n.linked : wcsspAdmin.i18n.awaiting);
			} else {
				showToast(res && res.data && res.data.message ? res.data.message : 'Error', true);
			}
		});
	});

	// Test Google Sheet Connection & Preview Rows
	$('#wcssp-btn-test-sheet').on('click', function () {
		var $btn = $(this);
		var origText = $btn.text();
		$btn.prop('disabled', true).text(wcsspAdmin.i18n.testing);

		$.post(wcsspAdmin.ajaxUrl, {
			action: 'wcssp_test_sheet',
			nonce: wcsspAdmin.nonce,
			sheet_url: $('#wcssp_sheet_url').val(),
			sheet_gid: $('#wcssp_sheet_gid').val()
		}, function (res) {
			$btn.prop('disabled', false).text(origText);
			if (res && res.success) {
				showToast(res.data.message, false);
				var headers = res.data.headers || [];
				var rows = res.data.preview_rows || [];
				var html = '<table class="wcssp-table"><thead><tr>';
				headers.forEach(function (h) {
					html += '<th>' + $('<div>').text(h).html() + '</th>';
				});
				html += '</tr></thead><tbody>';
				rows.forEach(function (r) {
					html += '<tr>';
					headers.forEach(function (h) {
						html += '<td>' + $('<div>').text(r[h] || '').html() + '</td>';
					});
					html += '</tr>';
				});
				html += '</tbody></table>';
				$('#wcssp-sheet-preview-box').html(html).slideDown(200);
			} else {
				showToast(res && res.data && res.data.message ? res.data.message : wcsspAdmin.i18n.connFailed, true);
			}
		});
	});

	// Run Dry-Run or Live Sync
	function triggerSync(isDryRun) {
		var $box = $('#wcssp-sync-results-container');
		$box.html('<p>' + $('<div>').text(wcsspAdmin.i18n.syncing).html() + '</p>').show();

		$.post(wcsspAdmin.ajaxUrl, {
			action: 'wcssp_run_sync',
			nonce: wcsspAdmin.nonce,
			dry_run: isDryRun ? 'true' : 'false'
		}, function (res) {
			if (res && res.success) {
				var d = res.data;
				var title = d.dry_run ? wcsspAdmin.i18n.dryRunTitle : wcsspAdmin.i18n.liveRunTitle;
				var i18n = wcsspAdmin.i18n;
				var html = '<h3>' + $('<div>').text(title).html() + '</h3>';
				html += '<p><strong>' + $('<div>').text(i18n.updated).html() + '</strong> ' + d.updated_count + ' | <strong>' + $('<div>').text(i18n.skipped).html() + '</strong> ' + d.skipped_count + ' | ' + (i18n.guardBlocked ? '<strong>' + $('<div>').text(i18n.guardBlocked).html() + '</strong> ' + d.guard_blocked_count + ' | ' : '') + '<strong>' + $('<div>').text(i18n.time).html() + '</strong> ' + d.duration_ms + ' ms</p>';
				html += '<table class="wcssp-table"><thead><tr><th>' + $('<div>').text(i18n.colSku).html() + '</th><th>' + $('<div>').text(i18n.colProduct).html() + '</th><th>' + $('<div>').text(i18n.colStatus).html() + '</th><th>' + $('<div>').text(i18n.colOldPrice).html() + '</th><th>' + $('<div>').text(i18n.colNewPrice).html() + '</th><th>' + $('<div>').text(i18n.colOldStock).html() + '</th><th>' + $('<div>').text(i18n.colNewStock).html() + '</th><th>' + $('<div>').text(i18n.colNote).html() + '</th></tr></thead><tbody>';
				(d.diffs || []).forEach(function (item) {
					html += '<tr>';
					html += '<td><code>' + $('<div>').text(item.sku).html() + '</code></td>';
					html += '<td>' + $('<div>').text(item.name).html() + '</td>';
					html += '<td>' + $('<div>').text(item.status).html() + '</td>';
					html += '<td>' + $('<div>').text(item.old_price).html() + '</td>';
					html += '<td><strong>' + $('<div>').text(item.new_price).html() + '</strong></td>';
					html += '<td>' + $('<div>').text(item.old_stock).html() + '</td>';
					html += '<td><strong>' + $('<div>').text(item.new_stock).html() + '</strong></td>';
					html += '<td>' + $('<div>').text(item.note).html() + '</td>';
					html += '</tr>';
				});
				html += '</tbody></table>';
				$box.html(html);
				showToast(title, false);
			} else {
				var errMsg = res && res.data && res.data.message ? res.data.message : wcsspAdmin.i18n.syncFailed;
				$box.html('<p class="wcssp-text-danger">' + $('<div>').text(errMsg).html() + '</p>');
				showToast(errMsg, true);
			}
		}).fail(function () {
			$box.hide().empty();
			showToast(wcsspAdmin.i18n.netError, true);
		});
	}

	$('#wcssp-btn-dry-run').on('click', function () {
		triggerSync(true);
	});

	$('#wcssp-btn-live-sync').on('click', function () {
		triggerSync(false);
	});


	// Clear Logs
	$('#wcssp-btn-clear-logs').on('click', function () {
		$.post(wcsspAdmin.ajaxUrl, {
			action: 'wcssp_clear_logs',
			nonce: wcsspAdmin.nonce
		}, function (res) {
			if (res && res.success) {
				showToast(res.data.message, false);
				window.location.reload();
			}
		});
	});
})(jQuery);
