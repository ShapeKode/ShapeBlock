/**
 * Alert Box - the close button, and remembering that a visitor closed it (for
 * this visit, or for a number of days). The memory is tied to the message, so
 * a changed message shows again.
 */
(function () {
	'use strict';

	var PREFIX = 'shapeblock-alert-';

	// Storage can be blocked by the browser (these throw); the alert then simply
	// shows again.
	function isClosed(mode, key) {
		try {
			var storage = mode === 'session' ? window.sessionStorage : window.localStorage;
			return parseInt(storage.getItem(PREFIX + key), 10) > Date.now();
		} catch (e) {
			return false;
		}
	}

	function remember(mode, key, days) {
		try {
			var storage = mode === 'session' ? window.sessionStorage : window.localStorage;
			storage.setItem(PREFIX + key, String(Date.now() + days * 86400000));
		} catch (e) {}
	}

	function close(el) {
		var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (reduced || !el.animate) {
			el.remove();
			return;
		}
		var cs = window.getComputedStyle(el);
		var from = { opacity: 1 };
		var to = { opacity: 0 };
		['height', 'marginTop', 'marginBottom', 'paddingTop', 'paddingBottom', 'borderTopWidth', 'borderBottomWidth'].forEach(function (prop) {
			from[prop] = cs[prop];
			to[prop] = '0px';
		});
		el.style.overflow = 'hidden';
		el.animate([from, to], { duration: 280, easing: 'ease' }).onfinish = function () {
			el.remove();
		};
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('.shapeblock-alert-block-wrap'), function (el) {
			var button = el.querySelector('.shapeblock-alert__close');
			if (!button) {
				return;
			}
			var box = el.querySelector('.shapeblock-alert');
			var mode = box.getAttribute('data-remember');
			var key = box.getAttribute('data-key');
			if (mode && isClosed(mode, key)) {
				el.remove();
				return;
			}
			button.addEventListener('click', function () {
				if (mode) {
					remember(mode, key, parseInt(box.getAttribute('data-days'), 10) || 1);
				}
				close(el);
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
