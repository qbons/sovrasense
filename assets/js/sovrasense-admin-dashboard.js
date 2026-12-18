/**
 * SovraSense - Two-Tab Admin Dashboard Charts, Shopper Journeys & Table Renderer
 */
(function () {
	'use strict';

	if (typeof window.sovrasenseDashboardConfig === 'undefined') {
		return;
	}

	var cfg = window.sovrasenseDashboardConfig;
	var charts = {};
	var latestData = null;

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function formatCurrency(val) {
		var num = Number(val) || 0;
		return cfg.currency + num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}

	function renderTableRows(tbodyId, rows, colCount, emptyText, rowBuilder) {
		var tbody = document.getElementById(tbodyId);
		if (!tbody) {
			return;
		}
		if (!Array.isArray(rows) || rows.length === 0) {
			tbody.innerHTML = '<tr><td colspan="' + colCount + '" style="color:#64748b;">' + escapeHtml(emptyText) + '</td></tr>';
			return;
		}
		tbody.innerHTML = rows.map(rowBuilder).join('');
	}

	function destroyChart(key) {
		if (charts[key]) {
			charts[key].destroy();
			charts[key] = null;
		}
	}

	function initTabs() {
		var tabBtns = document.querySelectorAll('.ss-tab-btn');
		var panels = document.querySelectorAll('.ss-tab-panel');

		function activateTab(tabName) {
			tabBtns.forEach(function (btn) {
				var active = btn.getAttribute('data-tab') === tabName;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			panels.forEach(function (panel) {
				panel.classList.toggle('is-active', panel.id === 'ss-tab-' + tabName);
			});

			// Resize/re-render charts cleanly when switching tabs so hidden canvases size properly.
			if (latestData) {
				renderCharts(latestData);
			}
		}

		tabBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				var target = btn.getAttribute('data-tab') || 'website';
				window.location.hash = target;
				activateTab(target);
			});
		});

		var initialHash = (window.location.hash || '').replace('#', '');
		if (initialHash === 'ecommerce' || initialHash === 'website') {
			activateTab(initialHash);
		}
	}

	function renderCharts(data) {
		if (typeof window.Chart === 'undefined') {
			return;
		}

		var wcActive = Boolean(data.woocommerce_active);

		// 1. Website Tab: Visitors & Pageviews Line Chart
		destroyChart('webTrend');
		var webTrendCtx = document.getElementById('ss-web-trend-chart');
		if (webTrendCtx && Array.isArray(data.daily_series)) {
			charts.webTrend = new window.Chart(webTrendCtx, {
				type: 'line',
				data: {
					labels: data.daily_series.map(function (d) {
						return d.date;
					}),
					datasets: [
						{
							label: 'Unique Visitors',
							data: data.daily_series.map(function (d) {
								return d.sessions;
							}),
							borderColor: '#0b131e',
							backgroundColor: 'rgba(11, 19, 30, 0.08)',
							tension: 0.32,
							fill: true
						},
						{
							label: 'Pageviews',
							data: data.daily_series.map(function (d) {
								return d.pageviews;
							}),
							borderColor: '#b5b82e',
							backgroundColor: 'rgba(226, 229, 91, 0.14)',
							tension: 0.32
						}
					]
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					interaction: { mode: 'index', intersect: false },
					scales: { y: { beginAtZero: true } }
				}
			});
		}

		// 2. Website Tab: Traffic Sources Doughnut
		destroyChart('sources');
		var srcCtx = document.getElementById('ss-sources-chart');
		if (srcCtx && Array.isArray(data.traffic_sources)) {
			charts.sources = new window.Chart(srcCtx, {
				type: 'doughnut',
				data: {
					labels: data.traffic_sources.map(function (s) {
						return s.source;
					}),
					datasets: [
						{
							data: data.traffic_sources.map(function (s) {
								return Number(s.sessions) || 0;
							}),
							backgroundColor: ['#0b131e', '#e2e55b', '#16a34a', '#0ea5e9', '#64748b', '#cbd5e1']
						}
					]
				},
				options: {
					responsive: true,
					maintainAspectRatio: false
				}
			});
		}

		// 3. Website Tab: Devices Doughnut
		destroyChart('devices');
		var devCtx = document.getElementById('ss-devices-chart');
		if (devCtx && Array.isArray(data.devices)) {
			charts.devices = new window.Chart(devCtx, {
				type: 'doughnut',
				data: {
					labels: data.devices.map(function (d) {
						return d.device_type;
					}),
					datasets: [
						{
							data: data.devices.map(function (d) {
								return Number(d.sessions) || 0;
							}),
							backgroundColor: ['#0b131e', '#e2e55b', '#16a34a', '#94a3b8']
						}
					]
				},
				options: {
					responsive: true,
					maintainAspectRatio: false
				}
			});
		}

		// 4. eCommerce Tab Charts (Only when WooCommerce is active)
		if (wcActive) {
			destroyChart('ecomTrend');
			var ecomTrendCtx = document.getElementById('ss-ecom-trend-chart');
			if (ecomTrendCtx && Array.isArray(data.daily_series)) {
				charts.ecomTrend = new window.Chart(ecomTrendCtx, {
					type: 'line',
					data: {
						labels: data.daily_series.map(function (d) {
							return d.date;
						}),
						datasets: [
							{
								label: 'Revenue (' + cfg.currency + ')',
								data: data.daily_series.map(function (d) {
									return d.revenue;
								}),
								borderColor: '#16a34a',
								backgroundColor: 'rgba(22, 163, 74, 0.1)',
								tension: 0.32,
								fill: true,
								yAxisID: 'y'
							},
							{
								label: 'Orders',
								data: data.daily_series.map(function (d) {
									return d.orders;
								}),
								borderColor: '#0b131e',
								tension: 0.32,
								yAxisID: 'y1'
							}
						]
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						interaction: { mode: 'index', intersect: false },
						scales: {
							y: { type: 'linear', position: 'left', beginAtZero: true },
							y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } }
						}
					}
				});
			}

			destroyChart('funnel');
			var funnelCtx = document.getElementById('ss-funnel-chart');
			if (funnelCtx && data.funnel) {
				charts.funnel = new window.Chart(funnelCtx, {
					type: 'bar',
					data: {
						labels: ['Visitors', 'Product View', 'Add to Cart', 'Begin Checkout', 'Tracked Purchase'],
						datasets: [
							{
								label: 'Unique Sessions',
								data: [
									data.funnel.sessions || 0,
									data.funnel.product_view || 0,
									data.funnel.add_to_cart || 0,
									data.funnel.begin_checkout || 0,
									data.funnel.purchase || 0
								],
								backgroundColor: ['#0b131e', '#1e2e45', '#475569', '#b5b82e', '#16a34a'],
								borderRadius: 6
							}
						]
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						plugins: { legend: { display: false } },
						scales: { y: { beginAtZero: true } }
					}
				});
			}
		}
	}

	function renderJourneyTimeline(journeys, index) {
		var box = document.getElementById('ss-journey-viewer');
		if (!box) {
			return;
		}
		if (!Array.isArray(journeys) || journeys.length === 0 || !journeys[index]) {
			box.innerHTML = '<p style="color:#64748b;margin:0;">No product or checkout session journeys recorded yet.</p>';
			return;
		}

		var j = journeys[index];
		var outcomeLabel = {
			purchased: '<span class="ss-badge ss-badge-active">Purchased</span>',
			abandoned: '<span class="ss-badge ss-badge-warn">Abandoned Cart</span>',
			checkout_started: '<span class="ss-badge ss-badge-indigo">Reached Checkout</span>',
			cart_added: '<span class="ss-badge ss-badge-paused">Added to Cart</span>',
			browsing: '<span class="ss-badge ss-badge-paused">Browsing</span>'
		}[j.outcome] || '';

		var metaBar =
			'<div class="ss-journey-meta">' +
			'<div><strong>' + escapeHtml(j.label) + '</strong> ' + outcomeLabel + '</div>' +
			'<div style="color:#64748b;font-size:12px;">' + escapeHtml(j.source) + ' · ' + escapeHtml(j.device) + (j.cart_total > 0 ? ' · Cart: <strong>' + formatCurrency(j.cart_total) + '</strong>' : '') + '</div>' +
			'</div>';

		var stepsHtml = (j.steps || []).map(function (st) {
			var isError = st.type === 'checkout_error' || st.type === 'invalid_coupon';
			var isPurchase = st.type === 'purchase';
			var stepClass = isError ? 'is-error' : isPurchase ? 'is-success' : '';
			return (
				'<div class="ss-journey-step ' + stepClass + '">' +
				'<span class="ss-step-time">' + escapeHtml(st.time) + '</span>' +
				'<span class="ss-step-dot"></span>' +
				'<div class="ss-step-body"><strong>' + escapeHtml(st.label) + '</strong>' +
				(st.detail ? ' <span>— ' + escapeHtml(st.detail) + '</span>' : '') +
				'</div></div>'
			);
		}).join('');

		box.innerHTML = metaBar + '<div class="ss-journey-steps">' + stepsHtml + '</div>';
	}

	function renderDashboard(data) {
		latestData = data;
		var wcActive = Boolean(data.woocommerce_active);
		var kpis = data.kpis || {};
		var vitals = data.web_vitals || {};
		var eng = data.engagement || {};
		var ms = eng.milestone_reach || {};

		// --- TAB 1: WEBSITE & CONTENT KPIs ---
		document.getElementById('kpi-sessions').textContent = (kpis.sessions || 0).toLocaleString();
		document.getElementById('kpi-pageviews').textContent = (kpis.pageviews || 0).toLocaleString() + ' pageviews';

		document.getElementById('kpi-dwell').textContent = eng.samples ? eng.avg_seconds + 's' : '—';
		document.getElementById('kpi-engaged-rate').textContent = eng.samples ? 'Engaged rate: ' + eng.engaged_rate + '%' : 'No engagement samples yet';

		document.getElementById('kpi-scroll').textContent = eng.samples ? eng.avg_scroll_pct + '%' : '—';
		document.getElementById('kpi-scroll-75').textContent = eng.samples ? '75%+ depth reached: ' + (ms['75'] || 0) + '%' : 'Scroll depth tracking active';

		document.getElementById('kpi-lcp').textContent = vitals.lcp_ms != null ? vitals.lcp_ms + ' ms' : '—';
		document.getElementById('kpi-ttfb').textContent = vitals.ttfb_ms != null ? 'TTFB: ' + vitals.ttfb_ms + ' ms' : 'Waiting for samples';

		// Web Vitals & Depth Card
		document.getElementById('vital-ttfb').textContent = vitals.ttfb_ms != null ? vitals.ttfb_ms + ' ms' : '—';
		document.getElementById('vital-load').textContent = vitals.load_ms != null ? vitals.load_ms + ' ms' : '—';
		document.getElementById('vital-lcp-cls').textContent =
			(vitals.lcp_ms != null ? vitals.lcp_ms + 'ms' : '—') + ' / ' + (vitals.cls != null ? vitals.cls : '—');
		document.getElementById('eng-milestones').textContent = eng.samples
			? (ms['25'] || 0) + '% / ' + (ms['50'] || 0) + '% / ' + (ms['75'] || 0) + '% / ' + (ms['100'] || 0) + '%'
			: '—';
		document.getElementById('vital-samples').textContent =
			'Based on ' + (vitals.samples || 0) + ' performance and ' + (eng.samples || 0) + ' engagement samples.';

		// Browsers
		var browsersBox = document.getElementById('ss-browsers-list');
		if (browsersBox && Array.isArray(data.browsers)) {
			browsersBox.innerHTML = data.browsers
				.map(function (b) {
					return '<span class="ss-pill">' + escapeHtml(b.browser) + ': <strong>' + escapeHtml(b.sessions) + '</strong></span>';
				})
				.join('');
		}

		// Content & SEO Performance
		renderTableRows('tbl-content', data.content_performance, 6, 'No page or article views recorded yet.', function (c) {
			var metaParts = [];
			if (c.focus_keyword) {
				metaParts.push('KW: ' + escapeHtml(c.focus_keyword));
			}
			if (Array.isArray(c.categories) && c.categories.length > 0) {
				metaParts.push(escapeHtml(c.categories.join(', ')));
			}
			if (Number(c.word_count) > 0) {
				metaParts.push(escapeHtml(c.word_count) + 'w (~' + escapeHtml(c.reading_time_min) + 'm read)');
			}
			var subLine = metaParts.length
				? '<br><small style="color:#64748b;">' + metaParts.join(' · ') + '</small>'
				: '';

			return (
				'<tr><td><strong>' +
				escapeHtml(c.title) +
				'</strong>' +
				subLine +
				'</td><td><span class="ss-badge ss-badge-active">' +
				escapeHtml(c.post_type) +
				'</span></td><td><strong>' +
				escapeHtml(c.views) +
				'</strong></td><td>' +
				escapeHtml(c.unique_visitors) +
				'</td><td>' +
				escapeHtml(c.avg_dwell_sec) +
				's</td><td>' +
				escapeHtml(c.avg_scroll_pct) +
				'%</td></tr>'
			);
		});

		renderTableRows('tbl-search', data.search_terms, 4, 'No site searches recorded yet.', function (s) {
			return (
				'<tr><td><code>' +
				escapeHtml(s.query) +
				'</code></td><td>' +
				escapeHtml(s.searches) +
				'</td><td>' +
				escapeHtml(s.avg_results) +
				'</td><td>' +
				escapeHtml(s.zero_results) +
				'</td></tr>'
			);
		});

		renderTableRows('tbl-custom-events', data.custom_events, 3, 'No custom events triggered in this period.', function (e) {
			return (
				'<tr><td><strong>' +
				escapeHtml(e.event_name) +
				'</strong></td><td>' +
				escapeHtml(e.hits) +
				'</td><td>' +
				escapeHtml(e.unique_users) +
				'</td></tr>'
			);
		});

		renderTableRows('tbl-campaigns', data.campaigns, 4, 'No UTM campaign sessions recorded yet.', function (u) {
			return (
				'<tr><td>' +
				escapeHtml(u.utm_source) +
				'</td><td>' +
				escapeHtml(u.utm_medium) +
				'</td><td>' +
				escapeHtml(u.utm_campaign) +
				'</td><td><strong>' +
				escapeHtml(u.sessions) +
				'</strong></td></tr>'
			);
		});

		renderTableRows('tbl-geo', data.locations, 3, 'No geographic data recorded yet.', function (g) {
			return (
				'<tr><td>' +
				escapeHtml(g.country) +
				'</td><td>' +
				escapeHtml(g.region) +
				'</td><td><strong>' +
				escapeHtml(g.sessions) +
				'</strong></td></tr>'
			);
		});

		// --- TAB 2: ECOMMERCE & STORE KPIs & TABLES ---
		if (wcActive) {
			document.getElementById('kpi-revenue').textContent = formatCurrency(kpis.revenue);
			document.getElementById('kpi-orders').textContent = (kpis.orders || 0) + ' completed/processing orders';
			document.getElementById('kpi-conv').textContent = (kpis.conversion_rate || 0) + '%';
			document.getElementById('kpi-tracked-purchases').textContent = (kpis.tracked_purchases || 0) + ' tracked storefront checkouts';
			document.getElementById('kpi-aov').textContent = formatCurrency(kpis.avg_order_value);
			document.getElementById('kpi-abandon').textContent = (kpis.abandonment_rate || 0) + '%';
			document.getElementById('kpi-abandon-val').textContent = 'Abandoned value: ' + formatCurrency(kpis.abandoned_value);

			// Shopper Journeys Selector & Timeline
			var journeys = Array.isArray(data.shopper_journeys) ? data.shopper_journeys : [];
			var jSelect = document.getElementById('ss-journey-selector');
			if (jSelect) {
				if (journeys.length === 0) {
					jSelect.innerHTML = '<option value="0">No checkout journeys yet</option>';
				} else {
					jSelect.innerHTML = journeys
						.map(function (j, idx) {
							return '<option value="' + idx + '">' + escapeHtml(j.label + ' (' + j.outcome + ' · ' + j.steps.length + ' steps)') + '</option>';
						})
						.join('');
					jSelect.onchange = function () {
						renderJourneyTimeline(journeys, Number(jSelect.value) || 0);
					};
				}
			}
			renderJourneyTimeline(journeys, 0);

			// Checkout Friction & Payment Methods
			var friction = data.checkout_friction || {};
			var pmBox = document.getElementById('ss-payment-methods-list');
			if (pmBox) {
				var methods = Array.isArray(friction.payment_methods) ? friction.payment_methods : [];
				pmBox.innerHTML = methods.length
					? methods
							.map(function (m) {
								return '<span class="ss-pill">Payment: <strong>' + escapeHtml(m.method) + '</strong> (' + escapeHtml(m.selections) + ')</span>';
							})
							.join('')
					: '<span class="ss-pill">No payment method selections recorded yet.</span>';
			}

			renderTableRows('tbl-friction', friction.top_issues, 3, 'No checkout validation errors or failed coupons recorded.', function (f) {
				var badgeClass = f.type === 'Coupon' ? 'ss-badge-paused' : 'ss-badge-active';
				return (
					'<tr><td><span class="ss-badge ' +
					badgeClass +
					'">' +
					escapeHtml(f.type) +
					'</span></td><td>' +
					escapeHtml(f.detail) +
					'</td><td><strong>' +
					escapeHtml(f.hits) +
					'</strong></td></tr>'
				);
			});

			// Top Products
			renderTableRows('tbl-products', data.top_products, 6, 'No product activity recorded yet.', function (p) {
				var stockBadge = '';
				if (p.stock_status === 'outofstock') {
					stockBadge = '<span class="ss-badge ss-badge-paused">Out of stock</span>';
				} else if (p.stock_qty !== null && p.stock_qty <= 5) {
					stockBadge = '<span class="ss-badge ss-badge-paused">Low (' + escapeHtml(p.stock_qty) + ')</span>';
				} else {
					stockBadge = '<span class="ss-badge ss-badge-active">In stock</span>';
				}

				var refundNote = Number(p.refund_count) > 0
					? ' <small style="color:#dc2626;">(-' + escapeHtml(p.refund_count) + ' ref)</small>'
					: '';

				return (
					'<tr><td>' +
					escapeHtml(p.product_name) +
					' <small style="color:#64748b;">(' + escapeHtml(p.ctr) + '% CTR)</small></td><td>' +
					escapeHtml(p.impressions) +
					'</td><td>' +
					escapeHtml(p.views) +
					'</td><td><strong>' +
					escapeHtml(p.units_sold) +
					'</strong>' +
					refundNote +
					'</td><td><strong>' +
					formatCurrency(p.net_revenue) +
					'</strong></td><td>' +
					stockBadge +
					'</td></tr>'
				);
			});

			// Abandoned Carts
			renderTableRows('tbl-carts', data.abandoned_carts, 4, 'No active or abandoned carts in this period.', function (c) {
				var email = c.customer_email ? escapeHtml(c.customer_email) : '<em>Guest shopper</em>';
				var badgeClass = c.status === 'abandoned' ? 'ss-badge-paused' : 'ss-badge-active';
				return (
					'<tr><td>' +
					email +
					'</td><td><strong>' +
					formatCurrency(c.cart_total) +
					'</strong></td><td><span class="ss-badge ' +
					badgeClass +
					'">' +
					escapeHtml(c.status) +
					'</span></td><td><small>' +
					escapeHtml(c.updated_at) +
					'</small></td></tr>'
				);
			});
		}

		renderCharts(data);
	}

	function loadReport(forceRefresh) {
		var daysEl = document.getElementById('ss-date-range');
		var days = daysEl ? daysEl.value : '7';
		var url = cfg.endpoint + '?days=' + encodeURIComponent(days) + (forceRefresh ? '&refresh=1' : '');

		window
			.fetch(url, {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce }
			})
			.then(function (r) {
				return r.json();
			})
			.then(renderDashboard)
			.catch(function (err) {
				console.error('SovraSense Dashboard error:', err);
			});
	}

	document.addEventListener('DOMContentLoaded', function () {
		initTabs();

		var rangeSelect = document.getElementById('ss-date-range');
		var refreshBtn = document.getElementById('ss-refresh-btn');

		if (rangeSelect) {
			rangeSelect.addEventListener('change', function () {
				loadReport(false);
			});
		}
		if (refreshBtn) {
			refreshBtn.addEventListener('click', function () {
				loadReport(true);
			});
		}

		loadReport(true);
	});
})();