/* استایل مینیمال وردپرس (wp-minimal-style) — Admin Controller
 * - Dark/Light Mode Switcher (zero-FOUC, localStorage + Cookie, cross-tab & editor iframe sync)
 * - Automatic Site Favicon discovery (<link rel="icon"> & /favicon.ico fallback)
 * - Styled WordPress & Plugin Admin Bar auto-collapse when empty + Mobile Tap Dropdowns
 * - Bulletproof Mobile Hamburger Sidebar Drawer + Inline Accordion Submenus
 * - Scrollable Fixed Sidebar with Viewport-Clamped Flyout Submenus & Custom Separator Labels
 * - Interactive Sidebar Menu Manager (Drag & Drop, Move Up/Down, Add/Remove Spacers, Hide/Show)
 * - Live 5-Color Palette Preview on Settings Page
 * - Header Clock, UserMenu, In-Place Change Password Modal, Welcome Veil & NavProgress
 */
(function () {
	'use strict';
	var cfg = window.WMSAdmin || {};
	var J = window.WMSJalali;
	var reduced = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var THEME_KEY = 'wms_color_mode';
	var switchTimer = 0;

	function setCookie(name, value) {
		try {
			var sec = window.location && window.location.protocol === 'https:' ? '; Secure' : '';
			document.cookie = name + '=' + value + '; path=/; max-age=31536000; SameSite=Lax' + sec;
		} catch (e) { /* ignore */ }
	}

	/* ================= 1. Dark / Light Mode Controller ================= */
	function readSavedMode() {
		try {
			var ls = window.localStorage.getItem(THEME_KEY);
			if (ls === 'dark' || ls === 'light') { return ls; }
		} catch (e) { /* private mode */ }
		var m = document.cookie.match(/(?:^|;\s*)wms_color_mode=(dark|light)/);
		if (m) { return m[1]; }
		return document.documentElement.classList.contains('wms-dark') ? 'dark' : 'light';
	}

	function syncEditorIframes(dark) {
		try {
			var frames = document.querySelectorAll('iframe.mce-content-body, #content_ifr, iframe[name="editor-canvas"]');
			for (var i = 0; i < frames.length; i++) {
				var doc = frames[i].contentDocument;
				if (!doc || !doc.documentElement) { continue; }
				doc.documentElement.classList.toggle('dark', dark);
				doc.documentElement.classList.toggle('wms-dark', dark);
				doc.documentElement.style.colorScheme = dark ? 'dark' : 'light';
				if (doc.body) {
					doc.body.classList.toggle('wms-dark', dark);
					if (frames[i].id === 'content_ifr') {
						doc.body.style.backgroundColor = dark ? '#020617' : '';
						doc.body.style.color = dark ? '#f1f5f9' : '';
					}
				}
			}
		} catch (e) { /* cross-origin iframe */ }
	}

	function applyTheme(mode, opts) {
		opts = opts || {};
		var dark = mode === 'dark';
		var root = document.documentElement;

		if (opts.animate && !reduced) {
			clearTimeout(switchTimer);
			root.classList.add('wms-theme-switching');
			switchTimer = setTimeout(function () {
				root.classList.remove('wms-theme-switching');
			}, 240);
		}

		root.classList.toggle('dark', dark);
		root.classList.toggle('wms-dark', dark);
		root.setAttribute('data-wms-theme', dark ? 'dark' : 'light');
		root.style.colorScheme = dark ? 'dark' : 'light';
		if (document.body) { document.body.classList.toggle('wms-dark', dark); }

		var btn = document.getElementById('wms-theme-toggle');
		if (btn) {
			var txt = dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک';
			btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
			btn.setAttribute('aria-label', txt);
			btn.setAttribute('title', txt);
		}

		var meta = document.querySelector('meta[name="theme-color"]');
		if (meta) { meta.setAttribute('content', dark ? '#0f172a' : (getComputedStyle(root).getPropertyValue('--wms-p-600').trim() || '#2563eb')); }

		if (opts.persist) {
			try { window.localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light'); } catch (e) { /* ignore */ }
			setCookie(THEME_KEY, dark ? 'dark' : 'light');
		}
		syncEditorIframes(dark);

		try {
			window.dispatchEvent(new CustomEvent('wms-theme-change', { detail: { mode: dark ? 'dark' : 'light', dark: dark } }));
		} catch (e) { /* ignore */ }
	}

	function mountThemeToggle() {
		var initial = readSavedMode();
		applyTheme(initial, { persist: false, animate: false });
		if ((initial === 'dark') !== (cfg.initialTheme === 'dark')) {
			setCookie(THEME_KEY, initial);
		}

		var btn = document.getElementById('wms-theme-toggle');
		if (btn) {
			btn.addEventListener('click', function () {
				var next = document.documentElement.classList.contains('wms-dark') ? 'light' : 'dark';
				applyTheme(next, { persist: true, animate: true });
			});
		}

		window.addEventListener('storage', function (e) {
			if (e && e.key === THEME_KEY && (e.newValue === 'dark' || e.newValue === 'light')) {
				applyTheme(e.newValue, { persist: false, animate: true });
			}
		});

		if (document.getElementById('wp-content-editor-container')) {
			setTimeout(function () {
				syncEditorIframes(document.documentElement.classList.contains('wms-dark'));
			}, 700);
		}

		window.WMSTheme = {
			get: function () { return document.documentElement.classList.contains('wms-dark') ? 'dark' : 'light'; },
			isDark: function () { return document.documentElement.classList.contains('wms-dark'); },
			set: function (m) { if (m === 'dark' || m === 'light') { applyTheme(m, { persist: true, animate: true }); } },
			toggle: function () {
				var next = document.documentElement.classList.contains('wms-dark') ? 'light' : 'dark';
				applyTheme(next, { persist: true, animate: true });
				return next;
			}
		};
	}

	/* ================= 2. Automatic Site Favicon Image Resolver ================= */
	function mountAutoFavicon() {
		var box = document.getElementById('wms-site-favicon');
		if (!box) { return; }

		function collectHeadIcons() {
			var urls = [];
			var links = document.querySelectorAll('head link[rel~="icon"], head link[rel="shortcut icon"], head link[rel="apple-touch-icon"]');
			for (var i = 0; i < links.length; i++) {
				var href = links[i].getAttribute('href');
				if (href && urls.indexOf(href) === -1) { urls.push(href); }
			}
			var fb = box.getAttribute('data-fallback-url');
			if (fb && urls.indexOf(fb) === -1) { urls.push(fb); }
			return urls;
		}

		function showMonogram() {
			var letter = box.getAttribute('data-initial') || 'و';
			box.classList.remove('is-img');
			box.classList.add('is-monogram');
			box.innerHTML = '<span class="wms-favicon__letter" aria-hidden="true"></span>';
			var sp = box.querySelector('.wms-favicon__letter');
			if (sp) { sp.textContent = letter; }
		}

		function showImage(src) {
			box.classList.remove('is-monogram');
			box.classList.add('is-img');
			var img = document.createElement('img');
			img.src = src;
			img.alt = box.getAttribute('data-site-name') || cfg.brandTitle || '';
			img.width = 28;
			img.height = 28;
			img.decoding = 'async';
			img.addEventListener('error', showMonogram);
			box.innerHTML = '';
			box.appendChild(img);
		}

		function tryNext(list, idx) {
			if (idx >= list.length) { return; }
			var probe = new Image();
			probe.onload = function () {
				if (probe.naturalWidth > 0) {
					showImage(list[idx]);
				} else {
					tryNext(list, idx + 1);
				}
			};
			probe.onerror = function () { tryNext(list, idx + 1); };
			probe.src = list[idx];
		}

		var existingImg = box.querySelector('img');
		if (existingImg) {
			existingImg.addEventListener('error', function () {
				var candidates = collectHeadIcons().filter(function (u) { return u !== existingImg.src; });
				if (candidates.length) {
					tryNext(candidates, 0);
				} else {
					showMonogram();
				}
			});
			return;
		}

		var candidates = collectHeadIcons();
		if (candidates.length) { tryNext(candidates, 0); }
	}

	/* ================= 3. Single-Row Inline WordPress & Plugin Menus + Mobile UX Dropdown ================= */
	function mountAdminBarBehavior() {
		var root = document.documentElement;
		var bar = document.getElementById('wpadminbar');
		var host = document.getElementById('wms-topbar-menus-host');
		var panel = document.getElementById('wms-topbar-menus');
		var mobBtn = document.getElementById('wms-bar-mob-btn');
		var mobClose = document.getElementById('wms-bar-mob-close');
		var mobBadge = document.getElementById('wms-bar-mob-badge');

		if (!cfg.showAdminBarMenus || !bar || !host) {
			root.classList.add('wms-bar-off', 'wms-bar-mounted');
			if (document.body) { document.body.classList.add('wms-bar-off'); }
			if (mobBtn) { mobBtn.hidden = true; }
			return;
		}

		// Ensure #wpadminbar is mounted inside the single-row topbar host
		if (bar.parentNode !== host) {
			host.appendChild(bar);
		}
		root.classList.add('wms-bar-mounted');

		// Defensive removal of 'site-name' (بازدید سایت) in case a plugin re-injected it
		var siteNode = document.getElementById('wp-admin-bar-site-name');
		if (siteNode && siteNode.parentNode) { siteNode.parentNode.removeChild(siteNode); }

		var topItems = bar.querySelectorAll('#wp-admin-bar-root-default > li, #wp-admin-bar-top-secondary > li');
		var visibleCount = 0;
		for (var i = 0; i < topItems.length; i++) {
			var st = window.getComputedStyle(topItems[i]);
			if (st.display !== 'none' && st.visibility !== 'hidden') { visibleCount++; }
		}
		if (visibleCount === 0) {
			root.classList.add('wms-bar-empty');
			if (document.body) { document.body.classList.add('wms-bar-empty'); }
			if (mobBtn) { mobBtn.hidden = true; }
			return;
		}

		if (mobBtn) {
			mobBtn.hidden = false;
			if (mobBadge) {
				mobBadge.textContent = J ? J.fa(visibleCount, cfg.persianDigits !== false) : String(visibleCount);
				mobBadge.hidden = false;
			}
		}

		function closeBarSubmenus() {
			var open = bar.querySelectorAll('li.wms-ab-open, li.hover');
			for (var k = 0; k < open.length; k++) {
				open[k].classList.remove('wms-ab-open', 'hover');
			}
		}
		function setMobDropdown(open) {
			var on = !!open && ((window.innerWidth || 1200) <= 782);
			root.classList.toggle('wms-mobbar-open', on);
			if (mobBtn) { mobBtn.setAttribute('aria-expanded', on ? 'true' : 'false'); }
			if (on) {
				// Close sidebar drawer & profile dropdown cleanly
				root.classList.remove('wms-drawer-open');
				if (document.body) { document.body.classList.remove('wms-drawer-open'); }
				var bd = document.getElementById('wms-mob-backdrop');
				if (bd) { bd.hidden = true; }
				var um = document.getElementById('wms-user-menu');
				var ub = document.getElementById('wms-user-btn');
				if (um) { um.hidden = true; }
				if (ub) { ub.setAttribute('aria-expanded', 'false'); }
			} else {
				closeBarSubmenus();
			}
		}

		if (mobBtn) {
			mobBtn.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				setMobDropdown(!root.classList.contains('wms-mobbar-open'));
			});
		}
		if (mobClose) {
			mobClose.addEventListener('click', function () { setMobDropdown(false); });
		}

		// Touch-friendly accordion submenus inside mobile dropdown
		bar.addEventListener('click', function (e) {
			if ((window.innerWidth || 1200) > 782) { return; }
			var li = e.target && e.target.closest ? e.target.closest('#wp-admin-bar-root-default > li.menupop, #wp-admin-bar-top-secondary > li.menupop') : null;
			if (!li) { return; }
			var anchor = e.target.closest ? e.target.closest('a.ab-item, .ab-empty-item') : null;
			if (!anchor || anchor.parentNode !== li) { return; }
			if (!li.classList.contains('wms-ab-open')) {
				e.preventDefault();
				e.stopPropagation();
				closeBarSubmenus();
				li.classList.add('wms-ab-open', 'hover');
			}
		});

		document.addEventListener('click', function (e) {
			var inPanel = panel && panel.contains(e.target);
			var inBtn = mobBtn && mobBtn.contains(e.target);
			if (root.classList.contains('wms-mobbar-open') && !inPanel && !inBtn) {
				setMobDropdown(false);
			} else if (!bar.contains(e.target)) {
				closeBarSubmenus();
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				setMobDropdown(false);
				closeBarSubmenus();
			}
		});
		window.addEventListener('resize', function () {
			if ((window.innerWidth || 1200) > 782 && root.classList.contains('wms-mobbar-open')) {
				setMobDropdown(false);
			}
		}, { passive: true });
	}

	/* ================= 4. Bulletproof Mobile Hamburger Sidebar Drawer (<= 782px) ================= */
	function mountMobileDrawer() {
		var btn = document.getElementById('wms-mob-menu');
		var wrap = document.getElementById('wpwrap');
		var menuWrap = document.getElementById('adminmenuwrap');
		var menu = document.getElementById('adminmenu');
		var backdrop = document.getElementById('wms-mob-backdrop');
		if (!btn || !menuWrap) { return; }

		function isMobile() { return (window.innerWidth || 1200) <= 782; }

		function setOpen(open) {
			var on = !!open && isMobile();
			if (on) {
				document.documentElement.classList.remove('wms-mobbar-open');
				var mb = document.getElementById('wms-bar-mob-btn');
				if (mb) { mb.setAttribute('aria-expanded', 'false'); }
			}
			document.documentElement.classList.toggle('wms-drawer-open', on);
			if (document.body) { document.body.classList.toggle('wms-drawer-open', on); }
			if (wrap) { wrap.classList.remove('wp-responsive-open'); }
			btn.setAttribute('aria-expanded', on ? 'true' : 'false');
			if (backdrop) { backdrop.hidden = !on; }
		}

		btn.addEventListener('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			setOpen(!document.documentElement.classList.contains('wms-drawer-open'));
		});
		if (backdrop) {
			backdrop.addEventListener('click', function () { setOpen(false); });
		}
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && document.documentElement.classList.contains('wms-drawer-open')) {
				setOpen(false);
				btn.focus();
			}
		});
		window.addEventListener('resize', function () {
			if (!isMobile() && document.documentElement.classList.contains('wms-drawer-open')) {
				setOpen(false);
			}
		}, { passive: true });

		if (menu) {
			menu.addEventListener('click', function (e) {
				if (!isMobile()) { return; }
				var a = e.target && e.target.closest ? e.target.closest('a.menu-top') : null;
				if (!a) { return; }
				var li = a.parentElement;
				if (!li || !li.classList.contains('wp-has-submenu') || li.classList.contains('wp-has-current-submenu')) {
					return;
				}
				var sub = li.querySelector('.wp-submenu');
				if (!sub) { return; }
				if (!li.classList.contains('wms-mob-sub-open')) {
					e.preventDefault();
					var prev = menu.querySelectorAll('li.wms-mob-sub-open');
					for (var k = 0; k < prev.length; k++) {
						if (prev[k] !== li) { prev[k].classList.remove('wms-mob-sub-open'); }
					}
					li.classList.add('wms-mob-sub-open');
				}
			});
		}
	}

	/* ================= 5. Scrollable Sidebar Fixed-Flyout Engine & Custom Separator Labels ================= */
	function mountSidebarEnhancements() {
		var menuWrap = document.getElementById('adminmenuwrap');
		var menu = document.getElementById('adminmenu');
		if (!menuWrap || !menu) { return; }

		// Inject optional section titles into custom separators created via Sidebar Menu Manager
		if (cfg.sepLabels && typeof cfg.sepLabels === 'object') {
			var seps = menu.querySelectorAll('li.wms-custom-sep');
			for (var s = 0; s < seps.length; s++) {
				var lbl = cfg.sepLabels[String(s + 1)];
				if (lbl) {
					var span = document.createElement('span');
					span.className = 'wms-sep-lbl';
					span.textContent = lbl;
					seps[s].appendChild(span);
				}
			}
		}

		function positionFlyout(li) {
			if ((window.innerWidth || 1200) <= 782) { return; }
			var folded = document.body && (document.body.classList.contains('folded') || (document.body.classList.contains('auto-fold') && (window.innerWidth || 1200) <= 960));
			if (!folded && !li.classList.contains('wp-not-current-submenu')) { return; }
			var sub = li.querySelector('.wp-submenu');
			if (!sub) { return; }

			var r = li.getBoundingClientRect();
			var wrapRect = menuWrap.getBoundingClientRect();
			var isRtl = document.body ? document.body.classList.contains('rtl') : document.documentElement.dir === 'rtl';
			var minTop = Math.max(58, Math.round(wrapRect.top) + 4);

			sub.style.position = 'fixed';
			if (isRtl) {
				sub.style.right = Math.round(window.innerWidth - wrapRect.left + 4) + 'px';
				sub.style.left = 'auto';
			} else {
				sub.style.left = Math.round(wrapRect.right + 4) + 'px';
				sub.style.right = 'auto';
			}

			var subH = sub.offsetHeight || 220;
			var top = Math.max(minTop, Math.min(Math.round(r.top), window.innerHeight - subH - 10));
			sub.style.top = top + 'px';
		}

		var items = menu.querySelectorAll('li.menu-top.wp-has-submenu');
		for (var i = 0; i < items.length; i++) {
			(function (li) {
				li.addEventListener('mouseenter', function () { positionFlyout(li); });
				li.addEventListener('focusin', function () { positionFlyout(li); });
			})(items[i]);
		}

		menuWrap.addEventListener('scroll', function () {
			if ((window.innerWidth || 1200) <= 782) { return; }
			var open = menu.querySelectorAll('li.opensub');
			for (var k = 0; k < open.length; k++) { open[k].classList.remove('opensub'); }
		}, { passive: true });
	}

	/* ================= 6. Interactive Sidebar Menu Manager (Settings Page) ================= */
	function mountSidebarMenuEditor() {
		var list = document.getElementById('wms-menu-editor-list');
		var hiddenInput = document.getElementById('wms-sidebar-menus-input');
		var addSepBtn = document.getElementById('wms-add-sep-btn');
		var form = document.getElementById('wms-settings-form');
		if (!list || !hiddenInput) { return; }

		function serialize() {
			var rows = list.querySelectorAll(':scope > li.wms-menued__row');
			var out = [];
			for (var i = 0; i < rows.length; i++) {
				var r = rows[i];
				var type = r.getAttribute('data-type');
				if (type === 'sep') {
					var inp = r.querySelector('.wms-menued__sep-input');
					out.push({ type: 'sep', label: inp ? inp.value.trim() : '' });
				} else if (type === 'item') {
					var slug = r.getAttribute('data-slug') || '';
					if (slug) {
						out.push({ type: 'item', slug: slug, hidden: r.getAttribute('data-hidden') === '1' ? 1 : 0 });
					}
				}
			}
			hiddenInput.value = JSON.stringify(out);
		}

		function createSepRow() {
			var li = document.createElement('li');
			li.className = 'wms-menued__row is-sep';
			li.setAttribute('draggable', 'true');
			li.setAttribute('data-type', 'sep');
			li.innerHTML =
				'<span class="wms-menued__grip" title="برای جابه‌جایی بکشید" aria-hidden="true">' +
				'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="6" r="1.2" fill="currentColor"/><circle cx="15" cy="6" r="1.2" fill="currentColor"/><circle cx="9" cy="12" r="1.2" fill="currentColor"/><circle cx="15" cy="12" r="1.2" fill="currentColor"/><circle cx="9" cy="18" r="1.2" fill="currentColor"/><circle cx="15" cy="18" r="1.2" fill="currentColor"/></svg>' +
				'</span>' +
				'<span class="wms-menued__sep-badge">فاصله / خط جداکننده</span>' +
				'<input type="text" class="wms-menued__sep-input" value="" placeholder="عنوان اختیاری بخش (مثلاً فروشگاه) — یا خالی بگذارید" maxlength="40">' +
				'<span class="wms-menued__acts">' +
				'<button type="button" class="wms-ico-btn" data-act="up" title="انتقال به بالا" aria-label="انتقال به بالا">▲</button>' +
				'<button type="button" class="wms-ico-btn" data-act="down" title="انتقال به پایین" aria-label="انتقال به پایین">▼</button>' +
				'<button type="button" class="wms-ico-btn is-danger" data-act="del" title="حذف این فاصله" aria-label="حذف این فاصله">✕</button>' +
				'</span>';
			return li;
		}

		if (addSepBtn) {
			addSepBtn.addEventListener('click', function () {
				var sep = createSepRow();
				if (list.firstElementChild) {
					list.insertBefore(sep, list.firstElementChild.nextSibling);
				} else {
					list.appendChild(sep);
				}
				serialize();
				var inp = sep.querySelector('.wms-menued__sep-input');
				if (inp) { inp.focus(); }
			});
		}

		list.addEventListener('click', function (e) {
			var btn = e.target && e.target.closest ? e.target.closest('[data-act]') : null;
			if (!btn) { return; }
			var row = btn.closest('li.wms-menued__row');
			if (!row) { return; }
			var act = btn.getAttribute('data-act');

			if (act === 'up' && row.previousElementSibling) {
				list.insertBefore(row, row.previousElementSibling);
				serialize();
			} else if (act === 'down' && row.nextElementSibling) {
				list.insertBefore(row.nextElementSibling, row);
				serialize();
			} else if (act === 'del') {
				row.remove();
				serialize();
			} else if (act === 'sep-after') {
				var sep = createSepRow();
				list.insertBefore(sep, row.nextSibling);
				serialize();
				var inp = sep.querySelector('.wms-menued__sep-input');
				if (inp) { inp.focus(); }
			} else if (act === 'toggle-hide') {
				var nextHidden = row.getAttribute('data-hidden') !== '1';
				row.setAttribute('data-hidden', nextHidden ? '1' : '0');
				row.classList.toggle('is-hidden', nextHidden);
				var stateEl = row.querySelector('.wms-menued__state');
				if (stateEl) { stateEl.textContent = nextHidden ? 'مخفی' : 'نمایش'; }
				btn.setAttribute('aria-pressed', nextHidden ? 'true' : 'false');
				btn.setAttribute('title', nextHidden ? 'نمایش مجدد منو' : 'مخفی کردن منو');
				btn.textContent = nextHidden ? 'نمایش' : 'مخفی';
				serialize();
			}
		});

		list.addEventListener('input', function (e) {
			if (e.target && e.target.classList && e.target.classList.contains('wms-menued__sep-input')) {
				serialize();
			}
		});

		// HTML5 Drag & Drop reordering
		var dragRow = null;
		list.addEventListener('dragstart', function (e) {
			if (e.target && e.target.tagName === 'INPUT') { e.preventDefault(); return; }
			var row = e.target && e.target.closest ? e.target.closest('li.wms-menued__row') : null;
			if (!row) { return; }
			dragRow = row;
			row.classList.add('is-dragging');
			if (e.dataTransfer) {
				e.dataTransfer.effectAllowed = 'move';
				try { e.dataTransfer.setData('text/plain', row.getAttribute('data-slug') || 'sep'); } catch (err) { /* ignore */ }
			}
		});
		list.addEventListener('dragover', function (e) {
			if (!dragRow) { return; }
			e.preventDefault();
			var target = e.target && e.target.closest ? e.target.closest('li.wms-menued__row') : null;
			var all = list.querySelectorAll('.is-dragover');
			for (var i = 0; i < all.length; i++) { all[i].classList.remove('is-dragover'); }
			if (!target || target === dragRow) { return; }
			target.classList.add('is-dragover');
			var rect = target.getBoundingClientRect();
			var after = (e.clientY - rect.top) > (rect.height / 2);
			list.insertBefore(dragRow, after ? target.nextSibling : target);
		});
		list.addEventListener('dragend', function () {
			if (dragRow) { dragRow.classList.remove('is-dragging'); dragRow = null; }
			var all = list.querySelectorAll('.is-dragover');
			for (var i = 0; i < all.length; i++) { all[i].classList.remove('is-dragover'); }
			serialize();
		});
		list.addEventListener('drop', function (e) {
			e.preventDefault();
			serialize();
		});

		if (form) {
			form.addEventListener('submit', serialize);
		}
		serialize();
	}

	/* ================= 7. Live 5-Color Palette Preview on Settings Page ================= */
	function mountPalettePicker() {
		var radios = document.querySelectorAll('input.wms-pal-radio[name="wms_settings[color_palette]"]');
		if (!radios.length || !cfg.palettes) { return; }

		function previewPalette(key) {
			var p = cfg.palettes[key];
			if (!p) { return; }
			var root = document.documentElement;
			root.setAttribute('data-wms-palette', key);
			var shades = ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900'];
			for (var i = 0; i < shades.length; i++) {
				if (p[shades[i]]) { root.style.setProperty('--wms-p-' + shades[i], p[shades[i]]); }
			}
			if (p.rgb500) { root.style.setProperty('--wms-p-500-rgb', p.rgb500); }
			if (p.rgb600) {
				root.style.setProperty('--wms-p-600-rgb', p.rgb600);
				root.style.setProperty('--wp-admin-theme-color--rgb', p.rgb600);
			}
			if (p.rgb900) { root.style.setProperty('--wms-p-900-rgb', p.rgb900); }
			if (p['600']) { root.style.setProperty('--wp-admin-theme-color', p['600']); }
			if (p['700']) { root.style.setProperty('--wp-admin-theme-color-darker-10', p['700']); }
			if (p['800']) { root.style.setProperty('--wp-admin-theme-color-darker-20', p['800']); }

			var cards = document.querySelectorAll('.wms-pal-card');
			for (var c = 0; c < cards.length; c++) {
				cards[c].classList.toggle('is-selected', cards[c].getAttribute('data-palette-card') === key);
			}
			var statLbl = document.getElementById('wms-stat-palette-name');
			if (statLbl && p.label) { statLbl.textContent = p.label; }
		}

		for (var i = 0; i < radios.length; i++) {
			radios[i].addEventListener('change', function () {
				if (this.checked) { previewPalette(this.value); }
			});
		}
	}

	/* ================= 8. Live Tehran Jalali Clock in #wms-topbar ================= */
	function mountHeaderClock() {
		var el = document.getElementById('wms-header-clock');
		if (!el || !J || !cfg.headerClock) { return; }
		if (cfg.serverEpochMs) { J.syncServerClock(cfg.serverEpochMs); }
		var useFa = cfg.persianDigits !== false;
		var icoSun = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
		var icoCal = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';
		var icoClk = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';

		var timer;
		function tick() {
			clearTimeout(timer);
			var t = J.jalaliWall();
			var hh = J.pad(t.h), mm = J.pad(t.m);
			var label = J.WEEKDAY_NAMES[t.weekday] + ' ' + J.fa(t.jd, useFa) + ' ' + J.MONTHS[t.jm - 1] + ' ' + J.fa(t.jy, useFa) + '، ساعت ' + J.fa(hh + ':' + mm, useFa) + ' به وقت تهران';
			el.setAttribute('aria-label', label);
			el.setAttribute('title', label);
			el.innerHTML =
				'<span class="wms-clk-seg wms-clk-wd">' + icoSun + '<span>' + J.WEEKDAY_NAMES[t.weekday] + '</span></span>' +
				'<span class="wms-clk-seg">' + icoCal + '<span>' + J.fa(t.jd, useFa) + ' ' + J.MONTHS[t.jm - 1] + '<span class="wms-clk-yr"> ' + J.fa(t.jy, useFa) + '</span></span></span>' +
				'<span class="wms-clk-seg">' + icoClk + '<span class="wms-clk-time">' + J.fa(hh + ':' + mm, useFa) + '</span></span>';
			var ms = J.nowMs();
			timer = setTimeout(tick, 60000 - (ms % 60000) + 50);
		}
		tick();
		document.addEventListener('visibilitychange', function () {
			if (document.visibilityState === 'visible') { tick(); }
		});
	}

	/* ================= 9. Welcome Veil, NavProgress & Month Dropdown Localization ================= */
	function runWelcomeVeil() {
		var veil = document.getElementById('wms-welcome-veil');
		if (!veil) { return; }
		var holdMs = reduced ? 60 : 560;
		var fadeMs = reduced ? 20 : 380;
		setTimeout(function () {
			veil.classList.add('is-leaving');
			setTimeout(function () { veil.remove(); }, fadeMs);
		}, holdMs);
	}

	function mountNavProgress() {
		var bar = document.getElementById('wms-nav-bar');
		if (!bar || !cfg.smoothAnimations || reduced) { return; }
		var showTimer = 0, giveUpTimer = 0;

		function resetBar() {
			clearTimeout(showTimer);
			clearTimeout(giveUpTimer);
			bar.classList.remove('is-running');
			bar.style.transition = '';
			bar.style.transform = 'scaleX(0)';
		}

		document.addEventListener('click', function (e) {
			if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
			var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
			if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download')) { return; }
			var href = a.getAttribute('href') || '';
			if (!href || href.charAt(0) === '#' || /^javascript:/i.test(href)) { return; }
			var url;
			try { url = new URL(a.href, window.location.href); } catch (err) { return; }
			if (url.origin !== window.location.origin) { return; }
			if (url.pathname === window.location.pathname && url.search === window.location.search) { return; }

			resetBar();
			showTimer = setTimeout(function () {
				bar.classList.add('is-running');
				bar.style.transform = 'scaleX(.08)';
				void bar.offsetWidth;
				bar.style.transition = 'transform 7s cubic-bezier(.1, .6, .2, 1), opacity .2s ease-out';
				bar.style.transform = 'scaleX(.84)';
			}, 110);
			giveUpTimer = setTimeout(resetBar, 9000);
		}, true);

		window.addEventListener('pageshow', resetBar);
	}

	function localizeMonthDropdowns() {
		if (!J || !cfg.jalaliEnabled) { return; }
		var useFa = cfg.persianDigits !== false;
		var sels = document.querySelectorAll('select[name="m"], select#filter-by-date');
		for (var i = 0; i < sels.length; i++) {
			var opts = sels[i].options;
			for (var k = 0; k < opts.length; k++) {
				var v = opts[k].value;
				if (/^\d{6}$/.test(v)) {
					var gy = parseInt(v.slice(0, 4), 10);
					var gm = parseInt(v.slice(4, 6), 10);
					var j = J.toJalali(gy, gm, 15);
					opts[k].textContent = J.MONTHS[j[1] - 1] + ' ' + J.fa(j[0], useFa);
				}
			}
		}
	}

	/* ================= 10. Header UserMenu Dropdown & Change Password Modal ================= */
	var toastEl, toastTimer;
	function showToast(msg, isErr) {
		if (!toastEl) {
			toastEl = document.createElement('div');
			toastEl.className = 'wms-toast';
			toastEl.setAttribute('role', 'status');
			document.body.appendChild(toastEl);
		}
		toastEl.textContent = msg;
		toastEl.classList.toggle('is-err', !!isErr);
		toastEl.classList.add('is-show');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { toastEl.classList.remove('is-show'); }, 3200);
	}

	function mountUserMenu() {
		var wrap = document.getElementById('wms-userwrap');
		var btn = document.getElementById('wms-user-btn');
		var menu = document.getElementById('wms-user-menu');
		if (!wrap || !btn || !menu) { return; }

		function setMenu(open) {
			menu.hidden = !open;
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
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

		var openPwd = document.getElementById('wms-open-pwd');
		var dlg = document.getElementById('wms-pwd-modal');
		var form = document.getElementById('wms-pwd-form');
		var errBox = document.getElementById('wms-pwd-err');
		var subBtn = document.getElementById('wms-pwd-submit');
		if (!openPwd || !dlg || !form) { return; }

		function closeModal() {
			if (dlg.open) { dlg.close(); }
			form.reset();
			if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
		}
		openPwd.addEventListener('click', function () {
			setMenu(false);
			form.reset();
			if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
			if (typeof dlg.showModal === 'function') { dlg.showModal(); }
			var first = form.querySelector('input[type="password"]');
			if (first) { first.focus(); }
		});
		var closers = dlg.querySelectorAll('[data-wms-close]');
		for (var i = 0; i < closers.length; i++) {
			closers[i].addEventListener('click', closeModal);
		}
		dlg.addEventListener('click', function (e) {
			if (e.target === dlg) { closeModal(); }
		});
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
			var cur = (form.current_password && form.current_password.value) || '';
			var nw = (form.new_password && form.new_password.value) || '';
			var cf = (form.confirm_password && form.confirm_password.value) || '';
			if (!cur || !nw || !cf) {
				if (errBox) { errBox.textContent = 'لطفاً تمام فیلدهای رمز عبور را تکمیل کنید.'; errBox.hidden = false; }
				return;
			}
			if (nw.length < 8) {
				if (errBox) { errBox.textContent = 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.'; errBox.hidden = false; }
				return;
			}
			if (nw !== cf) {
				if (errBox) { errBox.textContent = 'رمز عبور جدید و تکرار آن یکسان نیستند.'; errBox.hidden = false; }
				return;
			}
			if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'در حال ذخیره…'; }
			var fd = new FormData();
			fd.append('action', 'wms_change_password');
			fd.append('nonce', cfg.nonce || '');
			fd.append('current_password', cur);
			fd.append('new_password', nw);
			fd.append('confirm_password', cf);
			fetch(cfg.ajax || 'admin-ajax.php', { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (!j || !j.success) {
						throw new Error((j && j.data && j.data.message) || 'خطا در تغییر رمز عبور.');
					}
					closeModal();
					showToast((j.data && j.data.message) || 'رمز عبور با موفقیت تغییر یافت.', false);
				})
				.catch(function (err) {
					if (errBox) { errBox.textContent = err.message || String(err); errBox.hidden = false; }
				})
				.then(function () {
					if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'ذخیره رمز جدید'; }
				});
		});
	}

	function mountSecuritySettings() {
		var master = document.getElementById('wms-sec-captcha-master');
		var scopes = document.getElementById('wms-sec-captcha-scopes');
		if (!master || !scopes) { return; }
		function sync() {
			scopes.classList.toggle('is-dim', !master.checked);
		}
		master.addEventListener('change', sync);
		sync();
	}

	function boot() {
		mountThemeToggle();
		mountAutoFavicon();
		mountAdminBarBehavior();
		mountMobileDrawer();
		mountSidebarEnhancements();
		mountSidebarMenuEditor();
		mountPalettePicker();
		mountSecuritySettings();
		mountUserMenu();
		mountHeaderClock();
		runWelcomeVeil();
		mountNavProgress();
		localizeMonthDropdowns();
		if (J) { J.scanPickers({ persianDigits: cfg.persianDigits !== false }); }
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
