/* Legba Event – "Event calendar" block (no build step). */
(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;
	var data = window.cevregBlock || { views: {}, opens: {}, terms: {} };

	function options(list, allLabel) {
		return [{ value: '', label: allLabel }].concat(list || []);
	}

	wp.blocks.registerBlockType('cevreg/calendar', {
		apiVersion: 2,
		title: __('Event calendar', 'legba-event'),
		icon: 'calendar-alt',
		category: 'widgets',
		edit: function (props) {
			var a = props.attributes;
			var set = function (key) { return function (v) { var o = {}; o[key] = v; props.setAttributes(o); }; };
			var views = Object.keys(data.views).map(function (k) { return { value: k, label: data.views[k] }; });
			var opens = Object.keys(data.opens || {}).map(function (k) { return { value: k, label: data.opens[k] }; });

			return el('div', be.useBlockProps(),
				el(be.InspectorControls, null,
					el(c.PanelBody, { title: __('Display', 'legba-event'), initialOpen: true },
						el(c.SelectControl, { label: __('View', 'legba-event'), value: a.view, options: options(views, __('Default', 'legba-event')), onChange: set('view') }),
						el(c.SelectControl, { label: __('Event details open', 'legba-event'), value: a.open, options: options(opens, __('Default', 'legba-event')), onChange: set('open') }),
						el(c.SelectControl, {
							label: __('Language', 'legba-event'), value: a.lang, onChange: set('lang'),
							options: [
								{ value: '', label: __('Default', 'legba-event') },
								{ value: 'both', label: __('Bilingual (French / English)', 'legba-event') },
								{ value: 'fr', label: __('French only', 'legba-event') },
								{ value: 'en', label: __('English only', 'legba-event') }
							]
						}),
						el(c.RangeControl, { label: __('Number of events (list views)', 'legba-event'), value: a.limit || 10, min: 1, max: 50, onChange: set('limit') }),
						el(c.ToggleControl, { label: __('Filter bar', 'legba-event'), checked: a.filters, onChange: set('filters') }),
						el(c.ToggleControl, { label: __('Search box', 'legba-event'), checked: a.search, onChange: set('search') }),
						el(c.ToggleControl, { label: __('View switcher', 'legba-event'), checked: a.switcher, onChange: set('switcher') }),
						el(c.ToggleControl, { label: __('Month grid (month view)', 'legba-event'), checked: a.grid, onChange: set('grid') })
					),
					el(c.PanelBody, { title: __('Which events', 'legba-event'), initialOpen: false },
						el(c.SelectControl, { label: __('Event type', 'legba-event'), value: a.type, options: options(data.terms.type, __('All', 'legba-event')), onChange: set('type') }),
						el(c.SelectControl, { label: __('Location', 'legba-event'), value: a.location, options: options(data.terms.location, __('All', 'legba-event')), onChange: set('location') }),
						el(c.SelectControl, { label: __('Organizer', 'legba-event'), value: a.organizer, options: options(data.terms.organizer, __('All', 'legba-event')), onChange: set('organizer') }),
						el(c.SelectControl, {
							label: __('Featured events', 'legba-event'), value: a.featured, onChange: set('featured'),
							options: [
								{ value: '', label: __('Normal order', 'legba-event') },
								{ value: 'first', label: __('Show first', 'legba-event') },
								{ value: 'only', label: __('Featured events only', 'legba-event') }
							]
						})
					)
				),
				el(c.Disabled, null, el(SSR, { block: 'cevreg/calendar', attributes: a }))
			);
		},
		save: function () { return null; }
	});
}(window.wp));
