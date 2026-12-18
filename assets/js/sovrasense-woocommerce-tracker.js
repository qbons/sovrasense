/**
 * SovraSense - WooCommerce Storefront Interaction & Checkout Friction Tracker
 * Note: Cart snapshots, checkout email association, and purchase conversions are
 * handled strictly server-side via verified WooCommerce sessions and hooks.
 */
(function () {
	'use strict';

	if (typeof window.sovraSense === 'undefined') {
		return;
	}

	var config = window.sovraSense.getConfig();
	var context = config.context || {};
	var wcData = config.wc || {};

	// 1. Product View
	if (context.page_type === 'product' && Number(context.product_id) > 0) {
		var titleEl = document.querySelector('.product_title, h1.wp-block-post-title, h1');
		window.sovraSense.track(
			'product_view',
			'Product View',
			{
				product_name: titleEl ? titleEl.textContent.trim() : document.title
			},
			Number(context.product_id)
		);
	}

	// 2. Product Impressions (capped at 50 unique IDs per batch)
	function extractProductIdFromCard(card) {
		var marker = card.querySelector('[data-sovrasense-product-id]');
		if (marker) {
			return Number(marker.getAttribute('data-sovrasense-product-id')) || 0;
		}
		var dataIdEl = card.hasAttribute('data-product_id')
			? card
			: card.querySelector('[data-product_id], [data-product-id]');
		if (dataIdEl) {
			return Number(dataIdEl.getAttribute('data-product_id') || dataIdEl.getAttribute('data-product-id')) || 0;
		}
		var classMatch = (card.className || '').match(/\bpost-(\d+)\b/);
		return classMatch ? Number(classMatch[1]) : 0;
	}

	function initProductImpressions() {
		if (typeof IntersectionObserver === 'undefined') {
			return;
		}

		var seenProductIds = {};
		var pendingImpressions = [];
		var impressionTimer = null;

		function flushImpressions() {
			impressionTimer = null;
			if (pendingImpressions.length === 0) {
				return;
			}
			var ids = pendingImpressions.splice(0, 50);
			window.sovraSense.track('product_impressions', 'Product Impressions', {
				product_ids: ids,
				count: ids.length,
				list_type: context.is_search ? 'search_results' : context.page_type
			});
			if (pendingImpressions.length > 0) {
				impressionTimer = window.setTimeout(flushImpressions, 1200);
			}
		}

		var observer = new IntersectionObserver(
			function (entries) {
				entries.forEach(function (entry) {
					if (!entry.isIntersecting) {
						return;
					}
					var productId = extractProductIdFromCard(entry.target);
					observer.unobserve(entry.target);

					if (productId > 0 && !seenProductIds[productId]) {
						seenProductIds[productId] = true;
						pendingImpressions.push(productId);
					}
				});

				if (pendingImpressions.length > 0 && !impressionTimer) {
					impressionTimer = window.setTimeout(flushImpressions, 1200);
				}
			},
			{ threshold: 0.4 }
		);

		var cards = document.querySelectorAll('li.product, .wc-block-grid__product, li.wc-block-product');
		cards.forEach(function (card) {
			observer.observe(card);
		});
	}

	// 3. Site Search Terms & Result Clicks
	if (context.is_search && context.search_query) {
		window.sovraSense.track('search', 'Site Search', {
			query: context.search_query,
			results_count: Number(context.search_count) || 0,
			zero_results: (Number(context.search_count) || 0) === 0
		});

		document.addEventListener('click', function (e) {
			var link = e.target.closest('a');
			if (!link) {
				return;
			}
			var card = link.closest('li.product, .wc-block-grid__product, li.wc-block-product');
			if (!card) {
				return;
			}
			var productId = extractProductIdFromCard(card);
			if (productId > 0) {
				window.sovraSense.track(
					'search_result_click',
					'Search Result Click',
					{
						query: context.search_query,
						target_url: link.href
					},
					productId
				);
			}
		});
	}

	// 4. Add to Cart & Coupon Friction Telemetry (cart state synced server-side)
	if (window.jQuery) {
		window.jQuery(document.body).on('added_to_cart', function (event, fragments, cartHash, $button) {
			var productId = $button && $button.data ? Number($button.data('product_id')) || 0 : 0;
			var qty = $button && $button.data ? Number($button.data('quantity')) || 1 : 1;

			window.sovraSense.track(
				'add_to_cart',
				'Add to Cart',
				{ quantity: qty, source: 'classic_ajax' },
				productId
			);
		});
	}

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form || !form.matches('form.cart')) {
			return;
		}
		var addBtn = form.querySelector('[name="add-to-cart"]');
		var qtyInput = form.querySelector('input[name="quantity"]');
		var productId = addBtn ? Number(addBtn.value) || Number(context.product_id) || 0 : Number(context.product_id) || 0;
		var qty = qtyInput ? Number(qtyInput.value) || 1 : 1;

		if (productId > 0) {
			window.sovraSense.track(
				'add_to_cart',
				'Add to Cart',
				{ quantity: qty, source: 'classic_form' },
				productId
			);
		}
	});

	var lastAttemptedCoupon = '';
	document.addEventListener(
		'submit',
		function (e) {
			var form = e.target;
			if (!form) {
				return;
			}
			var couponInput = form.querySelector('input[name="coupon_code"], input#wc-block-components-totals-coupon__input-coupon, input[id*="coupon"]');
			if (couponInput && couponInput.value) {
				lastAttemptedCoupon = couponInput.value.trim();
			}
		},
		true
	);

	if (typeof window.fetch === 'function') {
		var origFetch = window.fetch;
		window.fetch = function (resource, init) {
			var url = typeof resource === 'string' ? resource : (resource && resource.url) || '';
			var promise = origFetch.apply(this, arguments);

			if (url.indexOf('/wc/store/') !== -1 && url.indexOf('/cart') !== -1) {
				promise
					.then(function (response) {
						if (!response) {
							return null;
						}
						if (!response.ok && url.indexOf('/cart/apply-coupon') !== -1) {
							var failedCode = lastAttemptedCoupon;
							if (init && init.body) {
								try {
									var parsedBody = JSON.parse(init.body);
									if (parsedBody && parsedBody.code) {
										failedCode = String(parsedBody.code).trim();
									}
								} catch (e) {}
							}
							response
								.clone()
								.json()
								.then(function (errJson) {
									window.sovraSense.track('invalid_coupon', 'Invalid Coupon Attempt', {
										coupon_code: failedCode || '(unknown)',
										error_message: (errJson && errJson.message ? String(errJson.message) : 'Invalid coupon').slice(0, 180),
										source: 'wc_blocks'
									});
								})
								.catch(function () {});
							return null;
						}

						if (!response.ok) {
							return null;
						}
						return response.clone().json();
					})
					.then(function (json) {
						if (!json || !Array.isArray(json.items)) {
							return;
						}
						if (url.indexOf('/cart/add-item') !== -1 && init && init.body) {
							try {
								var reqBody = JSON.parse(init.body);
								window.sovraSense.track(
									'add_to_cart',
									'Add to Cart',
									{ quantity: Number(reqBody.quantity) || 1, source: 'wc_blocks' },
									Number(reqBody.id) || 0
								);
							} catch (e) {}
						}
					})
					.catch(function () {});
			}

			return promise;
		};
	}

	// 5. Checkout Funnel, Verified Email Capture, Friction Errors & Payment Methods
	if (context.page_type === 'checkout' || context.page_type === 'cart') {
		var seenErrorMessages = {};

		function recordNoticeText(rawText, source) {
			var cleanText = (rawText || '').replace(/\s+/g, ' ').trim();
			if (!cleanText || seenErrorMessages[cleanText]) {
				return;
			}
			seenErrorMessages[cleanText] = true;

			if (/coupon/i.test(cleanText)) {
				window.sovraSense.track('invalid_coupon', 'Invalid Coupon Attempt', {
					coupon_code: lastAttemptedCoupon || '(unknown)',
					error_message: cleanText.slice(0, 180),
					source: source
				});
			} else if (context.page_type === 'checkout') {
				window.sovraSense.track('checkout_error', 'Checkout Validation Error', {
					error_message: cleanText.slice(0, 180),
					source: source
				});
			}
		}

		if (window.jQuery) {
			window.jQuery(document.body).on('checkout_error', function (event, errorMessage) {
				var tmp = document.createElement('div');
				tmp.innerHTML = errorMessage || '';
				var items = tmp.querySelectorAll('li');
				if (items.length > 0) {
					items.forEach(function (li) {
						recordNoticeText(li.textContent, 'classic_checkout');
					});
				} else {
					recordNoticeText(tmp.textContent, 'classic_checkout');
				}
			});
		}

		if (typeof MutationObserver !== 'undefined') {
			var noticeObserver = new MutationObserver(function () {
				var errorNodes = document.querySelectorAll(
					'.woocommerce-error li, .wc-block-components-notice-banner.is-error .wc-block-components-notice-banner__content, .wc-block-components-validation-error p'
				);
				errorNodes.forEach(function (node) {
					recordNoticeText(node.textContent, 'dom_notice');
				});
			});

			if (document.body) {
				noticeObserver.observe(document.body, { childList: true, subtree: true });
			}
		}
	}

	if (context.page_type === 'checkout') {
		window.sovraSense.track('begin_checkout', 'Begin Checkout', {
			cart_total: wcData.cart ? Number(wcData.cart.cart_total) || 0 : 0,
			currency: (wcData.cart && wcData.cart.currency) || context.currency || 'USD'
		});

		var lastCapturedEmail = '';
		document.addEventListener(
			'focusout',
			function (e) {
				if (!window.sovraSense.hasFullConsent() || !wcData.checkoutEmailEndpoint || !wcData.restNonce) {
					return;
				}
				var target = e.target;
				if (!target || !target.matches('#billing_email, input[name="billing_email"], #email, input[type="email"]')) {
					return;
				}
				var email = (target.value || '').trim();
				if (email && email !== lastCapturedEmail && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
					lastCapturedEmail = email;
					window.fetch(wcData.checkoutEmailEndpoint, {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': wcData.restNonce
						},
						body: JSON.stringify({ email: email }),
						keepalive: true
					}).catch(function () {});
				}
			},
			true
		);

		var lastPaymentMethod = '';
		document.addEventListener(
			'change',
			function (e) {
				var target = e.target;
				if (!target || !target.matches('input[name="payment_method"], input[name="radio-control-wc-payment-method-options"]')) {
					return;
				}
				var method = (target.value || '').trim();
				if (method && method !== lastPaymentMethod) {
					lastPaymentMethod = method;
					window.sovraSense.track('payment_method_selected', 'Payment Method Selected', {
						payment_method: method
					});
				}
			},
			true
		);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initProductImpressions);
	} else {
		initProductImpressions();
	}
})();
