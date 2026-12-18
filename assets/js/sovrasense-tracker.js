/**
 * SovraSense - Privacy-First Storefront Telemetry, Engagement & Event Batching Engine
 */
(function () {
	'use strict';

	if (typeof window.sovrasenseTrackerConfig === 'undefined') {
		return;
	}

	var config = window.sovrasenseTrackerConfig;
	var privacy = config.privacy || {};
	var consentMode = privacy.consent_mode || 'hybrid'; // 'hybrid' | 'strict' | 'optout'
	var COOKIE_NAME = 'sovrasense_session_id';
	var CONSENT_COOKIE = 'sovrasense_consent_analytics';
	var ATTR_STORAGE_KEY = 'sovrasense_session_attribution';

	var eventQueue = [];
	var flushTimer = null;
	var unloadMetricsSent = false;
	var initialPageviewSent = false;
	var vitals = { lcp: null, cls: 0 };

	var maxScrollPct = 0;
	var scrollMilestones = { 25: false, 50: false, 75: false, 100: false };
	var activeMs = 0;
	var lastVisibleStart = document.visibilityState === 'visible' ? Date.now() : null;
	var scrollTicking = false;

	function generateUUID() {
		if (window.crypto && typeof window.crypto.randomUUID === 'function') {
			return window.crypto.randomUUID();
		}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
			var r = (Math.random() * 16) | 0;
			var v = c === 'x' ? r : (r & 0x3) | 0x8;
			return v.toString(16);
		});
	}

	function getCookie(name) {
		var match = document.cookie.match(new RegExp('(^| )' + name + '=([^;]+)'));
		return match ? decodeURIComponent(match[2]) : '';
	}

	function setCookie(name, value, maxAgeSeconds) {
		var secure = window.location.protocol === 'https:' ? '; Secure' : '';
		document.cookie =
			name +
			'=' +
			encodeURIComponent(value) +
			'; max-age=' +
			maxAgeSeconds +
			'; path=/; SameSite=Lax' +
			secure;
	}

	function deleteCookie(name) {
		document.cookie = name + '=; max-age=0; path=/; SameSite=Lax';
	}

	function isGpcOrDntEnabled() {
		if (!privacy.respect_gpc_dnt) {
			return false;
		}
		return navigator.globalPrivacyControl === true || navigator.doNotTrack === '1' || window.doNotTrack === '1';
	}

	/**
	 * Determine current consent state: 'granted', 'denied', or 'unset'.
	 */
	function resolveConsentState() {
		if (isGpcOrDntEnabled()) {
			return 'denied';
		}

		// 1. Check SovraSense's own consent cookie.
		var localChoice = getCookie(CONSENT_COOKIE);
		if (localChoice === 'granted' || localChoice === 'denied') {
			return localChoice;
		}

		// 2. Sync with WP Consent API & popular CMPs if enabled.
		if (privacy.sync_external_cmp) {
			if (typeof window.wp_has_consent === 'function') {
				return window.wp_has_consent('statistics') ? 'granted' : 'unset';
			}
			if (window.Cookiebot && window.Cookiebot.consent) {
				return window.Cookiebot.consent.statistics ? 'granted' : 'denied';
			}
			var cmplzStats = getCookie('cmplz_statistics');
			if (cmplzStats === 'allow') {
				return 'granted';
			}
			if (cmplzStats === 'deny') {
				return 'denied';
			}
		}

		return consentMode === 'optout' ? 'granted' : 'unset';
	}

	var consentState = resolveConsentState();
	var ephemeralPageId = 'ephemeral_' + generateUUID();
	var currentSession = null;
	var sessionMeta = {};

	function hasFullTrackingConsent() {
		return consentState === 'granted';
	}

	function canSendCookieless() {
		return consentMode === 'hybrid' && consentState !== 'denied';
	}

	function canTrackAtAll() {
		return hasFullTrackingConsent() || canSendCookieless();
	}

	function initPersistentSession() {
		var existing = getCookie(COOKIE_NAME);
		var isNew = !existing;
		var sessionId = existing || generateUUID();
		setCookie(COOKIE_NAME, sessionId, config.sessionTimeout || 1800);
		currentSession = { id: sessionId, isNew: isNew };
		sessionMeta = getSessionAttribution(currentSession);
	}

	function classifyReferrer(referrer) {
		if (!referrer) {
			return 'direct';
		}
		try {
			var refHost = new URL(referrer).hostname.toLowerCase();
			var siteHost = (config.siteHost || window.location.hostname).toLowerCase();

			if (refHost === siteHost || refHost.endsWith('.' + siteHost)) {
				return 'direct';
			}
			if (/google\.|bing\.|yahoo\.|duckduckgo\.|baidu\.|yandex\.|ecosia\./i.test(refHost)) {
				return 'organic';
			}
			if (/facebook\.|instagram\.|t\.co|twitter\.|x\.com|linkedin\.|tiktok\.|pinterest\.|youtube\.|reddit\./i.test(refHost)) {
				return 'social';
			}
			return 'referral';
		} catch (e) {
			return 'direct';
		}
	}

	function getSessionAttribution(session) {
		try {
			var savedRaw = window.sessionStorage.getItem(ATTR_STORAGE_KEY);
			if (savedRaw && !session.isNew) {
				var saved = JSON.parse(savedRaw);
				if (saved && saved.session_uuid === session.id) {
					return saved.meta;
				}
			}
		} catch (e) {}

		var params = new URLSearchParams(window.location.search);
		var referrer = document.referrer || '';

		var meta = {
			referrer_type: classifyReferrer(referrer),
			referrer_url: referrer,
			utm_source: params.get('utm_source') || '',
			utm_medium: params.get('utm_medium') || '',
			utm_campaign: params.get('utm_campaign') || '',
			utm_term: params.get('utm_term') || '',
			utm_content: params.get('utm_content') || '',
			landing_page: window.location.href
		};

		try {
			window.sessionStorage.setItem(
				ATTR_STORAGE_KEY,
				JSON.stringify({ session_uuid: session.id, meta: meta })
			);
		} catch (e) {}

		return meta;
	}

	if (hasFullTrackingConsent()) {
		initPersistentSession();
	}

	var primaryObjectId = (config.context && (config.context.object_id || config.context.product_id)) || 0;

	function trackEvent(eventType, eventName, payload, objectId) {
		if (!eventType || !canTrackAtAll()) {
			return;
		}

		// In cookieless hybrid mode (prior to consent), block PII/cart-sync events.
		if (!hasFullTrackingConsent() && (eventType === 'cart_sync' || eventType === 'checkout_email')) {
			return;
		}

		if (hasFullTrackingConsent()) {
			if (!currentSession) {
				initPersistentSession();
			}
			setCookie(COOKIE_NAME, currentSession.id, config.sessionTimeout || 1800);
		}

		eventQueue.push({
			event_type: String(eventType),
			event_name: String(eventName || eventType),
			object_id: Number(objectId) || 0,
			page_url: window.location.href,
			payload: payload || {}
		});

		if (eventQueue.length >= 15) {
			flushQueue();
		} else if (!flushTimer) {
			flushTimer = window.setTimeout(flushQueue, config.flushInterval || 3000);
		}
	}

	function flushQueue() {
		if (flushTimer) {
			window.clearTimeout(flushTimer);
			flushTimer = null;
		}

		if (eventQueue.length === 0 || !canTrackAtAll()) {
			eventQueue = [];
			return;
		}

		var batch = eventQueue.splice(0, 50);
		var activeUuid = hasFullTrackingConsent() && currentSession ? currentSession.id : ephemeralPageId;
		var body = JSON.stringify({
			session_uuid: activeUuid,
			session: hasFullTrackingConsent() ? sessionMeta : {},
			events: batch
		});

		try {
			window.fetch(config.endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: body,
				keepalive: true
			}).catch(function () {
				if (navigator.sendBeacon) {
					navigator.sendBeacon(config.endpoint, new Blob([body], { type: 'application/json' }));
				}
			});
		} catch (e) {
			if (navigator.sendBeacon) {
				navigator.sendBeacon(config.endpoint, new Blob([body], { type: 'application/json' }));
			}
		}
	}

	function sendInitialPageviewOnce() {
		if (initialPageviewSent || !canTrackAtAll()) {
			return;
		}
		initialPageviewSent = true;

		trackEvent(
			'pageview',
			'Page View',
			{
				title: document.title,
				page_type: (config.context && config.context.page_type) || 'page',
				post_type: (config.context && config.context.post_type) || '',
				cookieless: !hasFullTrackingConsent(),
				screen: window.screen.width + 'x' + window.screen.height,
				language: navigator.language || ''
			},
			primaryObjectId
		);
	}

	function grantAnalyticsConsent() {
		consentState = 'granted';
		setCookie(CONSENT_COOKIE, 'granted', 180 * 86400);
		initPersistentSession();
		sendInitialPageviewOnce();
		hideBanner();
	}

	function revokeAnalyticsConsent() {
		consentState = 'denied';
		setCookie(CONSENT_COOKIE, 'denied', 180 * 86400);
		deleteCookie(COOKIE_NAME);
		currentSession = null;
		eventQueue = [];
		try {
			window.sessionStorage.removeItem(ATTR_STORAGE_KEY);
			window.sessionStorage.removeItem('sovrasense_last_cart_sig');
		} catch (e) {}
		hideBanner();
	}

	function setTriggerVisible(visible) {
		var trigger = document.getElementById('sovrasense-consent-reopen');
		if (trigger) {
			trigger.style.display = visible ? 'inline-flex' : 'none';
		}
	}

	function openConsentBanner() {
		var banner = document.getElementById('sovrasense-consent-banner');
		if (banner) {
			banner.style.display = 'block';
			setTriggerVisible(false);
		}
	}

	function hideBanner() {
		var banner = document.getElementById('sovrasense-consent-banner');
		if (banner) {
			banner.style.display = 'none';
		}
		if (!isGpcOrDntEnabled()) {
			setTriggerVisible(true);
		}
	}

	function showBannerIfNeeded() {
		var banner = document.getElementById('sovrasense-consent-banner');
		if (!banner) {
			return;
		}
		var savedChoice = getCookie(CONSENT_COOKIE);
		if (!savedChoice && !isGpcOrDntEnabled() && consentState === 'unset') {
			openConsentBanner();
		} else if (!isGpcOrDntEnabled()) {
			setTriggerVisible(true);
		}

		var acceptBtn = document.getElementById('sovrasense-consent-accept');
		var rejectBtn = document.getElementById('sovrasense-consent-reject');
		var reopenBtn = document.getElementById('sovrasense-consent-reopen');

		if (acceptBtn) {
			acceptBtn.addEventListener('click', grantAnalyticsConsent);
		}
		if (rejectBtn) {
			rejectBtn.addEventListener('click', revokeAnalyticsConsent);
		}
		if (reopenBtn) {
			reopenBtn.addEventListener('click', function (e) {
				e.preventDefault();
				openConsentBanner();
			});
		}
	}

	// Listen to WP Consent API & Cookiebot changes in real time.
	document.addEventListener('wp_listen_for_consent_change', function (e) {
		var detail = e.detail || {};
		if (detail.statistics === 'allow') {
			grantAnalyticsConsent();
		} else if (detail.statistics === 'deny') {
			revokeAnalyticsConsent();
		}
	});
	window.addEventListener('CookiebotOnAccept', function () {
		if (window.Cookiebot && window.Cookiebot.consent && window.Cookiebot.consent.statistics) {
			grantAnalyticsConsent();
		}
	});
	window.addEventListener('CookiebotOnDecline', revokeAnalyticsConsent);

	// Scroll & Web Vitals tracking.
	function updateScrollDepth() {
		scrollTicking = false;
		var docEl = document.documentElement;
		var bodyEl = document.body;
		var scrollTop = window.pageYOffset || docEl.scrollTop || (bodyEl && bodyEl.scrollTop) || 0;
		var viewportHeight = window.innerHeight || docEl.clientHeight || 0;
		var fullHeight = Math.max(docEl ? docEl.scrollHeight : 0, bodyEl ? bodyEl.scrollHeight : 0, viewportHeight);
		var pct = fullHeight <= viewportHeight ? 100 : Math.min(100, Math.round(((scrollTop + viewportHeight) / fullHeight) * 100));

		if (pct > maxScrollPct) {
			maxScrollPct = pct;
			[25, 50, 75, 100].forEach(function (milestone) {
				if (maxScrollPct >= milestone) {
					scrollMilestones[milestone] = true;
				}
			});
		}
	}

	function initEngagementTracking() {
		if (document.readyState === 'complete') {
			updateScrollDepth();
		} else {
			window.addEventListener('load', updateScrollDepth);
		}
		window.addEventListener(
			'scroll',
			function () {
				if (!scrollTicking) {
					scrollTicking = true;
					window.requestAnimationFrame(updateScrollDepth);
				}
			},
			{ passive: true }
		);
	}

	function initPerformanceObservers() {
		if (typeof PerformanceObserver === 'undefined') {
			return;
		}
		try {
			new PerformanceObserver(function (list) {
				var entries = list.getEntries();
				var lastEntry = entries[entries.length - 1];
				if (lastEntry) {
					vitals.lcp = Math.round(lastEntry.startTime);
				}
			}).observe({ type: 'largest-contentful-paint', buffered: true });
		} catch (e) {}

		try {
			new PerformanceObserver(function (list) {
				list.getEntries().forEach(function (entry) {
					if (!entry.hadRecentInput) {
						vitals.cls += entry.value;
					}
				});
			}).observe({ type: 'layout-shift', buffered: true });
		} catch (e) {}
	}

	function recordUnloadMetricsOnce() {
		if (unloadMetricsSent || !canTrackAtAll()) {
			return;
		}
		unloadMetricsSent = true;

		if (lastVisibleStart !== null) {
			activeMs += Date.now() - lastVisibleStart;
			lastVisibleStart = null;
		}
		updateScrollDepth();

		var activeSeconds = Math.max(0, Math.round(activeMs / 1000));
		var reachedMilestones = [25, 50, 75, 100].filter(function (m) {
			return scrollMilestones[m];
		});

		trackEvent(
			'page_engagement',
			'Page Engagement',
			{
				page_type: (config.context && config.context.page_type) || 'page',
				post_type: (config.context && config.context.post_type) || '',
				active_seconds: activeSeconds,
				max_scroll_pct: maxScrollPct,
				milestones: reachedMilestones,
				is_engaged: activeSeconds >= 5 || maxScrollPct >= 25
			},
			primaryObjectId
		);

		var ttfb = null;
		var pageLoad = null;
		if (window.performance && typeof window.performance.getEntriesByType === 'function') {
			var navEntries = window.performance.getEntriesByType('navigation');
			if (navEntries && navEntries[0]) {
				ttfb = Math.round(navEntries[0].responseStart - navEntries[0].requestStart);
				pageLoad = Math.round(navEntries[0].loadEventEnd - navEntries[0].startTime);
			}
		}

		trackEvent('web_vitals', 'Page Performance', {
			ttfb_ms: ttfb && ttfb >= 0 ? ttfb : null,
			load_ms: pageLoad && pageLoad > 0 ? pageLoad : null,
			lcp_ms: vitals.lcp,
			cls: Number(vitals.cls.toFixed(4))
		});
	}

	sendInitialPageviewOnce();
	initEngagementTracking();
	initPerformanceObservers();

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', showBannerIfNeeded);
	} else {
		showBannerIfNeeded();
	}

	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'visible') {
			if (lastVisibleStart === null) {
				lastVisibleStart = Date.now();
			}
		} else if (document.visibilityState === 'hidden') {
			recordUnloadMetricsOnce();
			flushQueue();
		}
	});

	window.addEventListener('pagehide', function () {
		recordUnloadMetricsOnce();
		flushQueue();
	});

	window.sovraSense = {
		getSessionId: function () {
			return hasFullTrackingConsent() && currentSession ? currentSession.id : ephemeralPageId;
		},
		hasFullConsent: hasFullTrackingConsent,
		getConfig: function () {
			return config;
		},
		track: trackEvent,
		flush: flushQueue
	};

	window.sovraSenseConsent = {
		grant: grantAnalyticsConsent,
		revoke: revokeAnalyticsConsent,
		openBanner: openConsentBanner,
		getState: function () {
			return consentState;
		}
	};

	function initCustomEventRules() {
		var rules = Array.isArray(config.customRules) ? config.customRules : [];
		if (rules.length === 0) {
			return;
		}

		['click', 'submit', 'change'].forEach(function (triggerType) {
			var matchingRules = rules.filter(function (r) {
				return (r.trigger_type || 'click') === triggerType && r.css_selector;
			});

			if (matchingRules.length === 0) {
				return;
			}

			document.addEventListener(
				triggerType,
				function (e) {
					if (!canTrackAtAll()) {
						return;
					}
					matchingRules.forEach(function (rule) {
						if (rule.page_filter && window.location.href.indexOf(rule.page_filter) === -1) {
							return;
						}
						var matchedEl = null;
						try {
							matchedEl = e.target && e.target.closest ? e.target.closest(rule.css_selector) : null;
						} catch (err) {
							return;
						}
						if (matchedEl) {
							var rawText = (matchedEl.innerText || matchedEl.value || '').replace(/\s+/g, ' ').trim();
							var payload = {
								rule_id: Number(rule.id) || 0,
								selector: rule.css_selector,
								trigger: triggerType,
								element_tag: matchedEl.tagName ? matchedEl.tagName.toLowerCase() : '',
								element_text: rawText.slice(0, 100)
							};
							if (matchedEl.tagName === 'A' && matchedEl.href) {
								payload.target_href = matchedEl.href;
							}
							trackEvent('custom', rule.event_name, payload, Number(rule.id) || 0);
						}
					});
				},
				true
			);
		});
	}

	initCustomEventRules();
})();