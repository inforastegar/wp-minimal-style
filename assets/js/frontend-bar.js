/* استایل مینیمال وردپرس (wp-minimal-style) — Front-End Minimal Admin Bar Controller */
(function () {
	'use strict';
	var cfg = window.WMSFrontBar || {};
	var J = window.WMSJalali;
	var bar = document.getElementById('wms-fe-bar');
	if (!bar) { return; }

	var THEME_KEY = 'wms_color_mode';
	function setCookie(name, value) {
		try {
			var sec = window.location && window.location.protocol === 'https:' ? '; Secure' : '';
			document.cookie = name + '=' + value + '; path=/; max-age=31536000; SameSite=Lax' + sec;
		} catch (e) { /* ignore */ }
	}

	/* 1. Synced Dark / Light Mode strictly scoped to #wms-fe-bar via data-wms-fe-theme */
	function readSavedMode() {
		try {
			var ls = window.localStorage.getItem(THEME_KEY);
			if (ls === 'dark' || ls === 'light') { return ls; }
		} catch (e) { /* ignore */ }
		var m = document.cookie.match(/(?:^|;\s*)wms_color_mode=(dark|light)/);
		if (m) { return m[1]; }
		return document.documentElement.getAttribute('data-wms-fe-theme') === 'dark' ? 'dark' : 'light';
	}

	function applyTheme(mode, persist) {
		var dark = mode === 'dark';
		document.documentElement.setAttribute('data-wms-fe-theme', dark ? 'dark' : 'light');
		var btn = document.getElementById('wms-fe-theme-toggle');
		if (btn) {
			var txt = dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک';
			btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
			btn.setAttribute('aria-label', txt);
			btn.setAttribute('title', txt);
		}
		if (persist) {
			try { window.localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light'); } catch (e) { /* ignore */ }
			setCookie(THEME_KEY, dark ? 'dark' : 'light');
		}
	}

	applyTheme(readSavedMode(), false);
	var themeBtn = document.getElementById('wms-fe-theme-toggle');
	if (themeBtn) {
		themeBtn.addEventListener('click', function () {
			var next = document.documentElement.getAttribute('data-wms-fe-theme') === 'dark' ? 'light' : 'dark';
			applyTheme(next, true);
		});
	}
	window.addEventListener('storage', function (e) {
		if (e && e.key === THEME_KEY && (e.newValue === 'dark' || e.newValue === 'light')) {
			applyTheme(e.newValue, false);
		}
	});

	/* 2. Auto Favicon resolver from front-end <head> <link rel="icon"> */
	(function mountFavicon() {
		var box = bar.querySelector('.wms-favicon');
		if (!box || box.querySelector('img')) { return; }
		var urls = [];
		var links = document.querySelectorAll('head link[rel~="icon"], head link[rel="shortcut icon"], head link[rel="apple-touch-icon"]');
		for (var i = 0; i < links.length; i++) {
			var href = links[i].getAttribute('href');
			if (href && urls.indexOf(href) === -1) { urls.push(href); }
		}
		var fb = box.getAttribute('data-fallback-url');
		if (fb && urls.indexOf(fb) === -1) { urls.push(fb); }
		function tryNext(idx) {
			if (idx >= urls.length) { return; }
			var probe = new Image();
			probe.onload = function () {
				if (probe.naturalWidth > 0) {
					box.classList.remove('is-monogram');
					box.classList.add('is-img');
					var img = document.createElement('img');
					img.src = urls[idx];
					img.alt = cfg.brandTitle || '';
					img.width = 20;
					img.height = 20;
					img.decoding = 'async';
					box.innerHTML = '';
					box.appendChild(img);
				} else { tryNext(idx + 1); }
			};
			probe.onerror = function () { tryNext(idx + 1); };
			probe.src = urls[idx];
		}
		if (urls.length) { tryNext(0); }
	})();

	/* 3. Mount real #wpadminbar cleanly inside #wms-fe-menus-host + Mobile Dropdown UX */
	var closeMobMenu = function () {};
	var closeUserMenu = function () {};
	var wpBarBound = false;

	function mountWpBar() {
		var wpBar = document.getElementById('wpadminbar');
		var host = document.getElementById('wms-fe-menus-host');
		var mobBtn = document.getElementById('wms-fe-mob-btn');
		var mobClose = document.getElementById('wms-fe-mob-close');
		var mobBadge = document.getElementById('wms-fe-mob-badge');
		if (!host) { return false; }
		if (!wpBar) {
			document.documentElement.classList.add('wms-fe-empty', 'wms-fe-mounted');
			return false;
		}
		if (wpBarBound) { return true; }
		wpBarBound = true;

		if (wpBar.parentNode !== host) { host.appendChild(wpBar); }
		document.documentElement.classList.remove('wms-fe-empty');
		document.documentElement.classList.add('wms-fe-mounted');

		// Defensive removal of duplicate site-name / view-site node if any plugin re-added it
		var sn = document.getElementById('wp-admin-bar-site-name');
		if (sn && sn.parentNode) { sn.parentNode.removeChild(sn); }

		var topItems = wpBar.querySelectorAll('#wp-admin-bar-root-default > li, #wp-admin-bar-top-secondary > li');
		var visibleCount = 0;
		for (var i = 0; i < topItems.length; i++) {
			var st = window.getComputedStyle(topItems[i]);
			if (st.display !== 'none' && st.visibility !== 'hidden') { visibleCount++; }
		}
		if (visibleCount === 0) {
			document.documentElement.classList.add('wms-fe-empty');
			if (mobBtn) { mobBtn.hidden = true; }
			return true;
		}

		if (mobBtn) {
			mobBtn.hidden = false;
			if (mobBadge) {
				mobBadge.textContent = J ? J.fa(visibleCount, cfg.persianDigits !== false) : String(visibleCount);
				mobBadge.hidden = false;
			}
		}

		function setMobOpen(open) {
			if (open) { closeUserMenu(); }
			document.documentElement.classList.toggle('wms-fe-mobbar-open', !!open);
			if (mobBtn) { mobBtn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
		}
		closeMobMenu = function () { setMobOpen(false); };

		if (mobBtn) {
			mobBtn.addEventListener('click', function (e) {
				e.stopPropagation();
				setMobOpen(!document.documentElement.classList.contains('wms-fe-mobbar-open'));
			});
		}
		if (mobClose) {
			mobClose.addEventListener('click', function () { setMobOpen(false); });
		}

		// Accordion submenus inside mobile dropdown
		wpBar.addEventListener('click', function (e) {
			if ((window.innerWidth || 1200) > 782) { return; }
			var li = e.target && e.target.closest ? e.target.closest('#wp-admin-bar-root-default > li.menupop, #wp-admin-bar-top-secondary > li.menupop') : null;
			if (!li) { return; }
			var anchor = e.target.closest ? e.target.closest('a.ab-item, .ab-empty-item') : null;
			if (!anchor || anchor.parentNode !== li) { return; }
			if (!li.classList.contains('wms-ab-open')) {
				e.preventDefault();
				e.stopPropagation();
				var prev = wpBar.querySelectorAll('li.wms-ab-open');
				for (var k = 0; k < prev.length; k++) { prev[k].classList.remove('wms-ab-open', 'hover'); }
				li.classList.add('wms-ab-open', 'hover');
			}
		});

		document.addEventListener('click', function (e) {
			if (document.documentElement.classList.contains('wms-fe-mobbar-open') && !bar.contains(e.target)) {
				setMobOpen(false);
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') { setMobOpen(false); }
		});
		window.addEventListener('resize', function () {
			if ((window.innerWidth || 1200) > 782) { setMobOpen(false); }
		}, { passive: true });
		return true;
	}

	/* 4. Live Tehran Jalali Clock */
	function mountClock() {
		var el = document.getElementById('wms-fe-clock');
		if (!el || !J || !cfg.headerClock) { return; }
		if (cfg.serverEpochMs) { J.syncServerClock(cfg.serverEpochMs); }
		var useFa = cfg.persianDigits !== false;
		var icoCal = '<svg width="12.5" height="12.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';
		var icoClk = '<svg width="12.5" height="12.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
		var timer;
		function tick() {
			clearTimeout(timer);
			var t = J.jalaliWall();
			var hh = J.pad(t.h), mm = J.pad(t.m);
			el.innerHTML =
				'<span class="wms-fe-clk-seg">' + icoCal + '<span><span class="wms-fe-clk-wd">' + J.WEEKDAY_NAMES[t.weekday] + ' </span>' + J.fa(t.jd, useFa) + ' ' + J.MONTHS[t.jm - 1] + '<span class="wms-fe-clk-yr"> ' + J.fa(t.jy, useFa) + '</span></span></span>' +
				'<span class="wms-fe-clk-seg">' + icoClk + '<span class="wms-fe-clk-time">' + J.fa(hh + ':' + mm, useFa) + '</span></span>';
			var ms = J.nowMs();
			timer = setTimeout(tick, 60000 - (ms % 60000) + 50);
		}
		tick();
		document.addEventListener('visibilitychange', function () {
			if (document.visibilityState === 'visible') { tick(); }
		});
	}

	/* 5. Profile Dropdown */
	function mountUserMenu() {
		var wrap = document.getElementById('wms-fe-userwrap');
		var btn = document.getElementById('wms-fe-user-btn');
		var menu = document.getElementById('wms-fe-user-menu');
		if (!wrap || !btn || !menu) { return; }
		function setMenu(open) {
			if (open) { closeMobMenu(); }
			menu.hidden = !open;
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
		closeUserMenu = function () { setMenu(false); };
		btn.addEventListener('click', function (e) {
			e.stopPropagation();
			setMenu(menu.hidden);
		});
		document.addEventListener('click', function (e) {
			if (!menu.hidden && !wrap.contains(e.target)) { setMenu(false); }
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && !menu.hidden) { setMenu(false); btn.focus(); }
		});
	}

	function boot() {
		mountUserMenu();
		mountClock();
		if (!mountWpBar() && typeof MutationObserver === 'function' && document.body) {
			var obs = new MutationObserver(function () {
				if (document.getElementById('wpadminbar') && mountWpBar()) {
					obs.disconnect();
				}
			});
			obs.observe(document.body, { childList: true });
			window.addEventListener('load', function () {
				mountWpBar();
				obs.disconnect();
			}, { once: true });
		}
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
