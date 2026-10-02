/* Legba Event – admin screens. */
(function ($) {
	'use strict';

	var cfg = window.cevregAdmin || {};

	$(function () {
		/* Color pickers */
		if ($.fn.wpColorPicker) { $('.cevreg-color').wpColorPicker({ change: function () { var el = this; setTimeout(function () { $(el).trigger('input'); }, 0); }, clear: function () { var el = this; setTimeout(function () { $(el).trigger('input'); }, 0); } }); }

		/* Repeat fields: show what applies to the chosen frequency */
		var $freq = $('[data-cevreg-freq]');
		function syncRepeat() {
			var f = $freq.val();
			$('[data-cevreg-show]').each(function () {
				$(this).toggle((' ' + $(this).data('cevreg-show') + ' ').indexOf(' ' + f + ' ') !== -1);
			});
		}
		$freq.on('change', syncRepeat);
		syncRepeat();

		/* All-day: switch datetime inputs to dates visually by hiding the time part is not possible; just dim */
		$('[data-cevreg-allday]').on('change', function () {
			$('input[name="cevreg[start]"], input[name="cevreg[end]"]').closest('label').css('opacity', this.checked ? 0.7 : 1);
		}).trigger('change');

		/* Settings tabs (remembered in the address so a save comes back to the same tab) */
		var $form = $('.cevreg-settings form.cevreg-main');
		function showTab(tab, push) {
			var $link = $('[data-cevreg-tab="' + tab + '"]');
			if (!$link.length) { return; }
			$('[data-cevreg-tab]').removeClass('nav-tab-active is-active').attr('aria-selected', 'false');
			$link.addClass('nav-tab-active is-active').attr('aria-selected', 'true');
			$('.cevreg-tab').attr('hidden', true);
			$('#cevreg-tab-' + tab).removeAttr('hidden');
			$('.cevreg-savebar').toggle(tab !== 'shortcode');
			if (push && window.history && window.history.replaceState) { window.history.replaceState(null, '', '#cevreg-tab-' + tab); }
			var $ref = $form.find('input[name="_wp_http_referer"]');
			if ($ref.length) { $ref.val(String($ref.val()).split('#')[0] + '#cevreg-tab-' + tab); }
		}
		$('[data-cevreg-tab]').on('click', function (e) {
			e.preventDefault();
			showTab($(this).data('cevreg-tab'), true);
		});
		if (window.location.hash.indexOf('#cevreg-tab-') === 0) {
			showTab(window.location.hash.replace('#cevreg-tab-', ''), false);
		}

		/* Unsaved changes hint */
		var armed = false;
		setTimeout(function () { armed = true; }, 1200);
		$form.on('change input', ':input', function () { if (armed) { $('[data-cevreg-dirty]').prop('hidden', false); } });
		$form.on('submit', function () { $('[data-cevreg-dirty]').prop('hidden', true); });

		/* Range sliders show their value */
		$('[data-cevreg-range]').on('input', function () { $(this).next('output').text(this.value); });

		/* Media picker (image options) */
		$(document).on('click', '[data-cevreg-media-pick]', function (e) {
			e.preventDefault();
			if (!window.wp || !wp.media) { return; }
			var $box = $(this).closest('[data-cevreg-media]');
			var frame = wp.media({ library: { type: 'image' }, multiple: false });
			frame.on('select', function () {
				var a = frame.state().get('selection').first().toJSON();
				$box.find('input').val(a.id).trigger('change');
				var src = a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url;
				$box.find('img').attr('src', src).prop('hidden', false);
				$box.find('[data-cevreg-media-clear]').prop('hidden', false);
			});
			frame.open();
		});
		$(document).on('click', '[data-cevreg-media-clear]', function (e) {
			e.preventDefault();
			var $box = $(this).closest('[data-cevreg-media]');
			$box.find('input').val('0').trigger('change');
			$box.find('img').prop('hidden', true).attr('src', '');
			$(this).prop('hidden', true);
		});

		/* Appearance: live preview */
		var $pv = $('[data-cevreg-preview]');
		if ($pv.length) {
			var fonts = cfg.fonts || {};
			var shadows = { none: 'none', soft: '0 1px 2px rgba(15,23,42,.05),0 4px 14px rgba(15,23,42,.06)', medium: '0 2px 4px rgba(15,23,42,.06),0 10px 28px rgba(15,23,42,.12)', strong: '0 4px 8px rgba(15,23,42,.10),0 18px 44px rgba(15,23,42,.20)' };
			var val = function (key) {
				var $el = $('[name="cevreg_settings[' + key + ']"]');
				if ($el.is(':checkbox')) { return $el.is(':checked'); }
				return $el.val();
			};
			var paint = function () {
				var $wrap = $pv.closest('.cevreg-preview');
				var primary = val('primary_color') || '#1d4ed8';
				var accent = val('accent_color') || '#f59e0b';
				var r = parseInt(val('radius'), 10) || 0;
				var scheme = val('color_scheme');
				var surface = val('surface_color');
				$wrap[0].style.setProperty('--pv-primary', primary);
				$wrap[0].style.setProperty('--pv-accent', accent);
				$wrap[0].style.setProperty('--pv-r', r + 'px');
				$wrap[0].style.setProperty('--pv-shadow', shadows[val('shadow')] || 'none');
				$wrap[0].style.setProperty('--pv-surface', surface || (scheme === 'dark' ? '#1e293b' : '#fff'));
				$wrap[0].style.fontFamily = fonts[val('font_family')] || '';
				$wrap[0].style.fontSize = (parseInt(val('font_scale'), 10) || 100) * 0.14 + 'px';
				$wrap.attr('data-scheme', scheme).attr('data-date', val('date_style')).attr('data-btn', val('button_style')).attr('data-card', val('card_style')).attr('data-density', val('density'));
			};
			$('.cevreg-settings').on('change input', ':input', paint);
			$(document).on('irischange', '.cevreg-color', function (e, ui) { setTimeout(paint, 0); });
			paint();
		}

		/* Copy payment link (registrations screen) */
		$(document).on('click', '[data-cevreg-copy-admin]', function () {
			var btn = this;
			if (navigator.clipboard) {
				navigator.clipboard.writeText(btn.getAttribute('data-cevreg-copy-admin')).then(function () {
					var old = btn.textContent;
					btn.textContent = cfg.copied;
					setTimeout(function () { btn.textContent = old; }, 1500);
				});
			}
		});

		/* Shortcode builder */
		var $out = $('#cevreg-b-output');
		function buildShortcode() {
			var parts = ['cevreg_calendar'];
			$('.cevreg-builder [data-attr]').each(function () {
				var $el = $(this);
				var key = $el.data('attr');
				if ($el.is(':checkbox')) {
					if (key === 'featured') { if (this.checked) { parts.push('featured="only"'); } }
					else if (!this.checked) { parts.push(key + '="no"'); }
					return;
				}
				var v = String($el.val() || '').trim();
				if (v !== '' && !(key === 'view' && v === 'month')) { parts.push(key + '="' + v.replace(/"/g, '') + '"'); }
			});
			$out.val('[' + parts.join(' ') + ']');
		}
		$('.cevreg-builder').on('change input', '[data-attr]', buildShortcode);
		buildShortcode();
		$('#cevreg-b-copy').on('click', function () {
			var btn = this;
			$out.trigger('select');
			if (navigator.clipboard) {
				navigator.clipboard.writeText($out.val()).then(function () {
					var old = btn.textContent;
					btn.textContent = cfg.copied;
					setTimeout(function () { btn.textContent = old; }, 1500);
				});
			}
		});

		/* Location: geocode + draggable marker preview */
		var $lat = $('#cevreg_term_lat');
		var $lng = $('#cevreg_term_lng');
		var $mapEl = $('#cevreg-admin-map');
		if (!$lat.length || !window.L || !$mapEl.length) { return; }
		var map = null;
		var marker = null;

		function show(lat, lng) {
			if (!cfg.maps) { return; }
			$mapEl.show();
			if (!map) {
				map = L.map($mapEl[0]).setView([lat, lng], 16);
				L.tileLayer(cfg.tiles, { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
				marker = L.marker([lat, lng], { draggable: true }).addTo(map);
				marker.on('dragend', function () {
					var p = marker.getLatLng();
					$lat.val(p.lat.toFixed(6));
					$lng.val(p.lng.toFixed(6));
				});
			} else {
				map.setView([lat, lng], 16);
				marker.setLatLng([lat, lng]);
			}
			setTimeout(function () { map.invalidateSize(); }, 50);
		}

		if ($lat.val() && $lng.val()) { show(parseFloat($lat.val()), parseFloat($lng.val())); }

		$('#cevreg-geocode').on('click', function () {
			var q = String($('#cevreg_term_address').val() || '').trim();
			var $status = $('#cevreg-geocode-status');
			if (!q) { $('#cevreg_term_address').trigger('focus'); return; }
			$status.text('…');
			fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q) + (cfg.country ? '&countrycodes=' + encodeURIComponent(cfg.country) : ''), { headers: { Accept: 'application/json' } })
				.then(function (r) { return r.json(); })
				.then(function (rows) {
					if (!rows || !rows.length) { $status.text(cfg.notFound); return; }
					var lat = parseFloat(rows[0].lat);
					var lng = parseFloat(rows[0].lon);
					$lat.val(lat.toFixed(6));
					$lng.val(lng.toFixed(6));
					$status.text(cfg.found);
					show(lat, lng);
				})
				.catch(function () { $status.text(cfg.notFound); });
		});
	});
}(jQuery));
