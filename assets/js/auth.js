/* استایل مینیمال وردپرس (wp-minimal-style) — Auth Shell, Numeric Image CAPTCHA & Smooth Post-Login Transition */
(function () {
	'use strict';
	var cfg = window.WMSAuth || {};

	/* ================= 0. Numeric Image CAPTCHA Controller (WP Auth + WooCommerce) ================= */
	(function mountCaptchas() {
		var boxes = document.querySelectorAll('[data-wms-captcha]');
		if (!boxes.length) { return; }

		function toLatinDigits(str) {
			return String(str || '')
				.replace(/[۰-۹]/g, function (d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); })
				.replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); });
		}

		function bindBox(root) {
			var imgBox = root.querySelector('[data-wms-cap-box]');
			var btn = root.querySelector('[data-wms-cap-refresh]');
			var input = root.querySelector('[data-wms-cap-input]');
			var idInput = root.querySelector('[data-wms-cap-id]');
			var errEl = root.querySelector('[data-wms-cap-err]');
			var timer = 0;
			var busy = false;

			function showError(msg) {
				if (!errEl) { return; }
				if (msg) {
					errEl.textContent = msg;
					errEl.hidden = false;
					root.classList.add('is-error');
				} else {
					errEl.textContent = '';
					errEl.hidden = true;
					root.classList.remove('is-error');
				}
			}

			function scheduleRefresh(ttlSec) {
				clearTimeout(timer);
				var secs = Math.max(10, (parseInt(ttlSec, 10) || 120) - 10);
				timer = setTimeout(function () { reload(false); }, secs * 1000);
			}

			function reload(focusInput) {
				if (busy || !cfg.ajaxUrl) { return; }
				busy = true;
				root.classList.add('is-loading');
				if (btn) { btn.disabled = true; }
				if (input) { input.value = ''; }
				if (imgBox) {
					imgBox.innerHTML = '<span class="wms-captcha__spinner" aria-hidden="true"></span>';
				}
				showError('');

				var url = cfg.ajaxUrl + (cfg.ajaxUrl.indexOf('?') === -1 ? '?' : '&') +
					'action=' + encodeURIComponent(cfg.captchaAction || 'wms_captcha_refresh') +
					'&_=' + Date.now();

				fetch(url, { method: 'GET', credentials: 'same-origin', cache: 'no-store' })
					.then(function (r) { return r.json(); })
					.then(function (j) {
						if (!j || !j.success || !j.data || !j.data.id || !j.data.image) {
							throw new Error((j && j.data && j.data.message) || 'خطا در دریافت تصویر امنیتی جدید.');
						}
						if (idInput) { idInput.value = j.data.id; }
						if (imgBox) {
							var img = document.createElement('img');
							img.src = j.data.image;
							img.alt = 'کد امنیتی';
							img.className = 'wms-captcha__img';
							img.draggable = false;
							imgBox.innerHTML = '';
							imgBox.appendChild(img);
						}
						scheduleRefresh(j.data.ttl || 120);
						if (focusInput && input) { input.focus(); }
					})
					.catch(function (err) {
						showError((err && err.message) || 'خطا در ارتباط با سرور برای دریافت کد امنیتی.');
					})
					.then(function () {
						busy = false;
						root.classList.remove('is-loading');
						if (btn) { btn.disabled = false; }
					});
			}

			if (btn) {
				btn.addEventListener('click', function () { reload(true); });
			}

			if (input) {
				input.addEventListener('input', function () {
					var cleaned = input.value.replace(/[^\d۰-۹٠-٩]/g, '');
					if (input.value !== cleaned) { input.value = cleaned; }
					if (cleaned.length > 0 && root.classList.contains('is-error')) {
						showError('');
					}
				});
				var parentForm = input.form;
				if (parentForm) {
					parentForm.addEventListener('submit', function () {
						input.value = toLatinDigits(input.value).replace(/\D/g, '');
					});
				}
			}

			// Initial expiry timer + reload if page was served without an image or restored from bfcache.
			var initialTtl = parseInt(root.getAttribute('data-ttl'), 10) || 120;
			if (idInput && idInput.value) {
				scheduleRefresh(initialTtl);
			} else if (cfg.ajaxUrl) {
				reload(false);
			}
			window.addEventListener('pageshow', function (ev) {
				if (ev && ev.persisted) { reload(false); }
			});
		}

		for (var i = 0; i < boxes.length; i++) {
			bindBox(boxes[i]);
		}
	})();

	var loginWrap = document.getElementById('login');
	if (!loginWrap) { return; }

	/* 0. Dark / Light Mode Toggle on Auth Screen (shared wms_color_mode with wp-admin) */
	(function mountAuthTheme() {
		var KEY = 'wms_color_mode';
		var btn = document.getElementById('wms-theme-toggle');
		function apply(mode, persist) {
			var dark = mode === 'dark';
			var root = document.documentElement;
			root.classList.toggle('dark', dark);
			root.classList.toggle('wms-dark', dark);
			root.setAttribute('data-wms-theme', dark ? 'dark' : 'light');
			root.style.colorScheme = dark ? 'dark' : 'light';
			if (document.body) { document.body.classList.toggle('wms-dark', dark); }
			if (btn) {
				var txt = dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک';
				btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
				btn.setAttribute('aria-label', txt);
				btn.setAttribute('title', txt);
			}
			if (persist) {
				try { window.localStorage.setItem(KEY, dark ? 'dark' : 'light'); } catch (e) { /* ignore */ }
				try {
					var sec = window.location && window.location.protocol === 'https:' ? '; Secure' : '';
					document.cookie = KEY + '=' + (dark ? 'dark' : 'light') + '; path=/; max-age=31536000; SameSite=Lax' + sec;
				} catch (e2) { /* ignore */ }
			}
		}
		var initial = document.documentElement.classList.contains('wms-dark') ? 'dark' : 'light';
		apply(initial, false);
		if (btn) {
			btn.addEventListener('click', function () {
				var next = document.documentElement.classList.contains('wms-dark') ? 'light' : 'dark';
				apply(next, true);
			});
		}
		window.addEventListener('storage', function (e) {
			if (e && e.key === KEY && (e.newValue === 'dark' || e.newValue === 'light')) {
				apply(e.newValue, false);
			}
		});
	})();

	/* 1. Replace default WP blue logo anchor with automatic Site Favicon image + dynamic Site Name */
	var logoLink = loginWrap.querySelector('h1 a');
	if (logoLink) {
		var tpl = document.querySelector('.wms-auth-brand-tpl');
		var title = (tpl && tpl.getAttribute('data-title')) || cfg.brandTitle || logoLink.textContent || 'پیشخوان وردپرس';
		var sub = (tpl && tpl.getAttribute('data-sub')) || cfg.brandSubtitle || '';
		var fav = (tpl && tpl.getAttribute('data-favicon')) || cfg.faviconUrl || '';
		var fb = (tpl && tpl.getAttribute('data-fallback')) || cfg.faviconFallback || '';
		var initial = (tpl && tpl.getAttribute('data-initial')) || title.trim().charAt(0) || 'و';

		logoLink.innerHTML =
			'<span class="wms-brand-emblem" aria-hidden="true"></span>' +
			'<span class="wms-brand-name"></span>' +
			(sub ? '<span class="wms-brand-sub"></span>' : '');

		var emblem = logoLink.querySelector('.wms-brand-emblem');
		var nameEl = logoLink.querySelector('.wms-brand-name');
		var subEl = logoLink.querySelector('.wms-brand-sub');
		if (nameEl) { nameEl.textContent = title; }
		if (subEl) { subEl.textContent = sub; }

		function setMonogram() {
			if (!emblem) { return; }
			emblem.classList.remove('is-img');
			emblem.textContent = initial;
		}

		function tryIconList(urls, idx) {
			if (!emblem || idx >= urls.length) { setMonogram(); return; }
			var probe = new Image();
			probe.onload = function () {
				if (probe.naturalWidth > 0) {
					emblem.classList.add('is-img');
					emblem.innerHTML = '';
					var img = document.createElement('img');
					img.src = urls[idx];
					img.alt = title;
					img.width = 40;
					img.height = 40;
					img.decoding = 'async';
					img.addEventListener('error', setMonogram);
					emblem.appendChild(img);
				} else {
					tryIconList(urls, idx + 1);
				}
			};
			probe.onerror = function () { tryIconList(urls, idx + 1); };
			probe.src = urls[idx];
		}

		var candidates = [];
		if (fav) { candidates.push(fav); }
		var headIcons = document.querySelectorAll('head link[rel~="icon"], head link[rel="shortcut icon"], head link[rel="apple-touch-icon"]');
		for (var h = 0; h < headIcons.length; h++) {
			var href = headIcons[h].getAttribute('href');
			if (href && candidates.indexOf(href) === -1) { candidates.push(href); }
		}
		if (fb && candidates.indexOf(fb) === -1) { candidates.push(fb); }
		setMonogram();
		if (candidates.length) { tryIconList(candidates, 0); }
	}

	/* 2. Group Intro + WP Messages/Errors + Form inside one clean Glass Card */
	var h1 = loginWrap.querySelector('h1');
	var card = document.createElement('div');
	card.className = 'wms-auth-card';
	var moveEls = [];
	var child = h1 ? h1.nextElementSibling : loginWrap.firstElementChild;
	while (child) {
		var next = child.nextElementSibling;
		var id = child.id || '';
		if (id !== 'nav' && id !== 'backtoblog' && !child.classList.contains('privacy-policy-page-link')) {
			moveEls.push(child);
		}
		child = next;
	}
	if (moveEls.length) {
		if (h1 && h1.nextSibling) {
			loginWrap.insertBefore(card, h1.nextSibling);
		} else {
			loginWrap.appendChild(card);
		}
		moveEls.forEach(function (el) { card.appendChild(el); });
	}

	/* 3. Smooth Animated Redirect Overlay on Form Submit */
	var overlay = document.getElementById('wms-login-overlay');
	var form = loginWrap.querySelector('form');
	function showOverlay(titleTxt, subTxt) {
		if (!overlay || cfg.smoothAnimations === false) { return; }
		var tEl = document.getElementById('wms-overlay-title');
		var sEl = document.getElementById('wms-overlay-sub');
		if (tEl && titleTxt) { tEl.textContent = titleTxt; }
		if (sEl && subTxt) { sEl.textContent = subTxt; }
		document.body.classList.add('is-submitting');
		overlay.hidden = false;
		(window.requestAnimationFrame || setTimeout)(function () {
			overlay.classList.add('is-visible');
		});
	}
	function hideOverlay() {
		if (!overlay) { return; }
		document.body.classList.remove('is-submitting');
		overlay.classList.remove('is-visible');
		overlay.hidden = true;
	}

	if (form && overlay) {
		form.addEventListener('submit', function () {
			var capIn = form.querySelector('[data-wms-cap-input]');
			if (capIn && !capIn.value.trim()) { return; }
			if (form.id === 'loginform') {
				var u = form.querySelector('#user_login');
				var p = form.querySelector('#user_pass');
				if (u && !u.value.trim()) { return; }
				if (p && !p.value) { return; }
				showOverlay('در حال ورود به حساب کاربری…', 'در حال انتقال به پیشخوان مدیریت…');
			} else if (form.id === 'registerform') {
				showOverlay('در حال ثبت حساب کاربری…', 'لطفاً چند لحظه صبر کنید');
			} else if (form.id === 'lostpasswordform') {
				showOverlay('در حال ارسال درخواست بازیابی…', 'بررسی مشخصات حساب کاربری');
			} else if (form.id === 'resetpassform') {
				showOverlay('در حال ذخیره رمز عبور جدید…', 'به‌روزرسانی امنیت حساب کاربری');
			}
		});
	}

	window.addEventListener('pageshow', hideOverlay);
})();
