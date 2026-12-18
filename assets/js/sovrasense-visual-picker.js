/**
 * SovraSense - Storefront Visual Element Picker (Admin Only)
 */
(function () {
	'use strict';

	if (typeof window.sovrasensePickerConfig === 'undefined') {
		return;
	}

	var cfg = window.sovrasensePickerConfig;
	var isPaused = false;
	var selectedEl = null;

	var highlightBox = document.createElement('div');
	highlightBox.id = 'sovrasense-picker-highlight';
	Object.assign(highlightBox.style, {
		position: 'fixed',
		pointerEvents: 'none',
		border: '2px solid #4f46e5',
		background: 'rgba(79, 70, 229, 0.14)',
		borderRadius: '4px',
		zIndex: '999997',
		display: 'none',
		transition: 'all 0.06s ease-out'
	});
	document.body.appendChild(highlightBox);

	var toolbar = document.createElement('div');
	toolbar.id = 'sovrasense-picker-toolbar';
	Object.assign(toolbar.style, {
		position: 'fixed',
		bottom: '20px',
		right: '20px',
		background: '#0f172a',
		color: '#f8fafc',
		padding: '12px 16px',
		borderRadius: '10px',
		boxShadow: '0 10px 28px rgba(15, 23, 42, 0.35)',
		zIndex: '999999',
		fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
		fontSize: '13px',
		display: 'flex',
		alignItems: 'center',
		gap: '12px'
	});
	toolbar.innerHTML =
		'<span><strong>SovraSense Picker:</strong> Click any element to track it</span>' +
		'<a href="' +
		cfg.adminUrl +
		'" style="background:#4f46e5;color:#fff;text-decoration:none;padding:6px 12px;border-radius:6px;font-weight:600;">Back to Rules</a>';
	document.body.appendChild(toolbar);

	var modal = document.createElement('div');
	modal.id = 'sovrasense-picker-modal';
	Object.assign(modal.style, {
		position: 'fixed',
		top: '50%',
		left: '50%',
		transform: 'translate(-50%, -50%)',
		width: '400px',
		maxWidth: '92vw',
		background: '#fff',
		color: '#0f172a',
		padding: '22px',
		borderRadius: '12px',
		boxShadow: '0 16px 42px rgba(15, 23, 42, 0.35)',
		zIndex: '1000000',
		fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
		fontSize: '13px',
		display: 'none'
	});
	modal.innerHTML =
		'<h3 style="margin:0 0 14px;font-size:16px;font-weight:700;">Create Custom Event Rule</h3>' +
		'<label style="display:block;margin-bottom:4px;font-weight:600;">Event Name</label>' +
		'<input id="sovrasense-pick-name" type="text" placeholder="e.g., Promo Banner Click" style="width:100%;padding:8px;margin-bottom:12px;border:1px solid #cbd5e1;border-radius:6px;box-sizing:border-box;" />' +
		'<label style="display:block;margin-bottom:4px;font-weight:600;">Interaction Trigger</label>' +
		'<select id="sovrasense-pick-trigger" style="width:100%;padding:8px;margin-bottom:12px;border:1px solid #cbd5e1;border-radius:6px;box-sizing:border-box;">' +
		'<option value="click">Click</option>' +
		'<option value="submit">Form Submit</option>' +
		'<option value="change">Input / Dropdown Change</option>' +
		'</select>' +
		'<label style="display:block;margin-bottom:4px;font-weight:600;">Generated CSS Selector</label>' +
		'<input id="sovrasense-pick-selector" type="text" style="width:100%;padding:8px;margin-bottom:12px;border:1px solid #cbd5e1;border-radius:6px;font-family:monospace;box-sizing:border-box;" />' +
		'<label style="display:block;margin-bottom:14px;font-weight:400;">' +
		'<input id="sovrasense-pick-this-page" type="checkbox" /> Only track on this page (<code>' +
		window.location.pathname +
		'</code>)' +
		'</label>' +
		'<div id="sovrasense-pick-status" style="margin-bottom:10px;color:#dc2626;font-weight:600;"></div>' +
		'<div style="display:flex;justify-content:flex-end;gap:8px;">' +
		'<button id="sovrasense-pick-cancel" type="button" style="padding:8px 14px;border:1px solid #cbd5e1;background:#f8fafc;border-radius:6px;cursor:pointer;color:#0f172a;">Cancel</button>' +
		'<button id="sovrasense-pick-save" type="button" style="padding:8px 16px;border:none;background:#4f46e5;color:#fff;border-radius:6px;font-weight:600;cursor:pointer;">Save Event Rule</button>' +
		'</div>';
	document.body.appendChild(modal);

	function isPickerUI(el) {
		return el && (toolbar.contains(el) || modal.contains(el) || el === highlightBox);
	}

	function buildSelector(el) {
		if (!el || el.nodeType !== 1) {
			return '';
		}
		if (el.id && !/^\d/.test(el.id)) {
			return '#' + CSS.escape(el.id);
		}

		var parts = [];
		var current = el;
		while (current && current.nodeType === 1 && current !== document.body && parts.length < 4) {
			var tag = current.tagName.toLowerCase();
			if (current.id && !/^\d/.test(current.id)) {
				parts.unshift('#' + CSS.escape(current.id));
				break;
			}

			var classes = Array.from(current.classList || []).filter(function (c) {
				return c && !/^(active|hover|focus|open|selected)$/i.test(c);
			});

			var part = tag;
			if (classes.length > 0) {
				part += '.' + classes.slice(0, 2).map(CSS.escape).join('.');
			} else if (current.parentElement) {
				var siblings = Array.from(current.parentElement.children).filter(function (s) {
					return s.tagName === current.tagName;
				});
				if (siblings.length > 1) {
					part += ':nth-of-type(' + (siblings.indexOf(current) + 1) + ')';
				}
			}

			parts.unshift(part);
			current = current.parentElement;
		}

		return parts.join(' > ');
	}

	document.addEventListener(
		'mousemove',
		function (e) {
			if (isPaused || isPickerUI(e.target)) {
				highlightBox.style.display = 'none';
				return;
			}
			var rect = e.target.getBoundingClientRect();
			highlightBox.style.display = 'block';
			highlightBox.style.top = rect.top + 'px';
			highlightBox.style.left = rect.left + 'px';
			highlightBox.style.width = rect.width + 'px';
			highlightBox.style.height = rect.height + 'px';
		},
		true
	);

	document.addEventListener(
		'click',
		function (e) {
			if (isPickerUI(e.target) || isPaused) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();

			selectedEl = e.target;
			isPaused = true;
			highlightBox.style.display = 'none';

			var suggestedName = (selectedEl.innerText || selectedEl.getAttribute('aria-label') || selectedEl.tagName)
				.trim()
				.replace(/\s+/g, ' ')
				.slice(0, 40);

			document.getElementById('sovrasense-pick-name').value = suggestedName ? suggestedName + ' Click' : '';
			document.getElementById('sovrasense-pick-selector').value = buildSelector(selectedEl);
			document.getElementById('sovrasense-pick-trigger').value = selectedEl.tagName === 'FORM' ? 'submit' : 'click';
			document.getElementById('sovrasense-pick-status').textContent = '';
			modal.style.display = 'block';
		},
		true
	);

	document.getElementById('sovrasense-pick-cancel').addEventListener('click', function () {
		modal.style.display = 'none';
		isPaused = false;
	});

	document.getElementById('sovrasense-pick-save').addEventListener('click', function () {
		var name = document.getElementById('sovrasense-pick-name').value.trim();
		var trigger = document.getElementById('sovrasense-pick-trigger').value;
		var selector = document.getElementById('sovrasense-pick-selector').value.trim();
		var onlyThisPage = document.getElementById('sovrasense-pick-this-page').checked;
		var statusEl = document.getElementById('sovrasense-pick-status');

		if (!name || !selector) {
			statusEl.textContent = 'Please provide both an Event Name and a CSS Selector.';
			return;
		}

		statusEl.style.color = '#4f46e5';
		statusEl.textContent = 'Saving rule...';

		window.fetch(cfg.endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify({
				event_name: name,
				trigger_type: trigger,
				css_selector: selector,
				page_filter: onlyThisPage ? window.location.pathname : ''
			})
		})
			.then(function (res) {
				return res.json().then(function (data) {
					return { ok: res.ok, data: data };
				});
			})
			.then(function (result) {
				if (!result.ok) {
					statusEl.style.color = '#dc2626';
					statusEl.textContent = (result.data && result.data.message) || 'Failed to save rule.';
					return;
				}
				statusEl.style.color = '#16a34a';
				statusEl.textContent = 'Saved! Reloading to activate rule...';
				window.setTimeout(function () {
					var cleanUrl = new URL(window.location.href);
					cleanUrl.searchParams.delete('sovrasense_picker');
					window.location.href = cleanUrl.toString();
				}, 700);
			})
			.catch(function () {
				statusEl.style.color = '#dc2626';
				statusEl.textContent = 'Network error while saving rule.';
			});
	});
})();