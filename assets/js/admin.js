(function () {
	'use strict';

	function initCoaderhubRelayAdmin() {
		var tabs = document.querySelectorAll('.sb-tab');
		var panels = document.querySelectorAll('.sb-panel');

		function activateTab(tabName) {
			tabs.forEach(function (t) {
				var active = t.getAttribute('data-tab') === tabName;
				t.classList.toggle('is-active', active);
				t.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			panels.forEach(function (p) {
				p.classList.toggle('is-active', p.getAttribute('data-panel') === tabName);
			});
			try {
				sessionStorage.setItem('sbOaiActiveTab', tabName);
			} catch (e) {}
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function (e) {
				e.preventDefault();
				var target = tab.getAttribute('data-tab');
				activateTab(target);
				if (window.history && window.history.replaceState) {
					var url = new URL(window.location.href);
					url.searchParams.set('tab', target);
					window.history.replaceState({}, '', url.toString());
				}
			});
		});

		try {
			var params = new URLSearchParams(window.location.search);
			var urlTab = params.get('tab');
			var savedTab = urlTab || sessionStorage.getItem('sbOaiActiveTab');
			if (savedTab && document.querySelector('.sb-tab[data-tab="' + savedTab + '"]')) {
				activateTab(savedTab);
			}
		} catch (e) {}

		// API key visibility toggle
		var apiKeyInput = document.getElementById('sb-api-key');
		var toggleKeyBtn = document.getElementById('sb-toggle-key');
		if (apiKeyInput && toggleKeyBtn) {
			toggleKeyBtn.addEventListener('click', function () {
				apiKeyInput.type = apiKeyInput.type === 'password' ? 'text' : 'password';
			});
		}

		// CF7 target mode toggle
		var cf7Mode = document.getElementById('sb-cf7-mode');
		var cf7List = document.getElementById('sb-cf7-forms-list');
		if (cf7Mode && cf7List) {
			var syncCf7List = function () {
				cf7List.style.display = cf7Mode.value === 'selected' ? 'block' : 'none';
			};
			syncCf7List();
			cf7Mode.addEventListener('change', syncCf7List);
		}

		// GF target mode toggle
		var gfMode = document.getElementById('sb-gf-mode');
		var gfList = document.getElementById('sb-gf-forms-list');
		if (gfMode && gfList) {
			var syncGfList = function () {
				gfList.style.display = gfMode.value === 'selected' ? 'block' : 'none';
			};
			syncGfList();
			gfMode.addEventListener('change', syncGfList);
		}

		// Consent mode toggle
		var consentMode = document.getElementById('sb-consent-mode');
		var cookieFields = document.getElementById('sb-cookie-consent-fields');
		if (consentMode && cookieFields) {
			var syncCookieFields = function () {
				cookieFields.style.display = consentMode.value === 'cookie' ? 'block' : 'none';
			};
			syncCookieFields();
			consentMode.addEventListener('change', syncCookieFields);
		}

		// CMP quick presets
		var presetBtns = document.querySelectorAll('.sb-cmp-preset');
		presetBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				presetBtns.forEach(function (b) { b.classList.remove('is-selected'); });
				btn.classList.add('is-selected');
				var nameEl = document.getElementById('sb-cookie-name');
				var matchEl = document.getElementById('sb-cookie-match');
				var valEl = document.getElementById('sb-cookie-value');
				if (nameEl) nameEl.value = btn.getAttribute('data-name') || '';
				if (matchEl) matchEl.value = btn.getAttribute('data-match') || 'equals';
				if (valEl) valEl.value = btn.getAttribute('data-val') || '';
			});
		});

		// Copy to clipboard buttons
		document.querySelectorAll('.sb-copy-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var text = btn.getAttribute('data-copy') || '';
				if (!text || !navigator.clipboard) return;
				navigator.clipboard.writeText(text).then(function () {
					var orig = btn.textContent;
					btn.textContent = 'Copied!';
					setTimeout(function () { btn.textContent = orig; }, 1400);
				});
			});
		});

		// AJAX: Test Connection (Dry-Run Ping)
		var testBtn = document.getElementById('sb-test-connection-btn');
		var testResult = document.getElementById('sb-test-result');
		if (testBtn && testResult && window.sbOaiAdmin) {
			testBtn.addEventListener('click', function () {
				testBtn.disabled = true;
				testResult.textContent = sbOaiAdmin.i18n.testing;
				testResult.style.color = '#64748b';

				var formData = new FormData();
				formData.append('action', 'sb_oai_test_connection');
				formData.append('nonce', sbOaiAdmin.nonce);

				fetch(sbOaiAdmin.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						testBtn.disabled = false;
						if (res.success) {
							testResult.textContent = '✓ ' + (res.data && res.data.message ? res.data.message : 'OK');
							testResult.style.color = '#059669';
						} else {
							testResult.textContent = '✕ ' + (res.data && res.data.message ? res.data.message : 'Error');
							testResult.style.color = '#dc2626';
						}
					})
					.catch(function () {
						testBtn.disabled = false;
						testResult.textContent = sbOaiAdmin.i18n.networkError;
						testResult.style.color = '#dc2626';
					});
			});
		}

		// AJAX: Manual Retry
		document.querySelectorAll('.sb-retry-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (!window.sbOaiAdmin) return;
				var rowId = btn.getAttribute('data-row-id');
				btn.disabled = true;
				btn.textContent = sbOaiAdmin.i18n.retrying;

				var formData = new FormData();
				formData.append('action', 'sb_oai_retry_event');
				formData.append('nonce', sbOaiAdmin.nonce);
				formData.append('row_id', rowId);

				fetch(sbOaiAdmin.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function () { window.location.reload(); })
					.catch(function () { btn.disabled = false; });
			});
		});

		// AJAX: Clear Logs
		var clearBtn = document.getElementById('sb-clear-logs-btn');
		if (clearBtn && window.sbOaiAdmin) {
			clearBtn.addEventListener('click', function () {
				if (!window.confirm(sbOaiAdmin.i18n.confirmClear)) return;

				var formData = new FormData();
				formData.append('action', 'sb_oai_clear_logs');
				formData.append('nonce', sbOaiAdmin.nonce);

				fetch(sbOaiAdmin.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' })
					.then(function () { window.location.reload(); });
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initCoaderhubRelayAdmin);
	} else {
		initCoaderhubRelayAdmin();
	}
})();
