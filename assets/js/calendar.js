/* Legba Event – calendar interactions (no dependencies). */
(function () {
	'use strict';

	var cfg = window.cevregCalendar || {};
	var leafletPromise = null;

	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

	function state(cal) {
		try { return JSON.parse(cal.getAttribute('data-cevreg-state')) || {}; } catch (e) { return {}; }
	}
	function saveState(cal, s) {
		cal.setAttribute('data-cevreg-state', JSON.stringify(s));
		cal.setAttribute('data-view', s.view);
	}

	function toQuery(s, extra) {
		var p = new URLSearchParams();
		var all = Object.assign({}, s, extra || {});
		Object.keys(all).forEach(function (k) {
			var v = all[k];
			if (v === null || v === undefined || v === '') { return; }
			if (Array.isArray(v)) { if (v.length) { p.set(k, v.join(',')); } return; }
			if (typeof v === 'boolean') { v = v ? 'yes' : 'no'; }
			p.set(k, v);
		});
		return p.toString();
	}

	function fetchBody(cal, s, extra) {
		var url = cfg.rest + (cfg.rest.indexOf('?') === -1 ? '?' : '&') + toQuery(s, extra);
		cal.classList.add('is-loading');
		return fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			.then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
			.finally(function () { cal.classList.remove('is-loading'); });
	}

	function refresh(cal, s) {
		return fetchBody(cal, s).then(function (data) {
			var body = $('.cevreg-cal__body', cal);
			body.innerHTML = data.html;
			var title = $('.cevreg-cal__title', cal);
			if (title) { title.textContent = data.title; }
			delete s.nav;
			s.month = data.month || s.month;
			s.date = data.date || s.date;
			cal.setAttribute('data-has-nav', data.has_nav ? '1' : '0');
			saveState(cal, s);
			document.dispatchEvent(new CustomEvent('cevreg:updated', { detail: { cal: cal } }));
			initMaps(body);
		}).catch(function () { /* keep the previous content */ });
	}

	/* Public helper for add-ons: merge a patch into a calendar's state and reload it. */
	window.cevregRefresh = function (cal, patch) {
		var s = state(cal);
		Object.keys(patch || {}).forEach(function (k) { s[k] = patch[k]; });
		if (patch && patch.view) {
			$$('[data-cevreg-view]', cal).forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-cevreg-view') === patch.view ? 'true' : 'false'); });
		}
		return refresh(cal, s);
	};

	/* ---------- Maps (Leaflet + OpenStreetMap, loaded on demand) ---------- */
	function loadLeaflet() {
		if (window.L) { return Promise.resolve(window.L); }
		if (leafletPromise) { return leafletPromise; }
		leafletPromise = new Promise(function (resolve, reject) {
			var css = document.createElement('link');
			css.rel = 'stylesheet';
			css.href = cfg.leaflet.css;
			document.head.appendChild(css);
			var js = document.createElement('script');
			js.src = cfg.leaflet.js;
			js.onload = function () { resolve(window.L); };
			js.onerror = reject;
			document.head.appendChild(js);
		});
		return leafletPromise;
	}

	window.cevregInitMaps = function (root) { initMaps(root); };

	/* Colored SVG pin when a marker color is set. */
	function markerOptions(L, pt) {
		var opts = { title: pt.title || '' };
		if (!cfg.marker || !/^#[0-9a-f]{6}$/i.test(cfg.marker)) { return opts; }
		var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 30 42" width="30" height="42"><path d="M15 1C7.3 1 1 7.2 1 14.9 1 25.3 15 41 15 41s14-15.7 14-26.1C29 7.2 22.7 1 15 1z" fill="' + cfg.marker + '" stroke="rgba(0,0,0,.25)" stroke-width="1.5"/><circle cx="15" cy="15" r="5.5" fill="#fff"/></svg>';
		opts.icon = L.divIcon({ className: 'cevreg-pin', html: svg, iconSize: [30, 42], iconAnchor: [15, 41], popupAnchor: [0, -36] });
		return opts;
	}

	function initMaps(root) {
		var maps = $$('.cevreg-map:not([data-ready]):not([data-provider])', root).filter(function (el) { return el.offsetParent !== null; });
		if (!maps.length || !cfg.leaflet) { return; }
		loadLeaflet().then(function (L) {
			maps.forEach(function (el) {
				if (el.getAttribute('data-ready')) { return; }
				el.setAttribute('data-ready', '1');
				var lat = parseFloat(el.getAttribute('data-lat'));
				var lng = parseFloat(el.getAttribute('data-lng'));
				var map = L.map(el, { scrollWheelZoom: !!cfg.scroll }).setView([lat, lng], parseInt(el.getAttribute('data-zoom'), 10) || 15);
				L.tileLayer(cfg.tiles, { maxZoom: cfg.maxZoom || 19, attribution: cfg.attrib, subdomains: 'abc' }).addTo(map);
				var points = [];
				try { points = JSON.parse(el.getAttribute('data-points') || '[]'); } catch (e) { points = []; }
				if (!points.length) { points = [{ lat: lat, lng: lng, title: el.getAttribute('data-title') || '' }]; }
				var bounds = [];
				points.forEach(function (pt) {
					var m = L.marker([pt.lat, pt.lng], markerOptions(L, pt)).addTo(map);
					if (pt.html) { m.bindPopup(pt.html); } else if (pt.title) { m.bindPopup(document.createTextNode(pt.title).textContent); }
					bounds.push([pt.lat, pt.lng]);
				});
				if (bounds.length > 1) { map.fitBounds(bounds, { padding: [30, 30], maxZoom: 15 }); }
				el.cevregMap = map;
			});
		}).catch(function () { maps.forEach(function (el) { el.hidden = true; }); });
	}

	/* ---------- Day filter from the month grid ---------- */
	function filterDay(cal, day) {
		var buttons = $$('[data-cevreg-day]', cal);
		var active = null;
		buttons.forEach(function (b) {
			var on = b.getAttribute('data-cevreg-day') === day && b.getAttribute('aria-pressed') !== 'true';
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			if (on) { active = day; }
		});
		$$('.cevreg-card', cal).forEach(function (card) {
			var days = (card.getAttribute('data-cevreg-days') || '').split(' ');
			card.hidden = active !== null && days.indexOf(active) === -1;
		});
		var reset = $('.cevreg-dayfilter', cal);
		if (reset) { reset.hidden = active === null; }
	}

	/* ---------- Events ---------- */
	document.addEventListener('click', function (ev) {
		var t = ev.target;
		var cal = t.closest ? t.closest('.cevreg-cal') : null;

		var head = t.closest && t.closest('.cevreg-card__head');
		if (head) {
			var open = head.getAttribute('aria-expanded') !== 'true';
			head.setAttribute('aria-expanded', open ? 'true' : 'false');
			var panel = document.getElementById(head.getAttribute('aria-controls'));
			if (panel) { panel.hidden = !open; if (open) { initMaps(panel); } }
			return;
		}

		var copy = t.closest && t.closest('[data-cevreg-copy]');
		if (copy) {
			var link = copy.getAttribute('data-cevreg-copy');
			if (navigator.clipboard) {
				navigator.clipboard.writeText(link).then(function () {
					var old = copy.textContent;
					copy.textContent = cfg.copied || '✓';
					setTimeout(function () { copy.textContent = old; }, 1600);
				});
			}
			return;
		}

		$$('.cevreg-menu[open]').forEach(function (m) { if (!m.contains(t)) { m.open = false; } });

		if (!cal) { return; }
		var s = state(cal);

		var nav = t.closest('[data-cevreg-nav]');
		if (nav) {
			s.nav = parseInt(nav.getAttribute('data-cevreg-nav'), 10);
			refresh(cal, s);
			return;
		}

		var view = t.closest('[data-cevreg-view]');
		if (view) {
			s.view = view.getAttribute('data-cevreg-view');
			$$('[data-cevreg-view]', cal).forEach(function (b) { b.setAttribute('aria-pressed', b === view ? 'true' : 'false'); });
			refresh(cal, s);
			return;
		}

		var day = t.closest('[data-cevreg-day]');
		if (day) { filterDay(cal, day.getAttribute('data-cevreg-day')); return; }
		if (t.closest('[data-cevreg-day-reset]')) { filterDay(cal, null); return; }

		var more = t.closest('[data-cevreg-more]');
		if (more) {
			more.disabled = true;
			fetchBody(cal, s, { page: more.getAttribute('data-cevreg-more') }).then(function (data) {
				var tmp = document.createElement('div');
				tmp.innerHTML = data.html;
				var list = $('[data-cevreg-list]', cal);
				$$('.cevreg-card', tmp).forEach(function (c) { list.appendChild(c); });
				var p = more.parentNode;
				var next = $('.cevreg-more', tmp);
				if (next) { p.replaceWith(next); } else { p.remove(); }
			}).catch(function () { more.disabled = false; });
		}
	});

	/* Registration form: live total for paid events and ticket types */
	function money(cents, cur, fr) {
		try {
			return new Intl.NumberFormat(fr ? 'fr-CA' : 'en-CA', { style: 'currency', currency: cur }).format(cents / 100);
		} catch (e) { return (cents / 100).toFixed(2) + ' ' + cur; }
	}
	function updateTotal(form) {
		var price = form.querySelector('[data-cevreg-price]');
		if (!price) { return; }
		var ticket = form.querySelector('input[name="ticket"]:checked');
		if (ticket) { price.setAttribute('data-cevreg-price', ticket.getAttribute('data-price')); }
		var unit = parseInt(price.getAttribute('data-cevreg-price'), 10) || 0;
		var seatsEl = form.querySelector('input[name="seats"]');
		var seats = Math.max(1, parseInt(seatsEl && seatsEl.value, 10) || 1);
		var cur = price.getAttribute('data-cevreg-currency');
		var fr = price.getAttribute('data-cevreg-lang') === 'fr';
		var u = form.querySelector('[data-cevreg-unit]');
		var out = form.querySelector('[data-cevreg-total]');
		if (u) { u.textContent = money(unit, cur, fr); }
		if (out) { out.textContent = money(unit * seats, cur, fr); }
		var box = form.querySelector('[data-cevreg-paid-only]');
		if (box) { box.hidden = unit === 0; }
		var btn = form.querySelector('button[data-label-pay]');
		if (btn) { btn.textContent = unit > 0 ? btn.getAttribute('data-label-pay') : btn.getAttribute('data-label-free'); }
	}
	function onFormInput(ev) {
		var el = ev.target;
		if (!el.matches || !el.matches('.cevreg-form input[name="seats"], .cevreg-form input[name="ticket"]')) { return; }
		var form = el.closest('.cevreg-form');
		if (form) { updateTotal(form); }
	}
	document.addEventListener('input', onFormInput);
	document.addEventListener('change', onFormInput);

	var timers = new WeakMap();
	function onFilter(ev) {
		var el = ev.target;
		if (!el.matches || !el.matches('[data-cevreg-filter]')) { return; }
		var cal = el.closest('.cevreg-cal');
		var run = function () {
			var s = state(cal);
			s[el.getAttribute('data-cevreg-filter')] = el.value.trim();
			refresh(cal, s);
		};
		if (el.type === 'search' && ev.type === 'input') {
			clearTimeout(timers.get(el));
			timers.set(el, setTimeout(run, 350));
		} else if (ev.type === 'change' || ev.type === 'search') {
			run();
		}
	}
	document.addEventListener('change', onFilter);
	document.addEventListener('input', onFilter);
	document.addEventListener('search', onFilter, true);

	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape') { $$('.cevreg-menu[open]').forEach(function (m) { m.open = false; }); }
	});

	function boot() { initMaps(document); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
}());
