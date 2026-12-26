/* استایل مینیمال وردپرس (wp-minimal-style) — Jalali Calendar, Tehran Clock & Minimal DatePicker */
(function (root) {
	'use strict';

	var BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];
	var MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
	var WEEKDAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
	var WEEKDAY_NAMES = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
	var FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
	var ZONE = 'Asia/Tehran';
	var offsetMs = 0;

	function div(a, b) { return ~~(a / b); }
	function mod(a, b) { return a - ~~(a / b) * b; }
	function pad(n) { return (n < 10 ? '0' : '') + n; }

	function jalCal(jy) {
		var gy = jy + 621, leapJ = -14, jp = BREAKS[0], jump = 0, i, jm;
		for (i = 1; i < BREAKS.length; i++) {
			jm = BREAKS[i]; jump = jm - jp;
			if (jy < jm) { break; }
			leapJ += div(jump, 33) * 8 + div(mod(jump, 33), 4);
			jp = jm;
		}
		var n = jy - jp;
		leapJ += div(n, 33) * 8 + div(mod(n, 33) + 3, 4);
		if (mod(jump, 33) === 4 && jump - n === 4) { leapJ++; }
		var leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150;
		var march = 20 + leapJ - leapG;
		if (jump - n < 6) { n = n - jump + div(jump + 4, 33) * 33; }
		var leap = mod(mod(n + 1, 33) - 1, 4);
		if (leap === -1) { leap = 4; }
		return { leap: leap, gy: gy, march: march };
	}

	function g2d(gy, gm, gd) {
		var d = div((gy + div(gm - 8, 6) + 100100) * 1461, 4) + div(153 * mod(gm + 9, 12) + 2, 5) + gd - 34840408;
		return d - div(div(gy + 100100 + div(gm - 8, 6), 100) * 3, 4) + 752;
	}

	function d2g(jdn) {
		var j = 4 * jdn + 139361631;
		j += div(div(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
		var i = div(mod(j, 1461), 4) * 5 + 308;
		var gd = div(mod(i, 153), 5) + 1;
		var gm = mod(div(i, 153), 12) + 1;
		var gy = div(j, 1461) - 100100 + div(8 - gm, 6);
		return [gy, gm, gd];
	}

	function j2d(jy, jm, jd) {
		var r = jalCal(jy);
		return g2d(r.gy, 3, r.march) + (jm - 1) * 31 - div(jm, 7) * (jm - 7) + jd - 1;
	}

	function d2j(jdn) {
		var gy = d2g(jdn)[0];
		var jy = gy - 621;
		var r = jalCal(jy);
		var k = jdn - g2d(gy, 3, r.march);
		if (k >= 0) {
			if (k <= 185) { return [jy, 1 + div(k, 31), mod(k, 31) + 1]; }
			k -= 186;
		} else {
			jy--; k += 179;
			if (r.leap === 1) { k++; }
		}
		return [jy, 7 + div(k, 30), mod(k, 30) + 1];
	}

	function toJalali(gy, gm, gd) { return d2j(g2d(gy, gm, gd)); }
	function toGregorian(jy, jm, jd) { return d2g(j2d(jy, jm, jd)); }
	function isLeap(jy) { return jalCal(jy).leap === 0; }
	function monthLength(jy, jm) { return jm <= 6 ? 31 : (jm <= 11 ? 30 : (isLeap(jy) ? 30 : 29)); }
	function weekday(jy, jm, jd) {
		var g = toGregorian(jy, jm, jd);
		return (new Date(g[0], g[1] - 1, g[2]).getDay() + 1) % 7;
	}

	function toLatin(v) {
		return String(v == null ? '' : v)
			.replace(/[۰-۹]/g, function (d) { return String(FA_DIGITS.indexOf(d)); })
			.replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); });
	}

	function fa(v, force) {
		if (v === null || v === undefined) { return ''; }
		var use = force !== undefined ? force : true;
		return use ? String(v).replace(/\d/g, function (d) { return FA_DIGITS[+d]; }) : String(v);
	}

	function parseJalali(v) {
		var s = toLatin(v).trim();
		var m = /^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/.exec(s);
		if (!m) { return null; }
		var jy = +m[1], jm = +m[2], jd = +m[3];
		if (jm < 1 || jm > 12 || jd < 1 || jd > monthLength(jy, jm)) { return null; }
		return [jy, jm, jd];
	}

	function syncServerClock(serverEpochMs) {
		if (!serverEpochMs) { return; }
		var diff = serverEpochMs - Date.now();
		offsetMs = Math.abs(diff) > 30000 ? diff : 0;
	}

	function nowMs() { return Date.now() + offsetMs; }

	var tehranFmt = null;
	try {
		if (typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
			tehranFmt = new Intl.DateTimeFormat('en-US', {
				timeZone: ZONE, year: 'numeric', month: 'numeric', day: 'numeric',
				hour: 'numeric', minute: 'numeric', second: 'numeric', hourCycle: 'h23', weekday: 'short'
			});
		}
	} catch (e) { tehranFmt = null; }
	var WD_MAP = { Sat: 0, Sun: 1, Mon: 2, Tue: 3, Wed: 4, Thu: 5, Fri: 6 };

	function jalaliWall(ms) {
		var t = ms || nowMs();
		var gy, gm, gd, h, m, s, wd;
		if (tehranFmt) {
			var parts = {};
			tehranFmt.formatToParts(new Date(t)).forEach(function (x) { parts[x.type] = x.value; });
			gy = +parts.year; gm = +parts.month; gd = +parts.day;
			h = (+parts.hour) % 24; m = +parts.minute; s = +parts.second;
			wd = WD_MAP[parts.weekday] || 0;
		} else {
			var d = new Date(t);
			gy = d.getFullYear(); gm = d.getMonth() + 1; gd = d.getDate();
			h = d.getHours(); m = d.getMinutes(); s = d.getSeconds();
			wd = (d.getDay() + 1) % 7;
		}
		var j = toJalali(gy, gm, gd);
		return { jy: j[0], jm: j[1], jd: j[2], gy: gy, gm: gm, gd: gd, h: h, m: m, s: s, weekday: wd };
	}

	var activeCal = null;
	function closeCal() {
		if (activeCal) { activeCal.el.remove(); activeCal = null; }
	}
	if (typeof document !== 'undefined') {
		document.addEventListener('mousedown', function (e) {
			if (!activeCal) { return; }
			if (!activeCal.el.contains(e.target) && e.target !== activeCal.input) { closeCal(); }
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && activeCal) { closeCal(); }
		});
	}

	function attachPicker(input, opts) {
		if (!input || input.dataset.wmsPickerBound) { return; }
		input.dataset.wmsPickerBound = '1';
		opts = opts || {};
		var useFa = opts.persianDigits !== false;

		function open() {
			closeCal();
			var today = jalaliWall();
			var cur = parseJalali(input.value);
			var viewY = cur ? cur[0] : today.jy;
			var viewM = cur ? cur[1] : today.jm;

			var pop = document.createElement('div');
			pop.className = 'wms-cal';
			pop.setAttribute('role', 'dialog');
			pop.setAttribute('aria-label', 'انتخاب تاریخ شمسی');
			document.body.appendChild(pop);
			activeCal = { el: pop, input: input };

			function place() {
				var r = input.getBoundingClientRect();
				var popW = pop.offsetWidth || 288, popH = pop.offsetHeight || 310;
				var left = Math.max(8, Math.min(r.right - popW, window.innerWidth - popW - 8));
				var below = window.innerHeight - r.bottom;
				var top = below >= popH + 8 ? (r.bottom + 6) : Math.max(8, r.top - popH - 6);
				pop.style.left = left + 'px';
				pop.style.top = top + 'px';
			}

			function render() {
				var sel = parseJalali(input.value);
				var first = weekday(viewY, viewM, 1);
				var days = monthLength(viewY, viewM);
				var h = '<div class="wms-cal__head">' +
					'<button type="button" class="wms-cal__nav" data-shift="-1" aria-label="ماه قبل">‹</button>' +
					'<strong>' + MONTHS[viewM - 1] + ' ' + fa(viewY, useFa) + '</strong>' +
					'<button type="button" class="wms-cal__nav" data-shift="1" aria-label="ماه بعد">›</button>' +
					'</div><div class="wms-cal__grid">';
				WEEKDAYS.forEach(function (w) { h += '<div class="wms-cal__wd">' + w + '</div>'; });
				for (var e = 0; e < first; e++) { h += '<div></div>'; }
				for (var d = 1; d <= days; d++) {
					var isT = viewY === today.jy && viewM === today.jm && d === today.jd;
					var isS = sel && sel[0] === viewY && sel[1] === viewM && sel[2] === d;
					var isF = ((d - 1 + first) % 7 === 6);
					h += '<button type="button" class="wms-cal__day' + (isS ? ' is-sel' : '') + (isT ? ' is-today' : '') + (isF && !isS ? ' is-fri' : '') + '" data-d="' + d + '">' + fa(d, useFa) + '</button>';
				}
				h += '</div><div class="wms-cal__foot">' +
					'<button type="button" class="wms-cal__today" data-today>امروز</button>' +
					'<button type="button" class="wms-cal__clear" data-clear>پاک کردن</button>' +
					'</div>';
				pop.innerHTML = h;
				place();
			}

			pop.addEventListener('click', function (ev) {
				var sh = ev.target.closest('[data-shift]');
				if (sh) {
					viewM += parseInt(sh.getAttribute('data-shift'), 10);
					if (viewM < 1) { viewM = 12; viewY--; }
					if (viewM > 12) { viewM = 1; viewY++; }
					render();
					return;
				}
				var dayBtn = ev.target.closest('[data-d]');
				if (dayBtn) {
					var day = parseInt(dayBtn.getAttribute('data-d'), 10);
					var val = viewY + '/' + pad(viewM) + '/' + pad(day);
					input.value = fa(val, useFa);
					input.dispatchEvent(new Event('change', { bubbles: true }));
					closeCal();
					return;
				}
				if (ev.target.closest('[data-today]')) {
					var tv = today.jy + '/' + pad(today.jm) + '/' + pad(today.jd);
					input.value = fa(tv, useFa);
					input.dispatchEvent(new Event('change', { bubbles: true }));
					closeCal();
					return;
				}
				if (ev.target.closest('[data-clear]')) {
					input.value = '';
					input.dispatchEvent(new Event('change', { bubbles: true }));
					closeCal();
				}
			});
			render();
		}

		input.addEventListener('focus', open);
		input.addEventListener('click', open);
	}

	function scanPickers(opts) {
		if (typeof document === 'undefined') { return; }
		var list = document.querySelectorAll('[data-wms-datepicker]');
		for (var i = 0; i < list.length; i++) { attachPicker(list[i], opts); }
	}

	root.WMSJalali = {
		MONTHS: MONTHS,
		WEEKDAYS: WEEKDAYS,
		WEEKDAY_NAMES: WEEKDAY_NAMES,
		toJalali: toJalali,
		toGregorian: toGregorian,
		isLeap: isLeap,
		monthLength: monthLength,
		weekday: weekday,
		toLatin: toLatin,
		fa: fa,
		pad: pad,
		parseJalali: parseJalali,
		syncServerClock: syncServerClock,
		nowMs: nowMs,
		jalaliWall: jalaliWall,
		attachPicker: attachPicker,
		scanPickers: scanPickers
	};
})(typeof window !== 'undefined' ? window : globalThis);
